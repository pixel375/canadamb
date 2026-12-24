<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use App\Support\DirectMessaging;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DirectMessagingTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('account_restrictions')->delete();
            Conversation::whereNotNull('direct_kind')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_direct_reply_checks_feature_schema_once_and_rechecks_consent_on_each_call(): void
    {
        config(['network.extended_messaging' => true, 'network.direct_messaging' => true]);
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        DB::table('direct_message_preferences')->insert([
            'user_id' => $recipient->id, 'member_messages' => true, 'official_messages' => false, 'updated_at' => now(),
        ]);
        $thread = Conversation::create([
            'buyer_id' => $sender->id, 'seller_id' => $recipient->id, 'direct_kind' => 'member',
            'inquiry_key' => DirectMessaging::key($sender->id, $recipient->id, 'member'),
            'inquiry_title' => 'Direct member conversation',
        ]);

        $schemaChecks = fn () => collect(DB::getQueryLog())->filter(function (array $query) {
            $sql = strtolower($query['query']);
            $details = strtolower($query['query'].' '.json_encode($query['bindings']));

            return (str_contains($sql, 'pragma') || str_contains($sql, 'information_schema') || str_contains($sql, 'sqlite_master') || str_contains($sql, 'sqlite_schema'))
                && (str_contains($details, 'conversations') || str_contains($details, 'direct_message_preferences'));
        })->count();
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->assertTrue(DirectMessaging::enabled());
            $expected = $schemaChecks();
            $this->assertGreaterThan(0, $expected);

            foreach ([false, true] as $lock) {
                DB::flushQueryLog();
                $this->assertTrue(DirectMessaging::canReply($thread, $lock));
                $this->assertSame($expected, $schemaChecks(), 'One reply check must not repeat direct messaging feature schema queries.');
                DB::flushQueryLog();
                $this->assertTrue(DirectMessaging::allows($sender, $recipient, 'member', $lock));
                $this->assertSame($expected, $schemaChecks());
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        DB::table('direct_message_preferences')->where('user_id', $recipient->id)->update(['member_messages' => false]);
        $this->assertFalse(DirectMessaging::canReply($thread));
        $this->assertFalse(DirectMessaging::allows($sender, $recipient, 'member'));
        DB::table('direct_message_preferences')->where('user_id', $recipient->id)->update(['member_messages' => true]);
        $this->assertTrue(DirectMessaging::canReply($thread));

        config(['network.direct_messaging' => false]);
        $this->assertFalse(DirectMessaging::canReply($thread));
        $this->assertFalse(DirectMessaging::allows($sender, $recipient, 'member'));
        $this->assertSame(['member_messages' => false, 'official_messages' => false], DirectMessaging::preferences($recipient->id));
        config(['network.direct_messaging' => true]);
        $this->assertTrue(DirectMessaging::canReply($thread));
    }

    public function test_member_and_official_threads_require_consent_and_participant_access(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $stranger = User::factory()->create();
        $base = 'https://canadamb.ca';
        $start = $base.'/account/messages/member/'.$recipient->id;
        $preferences = $base.'/account/messages/preferences';
        $message = ['body' => 'Private introduction fixture.'];
        $this->actingAs($sender)->post($start.'/member', $message)->assertNotFound();
        config(['network.extended_messaging' => true, 'network.direct_messaging' => true]);
        $this->get($start.'/member')->assertNotFound();
        $this->post($start.'/member', [])->assertNotFound();
        $initial = DirectMessaging::version(DirectMessaging::preferences($recipient->id));
        $this->actingAs($recipient)->post($preferences, ['member_messages' => 1, 'official_messages' => 1, 'version' => $initial])->assertRedirect('/account/settings');
        $this->post($preferences, ['member_messages' => 0, 'official_messages' => 0, 'version' => $initial])->assertSessionHasErrors('version');
        $this->actingAs($sender)->get($base.'/users/'.$recipient->id)->assertOk()->assertSee('Message member')->assertDontSee('Start official conversation');
        $this->get($start.'/member')->assertOk()->assertSee('New direct conversation');
        $this->post($start.'/member', $message)->assertRedirect();
        $direct = Conversation::where('direct_kind', 'member')->sole();
        $path = '/account/messages/'.$direct->id;
        $this->post($start.'/member', $message)->assertRedirect($path);
        $this->assertDatabaseCount('messages', 1);
        $this->actingAs($recipient)->get('https://brandonmb.ca'.$path)->assertOk()->assertSee($message['body']);
        $this->post('https://brandonmb.ca'.$path, ['body' => 'Reply fixture.'])->assertRedirect();
        $this->get($base.'/account/messages/member/'.$sender->id.'/member')->assertRedirect($path);
        $this->actingAs($stranger)->get($base.$path)->assertNotFound();
        $this->postJson($base.$path.'/sync', ['after' => 0])->assertNotFound();
        $this->post($start.'/official', $message)->assertNotFound();
        $this->actingAs($admin)->get($base.'/users/'.$recipient->id)->assertOk()->assertSee('Start official conversation');
        $this->post($start.'/official', ['body' => 'Official private fixture.'])->assertRedirect();
        $official = Conversation::where('direct_kind', 'official')->sole();
        $officialPath = '/account/messages/'.$official->id;
        $this->assertDatabaseHas('audit_logs', ['action' => 'message.official-started', 'actor_id' => $admin->id]);
        $this->get($base.$path)->assertNotFound();
        $this->actingAs($recipient)->get($base.'/account/messages?kind=official')->assertOk()->assertViewHas('direct', true)->assertSee('Official administrator')->assertDontSee('Direct member conversation');
        $this->withCookie('canadamb_community', 'winnipeg')->get($base.'/account/messages?browse=brandon')->assertOk()
            ->assertSee('action="/account/messages/preferences?browse=brandon"', false)->assertSee('name="return_to" value="inbox"', false);
        $this->get($base.'/account/messages?browse=')->assertOk()
            ->assertSee('action="/account/messages/preferences?browse="', false);
        $this->get('https://brandonmb.ca/account/messages?browse=winnipeg')->assertOk()
            ->assertSee('action="/account/messages/preferences"', false);
        config(['network.direct_messaging' => false]);
        $this->get($base.'/account/messages?kind=official')->assertNotFound();
        $this->get($base.'/account/messages')->assertOk()->assertViewHas('extended', true)->assertViewHas('direct', false)->assertDontSee('Messaging preferences');
        config(['network.direct_messaging' => true]);
        $this->get($base.'/account/messages?kind=official')->assertOk()->assertViewHas('direct', true)->assertSee('Messaging preferences');
        $inboxVersion = DirectMessaging::version(DirectMessaging::preferences($recipient->id));
        $this->post($preferences.'?kind=official&browse=', ['member_messages' => 1, 'official_messages' => 1, 'version' => $inboxVersion, 'return_to' => 'inbox'])
            ->assertRedirect('/account/messages?kind=official&browse=#message-settings')->assertSessionHas('message_preferences_saved', true);
        $settingsResponse = $this->get($base.'/account/messages?kind=official&browse=')->assertOk()
            ->assertSee('name="return_to" value="inbox"', false);
        $this->assertMatchesRegularExpression('/id="message-settings"\\s+open\\s*>/', $settingsResponse->getContent());
        $this->post($preferences, ['member_messages' => 0, 'official_messages' => 1, 'version' => $initial, 'return_to' => 'inbox'])
            ->assertSessionHasErrorsIn('messagePreferences', ['version']);
        $this->get($base.$officialPath)->assertOk()->assertSee('Started by a CanadaMB administrator');
        DB::table('account_restrictions')->insert(['user_id' => $sender->id, 'status' => 'suspended', 'reason' => 'review', 'updated_by' => $admin->id, 'updated_at' => now()]);
        $this->postJson($base.$path.'/sync', ['after' => 0])->assertOk()->assertJsonPath('blocked', true);
        $this->post($base.$path, $message)->assertForbidden();
        $this->get($base.$path)->assertOk()->assertSee('New messages are blocked for this conversation.');
        DB::table('account_restrictions')->where('user_id', $sender->id)->delete();
        $this->post($base.$path.'/block')->assertRedirect();
        $this->actingAs($sender)->post($base.$path, $message)->assertForbidden();
        $this->actingAs($recipient)->delete($base.$path.'/block')->assertRedirect();
        $version = DirectMessaging::version(DirectMessaging::preferences($recipient->id));
        $this->post($preferences, ['member_messages' => 0, 'official_messages' => 1, 'version' => $version])->assertRedirect();
        $this->actingAs($sender)->post($base.$path, $message)->assertForbidden();
        $this->get($base.$path)->assertOk()->assertSee($message['body']);
        $admin->forceFill(['role' => 'member'])->save();
        $this->actingAs($recipient)->post($base.$officialPath, ['body' => 'Reply after role change.'])->assertForbidden();
        $this->get($base.$officialPath)->assertOk()->assertSee('Official private fixture.')->assertSee('Historical official conversation')->assertDontSee('Started by a CanadaMB administrator');
        $this->get($base.'/account/messages?kind=official')->assertOk()->assertSee('Former official conversation')->assertDontSee('class="message-thread-kind  official-message-label"', false);
        $this->assertDatabaseCount('conversations', 2);
        $this->assertDatabaseCount('messages', 3);
    }
}
