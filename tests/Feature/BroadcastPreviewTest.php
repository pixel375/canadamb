<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\User;
use App\Support\BroadcastConsent;
use App\Support\OwnerNotifications;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BroadcastPreviewTest extends TestCase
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

    public function test_delivery_requires_fresh_confirmation_and_exact_consented_audience(): void
    {
        config(['network.broadcast_previews' => true, 'network.announcement_delivery' => true, 'network.prelaunch' => false]);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $base = 'https://canadamb.ca';
        $draft = ['title' => 'Official community fixture', 'body' => 'A non-marketing community announcement.', 'audience' => 'all'];
        $this->actingAs($member)->post($base.'/account/notifications/announcement-consent', ['opted_in' => 1, 'version' => BroadcastConsent::version(false)])->assertRedirect();
        $preview = $this->actingAs($admin)->post($base.'/admin/notifications/preview', $draft)->assertOk();
        $token = $preview->viewData('confirmation');
        $this->assertIsString($token);
        $this->assertDatabaseCount('announcements', 0);
        $this->post($base.'/admin/notifications/send', ['confirmation' => $token])->assertSessionHasErrors('confirm_send');
        DB::table('broadcast_consents')->where('user_id', $member->id)->update(['opted_in' => false]);
        $this->post($base.'/admin/notifications/send', ['confirmation' => $token, 'confirm_send' => 1])->assertConflict();
        $this->assertDatabaseCount('announcements', 0);
        DB::table('broadcast_consents')->where('user_id', $member->id)->update(['opted_in' => true]);
        $token = $this->post($base.'/admin/notifications/preview', $draft)->assertOk()->viewData('confirmation');
        $this->post($base.'/admin/notifications/send', ['confirmation' => $token, 'confirm_send' => 1])->assertRedirect('/admin/notifications');
        $this->post($base.'/admin/notifications/send', ['confirmation' => $token, 'confirm_send' => 1])->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->post($base.'/admin/notifications/send', ['confirmation' => $token, 'confirm_send' => 1])->assertConflict();
        $this->assertDatabaseCount('announcements', 1);
        $receipt = DB::table('announcement_receipts')->sole();
        $read = '/account/notifications/announcements/'.$receipt->id.'/read';
        $this->actingAs($other)->get($base.'/account/notifications')->assertOk()->assertDontSee($draft['title']);
        $this->post($base.$read)->assertNotFound();
        $this->actingAs($member)->get('https://brandonmb.ca/account/notifications')->assertOk()->assertSee($draft['title']);
        $this->post('https://brandonmb.ca'.$read, ['submission_view' => 'all', 'announcement_view' => 'unread'])
            ->assertRedirect('/account/notifications?submission_view=all&announcement_view=unread#network-announcements');
        $this->assertNotNull(DB::table('announcement_receipts')->where('id', $receipt->id)->value('read_at'));
        $this->getJson($base.'/account/activity-counts')->assertJsonPath('notifications', 0);
        $this->get($base.'/account/notifications?announcement_view=unread')->assertOk()
            ->assertSee('No notifications yet.')->assertDontSee($draft['title']);
        $this->get($base.'/account/notifications?announcement_view=all')->assertOk()->assertSee($draft['title']);
        $this->actingAs($admin)->get($base.'/admin/notifications')->assertOk()->assertSee('1 retained member receipts in this period')->assertSee('1 marked read');
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['127.0.0.1']]);
        $this->actingAs($admin)->post($base.'/admin/notifications/send', ['confirmation' => $token, 'confirm_send' => 1])->assertNotFound();
    }

    public function test_restricted_members_are_excluded_even_when_management_flag_is_off(): void
    {
        config(['network.broadcast_previews' => true, 'network.announcement_delivery' => true, 'network.prelaunch' => false]);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $member = User::factory()->create();
        DB::table('broadcast_consents')->insert(['user_id' => $member->id, 'opted_in' => true, 'updated_at' => now()]);
        $base = 'https://canadamb.ca/admin/notifications';
        $draft = ['title' => 'Restriction fixture', 'body' => 'An example community announcement.', 'audience' => 'all'];
        $token = $this->actingAs($admin)->post($base.'/preview', $draft)->assertViewHas('count', 1)->viewData('confirmation');
        DB::table('account_restrictions')->insert(['user_id' => $member->id, 'status' => 'suspended', 'reason' => 'spam', 'updated_by' => $admin->id, 'updated_at' => now()]);
        $this->post($base.'/send', ['confirmation' => $token, 'confirm_send' => 1])->assertConflict();
        $this->post($base.'/preview', $draft)->assertOk()->assertViewHas('count', 0);
        $this->assertDatabaseCount('announcement_receipts', 0);
        DB::table('account_restrictions')->delete();
    }

    public function test_reading_last_unread_announcement_on_page_preserves_other_section_and_member_privacy(): void
    {
        config(['network.broadcast_previews' => true, 'network.announcement_delivery' => true]);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $oldest = null;
        for ($i = 1; $i <= 16; $i++) {
            $announcement = DB::table('announcements')->insertGetId([
                'author_id' => $admin->id, 'confirmation_hash' => hash('sha256', 'page-fixture-'.$i),
                'title' => 'Announcement page fixture '.$i, 'body' => 'A private notification centre fixture.',
                'audience' => 'all', 'recipient_count' => 2, 'created_at' => now(),
            ]);
            $receipt = DB::table('announcement_receipts')->insertGetId([
                'announcement_id' => $announcement, 'user_id' => $member->id, 'created_at' => now(),
            ]);
            $oldest ??= $receipt;
            DB::table('announcement_receipts')->insert([
                'announcement_id' => $announcement, 'user_id' => $other->id, 'created_at' => now(),
            ]);
        }
        $url = 'https://brandonmb.ca/account/notifications';
        $this->actingAs($member)->get($url.'?announcement_view=unread&announcements=2&updates=3')->assertOk()
            ->assertViewHas('feed', fn ($items) => $items->currentPage() === 2 && $items->count() === 1);
        $read = $url.'/announcements/'.$oldest.'/read';
        $this->actingAs($other)->post($read)->assertNotFound();
        $this->actingAs($member)->post($read, ['announcement_view' => 'unread', 'announcements' => 2, 'updates' => 3])
            ->assertRedirect('/account/notifications?announcement_view=unread&updates=3#network-announcements');
        $this->get($url.'?announcement_view=unread&updates=3')->assertOk()
            ->assertViewHas('feed', fn ($items) => $items->currentPage() === 1 && $items->total() === 15);
        $this->assertSame(16, DB::table('announcement_receipts')->where('user_id', $other->id)->whereNull('read_at')->count());
        $this->get('https://canadamb.ca/account/notifications?announcement_view=all')->assertOk()
            ->assertViewHas('feed', fn ($items) => $items->total() === 16);
    }

    public function test_broadcast_preview_respects_separate_consent_and_does_not_send(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $consent = 'https://canadamb.ca/account/notifications/announcement-consent';
        $url = 'https://canadamb.ca/admin/notifications/preview';
        $draft = ['title' => 'Community announcement', 'body' => 'An example announcement.', 'audience' => 'all'];
        $this->actingAs($member)->post($consent, ['opted_in' => 1])->assertNotFound();
        config(['network.broadcast_previews' => true]);
        $this->post($consent, ['opted_in' => 1, 'version' => BroadcastConsent::version(false)])->assertRedirect('/account/notifications');
        $this->post($url, $draft)->assertForbidden();
        $this->actingAs($admin)->post($url, $draft)->assertOk()->assertViewHas('count', 1)->assertSee('Nothing was sent')->assertDontSee($member->email);
        $business = Business::create(['slug' => 'announcement-owner-fixture', 'name' => 'Announcement owner fixture', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($member->id, ['role' => 'owner']);
        $this->post($url, array_replace($draft, ['audience' => 'business-owners']))->assertOk()->assertViewHas('count', 1);
        $this->post($url, array_replace($draft, ['audience' => 'selected', 'member_ids' => (string) $other->id]))->assertOk()->assertViewHas('count', 0);
        $this->post($url, array_replace($draft, ['audience' => 'selected', 'member_ids' => $member->id.','.$member->id]))->assertOk()->assertViewHas('count', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'broadcast.previewed', 'actor_id' => $admin->id]);
        $this->actingAs($member)->post($consent, ['opted_in' => 0, 'version' => BroadcastConsent::version(true)])->assertRedirect();
        $this->post($consent, ['opted_in' => 1, 'version' => BroadcastConsent::version(true)])->assertSessionHasErrors('version');
        $this->post($consent, ['opted_in' => 1])->assertSessionHasErrors('version');
        $this->actingAs($admin)->post($url, $draft)->assertOk()->assertViewHas('count', 0);
        $this->assertDatabaseCount('community_notifications', 0);
        $this->assertDatabaseCount('owner_notifications', 0);
        $this->assertDatabaseCount('broadcast_consents', 1);
        $this->assertSame(0, (int) DB::table('broadcast_consents')->value('opted_in'));
    }

    public function test_unified_notification_type_filters_and_selected_read_are_private_and_atomic(): void
    {
        config(['network.owner_notifications' => true, 'network.broadcast_previews' => true, 'network.announcement_delivery' => true]);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $winnipeg = Location::where('slug', 'winnipeg')->sole()->id;
        $reply = $this->notification($member, $other, $brandon, 'Selected local reply');
        $remote = $this->notification($member, $other, $winnipeg, 'Remote reply');
        $foreign = $this->notification($other, $member, $brandon, 'Foreign reply');
        $hidden = $this->notification($member, $other, $brandon, 'Hidden reply', false);
        $thread = CommunityThread::create(['author_id' => $member->id, 'location_id' => $brandon,
            'title' => 'Owner submission fixture', 'body' => 'A submitted discussion.', 'category' => 'general']);
        OwnerNotifications::record($member->id, 'discussion', $thread->id, 'approved');
        $alert = DB::table('owner_notifications')->sole()->id;
        $announcement = DB::table('announcements')->insertGetId([
            'author_id' => $other->id, 'confirmation_hash' => hash('sha256', 'unified-feed-fixture'),
            'title' => 'Selected announcement', 'body' => 'Private member announcement.',
            'audience' => 'all', 'recipient_count' => 2, 'created_at' => now(),
        ]);
        $receipt = DB::table('announcement_receipts')->insertGetId(['announcement_id' => $announcement, 'user_id' => $member->id, 'created_at' => now()]);
        $foreignReceipt = DB::table('announcement_receipts')->insertGetId(['announcement_id' => $announcement, 'user_id' => $other->id, 'created_at' => now()]);
        $url = 'https://brandonmb.ca/account/notifications';
        $this->actingAs($member)->get($url.'?view=unread&source=reply')->assertOk()
            ->assertSee('Selected local reply')->assertDontSee('Remote reply')->assertDontSee('Selected announcement')
            ->assertDontSee('Mark page read')->assertDontSee('All types')->assertSee('name="notices[]" value="reply:'.$reply.'"', false);
        $this->get($url.'?source=owner')->assertOk()->assertViewHas('feed', fn ($feed) => $feed->total() === 1 && $feed->items()[0]->source === 'owner');
        $this->get($url.'?source=announcement')->assertOk()->assertSee('Selected announcement')->assertDontSee('Selected local reply');
        $later = $this->notification($member, $other, $brandon, 'Later reply');
        foreach (['reply:'.$remote, 'reply:'.$foreign, 'reply:'.$hidden, 'announcement:'.$foreignReceipt] as $rejected) {
            $this->post($url.'/read-selected', ['notices' => ['reply:'.$reply, 'owner:'.$alert, $rejected]])->assertNotFound();
            $this->assertNull(DB::table('community_notifications')->where('id', $reply)->value('read_at'));
            $this->assertNull(DB::table('owner_notifications')->where('id', $alert)->value('read_at'));
        }
        $this->postJson($url.'/read-selected', ['notices' => ['reply:'.$reply, 'reply:'.$reply]])->assertUnprocessable();
        $this->post($url.'/read-selected', ['view' => 'unread', 'source' => 'reply', 'notices' => ['reply:'.$reply]])
            ->assertRedirect('/account/notifications?view=unread&source=reply');
        $this->post($url.'/read-selected', ['notices' => ['owner:'.$alert, 'announcement:'.$receipt]])->assertRedirect('/account/notifications');
        $firstRead = DB::table('community_notifications')->where('id', $reply)->value('read_at');
        $this->assertNotNull($firstRead);
        $this->travel(2)->seconds();
        $this->post($url.'/read-selected', ['notices' => ['reply:'.$reply]])->assertRedirect();
        $this->assertSame($firstRead, DB::table('community_notifications')->where('id', $reply)->value('read_at'));
        $this->assertNotNull(DB::table('owner_notifications')->where('id', $alert)->value('read_at'));
        $this->assertNotNull(DB::table('announcement_receipts')->where('id', $receipt)->value('read_at'));
        $this->assertNull(DB::table('announcement_receipts')->where('id', $foreignReceipt)->value('read_at'));
        foreach ([$later, $remote, $foreign, $hidden] as $unread) {
            $this->assertNull(DB::table('community_notifications')->where('id', $unread)->value('read_at'));
        }
        $this->getJson($url.'?source=invalid')->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->get($url.'?view=unread&source=reply')->assertOk()->assertSee('Later reply')->assertDontSee('Selected local reply');
    }

    private function notification(User $member, User $author, int $location, string $title, bool $approved = true): int
    {
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => $location, 'title' => $title,
            'body' => 'Local community discussion details', 'category' => 'general',
        ]);
        $thread->status = 'approved';
        $thread->save();
        $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => 'A new neighbourhood update is available.']);
        if ($approved) {
            $reply->status = 'approved';
            $reply->save();
        }

        return DB::table('community_notifications')->insertGetId([
            'user_id' => $member->id, 'reply_id' => $reply->id, 'created_at' => now(),
        ]);
    }
}
