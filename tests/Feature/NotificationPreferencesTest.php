<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\NotificationPreferences;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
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

    public function test_preference_state_is_fresh_and_respects_feature_availability(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        DB::table('notification_preferences')->insert(['user_id' => $member->id, 'discussion_replies' => false, 'job_summary' => false, 'updated_at' => now()]);
        config(['network.notification_preferences' => false]);
        $this->assertSame(['enabled' => false, 'preferences' => ['discussion_replies' => true, 'job_summary' => true]], NotificationPreferences::memberState($member->id));
        config(['network.notification_preferences' => true]);
        $this->assertSame(['enabled' => true, 'preferences' => ['discussion_replies' => false, 'job_summary' => false]], NotificationPreferences::memberState($member->id));
        $this->assertSame(['discussion_replies' => true, 'job_summary' => true], NotificationPreferences::forMember($other->id));
        DB::table('notification_preferences')->where('user_id', $member->id)->update(['discussion_replies' => true]);
        $this->assertSame(['discussion_replies' => true, 'job_summary' => false], NotificationPreferences::forMember($member->id));
    }

    public function test_implicit_author_follow_respects_preferences_and_ignores_self_replies(): void
    {
        config(['network.notification_preferences' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $neighbour = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Long-running neighbourhood discussion', 'body' => 'Community information.', 'category' => 'general',
        ]);
        $thread->forceFill(['status' => 'approved', 'created_at' => now()->subYear()])->save();

        foreach ([
            [$neighbour, 'Reply while the author has notifications paused.', false, false],
            [$author, 'New information from the discussion author.', true, false],
            [$neighbour, 'Reply after the author has resumed notifications.', true, true],
        ] as [$actor, $body, $enabled, $expectedNotification]) {
            DB::table('notification_preferences')->updateOrInsert(
                ['user_id' => $author->id],
                ['discussion_replies' => $enabled, 'job_summary' => true, 'updated_at' => now()],
            );
            $reply = $thread->replies()->create(['author_id' => $actor->id, 'body' => $body]);
            $this->actingAs($admin)->post('https://canadamb.ca/admin/community/replies/'.$reply->id, [
                'action' => 'approve', 'version' => $reply->contentVersion(),
            ])->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($expectedNotification, DB::table('community_notifications')
                ->where(['user_id' => $author->id, 'reply_id' => $reply->id])->exists());
        }

        $this->assertDatabaseCount('community_thread_follows', 0);
    }

    public function test_account_preferences_preserve_follows_and_apply_across_portals(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $author = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id, 'title' => 'Preference thread', 'body' => 'Community information.', 'category' => 'general']);
        $thread->forceFill(['status' => 'approved'])->save();
        foreach ([$member, $other] as $follower) {
            DB::table('community_thread_follows')->insert(['thread_id' => $thread->id, 'user_id' => $follower->id]);
        }
        $path = 'https://brandonmb.ca/account/notifications/preferences';
        $settings = ['discussion_replies' => '0', 'job_summary' => '0'];
        $this->actingAs($member)->post($path, $settings)->assertNotFound();
        config(['network.notification_preferences' => true]);
        $version = NotificationPreferences::version(NotificationPreferences::forMember($member->id));
        $this->post($path, $settings + ['user_id' => $other->id, 'version' => $version])->assertRedirect();
        $this->post($path, ['discussion_replies' => '1', 'job_summary' => '1', 'version' => $version])->assertSessionHasErrors('version');
        $this->get('https://canadamb.ca/account/notifications')->assertOk()->assertSee('Pause new notifications')->assertDontSee('aria-label="Notification preference sections"', false)->assertSee('id="discussion-alerts"', false);
        $this->assertDatabaseHas('notification_preferences', ['user_id' => $member->id, 'discussion_replies' => false]);
        $this->assertDatabaseMissing('notification_preferences', ['user_id' => $other->id]);
        $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => 'First approved reply.']);
        $review = 'https://canadamb.ca/admin/community/replies/';
        $this->actingAs($admin)->post($review.$reply->id, ['action' => 'approve', 'version' => $reply->contentVersion()])->assertRedirect();
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $member->id, 'reply_id' => $reply->id]);
        $this->assertDatabaseHas('community_notifications', ['user_id' => $other->id, 'reply_id' => $reply->id]);
        $this->actingAs($member)->post($path, ['discussion_replies' => '1', 'job_summary' => '1'])->assertSessionHasErrors('version');
        $this->post($path, ['discussion_replies' => '1', 'job_summary' => '1', 'version' => NotificationPreferences::version(NotificationPreferences::forMember($member->id))])->assertRedirect();
        $next = $thread->replies()->create(['author_id' => $author->id, 'body' => 'Second approved reply.']);
        $this->actingAs($admin)->post($review.$next->id, ['action' => 'approve', 'version' => $next->contentVersion()])->assertRedirect();
        $this->assertDatabaseHas('community_notifications', ['user_id' => $member->id, 'reply_id' => $next->id]);
        $this->assertDatabaseCount('community_thread_follows', 2);
        $this->assertDatabaseMissing('community_notifications', ['user_id' => $member->id, 'reply_id' => $reply->id]);
    }
}
