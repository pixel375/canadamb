<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Conversation;
use App\Models\JobPosting;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessInquirySettings;
use App\Support\MessageSubmission;
use App\Support\PropertyInquiry;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ExtendedMessagingTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('account_restrictions')->delete();
            DB::table('business_inquiry_settings')->delete();
            Conversation::whereNull('listing_id')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_initial_inquiry_replays_are_scoped_to_target_sender_and_owner(): void
    {
        config(['network.extended_messaging' => true, 'network.business_inquiry_controls' => true]);
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $replacement = User::factory()->create();
        $business = Business::create(['slug' => 'replay-inquiry', 'name' => 'Replay Inquiry', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Inquiry Road']);
        $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => 'Local helper', 'description' => 'A local employment opportunity.', 'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply', 'closing_on' => today()->addWeek()->toDateString()]);
        $job->forceFill(['status' => 'approved', 'published_at' => now()])->save();
        DB::table('business_inquiry_settings')->insert(['business_id' => $business->id, 'owner_id' => $owner->id, 'business_inquiries' => true, 'job_inquiries' => true, 'updated_at' => now()]);
        $base = 'https://brandonmb.ca';
        $businessPath = '/businesses/'.$business->id.'/message';
        $jobPath = '/jobs/'.$job->id.'/message';
        $this->assertSame($owner->id, BusinessInquirySettings::recipient($business, true));
        $this->assertSame($owner->id, BusinessInquirySettings::recipient($business, false));
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->get($base.'/jobs/'.$job->id)->assertOk()->assertDontSee('Ask about this job');
            $consentQueries = fn () => collect(DB::getQueryLog())->filter(fn (array $query) => str_contains(strtolower($query['query'].' '.json_encode($query['bindings'])), 'business_inquiry_settings'));
            $this->assertCount(0, $consentQueries(), 'Guest job detail must not query inquiry consent.');
            $this->actingAs($member);
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                DB::flushQueryLog();
                $this->get($host.'/jobs/'.$job->id)->assertOk()->assertSee('Ask about this job');
                $ownerQueries = collect(DB::getQueryLog())->filter(function (array $query) {
                    $sql = strtolower($query['query']);

                    return str_contains($sql, 'business_memberships') && in_array('owner', $query['bindings'], true);
                });
                $this->assertCount(1, $ownerQueries, 'Job inquiry must reuse the owner resolved by consent.');
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->actingAs($owner)->get($base.'/jobs/'.$job->id)->assertOk()->assertDontSee('Ask about this job');
        config(['network.business_inquiry_controls' => false]);
        $this->assertNull(BusinessInquirySettings::recipient($business, true));
        config(['network.business_inquiry_controls' => true]);
        $this->actingAs($member);
        $page = $this->get($base.'/businesses/'.$business->slug)->assertOk();
        $this->assertSame(1, preg_match('/name="submission" value="([^"]+)"/', $page->getContent(), $match));
        $data = ['body' => 'Business question', 'submission' => $match[1]];
        $this->post($base.$businessPath, $data)->assertRedirect();
        $this->post($base.$businessPath, $data)->assertRedirect();
        $this->postJson($base.$jobPath, $data)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $token = MessageSubmission::issue($member->id, MessageSubmission::inquiryScope($jobPath, $owner->id));
        $jobData = ['body' => 'Job question', 'submission' => $token];
        $this->post($base.$jobPath, $jobData)->assertRedirect();
        $this->post($base.$jobPath, $jobData)->assertRedirect();
        $this->assertDatabaseCount('messages', 2);
        $this->assertDatabaseCount('conversations', 2);
        $business->members()->detach($owner->id);
        $business->members()->attach($replacement->id, ['role' => 'owner']);
        $this->assertNull(BusinessInquirySettings::recipient($business, true));
        DB::table('business_inquiry_settings')->where('business_id', $business->id)->update(['owner_id' => $replacement->id]);
        $this->assertSame($replacement->id, BusinessInquirySettings::recipient($business, true));
        $this->postJson($base.$businessPath, $data)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->postJson($base.$jobPath, $jobData)->assertUnprocessable()->assertJsonValidationErrors('submission');
        $this->assertDatabaseCount('conversations', 2);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_marketplace_messages_reopen_archives_even_during_a_feature_pause(): void
    {
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Archive pause fixture', 'description' => 'Private conversation archive fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $first = $thread->messages()->create(['sender_id' => $buyer->id, 'body' => 'First question.']);
        $url = 'https://brandonmb.ca/account/messages/'.$thread->id;
        config(['network.extended_messaging' => true]);
        foreach ([$buyer, $seller] as $member) {
            $version = $thread->fresh()->archiveVersion($member->id, $first->id);
            $this->actingAs($member)->post($url.'/archive', ['version' => $version])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertNotNull($thread->fresh()->buyer_archived_at);
        $this->assertNotNull($thread->fresh()->seller_archived_at);
        DB::enableQueryLog();
        try {
            DB::flushQueryLog();
            $this->get('https://brandonmb.ca/account/messages?view=archived')->assertOk()
                ->assertViewHas('readCutoff', null)->assertViewHas('extended', true)->assertSee('Archive pause fixture')
                ->assertDontSee('Mark all messages as read');
            $queries = collect(DB::getQueryLog())->filter(function (array $query) {
                $sql = strtolower(str_replace(['"', chr(96)], '', $query['query']));

                return str_contains($sql, 'max(id)') && str_contains($sql, 'from messages') && str_contains($sql, 'where conversation_id in');
            });
            $this->assertCount(0, $queries, 'Archived inbox must not calculate an unused read cutoff.');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        config(['network.extended_messaging' => false]);
        $this->actingAs($buyer)->get('https://brandonmb.ca/account/messages?view=archived')->assertNotFound();
        $this->get('https://brandonmb.ca/account/messages')->assertOk()->assertViewHas('extended', false)->assertViewHas('direct', false);
        $this->post($url, ['body' => 'New question during feature pause.'])->assertRedirect();
        $this->assertNull($thread->fresh()->buyer_archived_at);
        $this->assertNull($thread->fresh()->seller_archived_at);
        config(['network.extended_messaging' => true]);
        $this->actingAs($seller)->get('https://brandonmb.ca/account/messages?view=unread')->assertOk()->assertSee('New question during feature pause.');
        $this->get('https://brandonmb.ca/account/messages?view=archived')->assertOk()->assertDontSee('Archive pause fixture');
        $this->assertEquals($first->id, $thread->fresh()->seller_last_read_id);
    }

    public function test_inquiry_retains_explicit_browsing_scope_without_relaxing_local_visibility(): void
    {
        config(['network.extended_messaging' => true]);
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $business = Business::create(['slug' => 'scope-inquiry', 'name' => 'Scoped Inquiry', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Inquiry Road']);
        $base = 'https://canadamb.ca';
        config(['network.business_inquiry_controls' => true]);
        DB::table('business_inquiry_settings')->insert(['business_id' => $business->id, 'owner_id' => $owner->id, 'business_inquiries' => true, 'job_inquiries' => true, 'updated_at' => now()]);
        $this->actingAs($member)->withCookie('canadamb_community', 'winnipeg');
        $this->get($base.'/businesses/'.$business->slug.'?browse=')->assertOk()
            ->assertSee('action="/businesses/'.$business->id.'/message?browse="', false);
        $this->post($base.'/businesses/'.$business->id.'/message?browse=', ['body' => 'Scope question'])->assertRedirect();
        $thread = Conversation::sole();
        $path = '/account/messages/'.$thread->id;
        $this->get($base.$path.'?browse=')->assertOk()
            ->assertSee('href="/businesses/'.$business->slug.'?browse="', false)
            ->assertSee('href="/marketplace?location="', false);
        $this->post($base.$path.'?browse=', ['body' => 'Scope reply'])->assertRedirect($path.'?browse=');
        $this->get($base.$path.'?browse=')->assertSee('href="/account/messages?browse="', false);
        $this->get($base.'/account/messages?browse=&q=Scope')->assertOk()
            ->assertSee('href="'.$path.'?q=Scope&amp;browse="', false)->assertSee('name="browse" value=""', false)
            ->assertSee('href="/jobs?location="', false);
        $this->get($base.$path.'?q=Scope&role=invalid&browse=')->assertRedirect($path.'?browse=')
            ->assertSessionHasErrors('role');
        $this->getJson($base.$path.'?role=invalid')->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->get($base.$path.'?history=invalid-cursor')->assertNotFound();
        $this->get($base.$path.'?q=Scope&sort=oldest&browse=')->assertOk()
            ->assertSee('href="/account/messages?q=Scope&amp;sort=oldest&amp;browse="', false)
            ->assertSee('action="'.$path.'?q=Scope&amp;sort=oldest&amp;browse="', false);
        $this->post($base.$path.'?q=0&sort=oldest&browse=', ['body' => 'Preserve zero filter'])->assertRedirect($path.'?q=0&sort=oldest&browse=');
        $this->post($base.$path.'/block?q=Scope&browse=')->assertRedirect($path.'?q=Scope&browse=');
        $this->delete($base.$path.'/block?q=Scope&browse=')->assertRedirect($path.'?q=Scope&browse=');
        $version = $thread->fresh()->archiveVersion($member->id, (int) $thread->messages()->max('id'));
        $this->post($base.$path.'/archive?q=Scope&sort=oldest&browse=', ['version' => $version])->assertRedirect('/account/messages?view=archived&q=Scope&sort=oldest&browse=');
        config(['network.extended_messaging' => false]);
        $this->get($base.$path.'?view=archived&kind=business&q=Scope&browse=')->assertOk()
            ->assertSee('href="/account/messages?q=Scope&amp;browse="', false);
        config(['network.extended_messaging' => true]);
        $this->get($base.'/community')->assertRedirect('/community?location=winnipeg');
        $this->get('https://brandonmb.ca'.$path.'?browse=winnipeg')->assertOk()
            ->assertSee('href="/businesses/'.$business->slug.'"', false)
            ->assertDontSee('href="/marketplace?location=winnipeg"', false);
        $this->actingAs(User::factory()->create())->get($base.$path.'?browse=')->assertNotFound();
        $this->get($base.$path.'?role=invalid')->assertNotFound();
    }

    public function test_inbox_search_disclosure_and_reset_distinguish_default_sort_from_active_filters(): void
    {
        config(['network.extended_messaging' => true]);
        $this->actingAs(User::factory()->create());

        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $base = $host.'/account/messages';
            $response = $this->get($base.'?sort=recent')->assertOk()
                ->assertSee('You have no conversations yet.')
                ->assertDontSee('Clear search')
                ->assertDontSee('No conversations match your search.');
            $this->assertMatchesRegularExpression('/<details class="search-disclosure inbox-search"\\s*>/', $response->getContent());

            $response = $this->get($base.'?view=archived&q=0&role=sent&sort=oldest')->assertOk()
                ->assertSee('3 active filters')
                ->assertSee('No conversations match your search.')
                ->assertSee('href="/account/messages?view=archived">Reset search filters', false);
            $this->assertMatchesRegularExpression('/<details class="search-disclosure inbox-search"\\s+open\\s*>/', $response->getContent());

            $this->get($base.'?view=archived')->assertOk()
                ->assertSee('You have no archived conversations.')
                ->assertDontSee('Clear search')
                ->assertDontSee('Reset search filters');
        }
    }

    public function test_property_inquiry_filter_is_available_to_participants_on_both_portals(): void
    {
        config(['network.extended_messaging' => true, 'network.direct_messaging' => true]);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        $stranger = User::factory()->create();
        $thread = Conversation::create(['buyer_id' => $buyer->id, 'seller_id' => $seller->id,
            'inquiry_key' => PropertyInquiry::key(1, $buyer->id, $seller->id), 'inquiry_title' => 'Private property inquiry fixture', 'direct_kind' => 'property']);
        $thread->messages()->create(['sender_id' => $buyer->id, 'body' => 'Availability question.']);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $url = $host.'/account/messages?kind=property';
            $this->actingAs($buyer)->get($url)->assertOk()->assertSee('Private property inquiry fixture')->assertSee('Property inquiries');
            $this->actingAs($seller)->get($url)->assertOk()->assertSee('Private property inquiry fixture');
            $this->actingAs($stranger)->get($url)->assertOk()->assertDontSee('Private property inquiry fixture');
        }
    }

    public function test_filtered_inbox_returns_to_the_original_page(): void
    {
        config(['network.extended_messaging' => true]);
        $buyer = User::factory()->create();
        $seller = User::factory()->create();
        for ($i = 1; $i <= 11; $i++) {
            $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
                'title' => 'Return fixture '.$i, 'description' => 'Synthetic inbox fixture.', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
            $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
            $thread->messages()->create(['sender_id' => $buyer->id, 'body' => 'Synthetic question.']);
        }
        $base = 'https://canadamb.ca';
        $query = '?q=Return&kind=marketplace&role=sent&sort=oldest&page=2';
        $path = '/account/messages/'.$thread->id;
        $this->actingAs($buyer)->get($base.'/account/messages'.$query.'&browse=')->assertOk()
            ->assertSee('href="'.$path.str_replace('&', '&amp;', $query).'"', false);
        $this->get($base.$path.$query)->assertOk()
            ->assertSee('href="/account/messages'.str_replace('&', '&amp;', $query).'"', false);
        $this->post($base.$path.$query, ['body' => 'Synthetic reply.'])->assertRedirect($path.$query);
        $query .= '&browse=';
        $this->withCookie('canadamb_community', 'winnipeg')->get($base.'/account/messages'.$query)->assertOk()
            ->assertSee('href="'.$path.str_replace('&', '&amp;', $query).'"', false);
        $this->get($base.$path.$query)->assertOk()
            ->assertSee('href="/account/messages'.str_replace('&', '&amp;', $query).'"', false);
        $this->post($base.$path.$query, ['body' => 'Synthetic scoped reply.'])->assertRedirect($path.$query);
        $this->getJson($base.$path.'?page=0')->assertUnprocessable();
        $this->actingAs(User::factory()->create())->get($base.$path.$query)->assertNotFound();
    }

    public function test_inquiries_archive_privately_and_preserve_participant_boundaries(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $business = Business::create(['slug' => 'inquiry-test', 'name' => 'Inquiry Test', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Inquiry Road']);
        $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => 'Local helper', 'description' => 'A local employment opportunity.', 'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply', 'closing_on' => today()->addWeek()->toDateString()]);
        $job->forceFill(['status' => 'approved', 'published_at' => now()])->save();
        $base = 'https://brandonmb.ca';
        $this->actingAs($member)->post($base.'/businesses/'.$business->id.'/message', ['body' => 'Business question'])->assertNotFound();
        config(['network.extended_messaging' => true]);
        $this->post($base.'/businesses/'.$business->id.'/message', ['body' => 'Paused controls'])->assertNotFound();
        config(['network.business_inquiry_controls' => true]);
        $this->post($base.'/jobs/'.$job->id.'/message', ['body' => 'No consent'])->assertNotFound();
        DB::table('business_inquiry_settings')->insert(['business_id' => $business->id, 'owner_id' => $owner->id, 'business_inquiries' => true, 'job_inquiries' => true, 'updated_at' => now()]);
        $this->actingAs($owner)->post($base.'/businesses/'.$business->id.'/message', [])->assertForbidden();
        $this->post($base.'/jobs/'.$job->id.'/message', [])->assertForbidden();
        $this->actingAs($member)->post($base.'/businesses/'.$business->id.'/message', ['body' => 'Business question'])->assertRedirect();
        $this->post($base.'/jobs/'.$job->id.'/message', ['body' => 'Job question'])->assertRedirect();
        $this->assertDatabaseCount('conversations', 2);
        $this->get($base.'/account/messages?kind=job')->assertSee('Local helper')->assertDontSee('Business question')->assertSee('1 active filter');
        $this->get($base.'/account/messages?kind=business')->assertSee('Business question')->assertDontSee('Local helper');
        $this->get($base.'/account/messages?kind=marketplace')->assertSee('No conversations match your search.');
        $this->getJson($base.'/account/messages?kind=invalid')->assertUnprocessable();
        $thread = Conversation::whereNotNull('inquiry_job_id')->sole();
        $batch = $base.'/account/messages/archive-selected';
        $threads = Conversation::all();
        $versions = $threads->mapWithKeys(fn ($item) => [$item->id => $item->archiveVersion($owner->id, (int) $item->messages()->max('id'))])->all();
        $selection = ['conversations' => $threads->modelKeys(), 'versions' => $versions, 'action' => 'archive', 'confirm_selection' => '1'];
        $this->actingAs($other)->post($batch, $selection)->assertNotFound();
        $this->actingAs($owner)->get($base.'/account/messages')->assertOk()->assertSee('aria-label="Archive conversation"', false)->assertDontSee('Archive selected conversations');
        $this->post($batch, array_replace($selection, ['versions' => array_replace($versions, [$thread->id => str_repeat('0', 64)])]))->assertSessionHasErrors('conversations');
        $this->assertNull($thread->fresh()->seller_archived_at);
        $this->post($batch, $selection + ['sort' => 'oldest', 'q' => '0'])->assertRedirect('/account/messages?view=archived&q=0&sort=oldest')->assertSessionHasNoErrors();
        $this->assertNotNull($thread->fresh()->seller_archived_at);
        $this->assertNull($thread->fresh()->buyer_archived_at);
        $versions = $threads->mapWithKeys(fn ($item) => [$item->id => $item->fresh()->archiveVersion($owner->id, (int) $item->messages()->max('id'))])->all();
        $this->post($batch, array_replace($selection, ['versions' => $versions, 'action' => 'restore', 'q' => '0']))->assertRedirect('/account/messages?q=0')->assertSessionHasNoErrors();
        $this->assertNull($thread->fresh()->seller_archived_at);
        $versions = $threads->mapWithKeys(fn ($item) => [$item->id => $item->fresh()->archiveVersion($owner->id, (int) $item->messages()->max('id'))])->all();
        $this->actingAs($member)->post($base.'/account/messages/'.$thread->id, ['body' => 'Arrived after selection'])->assertRedirect();
        $this->actingAs($owner)->post($batch, array_replace($selection, ['versions' => $versions]))->assertSessionHasErrors('conversations');
        $this->assertNull($thread->fresh()->seller_archived_at);
        $this->actingAs($member);
        $url = $base.'/account/messages/'.$thread->id;
        $this->get($url)->assertOk()->assertSee('Job question');
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->post($url.'/archive')->assertNotFound();
        $thread->forceFill(['updated_at' => now()->subDay()])->save();
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Archive and mark read');
        $version = $thread->fresh()->archiveVersion($owner->id, (int) $thread->messages()->max('id'));
        $this->post($url.'/archive')->assertSessionHasErrors('version');
        $this->actingAs($member)->post($url, ['body' => 'New arrival before archive'])->assertRedirect();
        $this->actingAs($owner)->post($url.'/archive', ['version' => $version])->assertSessionHasErrors('version');
        $this->assertNull($thread->fresh()->seller_archived_at);
        $this->assertLessThan((int) $thread->messages()->max('id'), (int) $thread->fresh()->seller_last_read_id);
        $activity = $thread->fresh()->updated_at->toDateTimeString();
        $latest = (int) $thread->messages()->max('id');
        $this->postJson($url.'/sync', ['after' => $latest, 'seen' => 0])->assertOk()->assertJsonPath('archive', null);
        $this->postJson($url.'/sync', ['after' => 0, 'seen' => 0])->assertOk()->assertJsonPath('archive', null);
        $version = $thread->fresh()->archiveVersion($owner->id, $latest);
        $this->postJson($url.'/sync', ['after' => $latest, 'seen' => $latest])->assertOk()
            ->assertJsonPath('archive.version', $version)->assertJsonPath('archive.archived', false)->assertJsonPath('archive.seen', $latest);
        $this->post($url.'/archive', ['version' => $version])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($activity, $thread->fresh()->updated_at->toDateTimeString());
        $this->get($base.'/account/messages')->assertDontSee('Local helper');
        $this->get($base.'/account/messages?view=archived')->assertSee('Local helper');
        $this->actingAs($member)->get($base.'/account/messages')->assertSee('Local helper');
        $this->post($url, ['body' => 'Another question'])->assertRedirect();
        $this->actingAs($owner)->get($base.'/account/messages')->assertSee('Local helper');
        $this->post($url.'/block')->assertRedirect();
        $this->actingAs($member)->post($url, ['body' => 'Blocked question'])->assertForbidden();
        $this->actingAs($owner)->delete($url.'/block')->assertRedirect();
        $moderator = User::factory()->create(['role' => 'super_admin']);
        DB::table('account_restrictions')->insert(['user_id' => $owner->id, 'status' => 'banned', 'reason' => 'review', 'updated_by' => $moderator->id, 'updated_at' => now()]);
        $this->actingAs($member)->postJson($url.'/sync', ['after' => 0])->assertOk()->assertJsonPath('blocked', true);
        $this->post($url, ['body' => 'Restricted owner question'])->assertForbidden();
        $this->post($base.'/businesses/'.$business->id.'/message', ['body' => 'Restricted business owner'])->assertForbidden();
        $this->post($base.'/jobs/'.$job->id.'/message', ['body' => 'Restricted job owner'])->assertForbidden();
        DB::table('account_restrictions')->where('user_id', $owner->id)->delete();
        $job->forceFill(['closing_on' => today('America/Winnipeg')->subDay()->toDateString()])->save();
        $this->actingAs($other)->post($base.'/jobs/'.$job->id.'/message', ['body' => 'New inquiry after deadline'])->assertNotFound();
        $this->get($base.'/jobs/'.$job->id)->assertNotFound();
        $this->assertDatabaseCount('conversations', 2);
        $job->forceFill(['status' => 'withdrawn'])->save();
        $this->actingAs($member)->post($url, ['body' => 'Withdrawn job question'])->assertForbidden();
        $this->actingAs($other)->post($base.'/jobs/'.$job->id.'/message', ['body' => 'New withdrawn job inquiry'])->assertNotFound();
        $job->forceFill(['status' => 'expired'])->save();
        $this->actingAs($other)->post($base.'/jobs/'.$job->id.'/message', ['body' => 'New expired job inquiry'])->assertNotFound();
        $this->assertDatabaseCount('conversations', 2);
        $this->actingAs($member);
        $this->post($url, ['body' => 'Existing question after expiry'])->assertRedirect();
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->post($url, ['body' => 'Unverified owner'])->assertForbidden();
        $owner->forceFill(['email_verified_at' => now()])->save();
        $business->members()->attach($other->id, ['role' => 'owner']);
        $this->post($url, ['body' => 'Ambiguous ownership'])->assertForbidden();
        $business->members()->detach($other->id);
        $business->members()->detach($owner->id);
        $business->members()->attach($other->id, ['role' => 'owner']);
        $this->actingAs($other)->get($url)->assertNotFound();
        $this->actingAs($member)->post($url, ['body' => 'Old owner question'])->assertForbidden();
        $this->get($url)->assertSee('Job question');
    }
}
