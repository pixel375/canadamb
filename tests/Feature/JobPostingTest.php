<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\JobPosting;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JobPostingTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_missing_or_future_publication_timestamp_is_hidden_and_bookmarks_are_removable(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['name' => 'Publication fixture employer', 'slug' => 'publication-fixture-employer', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($member->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Fixture Road']);
        foreach ([null, now()->addDay()] as $stamp) {
            $job = JobPosting::create(['business_location_id' => $branch->id, 'author_id' => $member->id, 'title' => 'Hidden timestamp fixture', 'description' => 'A local employment opportunity.',
                'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply', 'closing_on' => today('America/Winnipeg')->addWeek()->toDateString()]);
            $job->forceFill(['status' => 'approved', 'published_at' => $stamp])->save();
            DB::table('job_posting_bookmarks')->insert(['user_id' => $member->id, 'job_posting_id' => $job->id]);
            $this->get('https://brandonmb.ca/jobs/'.$job->id)->assertNotFound();
        }
        $this->get('https://brandonmb.ca/jobs')->assertOk()->assertDontSee('Hidden timestamp fixture');
        $this->actingAs($member)->get('https://brandonmb.ca/account/businesses/'.$business->id.'/jobs')->assertOk()->assertSee('Publication timestamp missing or not yet effective')->assertDontSee('Published and accepting applications.');
        $this->get('https://brandonmb.ca/account/saved-jobs')->assertOk()->assertSee('Unavailable saved jobs (2)')->assertDontSee('Hidden timestamp fixture');
        $this->post('https://brandonmb.ca/account/saved-jobs/clear-unavailable', ['confirm_remove' => '1'])->assertRedirect();
        $this->assertDatabaseCount('job_posting_bookmarks', 0);
        $this->post('https://brandonmb.ca/account/businesses/'.$business->id.'/jobs', ['business_location_id' => $branch->id,
            'title' => 'Credential URL fixture', 'description' => 'A local employment opportunity.', 'employment_type' => 'full-time', 'workplace' => 'on-site',
            'apply_url' => 'https://trusted.example@untrusted.example/apply', 'closing_on' => today('America/Winnipeg')->addWeek()->toDateString()])->assertSessionHasErrors('apply_url');
    }

    public function test_job_employer_filter_and_related_jobs_respect_visibility_and_pay_units(): void
    {
        $business = Business::create(['name' => 'Fixture repair employer', 'slug' => 'fixture-repair-employer', 'category' => 'services', 'status' => 'active']);
        $items = collect();
        foreach ([['brandon', 'First local mechanic', 'approved', 2500, 'hour'], ['brandon', 'Second local mechanic', 'approved', 4000, 'hour'],
            ['brandon', 'Private mechanic fixture', 'pending', 5000, 'hour'], ['elkhorn', 'Remote community mechanic', 'approved', 6000, 'hour'],
            ['brandon', 'Annual salary mechanic', 'approved', 8000000, 'year']] as [$place, $title, $status, $pay, $unit]) {
            $branch = $business->locations()->create(['location_id' => Location::where('slug', $place)->sole()->id, 'address' => $title.' Road']);
            $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => $title, 'description' => 'A local employment fixture.',
                'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply',
                'closing_on' => today('America/Winnipeg')->addWeek()->toDateString(), 'pay_min' => $pay, 'pay_max' => $pay, 'pay_unit' => $unit]);
            $job->forceFill(['status' => $status, 'published_at' => now()])->save();
            $items->push($job);
        }
        $base = 'https://brandonmb.ca/jobs';
        $this->get($base)->assertOk()->assertSee('class="more-filters" data-expanded="false"', false)
            ->assertDontSee('View job');
        $this->get($base.'?sort=deadline')->assertOk()->assertSee('class="more-filters" data-expanded="true"', false);
        $this->get($base.'?employer=fixture%20repair&pay_unit=hour&sort=pay-high')->assertOk()->assertSee('class="more-filters" data-expanded="true"', false)
            ->assertSeeInOrder(['Second local mechanic', 'First local mechanic'])->assertDontSee('Annual salary mechanic')
            ->assertDontSee('Private mechanic fixture')->assertDontSee('Remote community mechanic');
        $this->getJson($base.'?sort=pay-high')->assertUnprocessable()->assertJsonValidationErrors('pay_unit');
        $this->get($base.'/'.$items[0]->id)->assertOk()->assertSee('More jobs from this employer')->assertSee('Second local mechanic')
            ->assertDontSee('Remote community mechanic')->assertDontSee('Private mechanic fixture');
        $this->get($base.'?employer=nonexistent')->assertOk()->assertDontSee('First local mechanic');
        $this->get('https://canadamb.ca/jobs?location=Brandon&employer=fixture%20repair&page=2')->assertOk()
            ->assertSee('No jobs on this page')->assertSee('First page of jobs')->assertSee('page=1', false);
        $this->get($base.'?page=2')->assertOk()->assertSee('No jobs on this page')
            ->assertSee('First page of jobs')->assertDontSee('Search all Manitoba');
        $detail = '/jobs/'.$items[0]->id;
        $this->withCookie('canadamb_community', 'winnipeg')->get('https://canadamb.ca'.$detail.'?browse=')->assertOk()
            ->assertSee('href="/jobs?location="', false)->assertSee('href="/businesses/'.$business->slug.'?browse="', false);
        $this->get('https://canadamb.ca/businesses/'.$business->slug.'?browse=')->assertOk()
            ->assertSee('href="/businesses?location="', false)->assertSee('href="/jobs?location="', false);
        $this->get('https://canadamb.ca/jobs')->assertRedirect('/jobs?location=Winnipeg');
        $this->get($base.'/'.$items[3]->id.'?browse=')->assertNotFound();
    }

    public function test_approved_job_visibility_and_deadline_metadata_follow_branch_status_and_manitoba_time(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['name' => 'Deadline metadata employer', 'slug' => 'deadline-metadata-employer', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Deadline Road']);
        $this->travelTo(Carbon::parse('2026-11-29 12:00:00', 'America/Winnipeg'));
        $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => 'Deadline metadata fixture',
            'description' => 'A local employment opportunity.', 'employment_type' => 'full-time', 'workplace' => 'on-site',
            'apply_url' => 'https://example.test/apply', 'closing_on' => '2026-12-01']);
        // Database datetime columns store wall time in the configured application timezone.
        $published = new DateTimeImmutable('2026-11-29 03:00:00', new DateTimeZone('UTC'));
        $job->forceFill(['status' => 'approved', 'published_at' => $published->setTimezone(new DateTimeZone(config('app.timezone')))->format('Y-m-d H:i:s')])->save();
        $url = 'https://brandonmb.ca/jobs/'.$job->id;
        $dashboard = 'https://brandonmb.ca/account/businesses/'.$business->id.'/jobs';
        $manitoba = new DateTimeZone('America/Winnipeg');
        $winterDeadline = new DateTimeImmutable('2026-12-01 23:59:59', $manitoba);
        $this->get($url)->assertOk()
            ->assertSee('"validThrough":"'.$winterDeadline->format(DATE_ATOM).'"', false)
            ->assertSee('"datePosted":"'.$published->setTimezone($manitoba)->format('Y-m-d').'"', false);
        $job->update(['closing_on' => '2027-07-01']);
        $summerDeadline = new DateTimeImmutable('2027-07-01 23:59:59', $manitoba);
        $this->get($url)->assertOk()->assertSee('"validThrough":"'.$summerDeadline->format(DATE_ATOM).'"', false);
        $this->actingAs($owner)->get($dashboard)->assertOk()->assertSee('Published and accepting applications.')->assertSee('href="/jobs/'.$job->id.'"', false);
        $branch->update(['location_status' => 'closed']);
        $this->get($dashboard)->assertOk()->assertSee('Hidden from the job board because this branch is closed.')
            ->assertDontSee('Published and accepting applications.')->assertDontSee('href="/jobs/'.$job->id.'"', false);
        $this->get($url)->assertNotFound();
        $this->get('https://canadamb.ca/jobs/'.$job->id)->assertNotFound();
        $this->travelBack();
    }

    public function test_bulk_job_bookmark_cleanup_preserves_open_and_other_portal_items(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['name' => 'Bookmark employer', 'slug' => 'bookmark-employer', 'category' => 'retail', 'status' => 'active']);
        foreach ([['brandon', 'expired'], ['brandon', 'approved'], ['winnipeg', 'expired']] as [$place, $status]) {
            $branch = $business->locations()->create(['location_id' => Location::where('slug', $place)->sole()->id, 'address' => $status.' test road']);
            $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => 'Saved '.$place.' '.$status,
                'description' => 'A bookmarked job fixture.', 'employment_type' => 'full-time', 'workplace' => 'on-site',
                'apply_url' => 'https://example.test/apply', 'closing_on' => today()->addWeek()->toDateString()]);
            $job->forceFill(['status' => $status, 'published_at' => now()])->save();
            foreach ([$member, $other] as $user) {
                DB::table('job_posting_bookmarks')->insert(['user_id' => $user->id, 'job_posting_id' => $job->id]);
            }
        }
        $url = 'https://brandonmb.ca/account/saved-jobs/clear-unavailable';
        $this->actingAs($member)->post($url)->assertSessionHasErrors('confirm_remove');
        $this->post($url, ['confirm_remove' => '1', 'q' => '0', 'sort' => 'closing'])->assertRedirect('/account/saved-jobs?q=0&sort=closing');
        $removed = JobPosting::where('title', 'Saved brandon expired')->sole();
        $this->assertDatabaseMissing('job_posting_bookmarks', ['user_id' => $member->id, 'job_posting_id' => $removed->id]);
        $this->assertSame(2, DB::table('job_posting_bookmarks')->where('user_id', $member->id)->count());
        $this->assertSame(3, DB::table('job_posting_bookmarks')->where('user_id', $other->id)->count());
        $rural = JobPosting::where('title', 'Saved winnipeg expired')->sole();
        $this->get('https://brandonmb.ca/account/saved-jobs?location%5B%5D=invalid')->assertOk()->assertSee('Saved brandon approved');
        $this->delete('https://brandonmb.ca/jobs/'.$rural->id.'/save')->assertRedirect('/account/saved-jobs');
        $this->assertDatabaseHas('job_posting_bookmarks', ['user_id' => $member->id, 'job_posting_id' => $rural->id]);
        $this->delete('https://canadamb.ca/jobs/'.$rural->id.'/save', ['location' => 'Brandon', 'q' => '0'])->assertRedirect('/account/saved-jobs?q=0&location=Brandon');
        $this->assertDatabaseMissing('job_posting_bookmarks', ['user_id' => $member->id, 'job_posting_id' => $rural->id]);
        $this->assertDatabaseHas('job_posting_bookmarks', ['user_id' => $other->id, 'job_posting_id' => $rural->id]);
    }

    public function test_bulk_withdrawal_respects_employer_roles_portal_and_stale_versions(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $editor = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['name' => 'Batch employer', 'slug' => 'batch-employer', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->members()->attach($editor->id, ['role' => 'editor']);
        $items = collect();
        foreach (['brandon', 'brandon', 'winnipeg'] as $index => $place) {
            $branch = $business->locations()->create(['location_id' => Location::where('slug', $place)->sole()->id, 'address' => $index.' Batch Road']);
            $items->push(JobPosting::create(['business_location_id' => $branch->id, 'title' => 'Batch job '.$index,
                'description' => 'A local employment opportunity.', 'employment_type' => 'full-time', 'workplace' => 'on-site',
                'apply_url' => 'https://example.test/apply', 'closing_on' => today()->addWeek()->toDateString()])->fresh());
        }
        $path = 'https://brandonmb.ca/account/businesses/'.$business->id.'/jobs';
        $url = $path.'/withdraw-selected';
        $versions = $items->mapWithKeys(fn ($job) => [$job->id => $job->reviewVersion()])->all();
        $input = ['jobs' => [$items[0]->id, $items[1]->id], 'versions' => $versions, 'confirm_withdraw' => '1'];
        $this->actingAs($editor)->post($url, $input)->assertNotFound();
        $this->actingAs($owner)->get($path)->assertOk()->assertSee('Withdraw selected postings');
        $this->post($url, array_replace($input, ['jobs' => [$items[0]->id, $items[2]->id]]))->assertNotFound();
        $this->post($url, array_replace($input, ['versions' => array_replace($versions, [$items[1]->id => str_repeat('0', 64)])]))->assertSessionHasErrors('jobs');
        $this->assertSame('pending', $items[0]->fresh()->status);
        $this->post($url, $input + ['return_filters' => ['q' => '0', 'sort' => 'oldest']])
            ->assertRedirect('/account/businesses/'.$business->id.'/jobs?q=0&sort=oldest')->assertSessionHasNoErrors();
        $this->get($path.'?status=withdrawn')->assertOk()->assertDontSee('Withdraw selected postings')->assertDontSee('Extend selected closing dates');
        $this->assertSame('withdrawn', $items[0]->fresh()->status);
        $this->assertSame('withdrawn', $items[1]->fresh()->status);
        $this->assertSame('pending', $items[2]->fresh()->status);
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $queue = 'https://canadamb.ca/admin/jobs?status=withdrawn&location='.$items[0]->branch->location_id;
        $this->actingAs($admin)->get($queue)->assertOk()->assertSee('Batch job 0')->assertSee('Historical record')->assertDontSee('action="/admin/jobs/'.$items[0]->id.'"', false);
        $this->get('https://canadamb.ca/admin/jobs?status=withdrawn&location='.$items[2]->branch->location_id)->assertOk()->assertDontSee('Batch job 0');
    }

    public function test_selected_deadlines_extend_atomically_and_return_to_independent_review(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['name' => 'Deadline employer', 'slug' => 'deadline-employer', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Deadline Road']);
        $items = collect();
        foreach (['approved', 'expired'] as $status) {
            $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => 'Deadline '.$status,
                'description' => 'A local employment opportunity.', 'employment_type' => 'full-time', 'workplace' => 'on-site',
                'apply_url' => 'https://example.test/apply', 'closing_on' => today('America/Winnipeg')->addWeek()->toDateString()]);
            $job->forceFill(['status' => $status, 'published_at' => now()->subDay()])->save();
            $items->push($job->fresh());
        }
        $base = 'https://brandonmb.ca/account/businesses/'.$business->id.'/jobs';
        $url = $base.'/extend-selected';
        $versions = $items->mapWithKeys(fn ($job) => [$job->id => $job->reviewVersion()])->all();
        $input = ['jobs' => $items->pluck('id')->all(), 'versions' => $versions, 'confirm_extend' => '1', 'new_closing_on' => today('America/Winnipeg')->addMonth()->toDateString()];
        $this->actingAs($other)->post($url, $input)->assertNotFound();
        $this->actingAs($owner)->get($base)->assertOk()->assertSee('Extend selected closing dates');
        $this->post($url, array_replace($input, ['new_closing_on' => today('America/Winnipeg')->toDateString()]))->assertSessionHasErrors('new_closing_on');
        $this->post($url, array_replace($input, ['versions' => array_replace($versions, [$items[1]->id => str_repeat('0', 64)])]))->assertSessionHasErrors('jobs');
        $this->assertSame('approved', $items[0]->fresh()->status);
        $this->post($url, $input + ['return_filters' => ['sort' => 'deadline']])
            ->assertRedirect('/account/businesses/'.$business->id.'/jobs?sort=deadline')->assertSessionHasNoErrors();
        foreach ($items as $job) {
            $this->assertSame('pending', $job->fresh()->status);
            $this->assertSame($input['new_closing_on'], $job->fresh()->closing_on->toDateString());
        }
        $this->assertNotNull($items[0]->fresh()->published_at);
        $this->assertNull($items[1]->fresh()->published_at);
        $this->get('https://brandonmb.ca/jobs/'.$items[0]->id)->assertNotFound();
    }

    public function test_revoked_or_demoted_employer_cannot_publish_pending_jobs_through_review(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $manager = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $business = Business::create(['name' => 'Revocation employer', 'slug' => 'revocation-employer', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->members()->attach($manager->id, ['role' => 'manager']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Review Road']);
        $items = collect();
        foreach ([$owner, $manager] as $author) {
            $items->push(JobPosting::create(['business_location_id' => $branch->id, 'author_id' => $author->id,
                'title' => 'Pending job '.$author->id, 'description' => 'A local employment opportunity.', 'employment_type' => 'full-time', 'workplace' => 'on-site',
                'apply_url' => 'https://example.test/apply', 'closing_on' => today('America/Winnipeg')->addWeek()->toDateString()])->fresh());
        }
        $base = 'https://canadamb.ca/admin/jobs';
        $version = $items[1]->reviewVersion();
        $batch = ['action' => 'approve', 'jobs' => $items->pluck('id')->all(), 'versions' => $items->mapWithKeys(fn ($job) => [$job->id => $job->reviewVersion()])->all(), 'confirm_review' => '1'];
        $business->members()->updateExistingPivot($manager->id, ['role' => 'editor']);
        $this->actingAs($reviewer)->post($base.'/'.$items[1]->id, ['action' => 'approve', 'version' => $version])->assertConflict();
        $this->post($base.'/selected', $batch)->assertSessionHasErrors('jobs');
        $this->assertSame('pending', $items[0]->fresh()->status);
        $business->members()->detach($manager->id);
        $this->post($base.'/'.$items[1]->id, ['action' => 'approve', 'version' => $version])->assertConflict();
        $this->assertNull($items[1]->fresh()->published_at);
        $this->post($base.'/'.$items[1]->id, ['action' => 'reject', 'reason' => 'Submitter no longer has access.', 'version' => $version])->assertRedirect();
        $this->assertSame('rejected', $items[1]->fresh()->status);
        $this->post($base.'/'.$items[0]->id, ['action' => 'approve', 'version' => $items[0]->reviewVersion()])->assertRedirect();
        $this->assertSame('approved', $items[0]->fresh()->status);
    }

    public function test_selected_job_review_rejects_conflicts_stale_versions_and_ineligible_postings(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $business = Business::create(['name' => 'Review employer', 'slug' => 'review-employer', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Review Road']);
        $items = collect();
        foreach ([$owner, $owner, $reviewer] as $index => $author) {
            $items->push(JobPosting::create(['business_location_id' => $branch->id, 'author_id' => $author->id,
                'title' => 'Job review fixture '.$index, 'description' => 'A local job posting.',
                'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/careers',
                'closing_on' => today('America/Winnipeg')->addWeek()->toDateString()])->fresh());
        }
        $versions = $items->mapWithKeys(fn ($job) => [$job->id => $job->reviewVersion()])->all();
        $url = 'https://canadamb.ca/admin/jobs/selected';
        $input = ['action' => 'approve', 'jobs' => [$items[0]->id, $items[1]->id], 'versions' => $versions, 'confirm_review' => '1'];
        $this->actingAs($owner)->post($url, $input)->assertForbidden();
        $this->post('https://canadamb.ca/admin/jobs/'.$items[0]->id)->assertForbidden();
        $this->actingAs($reviewer)->get('https://canadamb.ca/admin/jobs')->assertOk()->assertSee('Review selected job postings');
        DB::enableQueryLog();
        try {
            foreach (['' => 2, '?status=pending' => 2, '?status=approved' => 0, '?q=0' => 1, '?page=2' => 2] as $suffix => $expected) {
                DB::flushQueryLog();
                $page = $this->get('https://canadamb.ca/admin/jobs'.$suffix)->assertOk()->assertDontSee('Job review fixture 2');
                $this->assertSame($expected, $page->viewData('items')->total());
                $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from job_postings')));
                $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'status, count(*) as total') && str_contains($sql, 'from job_postings')));
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->post($url, array_replace($input, ['jobs' => [$items[0]->id, $items[2]->id]]))->assertForbidden();
        $this->post($url, array_replace($input, ['versions' => array_replace($versions, [$items[1]->id => str_repeat('0', 64)])]))->assertSessionHasErrors('jobs');
        $business->members()->attach($reviewer->id, ['role' => 'editor']);
        $this->post($url, $input)->assertForbidden();
        $business->members()->detach($reviewer->id);
        $items[1]->update(['closing_on' => today('America/Winnipeg')->subDay()->toDateString()]);
        $versions[$items[1]->id] = $items[1]->fresh()->reviewVersion();
        $this->post($url, array_replace($input, ['versions' => $versions]))->assertSessionHasErrors('jobs');
        $this->assertSame('pending', $items[0]->fresh()->status);
        $items[1]->update(['closing_on' => today('America/Winnipeg')->addWeek()->toDateString()]);
        $versions[$items[1]->id] = $items[1]->fresh()->reviewVersion();
        $this->get('https://canadamb.ca/admin/jobs?reference='.$items[0]->id)->assertOk()->assertSee('1 matching job postings')->assertDontSee('Job review fixture 1');
        $this->get('https://canadamb.ca/admin/jobs?reference='.$items[2]->id)->assertOk()->assertSee('0 matching job postings')->assertDontSee('Job review fixture 2');
        $filters = ['status' => 'pending', 'q' => '0', 'location' => (string) $branch->location_id, 'reference' => (string) $items[0]->id];
        $back = '/admin/jobs?'.http_build_query($filters, '', '&', PHP_QUERY_RFC3986);
        $this->get('https://canadamb.ca'.$back)->assertOk()->assertSee('name="return_filters[q]" value="0"', false);
        $this->post($url, array_replace($input, ['versions' => $versions, 'return_filters' => ['status' => 'invalid']]))->assertSessionHasErrors('return_filters.status');
        $this->assertSame('pending', $items[0]->fresh()->status);
        $this->post($url, array_replace($input, ['versions' => $versions, 'return_filters' => $filters + ['redirect' => 'https://example.com']]))->assertRedirect($back)->assertSessionHasNoErrors();
        $this->assertSame('approved', $items[0]->fresh()->status);
        $this->assertSame('approved', $items[1]->fresh()->status);
        $this->assertSame('pending', $items[2]->fresh()->status);
        $this->assertNotNull($items[0]->fresh()->published_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'jobs.approve', 'actor_id' => $reviewer->id]);
        $single = 'https://canadamb.ca/admin/jobs/'.$items[0]->id;
        $this->post($single, ['version' => str_repeat('0', 64)])->assertConflict();
        $this->post($single, ['version' => $items[0]->fresh()->reviewVersion(), 'action' => 'reject', 'reason' => 'Independent review correction.', 'return_filters' => $filters + ['page' => 2]])->assertRedirect($back.'&page=2');
        $this->assertSame('rejected', $items[0]->fresh()->status);
    }

    public function test_business_jobs_are_authorized_moderated_scoped_and_expired(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $stranger = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $business = Business::create(['name' => 'Manitoba Co-op', 'slug' => 'manitoba-co-op', 'category' => 'retail', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $brandon = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Main St']);
        $winnipeg = $business->locations()->create(['location_id' => Location::where('slug', 'winnipeg')->sole()->id, 'address' => '2 Main St']);
        $url = "https://brandonmb.ca/account/businesses/$business->id/jobs";
        $input = [
            'title' => 'Storefront supervisor', 'description' => 'Supervise the store and support the local team.',
            'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/careers',
            'closing_on' => today()->addWeek()->toDateString(), 'pay_unit' => 'hour', 'pay_min' => '25.00', 'pay_max' => '30.00',
        ];

        $this->actingAs($stranger)->post($url, $input + ['business_location_id' => $brandon->id])->assertNotFound();
        $this->actingAs($owner)->post($url, $input + ['business_location_id' => $winnipeg->id])->assertSessionHasErrors('location_id');
        $this->post($url, $input + ['business_location_id' => $brandon->id])->assertSessionHasNoErrors()->assertRedirect();
        $job = JobPosting::sole();
        $this->post($url, $input + ['business_location_id' => $brandon->id])->assertSessionHasErrors('title');
        $this->assertDatabaseCount('job_postings', 1);
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                foreach (['' => 1, '?status=pending&q=Storefront' => 1, '?status=approved' => 0, '?type=part-time' => 0, '?page=2' => 1] as $suffix => $expected) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/account/businesses/'.$business->id.'/jobs'.$suffix)->assertOk();
                    $this->assertSame($expected, $page->viewData('items')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from job_postings')));
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'status, count(*) as total') && str_contains($sql, 'from job_postings')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get($url.'?status=pending&q=Storefront')->assertOk()->assertSee('1 job found')->assertSee($input['title']);
        $this->get($url.'?status=approved')->assertOk()->assertSee('No jobs match these filters.');
        $this->get($url.'?type=full-time&workplace=on-site&closing=month&reference='.$job->id)->assertOk()->assertSee('1 job found')->assertSee('Reference #'.$job->id);
        $this->get($url.'?type=part-time')->assertOk()->assertSee('No jobs match these filters.');
        $this->get($url.'?closing=past')->assertOk()->assertSee('No jobs match these filters.');
        $this->get($url.'?q=0')->assertOk()->assertSee('No jobs match these filters.');
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->actingAs($owner);

        $this->get("https://brandonmb.ca/jobs/$job->id")->assertNotFound();
        $this->get('https://brandonmb.ca/businesses/manitoba-co-op')->assertOk()->assertDontSee($input['title']);
        $this->actingAs($admin)->get('https://canadamb.ca/admin/jobs')->assertOk()->assertSee($input['apply_url']);
        $this->post("https://canadamb.ca/admin/jobs/$job->id", ['action' => 'approve', 'version' => $job->reviewVersion()])->assertRedirect();
        $this->get('https://brandonmb.ca/jobs?pay_unit=hour&minimum_pay=27')->assertOk()->assertSee($input['title']);
        $this->get('https://brandonmb.ca/jobs?pay_unit=hour&minimum_pay=31')->assertDontSee($input['title']);
        $this->get('https://canadamb.ca/jobs?location=Brandon')->assertOk()->assertSee($input['title'])
            ->assertSee('select name="location"', false)->assertSee('value="Brandon" selected', false);
        $this->get('https://canadamb.ca/jobs?location=Bran')->assertOk()->assertSee($input['title'])
            ->assertSee('value="Bran" selected', false)->assertSee('Bran (text search)');
        $this->get('https://brandonmb.ca/jobs?location=Winnipeg')->assertOk()->assertSee($input['title'])
            ->assertDontSee('select name="location"', false);
        $originalPlace = Location::where('slug', 'brandon')->sole();
        Location::create(['name' => 'Brandon', 'slug' => 'brandon-other-fixture', 'type' => 'locality', 'province' => 'MB', 'selectable' => true, 'source_id' => $originalPlace->source_id]);
        $this->get('https://canadamb.ca/jobs?location=place%3Abrandon')->assertOk()->assertSee($input['title'])
            ->assertSee('value="place:brandon" selected', false)->assertSee('value="place:brandon-other-fixture"', false);
        $this->get('https://canadamb.ca/jobs?location=place%3Abrandon-other-fixture')->assertOk()->assertDontSee($input['title']);
        $this->get('https://canadamb.ca/jobs?location=place%3Amissing')->assertOk()->assertDontSee($input['title']);
        $this->get('https://canadamb.ca/jobs?location=Brandon')->assertOk()->assertSee($input['title']);
        $this->get('https://canadamb.ca/jobs?location=%25')->assertOk()->assertDontSee($input['title']);
        $this->get('https://canadamb.ca/jobs?q=0')->assertOk()->assertDontSee($input['title']);
        $this->get("https://canadamb.ca/jobs/$job->id")->assertOk()->assertSee($input['title'])->assertSee('About the employer');
        $this->get("https://brandonmb.ca/jobs/$job->id")->assertSee('https://example.test/careers')->assertSee('JobPosting')->assertSee('Job overview')->assertSee('About the employer');
        $this->get('https://brandonmb.ca/businesses/manitoba-co-op')->assertOk()->assertSee('Current job opportunities')->assertSee($input['title']);
        $this->get('https://brandonmb.ca/sitemap.xml')->assertOk()->assertSee("https://brandonmb.ca/jobs/$job->id");
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $html = $this->get($host.'/jobs/'.$job->id)->assertOk()->getContent();
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches));
            $schema = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('JobPosting', $schema['@type']);
            preg_match('/<nav class="section-links" aria-label="Job detail sections">(.*?)<\\/nav>/s', $html, $navigation);
            $this->assertArrayHasKey(1, $navigation);
            preg_match_all('/href="#([a-z-]+)"/', $navigation[1], $links);
            $this->assertStringContainsString('<a class="button button-primary" href="#job-apply">Apply now</a>', $html);
            $this->assertNotContains('job-apply', $links[1], 'Do not duplicate the dedicated application action in the section navigation.');
            $targets = array_merge($links[1], ['job-apply']);
            $this->assertGreaterThanOrEqual(4, count(array_unique($targets)));
            foreach ($targets as $id) {
                $this->assertSame(1, substr_count($html, 'id="'.$id.'"'), $id);
            }
            $this->assertSame("https://brandonmb.ca/jobs/$job->id", $schema['url']);
            $this->assertSame('MB', $schema['jobLocation']['address']['addressRegion']);
            $this->assertSame('CA', $schema['jobLocation']['address']['addressCountry']);
            $this->assertSame($input['title'], $schema['title']);
        }

        $this->actingAs($stranger)->post("https://brandonmb.ca/jobs/$job->id/save", ['return_to' => 'job'])->assertRedirect('/jobs/'.$job->id);
        $this->get("https://brandonmb.ca/jobs/$job->id")->assertOk()->assertSee('Remove saved job');
        $this->delete("https://brandonmb.ca/jobs/$job->id/save", ['return_to' => 'job'])->assertRedirect('/jobs/'.$job->id);
        $this->post("https://brandonmb.ca/jobs/$job->id/save")->assertRedirect('/account/saved-jobs');
        $this->get('https://canadamb.ca/account/saved-jobs')->assertSee($input['title']);
        $this->get('https://canadamb.ca/account/saved-jobs?q=STOREFRONT&sort=closing')->assertOk()->assertSee($input['title']);
        $this->get('https://canadamb.ca/account/saved-jobs?q=zzmissing')->assertOk()->assertDontSee($input['title']);
        $this->get('https://canadamb.ca/account/saved-jobs?type='.$input['employment_type'].'&workplace='.$input['workplace'].'&location=Brandon')->assertOk()->assertSee($input['title']);
        $this->get('https://canadamb.ca/account/saved-jobs?location=Winnipeg')->assertOk()->assertDontSee($input['title']);
        $this->actingAs($owner)->get($url)->assertOk()->assertSee($input['title']);
        $this->get("$url/$job->id/edit?return_filters%5Bq%5D=0&return_filters%5Bsort%5D=oldest")->assertOk()->assertSee($input['title'])
            ->assertSee('name="return_filters[q]" value="0"', false)
            ->assertSee('href="/account/businesses/'.$business->id.'/jobs?q=0&amp;sort=oldest"', false);
        $oldVersion = $job->fresh()->reviewVersion();
        $this->put("$url/$job->id", $input + ['version' => $oldVersion])->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'No changes. Your posting status is unchanged.');
        $this->assertSame('approved', $job->fresh()->status);
        $this->assertSame($oldVersion, $job->fresh()->reviewVersion());
        $this->put("$url/$job->id", array_replace($input, ['title' => 'Senior storefront supervisor', 'version' => $oldVersion, 'return_filters' => ['q' => '0', 'sort' => 'oldest']]))
            ->assertRedirect('/account/businesses/'.$business->id.'/jobs?q=0&sort=oldest')->assertSessionHasNoErrors();
        $this->get("https://brandonmb.ca/jobs/$job->id")->assertNotFound();
        $this->put("$url/$job->id", ['version' => $oldVersion])->assertConflict();
        $this->post("$url/$job->id/withdraw")->assertSessionHasErrors('version');
        $this->post("$url/$job->id/withdraw", ['version' => $oldVersion])->assertConflict();
        $this->actingAs($admin)->post("https://canadamb.ca/admin/jobs/$job->id", ['action' => 'approve', 'version' => $oldVersion])->assertConflict();
        $this->post("https://canadamb.ca/admin/jobs/$job->id", ['action' => 'approve', 'version' => $job->fresh()->reviewVersion()])->assertRedirect();
        $this->travel(8)->days();
        $this->get("https://brandonmb.ca/jobs/$job->id")->assertNotFound();
        $this->artisan('job-postings:expire')->assertSuccessful();
        $this->assertDatabaseHas('job_postings', ['id' => $job->id, 'status' => 'expired']);
        $this->actingAs($stranger)->get('https://canadamb.ca/account/saved-jobs')->assertSee('Unavailable saved jobs (1)')->assertDontSee('Senior storefront supervisor');
        $this->delete("https://brandonmb.ca/jobs/$job->id/save")->assertRedirect('/account/saved-jobs');
        $this->actingAs($stranger)->get("$url/$job->id/duplicate")->assertNotFound();
        $this->actingAs($owner)->get("$url/$job->id/duplicate?return_filters%5Bsort%5D=oldest")->assertOk()->assertSee('Reuse job posting')->assertSee('Senior storefront supervisor')
            ->assertSee('name="return_filters[sort]" value="oldest"', false)
            ->assertSee('href="/account/businesses/'.$business->id.'/jobs?sort=oldest"', false);
        $this->post($url, array_replace($input, ['business_location_id' => $brandon->id, 'closing_on' => today()->addWeek()->toDateString(), 'return_filters' => ['sort' => 'oldest']]))
            ->assertRedirect('/account/businesses/'.$business->id.'/jobs?sort=oldest')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('job_postings', 2);
        $this->assertDatabaseHas('job_postings', ['id' => $job->id, 'status' => 'expired']);
        $published = $job->fresh()->published_at;
        $this->put("$url/$job->id", array_replace($input, ['title' => 'Senior storefront supervisor', 'closing_on' => today()->addWeek()->toDateString(), 'version' => $job->fresh()->reviewVersion()]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($job->fresh()->published_at);
        $this->actingAs($admin)->post("https://canadamb.ca/admin/jobs/$job->id", ['action' => 'approve', 'version' => $job->fresh()->reviewVersion()])->assertRedirect();
        $this->assertTrue($job->fresh()->published_at->greaterThan($published));
    }
}
