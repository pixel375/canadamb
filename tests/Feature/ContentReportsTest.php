<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\CommunityEvent;
use App\Models\CommunityThread;
use App\Models\Conversation;
use App\Models\JobPosting;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\AccountRestrictions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ContentReportsTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('account_restrictions')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_reports_notify_only_eligible_admins_and_never_create_member_tickets(): void
    {
        config(['network.content_reports' => true, 'network.owner_notifications' => true]);
        $reporter = User::factory()->withLaunchTerms()->create();
        $author = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'general', 'title' => 'One-way report fixture', 'body' => 'Public post.']);
        $thread->forceFill(['status' => 'approved'])->save();
        $path = '/community/'.$thread->id;
        $url = 'https://canadamb.ca/account/report/discussion/'.$thread->id;
        $input = ['reason' => 'spam', 'explanation' => 'A private report reason.'];
        $this->actingAs($reporter)->post($url, $input)->assertRedirect($path)
            ->assertSessionHas('status', 'Thank you for reporting. Moderators will review it shortly.');
        $this->post($url, $input)->assertRedirect($path);
        $this->assertDatabaseCount('content_reports', 1);
        $this->assertDatabaseMissing('owner_notifications', ['user_id' => $reporter->id, 'kind' => 'admin-report']);
        $this->assertDatabaseMissing('owner_notifications', ['user_id' => $author->id, 'kind' => 'admin-report']);
        $this->get('https://canadamb.ca/account/content-reports')->assertRedirect('/account/settings');
        $alert = DB::table('owner_notifications')->where('user_id', $admin->id)->where('kind', 'admin-report')->sole();
        $this->get('https://canadamb.ca/account/notifications')->assertOk()->assertDontSee('One-way report fixture');
        $this->post('https://canadamb.ca/account/notifications/updates/'.$alert->id.'/open')->assertNotFound();
        $this->actingAs($admin)->get('https://canadamb.ca/account/notifications')->assertOk()
            ->assertSee($reporter->name.' reported '.$thread->title)->assertSee('Spam or scam')->assertSee('Manage reported content');
        $this->post('https://canadamb.ca/account/notifications/updates/'.$alert->id.'/open')->assertStatus(303)->assertRedirect($path);
        $this->post('https://canadamb.ca/admin/community/threads/'.$thread->id, ['action' => 'reject', 'version' => $thread->contentVersion(), 'simple_review' => '1'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('owner_notifications', ['user_id' => $author->id, 'kind' => 'discussion', 'decision' => 'removed']);
    }

    public function test_unified_inbox_links_to_live_discussion_and_reply_and_keeps_pending_review_actions_in_one_place(): void
    {
        config(['network.content_reports' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $reporter = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $location = Location::where('slug', 'brandon')->sole();
        $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => $location->id,
            'category' => 'general', 'title' => 'Live discussion for unified inbox', 'body' => 'Public discussion content.']);
        $thread->forceFill(['status' => 'approved'])->save();
        $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => 'Reported reply fixture.']);
        $reply->forceFill(['status' => 'approved'])->save();
        $pending = CommunityThread::create(['author_id' => $author->id, 'location_id' => $location->id,
            'category' => 'general', 'title' => 'Pending unified inbox fixture', 'body' => 'A pending submission.']);
        $pending->forceFill(['status' => 'pending'])->save();
        $waiting = $pending->replies()->create(['author_id' => $author->id, 'body' => 'Waiting for the parent discussion.']);
        $waiting->forceFill(['status' => 'pending'])->save();
        $payload = ['reason' => 'spam', 'explanation' => 'Please inspect this specific public content.'];
        $this->actingAs($reporter)->post('https://canadamb.ca/account/report/discussion/'.$thread->id, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('https://canadamb.ca/account/report/reply/'.$reply->id, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->get('https://canadamb.ca/admin')->assertForbidden();
        $base = 'https://canadamb.ca/admin';
        $this->actingAs($admin)->get($base)->assertOk()
            ->assertSee('Moderation inbox')->assertSee('Pending unified inbox fixture')
            ->assertSee('href="/community/'.$thread->id.'"', false)
            ->assertSee('href="/community/'.$thread->id.'/replies/'.$reply->id.'"', false)
            ->assertSee('action="/admin/community/threads/'.$pending->id.'"', false);
        $this->get($base.'?review_type=discussions')->assertOk()
            ->assertSee('Pending unified inbox fixture')->assertDontSee('Reported reply fixture.');
        $this->get($base.'?review_type=replies')->assertOk()
            ->assertViewHas('queues', function (array $queues) {
                $replies = collect($queues)->firstWhere('key', 'replies');

                return $replies['count'] === 0 && $replies['total'] === 0 && $replies['restricted'] === 0;
            });
        $this->post($base.'/community/threads/'.$pending->id, [
            'action' => 'approve', 'version' => $pending->contentVersion(), 'return_to_inbox' => '1',
        ])->assertRedirect('/admin')->assertSessionHasNoErrors();
        $this->assertSame('approved', $pending->fresh()->status);
        $this->get($base.'?review_type=replies')->assertOk()
            ->assertSee('action="/admin/community/replies/'.$waiting->id.'"', false);
        $report = DB::table('content_reports')->where('target_type', 'discussion')->sole();
        $this->post($base.'/content-reports/'.$report->id, ['note' => 'Reviewed public discussion.', 'return_to_inbox' => '1'])->assertRedirect('/admin');
        $this->assertSame('approved', $thread->fresh()->status);
        $thread->forceFill(['status' => 'rejected'])->save();
        $this->get($base.'?review_type=content-reports')->assertOk()
            ->assertDontSee('href="/community/'.$thread->id.'/replies/'.$reply->id.'"', false)
            ->assertSee('Content is not currently public.');
    }

    public function test_report_actions_resolve_and_apply_atomically_without_secondary_menus(): void
    {
        config(['network.content_reports' => true, 'network.account_restrictions' => true, 'network.owner_notifications' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $reporter = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $operator = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'general', 'title' => 'Single-action removal fixture', 'body' => 'Public discussion content.']);
        $thread->forceFill(['status' => 'approved'])->save();
        $payload = ['reason' => 'spam', 'explanation' => 'Please review this reported content.'];
        $this->actingAs($reporter)->post('https://canadamb.ca/account/report/discussion/'.$thread->id, $payload)->assertRedirect();
        $this->post('https://canadamb.ca/account/report/profile/'.$author->id, $payload)->assertRedirect();
        $base = 'https://canadamb.ca/admin';
        $discussion = DB::table('content_reports')->where('target_type', 'discussion')->sole();
        $profile = DB::table('content_reports')->where('target_type', 'profile')->sole();
        $this->actingAs($admin)->get($base)->assertOk()->assertSee('Manage content')->assertSee('Manage member')
            ->assertSee('Mark reviewed')->assertDontSee('Full moderation record');
        $this->get($base.'/members?reference='.$author->id)->assertOk()
            ->assertSee('action="/admin/members/'.$author->id.'/moderate"', false)->assertDontSee('Community moderator assignment');
        $this->post($base.'/content-reports/'.$discussion->id, ['moderation_action' => 'remove', 'target_version' => str_repeat('a', 64)])->assertSessionHasErrors('version');
        $this->assertSame('approved', $thread->fresh()->status);
        $this->assertDatabaseHas('content_reports', ['id' => $discussion->id, 'status' => 'pending']);
        $this->post($base.'/content-reports/'.$discussion->id, [
            'moderation_action' => 'remove', 'target_version' => $thread->fresh()->contentVersion(), 'return_to_inbox' => '1',
        ])->assertRedirect('/admin')->assertSessionHasNoErrors();
        $this->assertSame('rejected', $thread->fresh()->status);
        $this->assertDatabaseHas('content_reports', ['id' => $discussion->id, 'status' => 'resolved']);
        $data = ['moderation_action' => 'suspended', 'access_version' => AccountRestrictions::version(null, (int) $author->session_version),
            'current_password' => 'password', 'return_to_inbox' => '1'];
        $this->actingAs($operator)->post($base.'/content-reports/'.$profile->id, $data)->assertForbidden();
        $this->actingAs($admin)->post($base.'/content-reports/'.$profile->id, array_replace($data, ['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
        $this->assertDatabaseHas('content_reports', ['id' => $profile->id, 'status' => 'pending']);
        $this->post($base.'/content-reports/'.$profile->id, $data)->assertRedirect('/admin')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('content_reports', ['id' => $profile->id, 'status' => 'resolved']);
        $this->assertDatabaseHas('account_restrictions', ['user_id' => $author->id, 'status' => 'suspended']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'user.access-changed']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'community.thread.reject']);
    }

    public function test_discussion_reporting_display_reuses_availability_without_weakening_report_checks(): void
    {
        config(['network.content_reports' => true]);
        $author = User::factory()->withLaunchTerms()->create();
        $reader = User::factory()->withLaunchTerms()->create();
        $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'general', 'title' => 'Report links fixture', 'body' => 'A public discussion.']);
        $thread->forceFill(['status' => 'approved'])->save();
        $replies = collect();
        for ($i = 0; $i < 8; $i++) {
            $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => 'Public reply '.$i]);
            $reply->forceFill(['status' => 'approved'])->save();
            $replies->push($reply);
        }
        $own = $thread->replies()->create(['author_id' => $reader->id, 'body' => 'My own reply']);
        $own->forceFill(['status' => 'approved'])->save();
        $path = '/community/'.$thread->id;
        $report = '/account/report/discussion/'.$thread->id;
        $this->get('https://canadamb.ca'.$path)->assertOk()->assertDontSee('href="'.$report.'"', false);
        $this->actingAs($reader);
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                DB::flushQueryLog();
                $page = $this->get($host.$path)->assertOk()->assertSee('href="'.$report.'"', false);
                foreach ($replies as $reply) {
                    $page->assertSee('href="/account/report/reply/'.$reply->id.'"', false);
                }
                $page->assertDontSee('href="/account/report/reply/'.$own->id.'"', false);
                $checks = collect(DB::getQueryLog())->filter(fn (array $query) => str_contains(strtolower($query['query'].' '.json_encode($query['bindings'])), 'content_reports'));
                $this->assertCount(1, $checks, 'Report link rendering must reuse the feature availability check.');
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        config(['network.content_reports' => false]);
        $this->get('https://canadamb.ca'.$path)->assertOk()->assertDontSee('href="'.$report.'"', false);
        $this->get('https://canadamb.ca'.$report)->assertNotFound();
        config(['network.content_reports' => true]);
        $this->get('https://canadamb.ca'.$report)->assertOk();
        $payload = ['reason' => 'other', 'explanation' => 'Report ownership regression.'];
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->actingAs($reader)->get($host.'/account/report/reply/'.$own->id)->assertNotFound();
            $this->post($host.'/account/report/reply/'.$own->id, $payload)->assertNotFound();
            $this->get($host.$path)->assertOk()->assertSee('href="'.$report.'"', false);
            $this->get($host.'/account/report/reply/'.$replies->first()->id)->assertOk();
            $this->actingAs($author)->get($host.$report)->assertNotFound();
            $this->post($host.$report, $payload)->assertNotFound();
            $this->get($host.$path)->assertOk()->assertDontSee('href="'.$report.'"', false);
        }
        $this->assertDatabaseCount('content_reports', 0);
        $this->actingAs($reader)->post('https://brandonmb.ca/account/report/reply/'.$replies->first()->id, $payload)->assertRedirect('/community/'.$thread->id.'/replies/'.$replies->first()->id)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('content_reports', ['target_type' => 'reply', 'target_id' => $replies->first()->id, 'reporter_id' => $reader->id]);
    }

    public function test_newcomer_reports_reuse_existing_moderation_without_expanding_portal_scope(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.prelaunch_password_hash' => null, 'network.content_reports' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $author = User::factory()->withLaunchTerms()->create();
        $reader = User::factory()->withLaunchTerms()->create();
        $thread = CommunityThread::create(['author_id' => $author->id, 'location_id' => null, 'category' => 'newcomers', 'title' => 'Newcomer report fixture', 'body' => 'A question about an unverified offer.']);
        $thread->forceFill(['status' => 'approved'])->save();
        $path = '/account/report/discussion/'.$thread->id;
        $payload = ['reason' => 'misleading', 'explanation' => 'Please review the unverified immigration claim.'];
        $this->actingAs($reader)->get('https://brandonmb.ca'.$path)->assertNotFound();
        $this->post('https://brandonmb.ca'.$path, $payload)->assertNotFound();
        $this->get('https://canadamb.ca'.$path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->post('https://canadamb.ca'.$path, $payload)->assertRedirect('/community/'.$thread->id)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('content_reports', ['target_type' => 'discussion', 'target_id' => $thread->id, 'reporter_id' => $reader->id]);
        $thread->forceFill(['status' => 'pending'])->save();
        $this->get('https://canadamb.ca'.$path)->assertNotFound();
    }

    public function test_private_message_and_profile_reporting_never_grants_inbox_access(): void
    {
        $sender = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $recipient = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $stranger = User::factory()->withLaunchTerms()->create();
        $listing = Listing::create([
            'user_id' => $sender->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'furniture', 'title' => 'Private conversation listing', 'description' => 'A table for sale.',
            'condition' => 'good', 'price_cents' => 2500,
        ]);
        $conversation = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $recipient->id, 'seller_id' => $sender->id]);
        $message = $conversation->messages()->create(['sender_id' => $sender->id, 'body' => 'Reported message text only.']);
        $other = $conversation->messages()->create(['sender_id' => $sender->id, 'body' => 'Unreported private message text.']);
        $url = 'https://brandonmb.ca/account/report/message/'.$message->id;
        $data = ['reason' => 'harassment', 'explanation' => 'Private participant report explanation.'];
        $chat = 'https://brandonmb.ca/account/messages/'.$conversation->id;
        $admin = 'https://canadamb.ca/admin/content-reports';
        $this->actingAs($recipient)->get($url)->assertNotFound();
        config(['network.content_reports' => true]);
        $this->get($chat)->assertOk()->assertSee('href="/account/report/message/'.$message->id.'"', false);
        $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee($message->body)->assertDontSee($other->body);
        $this->post($url, $data)->assertRedirect('/account/messages/'.$conversation->id)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertRedirect();
        $report = DB::table('content_reports')->where('target_type', 'message')->sole();
        $this->assertDatabaseCount('content_reports', 1);
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->post($url, $data)->assertNotFound();
        $this->actingAs($sender)->get($url)->assertNotFound();
        $this->get($admin)->assertOk()->assertDontSee($message->body)->assertDontSee($other->body)
            ->assertViewHas('counts', fn ($counts) => $counts->sum() === 1);
        $this->actingAs($stranger)->post($admin.'/'.$report->id.'/evidence')->assertForbidden();
        $this->post($admin.'/'.$report->id, ['note' => 'Unprivileged moderator attempt.'])->assertForbidden();
        $this->actingAs($reviewer)->get($chat)->assertNotFound();
        $this->get('https://canadamb.ca/admin')->assertOk()->assertSee('Private message')->assertDontSee($message->body)->assertDontSee($other->body);
        $this->get($admin)->assertOk()->assertSee('View reported message')->assertDontSee($message->body)->assertDontSee($other->body)
            ->assertViewHas('counts', fn ($counts) => (int) $counts->get('pending') === 1)->assertDontSee('Open related review record');
        $this->post($admin.'/'.$report->id.'/evidence')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee($message->body)->assertDontSee($other->body);
        $this->assertDatabaseHas('audit_logs', ['action' => 'content.report-message-accessed']);
        $this->actingAs($sender)->post($admin.'/'.$report->id, ['note' => 'Authorized review completed.'])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.own-submission-reviewed', 'actor_id' => $sender->id]);
        $this->post($admin.'/'.$report->id.'/evidence')->assertNotFound();
        $this->get($admin.'?status=resolved')->assertOk()->assertDontSee($message->body)
            ->assertViewHas('counts', fn ($counts) => (int) $counts->get('resolved') === 1 && (int) $counts->get('pending', 0) === 0);
        $this->actingAs($recipient)->get('https://brandonmb.ca/account/content-reports')->assertRedirect('/account/settings');
        $profile = 'https://brandonmb.ca/account/report/profile/'.$sender->id;
        $this->get('https://brandonmb.ca/users/'.$sender->id)->assertSee('Report member');
        $this->get($profile)->assertOk()->assertDontSee($sender->email);
        $this->get('https://brandonmb.ca/account/report/profile/'.$recipient->id)->assertNotFound();
        $this->post($profile, $data)->assertRedirect();
        $this->assertDatabaseCount('content_reports', 2);
        $this->actingAs($sender)->get($admin)->assertSee($data['explanation']);
        $this->actingAs($reviewer)->get($admin)->assertSee($sender->name)->assertDontSee($sender->email)
            ->assertSee('href="/users/'.$sender->id.'"', false);
        $this->get('https://canadamb.ca/admin/members?reference='.$sender->id)->assertOk()
            ->assertSee('href="/admin/content-reports?type=profile&amp;target_reference='.$sender->id.'"', false);
        $this->get($admin.'?type=profile&target_reference='.$sender->id.'&reason=harassment&sort=oldest')
            ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee($sender->name)->assertDontSee('Restricted reported evidence')
            ->assertViewHas('counts', fn ($counts) => (int) $counts->sum() === 1);
        $this->get($admin.'?type=profile&target_reference='.$sender->id.'&reason=spam')
            ->assertOk()->assertViewHas('counts', fn ($counts) => (int) $counts->sum() === 0);
        $this->getJson($admin.'?target_reference='.$sender->id)->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->actingAs($sender)->get($admin.'?type=profile&target_reference='.$sender->id)
            ->assertOk()->assertViewHas('counts', fn ($counts) => (int) $counts->sum() === 1);
    }

    public function test_event_links_respect_independent_approval_and_cancellation(): void
    {
        config(['network.event_discussions' => true]);
        $owner = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($owner)->post('https://brandonmb.ca/events', [
            'title' => 'Linked local gathering', 'body' => 'A local gathering for our neighbours.',
            'category' => 'community', 'venue' => 'Community hall', 'organizer' => 'Local club',
            'starts_at' => now('America/Winnipeg')->addDays(3)->format('Y-m-d\TH:i'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $event = CommunityEvent::sole();
        $thread = CommunityThread::sole();
        $this->assertDatabaseHas('community_event_discussions', ['event_id' => $event->id, 'thread_id' => $thread->id]);
        $eventUrl = 'https://brandonmb.ca/events/'.$event->id;
        $threadUrl = 'https://brandonmb.ca/community/'.$thread->id;
        $this->get($eventUrl)->assertNotFound();
        $this->get($threadUrl)->assertNotFound();
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/events/'.$event->id, ['action' => 'approve', 'version' => $event->fresh()->contentVersion()])->assertRedirect();
        $this->get($eventUrl)->assertOk()->assertDontSee('Join event discussion');
        $this->post('https://canadamb.ca/admin/community/threads/'.$thread->id, ['action' => 'approve', 'version' => $thread->fresh()->contentVersion()])->assertRedirect();
        $this->get($eventUrl)->assertSee('Join event discussion');
        config(['network.content_reports' => true]);
        $reporter = User::factory()->withLaunchTerms()->create();
        $this->actingAs($reporter)->post('https://brandonmb.ca/account/report/event/'.$event->id, ['reason' => 'other', 'explanation' => 'Event report navigation fixture.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/content-reports?type=event')->assertOk()
            ->assertSee('href="/events/'.$event->id.'"', false);
        $this->get('https://canadamb.ca/admin/community?kind=events&reference='.$event->id)->assertOk()
            ->assertSee('href="/admin/content-reports?type=event&amp;target_reference='.$event->id.'"', false);
        $this->get($threadUrl)->assertOk()->assertSee('Go to event');
        $this->get('https://brandonmb.ca/events')->assertSee('href="/community/'.$thread->id.'"', false);
        $this->actingAs($owner)->get($threadUrl)->assertOk()->assertSee('Manage linked event')->assertDontSee('Edit my discussion');
        config(['network.event_discussions' => false]);
        $this->get($threadUrl)->assertOk()->assertSee('Manage linked event')->assertDontSee('Edit my discussion');
        config(['network.event_discussions' => true]);
        $this->actingAs($admin)->get($threadUrl)->assertOk()->assertDontSee('Manage linked event')->assertDontSee('Edit my discussion');
        $this->actingAs($owner);
        $edit = 'https://brandonmb.ca/account/events/'.$event->id;
        $this->get($edit.'/edit')->assertOk()->assertSee('linked discussion');
        $this->get('https://brandonmb.ca/account/discussions/'.$thread->id.'/edit')->assertConflict();
        $reply = $thread->replies()->create(['author_id' => $admin->id, 'body' => 'Existing conversation reply.']);
        $input = ['title' => 'Corrected gathering', 'body' => 'Updated details for our neighbours.', 'category' => $event->category,
            'venue' => $event->venue, 'organizer' => $event->organizer, 'starts_at' => $event->localStart()->format('Y-m-d\\TH:i'),
            'version' => $event->fresh()->contentVersion(), 'thread_version' => str_repeat('0', 64)];
        $this->put($edit, $input)->assertSessionHasErrors('thread_version');
        $input['thread_version'] = $thread->fresh()->contentVersion();
        $this->put($edit, $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', $event->fresh()->status);
        $this->assertSame('pending', $thread->fresh()->status);
        $this->assertSame('Corrected gathering', $thread->fresh()->title);
        $this->assertDatabaseHas('community_replies', ['id' => $reply->id, 'thread_id' => $thread->id]);
        $this->get($eventUrl)->assertNotFound();
        $this->get($threadUrl)->assertNotFound();
        $this->actingAs($admin)->post('https://canadamb.ca/admin/community/events/'.$event->id, ['action' => 'approve', 'version' => $event->fresh()->contentVersion()])->assertRedirect();
        $this->get($eventUrl)->assertOk()->assertDontSee('Join event discussion');
        $this->post('https://canadamb.ca/admin/community/threads/'.$thread->id, ['action' => 'approve', 'version' => $thread->fresh()->contentVersion()])->assertRedirect();
        $this->get($eventUrl)->assertSee('Join event discussion');
        $this->actingAs($owner)->post('https://brandonmb.ca/account/events/'.$event->id.'/cancel', ['version' => $event->fresh()->contentVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($threadUrl)->assertSee('This event has been cancelled.');
        $this->post('https://brandonmb.ca/account/discussions/'.$thread->id.'/withdraw', ['version' => $thread->fresh()->contentVersion()])->assertRedirect();
        $this->get($eventUrl)->assertOk()->assertDontSee('Join event discussion');
    }

    public function test_business_and_job_reports_allow_audited_review_by_a_network_administrator(): void
    {
        config(['network.content_reports' => true]);
        $owner = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $reporter = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $business = Business::create(['slug' => 'report-business', 'name' => 'Report Business', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Test Road']);
        $job = JobPosting::create(['business_location_id' => $branch->id, 'author_id' => $owner->id, 'title' => 'Reported job', 'description' => 'A sample job description.', 'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply', 'closing_on' => today()->addWeek()->toDateString()]);
        $base = 'https://brandonmb.ca/account/report/';
        $data = ['reason' => 'misleading', 'explanation' => 'A concern about the public information.'];
        $this->actingAs($reporter)->post($base.'job/'.$job->id, $data)->assertNotFound();
        $job->forceFill(['status' => 'approved', 'published_at' => now()])->save();
        $this->post($base.'business/'.$business->id, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($base.'job/'.$job->id, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('content_reports', 2);
        $report = DB::table('content_reports')->where('target_type', 'business')->value('id');
        $review = 'https://canadamb.ca/admin/content-reports/'.$report;
        $this->actingAs($owner)->get('https://canadamb.ca/admin/content-reports')->assertSee($data['explanation'])->assertSee('Reported job');
        $this->actingAs($reporter)->post($review, ['note' => 'Unprivileged review attempt.'])->assertForbidden();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/content-reports?reference='.$report)->assertSee($data['explanation'])->assertDontSee('Reported job');
        $this->actingAs($admin)->get('https://canadamb.ca/admin/content-reports?status=pending&type=business&reference='.$report)
            ->assertOk()->assertSee('name="return_filters[status]" value="pending"', false)
            ->assertSee('name="return_filters[type]" value="business"', false);
        $this->postJson($review, ['note' => 'Independent review completed.', 'return_filters' => ['url' => 'https://example.test']])->assertUnprocessable();
        $this->postJson($review, ['note' => 'Independent review completed.', 'return_filters' => ['type' => 'invalid']])->assertUnprocessable();
        $this->postJson($review, ['note' => 'Independent review completed.', 'return_filters' => ['target_reference' => $business->id]])->assertUnprocessable();
        $this->assertDatabaseHas('content_reports', ['id' => $report, 'status' => 'pending']);
        $this->get('https://canadamb.ca/admin/content-reports?sort=oldest')->assertOk()->assertSeeInOrder(['Report #'.$report.' ·', 'Reported job'])
            ->assertSee('href="/businesses/'.$business->slug.'"', false)
            ->assertSee('href="/jobs/'.$job->id.'"', false);
        $this->get('https://canadamb.ca/admin/business-review?history=completed&kind=profiles&reference='.$business->id)->assertOk()->assertSee('Report Business')
            ->assertSee('href="/admin/content-reports?type=business&amp;target_reference='.$business->id.'"', false);
        $this->get('https://canadamb.ca/admin/jobs?reference='.$job->id)->assertOk()->assertSee('Reported job')
            ->assertSee('href="/admin/content-reports?type=job&amp;target_reference='.$job->id.'"', false);
        $this->actingAs($owner)->post($review, ['note' => 'Authorized review completed.', 'return_filters' => ['status' => 'pending', 'type' => 'business', 'reference' => $report,
            'target_reference' => $business->id, 'reason' => 'misleading', 'sort' => 'oldest']])
            ->assertRedirect('/admin/content-reports?status=pending&type=business&reference='.$report.'&target_reference='.$business->id.'&reason=misleading&sort=oldest');
        $this->assertDatabaseHas('content_reports', ['id' => $report, 'status' => 'resolved']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.own-submission-reviewed', 'actor_id' => $owner->id]);
        $jobReport = DB::table('content_reports')->where('target_type', 'job')->sole();
        $this->post('https://canadamb.ca/admin/content-reports/'.$jobReport->id, [
            'moderation_action' => 'remove', 'target_version' => $job->fresh()->reviewVersion(),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('rejected', $job->fresh()->status);
        $this->assertDatabaseHas('content_reports', ['id' => $jobReport->id, 'status' => 'resolved']);
    }

    public function test_pending_safety_reports_are_prioritized_without_resolving_or_disclosing_evidence(): void
    {
        config(['network.content_reports' => true]);
        $reporter = User::factory()->withLaunchTerms()->create();
        $target = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($reporter)->post('https://canadamb.ca/account/report/profile/'.$target->id, ['reason' => 'other', 'explanation' => 'Routine concern fixture.'])->assertRedirect();
        $this->post('https://canadamb.ca/account/report/profile/'.$other->id, ['reason' => 'privacy', 'explanation' => 'Urgent privacy fixture.'])->assertRedirect();
        $url = 'https://canadamb.ca/admin/content-reports';
        $this->actingAs($admin)->get($url)->assertOk()->assertSeeInOrder(['Urgent privacy fixture.', 'Routine concern fixture.']);
        $this->get($url.'?sort=oldest')->assertOk()->assertSeeInOrder(['Routine concern fixture.', 'Urgent privacy fixture.']);
        DB::enableQueryLog();
        try {
            foreach (['' => 2, '?status=pending' => 2, '?status=resolved' => 0, '?reason=privacy' => 1,
                '?type=profile&target_reference='.$target->id => 1, '?sort=oldest&page=2' => 2] as $suffix => $expected) {
                DB::flushQueryLog();
                $page = $this->get($url.$suffix)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
                    ->assertHeader('Referrer-Policy', 'no-referrer');
                $this->assertSame($expected, $page->viewData('items')->total());
                $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                $this->assertCount(0, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select count(*) as aggregate from content_reports ')));
                $this->assertCount(1, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select status, count(*) as total from content_reports ')));
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertDatabaseCount('content_reports', 2);
        $this->assertSame(2, DB::table('content_reports')->where('status', 'pending')->count());
    }

    public function test_report_intake_preserves_browsing_scope_without_expanding_portal_access(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $reporter = User::factory()->withLaunchTerms()->create();
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => Location::where('slug', 'winnipeg')->sole()->id,
            'category' => 'general', 'title' => 'Report scope fixture', 'body' => 'A visible discussion fixture.',
        ]);
        $thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
        config(['network.content_reports' => true]);
        $path = '/account/report/discussion/'.$thread->id;
        $data = ['reason' => 'spam', 'explanation' => 'Private report scope fixture.'];
        $this->actingAs($reporter)->withCookie('canadamb_community', 'winnipeg');
        $this->get('https://canadamb.ca/community/'.$thread->id.'?browse=brandon')->assertOk()
            ->assertSee('href="'.$path.'?browse=brandon"', false);
        $this->get('https://canadamb.ca'.$path.'?browse=brandon')->assertOk()
            ->assertSee('action="'.$path.'?browse=brandon"', false);
        $this->post('https://brandonmb.ca'.$path.'?browse=winnipeg', $data)->assertNotFound();
        $this->post('https://canadamb.ca'.$path.'?browse=brandon', $data)
            ->assertRedirect('/community/'.$thread->id.'?browse=brandon');
        $this->get('https://canadamb.ca/account/content-reports?browse=brandon')->assertRedirect('/account/settings?browse=brandon');
        $this->get('https://canadamb.ca/community')->assertRedirect('/community?location=winnipeg');
    }

    public function test_one_network_administrator_can_review_own_reports_during_preview_and_after_launch(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'], 'network.content_reports' => true]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $member = User::factory()->withLaunchTerms()->create();
        $thread = CommunityThread::create([
            'author_id' => $member->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'general', 'title' => 'Preview public discussion', 'body' => 'A public discussion body.',
        ]);
        $thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
        $this->actingAs($admin)->post('https://brandonmb.ca/account/report/discussion/'.$thread->id, [
            'reason' => 'spam', 'explanation' => 'Preview test report explanation.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('content_reports')->value('id');
        $url = 'https://canadamb.ca/admin/content-reports/'.$id;
        $this->get('https://canadamb.ca/admin/content-reports?reference='.$id)
            ->assertOk()->assertSee('Preview test report explanation.');
        config(['network.prelaunch' => false]);
        $this->post($url, ['note' => 'Report decision from the network administrator.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.own-submission-reviewed', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('content_reports', ['id' => $id, 'status' => 'resolved']);
    }

    public function test_reports_are_scoped_private_deduplicated_and_independently_resolved(): void
    {
        $author = User::factory()->withLaunchTerms()->create();
        $reporter = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $thread = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'general', 'title' => 'Reported public discussion', 'body' => 'A public discussion body.',
        ]);
        $thread->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
        $reply = $thread->replies()->create(['author_id' => $author->id, 'body' => 'A pending reply.']);
        $other = CommunityThread::create([
            'author_id' => $author->id, 'location_id' => Location::where('slug', 'elkhorn')->sole()->id,
            'category' => 'general', 'title' => 'Other community thread', 'body' => 'A different community body.',
        ]);
        $other->forceFill(['status' => 'approved', 'last_activity_at' => now()])->save();
        $url = 'https://brandonmb.ca/account/report/discussion/'.$thread->id;
        $data = ['reason' => 'spam', 'explanation' => 'This is a private report explanation.'];
        $this->actingAs($reporter)->get($url)->assertNotFound();
        config(['network.content_reports' => true]);
        $this->get($url)->assertOk()->assertSee('Reported public discussion');
        $this->post('https://brandonmb.ca/account/report/discussion/'.$other->id, $data)->assertNotFound();
        $this->get('https://brandonmb.ca/account/report/reply/'.$reply->id)->assertNotFound();
        $this->post($url, $data)->assertRedirect('/community/'.$thread->id)->assertSessionHasNoErrors();
        $this->post($url, $data)->assertRedirect();
        $this->assertDatabaseCount('content_reports', 1);
        $this->get($url)->assertOk()->assertSee('already reported');
        $history = 'https://brandonmb.ca/account/content-reports';
        $this->get($history)->assertRedirect('/account/settings');
        $this->get('https://brandonmb.ca/account/settings')->assertOk()->assertDontSee('My reports')->assertDontSee($data['explanation']);
        $this->actingAs($author)->get($history)->assertRedirect('/account/settings');
        $this->get('https://canadamb.ca/admin/content-reports')->assertForbidden();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/content-reports')->assertOk()->assertSee($data['explanation'])->assertSee($thread->title)
            ->assertSee('href="/community/'.$thread->id.'"', false);
        $this->get('https://canadamb.ca/admin/community?kind=threads&reference='.$thread->id)->assertOk()->assertSee($thread->title)->assertDontSee($other->title)
            ->assertDontSee('id="replies"', false)
            ->assertSee('href="/admin/content-reports?type=discussion&amp;target_reference='.$thread->id.'"', false);
        $id = DB::table('content_reports')->value('id');
        $this->post('https://canadamb.ca/admin/content-reports/'.$id, ['note' => 'Internal review completed.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved', $thread->fresh()->status);
        $this->actingAs($reporter)->get($history)->assertRedirect('/account/settings');
        $this->get('https://brandonmb.ca/account/settings')->assertOk()->assertDontSee('Internal review completed.');

    }

    public function test_related_report_counts_include_administrator_reports_and_preserve_the_page(): void
    {
        config(['network.content_reports' => true]);
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $target = User::factory()->create();
        $url = 'https://canadamb.ca/admin/content-reports';
        for ($i = 1; $i <= 21; $i++) {
            $reporter = User::factory()->create();
            DB::table('content_reports')->insert([
                'site_id' => DB::table('sites')->where('code', 'network')->value('id'),
                'reporter_id' => $reporter->id, 'target_type' => 'profile', 'target_id' => $target->id,
                'reason' => 'other', 'explanation' => 'Related concern '.$i, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $last = DB::table('content_reports')->latest('id')->value('id');
        DB::table('content_reports')->insert([
            'site_id' => DB::table('sites')->where('code', 'network')->value('id'),
            'reporter_id' => $admin->id, 'target_type' => 'profile', 'target_id' => $target->id,
            'reason' => 'other', 'explanation' => 'Conflicted reviewer report.', 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->get($url.'?status=pending&type=profile&target_reference='.$target->id.'&page=2')->assertOk()
            ->assertSee('22 pending reports for this content')->assertSee('Conflicted reviewer report.')->assertSee('name="return_filters[page]" value="2"', false)
            ->assertSee('aria-label="Remove Member profile filter"', false)->assertSee('href="/admin/content-reports?status=pending"', false);
        $this->post($url.'/'.$last, ['note' => 'Independent review completed.', 'return_filters' => [
            'status' => 'pending', 'type' => 'profile', 'target_reference' => $target->id, 'page' => 2,
        ]])->assertRedirect('/admin/content-reports?status=pending&type=profile&target_reference='.$target->id.'&page=2');
        $this->get($url.'?status=pending&type=profile&target_reference='.$target->id)->assertOk()
            ->assertSee('21 pending reports for this content');
    }
}
