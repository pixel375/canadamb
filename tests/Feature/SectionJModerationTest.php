<?php

namespace Tests\Feature;

use App\Models\CommunityEvent;
use App\Models\CommunityThread;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\AccountRestrictions;
use App\Support\LocalModeration;
use App\Support\NetworkSettings;
use App\Support\PublicationPolicy;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SectionJModerationTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('local_moderators')->delete();
            DB::table('account_restrictions')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_local_assignment_is_scoped_revocable_and_cannot_review_own_content(): void
    {
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $operator = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $local = User::factory()->withLaunchTerms()->create();
        $author = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $other = Location::where('slug', 'elkhorn')->sole()->id;
        $make = fn ($user, $place, $title) => CommunityThread::create(['author_id' => $user->id, 'location_id' => $place, 'category' => 'general', 'title' => $title, 'body' => 'A sample community discussion.']);
        $allowed = $make($author, $brandon, 'Local review fixture');
        $foreign = $make($author, $other, 'Foreign review fixture');
        $own = $make($local, $brandon, 'Own review fixture');
        $staff = $make($operator, $brandon, 'Staff own fixture');
        $base = 'https://canadamb.ca/admin';
        $assign = $base.'/members/'.$local->id.'/local-moderator';
        $payload = ['location_id' => $brandon, 'version' => LocalModeration::version($local->id, null), 'current_password' => 'password', 'confirm_change' => '1'];
        $this->actingAs($admin)->post($assign, $payload)->assertNotFound();
        config(['network.local_moderation' => true, 'network.content_reports' => true]);
        $this->actingAs($operator)->post($assign, $payload)->assertForbidden();
        $this->post($base.'/community/threads/'.$staff->id, ['action' => 'approve', 'version' => $staff->fresh()->contentVersion()])->assertForbidden();
        $this->actingAs($admin)->post($assign, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($assign, $payload)->assertSessionHasErrors('version');
        $this->actingAs($local->fresh())->get($base.'/community')->assertOk()->assertSee('Local review fixture')->assertDontSee('Foreign review fixture')->assertDontSee('Own review fixture');
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                DB::flushQueryLog();
                $page = $this->get($host.'/about')->assertOk();
                $this->assertSame(2, substr_count($page->getContent(), 'href="https://canadamb.ca/admin/community"'));
                $queries = collect(DB::getQueryLog())->filter(function (array $query) {
                    $sql = strtolower(str_replace(['"', chr(96)], '', $query['query']));

                    return str_contains($sql, 'from local_moderators') && str_contains($sql, 'user_id');
                });
                $this->assertCount(1, $queries, 'Desktop and mobile navigation must share the display permission result.');
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get($base.'/community?kind=threads&reference='.$allowed->id)->assertOk()
            ->assertSee('Discussion #'.$allowed->id)->assertSee('name="return_filters[kind]" value="threads"', false)
            ->assertSee('name="return_filters[reference]" value="'.$allowed->id.'"', false)
            ->assertViewHas('threads', fn ($items) => $items->total() === 1)->assertViewHas('events', fn ($items) => $items->total() === 0)
            ->assertDontSee('Related reports');
        foreach ([$foreign, $own] as $thread) {
            $this->get($base.'/community?kind=threads&reference='.$thread->id)->assertOk()->assertViewHas('threads', fn ($items) => $items->total() === 0);
        }
        $this->getJson($base.'/community?reference='.$allowed->id)->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->getJson($base.'/community?kind=invalid&reference='.$allowed->id)->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->get($base.'/community?location='.$other)->assertForbidden();
        $this->get($base.'/members')->assertForbidden();
        $this->get($base.'/content-reports')->assertForbidden();
        $this->get('https://brandonmb.ca/admin/community')->assertNotFound();
        foreach ([$foreign, $own] as $thread) {
            $this->post($base.'/community/threads/'.$thread->id, [])->assertForbidden();
            $this->post($base.'/community/threads/'.$thread->id, ['action' => 'approve', 'version' => $thread->fresh()->contentVersion()])->assertForbidden();
        }
        $this->postJson($base.'/community/threads/'.$allowed->id, ['action' => 'approve', 'version' => $allowed->fresh()->contentVersion(), 'return_filters' => ['url' => 'https://example.test']])->assertUnprocessable();
        $this->assertSame('pending', $allowed->fresh()->status);
        $this->post($base.'/community/threads/'.$allowed->id, ['action' => 'approve', 'version' => $allowed->fresh()->contentVersion(), 'return_filters' => ['status' => 'pending', 'q' => '0', 'location' => $brandon, 'threads' => 2, 'replies' => 3]])->assertRedirect('/admin/community?status=pending&q=0&location='.$brandon.'&replies=3#threads')->assertSessionHasNoErrors();
        $this->assertSame('approved', $allowed->fresh()->status);
        $reply = $allowed->replies()->create(['author_id' => $author->id, 'body' => 'Allowed local reply.']);
        $ownReply = $allowed->replies()->create(['author_id' => $local->id, 'body' => 'Own local reply.']);
        $foreignReply = $foreign->replies()->create(['author_id' => $author->id, 'body' => 'Foreign reply.']);
        foreach ([$ownReply, $foreignReply] as $item) {
            $this->post($base.'/community/replies/'.$item->id, [])->assertForbidden();
        }
        $this->get($base.'/community?kind=replies&reference='.$reply->id)->assertOk()->assertSee('Reply #'.$reply->id)
            ->assertViewHas('threads', fn ($items) => $items->total() === 0)->assertViewHas('replies', fn ($items) => $items->total() === 1);
        $this->postJson($base.'/community/replies/'.$reply->id, ['action' => 'approve', 'version' => $reply->fresh()->contentVersion(), 'return_filters' => ['reference' => $reply->id]])->assertUnprocessable()->assertJsonValidationErrors('return_filters.kind');
        $this->post($base.'/community/replies/'.$reply->id, ['action' => 'approve', 'version' => $reply->fresh()->contentVersion(), 'return_filters' => ['kind' => 'replies', 'reference' => $reply->id, 'replies' => 2]])
            ->assertRedirect('/admin/community?kind=replies&reference='.$reply->id.'&location='.$brandon.'#replies')->assertSessionHasNoErrors();
        $eventData = ['author_id' => $author->id, 'title' => 'Scoped event fixture', 'body' => 'Event details for local review.', 'category' => 'community', 'organizer' => 'Fixture organizer', 'venue' => 'Community hall', 'starts_at' => now()->addDays(3)];
        $localEvent = CommunityEvent::create($eventData + ['location_id' => $brandon]);
        $foreignEvent = CommunityEvent::create($eventData + ['location_id' => $other]);
        $this->get($base.'/community?kind=events&reference='.$localEvent->id)->assertOk()->assertSee('Event #'.$localEvent->id)->assertViewHas('events', fn ($items) => $items->total() === 1);
        $this->get($base.'/community?kind=events&reference='.$foreignEvent->id)->assertOk()->assertViewHas('events', fn ($items) => $items->total() === 0);
        $this->post($base.'/community/events/'.$foreignEvent->id, [])->assertForbidden();
        $this->post($base.'/community/events/'.$localEvent->id, ['action' => 'approve', 'version' => $localEvent->fresh()->contentVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('approved', $localEvent->fresh()->status);
        $current = DB::table('local_moderators')->where('user_id', $local->id)->first();
        $this->actingAs($admin)->post($assign, array_replace($payload, ['location_id' => null, 'version' => LocalModeration::version($local->id, $current)]))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($local->fresh())->get($base.'/community')->assertForbidden();
        $this->get('https://canadamb.ca/about')->assertOk()->assertDontSee('Local moderation');
        $this->get('https://brandonmb.ca/about')->assertOk()->assertDontSee('Local moderation');
    }

    public function test_suspension_revokes_delegated_authority_even_with_feature_disabled(): void
    {
        config(['network.local_moderation' => true, 'network.account_restrictions' => true, 'network.owner_notifications' => true]);
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $local = User::factory()->withLaunchTerms()->create();
        $place = Location::where('slug', 'brandon')->sole()->id;
        $base = 'https://canadamb.ca/admin/members/'.$local->id;
        $this->actingAs($admin)->post($base.'/local-moderator', ['location_id' => $place, 'version' => LocalModeration::version($local->id, null), 'current_password' => 'password', 'confirm_change' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $warningVersion = AccountRestrictions::warningVersion($local->id);
        config(['network.local_moderation' => false]);
        $access = ['status' => 'suspended', 'reason' => 'review', 'version' => AccountRestrictions::version(null, 0), 'current_password' => 'password', 'confirm_change' => '1'];
        $this->post($base.'/access', $access)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('local_moderators', ['user_id' => $local->id]);
        $row = DB::table('account_restrictions')->where('user_id', $local->id)->first();
        $this->post($base.'/access', array_replace($access, ['status' => 'active', 'version' => AccountRestrictions::version($row, (int) $local->fresh()->session_version)]))->assertRedirect()->assertSessionHasNoErrors();
        config(['network.local_moderation' => true]);
        $this->post($base.'/warning', ['reason' => 'review', 'version' => $warningVersion, 'current_password' => 'password', 'confirm_change' => '1'])->assertSessionHasErrors('version');
        $this->actingAs($local->fresh())->withSession(['session_version' => $local->fresh()->session_version, 'session_host' => 'canadamb.ca'])->get('https://canadamb.ca/admin/community')->assertForbidden();
    }

    public function test_warning_and_retention_inspection_are_audited_without_restricting_or_deleting(): void
    {
        config(['network.account_restrictions' => true, 'network.owner_notifications' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'super_admin']);
        $operator = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $base = 'https://canadamb.ca/admin';
        $warn = $base.'/members/'.$member->id.'/warning';
        $payload = ['reason' => 'spam', 'version' => AccountRestrictions::warningVersion($member->id), 'current_password' => 'password', 'confirm_change' => '1'];
        $this->actingAs($operator)->post($warn, $payload)->assertForbidden();
        $this->post($base.'/retention-inventory', ['days' => 30])->assertForbidden();
        $this->actingAs($admin)->post($warn, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($warn, $payload)->assertSessionHasErrors('version');
        $this->assertDatabaseCount('owner_notifications', 1);
        $this->assertDatabaseHas('owner_notifications', ['user_id' => $member->id, 'kind' => 'account', 'decision' => 'warned']);
        $this->assertFalse(AccountRestrictions::blocked($member->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.warning-issued']);
        $report = ['reporter_id' => $member->id, 'site_id' => Site::where('code', 'brandon')->sole()->id, 'target_type' => 'message', 'reason' => 'privacy', 'explanation' => 'Private orphan fixture explanation.', 'created_at' => now()->subDays(60), 'updated_at' => now()->subDays(60)];
        DB::table('content_reports')->insert($report + ['target_id' => 900001, 'status' => 'pending']);
        DB::table('content_reports')->insert($report + ['target_id' => 900002, 'status' => 'resolved', 'resolved_at' => now()->subDays(45)]);
        $inspection = $this->post($base.'/retention-inventory', ['days' => 30])->assertOk()->assertSee('Pending private reports with missing participant evidence')->assertSee('Age is not eligibility for deletion')->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee($report['explanation']);
        $this->assertSame(1, $inspection->viewData('counts')['Resolved content reports']);
        $this->assertSame(1, $inspection->viewData('counts')['Pending private reports with missing participant evidence (all ages)']);
        $this->assertDatabaseCount('content_reports', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'privacy.retention-inspected']);
        $this->assertDatabaseCount('owner_notifications', 1);
        $this->get($base.'/retention-inventory')->assertStatus(405);
        $this->actingAs($member->fresh())->get('https://canadamb.ca/account/notifications')->assertOk()->assertSee('A moderator issued a warning');
        DB::table('account_restrictions')->insert(['user_id' => $member->id, 'status' => 'suspended', 'reason' => 'spam', 'updated_by' => $admin->id, 'updated_at' => now()]);
        $settings = app(NetworkSettings::class);
        $settings->saveDraft($admin->id, fn (array $current) => array_replace($current, ['publication_policy' => ['discussions' => 'verified']]));
        $settings->publish($admin->id);
        // Simulate the next request; the current request intentionally has a stable settings snapshot.
        request()->attributes->remove('published_network_settings');
        $this->assertTrue(PublicationPolicy::allows('discussions', $operator->fresh(), null));
        $this->assertFalse(PublicationPolicy::allows('discussions', $member->fresh(), null));
    }
}
