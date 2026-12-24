<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\Identity;
use App\Support\OneSignalActivity;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use App\Support\OneSignalPilot;
use App\Support\PushDelivery;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OneSignalMemberSubscriptionTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_ordinary_members_can_enroll_check_status_receive_new_activity_and_revoke(): void
    {
        $original = storage_path();
        $directory = sys_get_temp_dir().'/cmb-member-push-'.bin2hex(random_bytes(12));
        mkdir($directory.'/app/private', 0700, true);
        app()->useStoragePath($directory);
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['127.0.0.1'], 'network.prelaunch_password_hash' => null,
            'network.staging' => false, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false,
            'network.push_devices' => true, 'network.push_delivery' => true, 'onesignal.member_delivery' => true]);
        $member = User::factory()->create(['role' => 'member']);
        $other = User::factory()->create(['role' => 'member']);
        $unverified = User::factory()->unverified()->create();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $api = 'os_v2_app_'.str_repeat('x', 64);
        $device = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $foreign = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $base = 'https://canadamb.ca/account/notifications/push';
        $listing = Listing::create(['user_id' => $other->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Member push fixture', 'description' => 'Private listing fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $member->id, 'seller_id' => $other->id]);
        $thread->messages()->create(['sender_id' => $other->id, 'body' => 'Historical activity']);
        try {
            foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
                OneSignalCredentials::change($host, 'replace', OneSignalCredentials::status()['version'], $pem, $api);
            }
            $identity = OneSignalIdentity::memberToken('canadamb.ca', $member);
            $this->assertNotNull($identity);
            $this->assertNull(OneSignalIdentity::memberToken('canadamb.ca', $unverified));
            $this->assertNotSame($identity['external_id'], OneSignalIdentity::memberToken('brandonmb.ca', $member)['external_id']);
            $this->assertFalse(PushDelivery::enabled());
            $sent = 0;
            $lookup = 'enabled';
            Http::fake(function ($request) use ($identity, $device, $api, &$sent, &$lookup) {
                if ($request->method() === 'GET') {
                    $this->assertTrue($request->hasHeader('Authorization', 'Key '.$api));
                    if ($lookup === 'unavailable') {
                        return Http::response([], 503);
                    }
                    if (! str_ends_with($request->url(), $identity['external_id'])) {
                        return Http::response([], 404);
                    }

                    return Http::response(['identity' => ['external_id' => $identity['external_id']], 'subscriptions' => $lookup === 'missing' ? [] : [
                        ['id' => $device, 'app_id' => $identity['app_id'], 'type' => 'ChromePush', 'enabled' => true],
                    ]]);
                }
                $this->assertSame('https://api.onesignal.com/notifications?c=push', $request->url());
                $this->assertTrue($request->hasHeader('Authorization', 'Key '.$api));
                $this->assertSame([$device], $request['include_subscription_ids']);
                $this->assertSame('https://canadamb.ca/account/messages', $request['url']);
                $this->assertSame('You have new activity. Open the app to view it.', $request['contents']['en']);
                $sent++;

                return Http::response(['id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc']);
            });
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
            $this->get('https://canadamb.ca/')->assertOk()->assertDontSee('data-member-push', false);
            $this->actingAs($member);
            foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
                foreach (['messages', 'notifications'] as $screen) {
                    $this->get('https://'.$host.'/account/'.$screen)->assertOk()->assertSee('Turn on Notifications')
                        ->assertSee('data-member-push-control', false)->assertSee('role="switch"', false)->assertSee('aria-checked="false"', false)
                        ->assertSee('class="sr-only" data-member-push-label', false)->assertDontSee('Receive new messages and activity through OneSignal')->assertDontSee($api);
                }
            }
            Http::assertNothingSent();
            $this->postJson($base.'/start', [])->assertUnprocessable();
            $this->postJson($base.'/enroll', ['subscription' => $device, 'consent' => true])->assertConflict();
            $this->postJson($base.'/start', ['consent' => true])->assertOk()->assertJsonPath('external_id', $identity['external_id']);
            $this->postJson($base.'/enroll', ['subscription' => $foreign, 'consent' => true])->assertConflict();
            $this->postJson($base.'/enroll', ['subscription' => $device, 'consent' => true])->assertOk()->assertExactJson(['subscribed' => true]);
            $this->postJson($base.'/status', ['subscription' => $device])->assertOk()->assertExactJson(['subscribed' => true]);
            $this->actingAs($other)->postJson($base.'/status', ['subscription' => $device])->assertOk()->assertExactJson(['subscribed' => false]);
            $this->postJson($base.'/revoke', ['subscription' => $device])->assertOk();
            $this->assertDatabaseCount('push_devices', 1);
            $this->actingAs($member);
            $activity = app(OneSignalActivity::class);
            $transport = app(OneSignalPilot::class);
            $this->travel(2)->minutes();
            $this->assertSame(0, $activity->run($transport)['accepted']);
            $thread->messages()->create(['sender_id' => $other->id, 'body' => 'New private activity']);
            // Reconfirming an existing enrollment must not consume unread activity.
            $this->postJson($base.'/start', ['consent' => true])->assertOk();
            $this->postJson($base.'/enroll', ['subscription' => $device, 'consent' => true])->assertOk();
            $this->travel(2)->minutes();
            $lookup = 'unavailable';
            $this->assertSame(1, $activity->run($transport)['failed']);
            $this->assertSame(0, $sent);
            $this->postJson($base.'/status', ['subscription' => $device])->assertOk()->assertExactJson(['subscribed' => null]);
            $this->assertDatabaseCount('push_devices', 1);
            $lookup = 'enabled';
            $this->travel(6)->minutes();
            $this->assertSame(1, $activity->run($transport)['accepted']);
            $this->assertSame(1, $sent);
            $this->postJson($base.'/revoke', ['subscription' => $device])->assertOk()->assertExactJson(['subscribed' => false]);
            $this->assertDatabaseCount('push_devices', 0);
            $this->postJson($base.'/status', ['subscription' => $device])->assertOk()->assertExactJson(['subscribed' => false]);
            $this->postJson($base.'/start', ['consent' => true])->assertOk();
            $this->postJson($base.'/enroll', ['subscription' => $device, 'consent' => true])->assertOk();
            $lookup = 'missing';
            $this->postJson($base.'/status', ['subscription' => $device])->assertOk()->assertExactJson(['subscribed' => false]);
            $this->assertDatabaseCount('push_devices', 0);
            $lookup = 'enabled';
            $this->travel(2)->minutes();
            $this->postJson($base.'/start', ['consent' => true])->assertOk();
            $this->postJson($base.'/enroll', ['subscription' => $device, 'consent' => true])->assertOk();
            Identity::revoke($member);
            $this->assertDatabaseCount('push_devices', 0);
            $this->assertDatabaseCount('push_delivery_states', 0);
            $this->assertSame(0, $activity->run($transport)['examined']);
            $this->assertSame(1, $sent);
        } finally {
            app()->useStoragePath($original);
            File::deleteDirectory($directory);
        }
    }
}
