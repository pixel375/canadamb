<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\JobPosting;
use App\Models\JobSearch;
use App\Models\Location;
use App\Models\User;
use App\Support\SearchAlertPreview;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\TestCase;

class JobSearchesTest extends TestCase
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

    public function test_radius_matches_active_job_branches_and_preserves_portal_and_saved_search_scope(): void
    {
        $business = Business::create(['name' => 'Distance employer', 'slug' => 'distance-employer', 'category' => 'retail', 'status' => 'active']);
        foreach ([
            ['elkhorn', 'Origin clerk', 'approved', false, false],
            ['virden', 'Nearby clerk', 'approved', false, false],
            ['brandon', 'Far clerk', 'approved', false, false],
            ['virden', 'Pending clerk', 'pending', false, false],
            ['virden', 'Expired clerk', 'approved', true, false],
            ['virden', 'Closed branch clerk', 'approved', false, true],
        ] as [$slug, $title, $status, $expired, $closed]) {
            $branch = $business->locations()->create(['location_id' => Location::where('slug', $slug)->sole()->id, 'address' => $title.' Road']);
            $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => $title, 'description' => 'A local employment opportunity.',
                'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply',
                'closing_on' => today('America/Winnipeg')->addDays($expired ? -1 : 7)->toDateString()]);
            $job->forceFill(['status' => $status, 'published_at' => now()])->save();
            if ($closed) {
                $branch->update(['location_status' => 'closed']);
            }
        }
        $base = 'https://canadamb.ca/jobs';
        $this->get($base.'?location=Elkhorn&radius=50')->assertOk()->assertSee('Origin clerk')->assertSee('Nearby clerk')
            ->assertDontSee('Far clerk')->assertDontSee('Pending clerk')->assertDontSee('Expired clerk')->assertDontSee('Closed branch clerk')
            ->assertSee('Same community')->assertSee('Approx.')->assertSee('Nearest first')->assertDontSee('Origin clerk Road')
            ->assertViewHas('items', fn ($items) => $items->total() === 2);
        $nearest = $this->get($base.'?location=place:elkhorn&radius=100&sort=nearest')->assertOk()
            ->assertSee('Newest first')->viewData('items');
        $this->assertSame(['Origin clerk', 'Nearby clerk', 'Far clerk'], $nearest->pluck('title')->all());
        $context = ['from_jobs' => ['location' => 'place:elkhorn', 'radius' => 100, 'sort' => 'nearest']];
        $detail = '/jobs/'.$nearest->first()->id;
        $this->get($base.'?location=place:elkhorn&radius=100&sort=nearest')->assertOk()
            ->assertViewHas('browseContext', fn ($value) => $value == $context)
            ->assertSee('from_jobs%5B', false);
        $page = $this->get('https://canadamb.ca'.$detail.'?'.http_build_query($context))->assertOk()->assertSee('Back to results');
        parse_str(parse_url($page->viewData('browseReturn'), PHP_URL_QUERY), $returned);
        $this->assertEquals($context['from_jobs'], $returned);
        $this->get('https://canadamb.ca'.$detail.'?from_jobs%5Bsort%5D=pay-high')->assertOk()->assertViewHas('browseReturn', null);
        $fixed = $this->get('https://brandonmb.ca/jobs/'.$nearest->last()->id.'?'.http_build_query($context + ['browse' => 'elkhorn']))->assertOk();
        $this->assertNull($fixed->viewData('browseReturn'));
        $this->get($base.'?location=Elkhorn&sort=nearest')->assertOk()->assertSee('Origin clerk')->assertDontSee('Nearby clerk')
            ->assertDontSee('Same community')->assertDontSee('Nearest first');
        $this->get($base.'?location=place:elkhorn&radius=100')->assertOk()->assertSee('Far clerk');
        $this->get($base.'?location=Elk')->assertOk()->assertSee('Origin clerk')->assertDontSee('Nearby clerk');
        $this->getJson($base.'?location=Elk&radius=50')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->getJson($base.'?location=&radius=50')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->getJson($base.'?location=Elkhorn&radius=12')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->get('https://brandonmb.ca/jobs?location=Elkhorn&radius=50&sort=nearest')->assertOk()->assertSee('Far clerk')
            ->assertDontSee('Nearby clerk')->assertDontSee('name="radius"', false)->assertDontSee('Same community')->assertDontSee('Nearest first');
        config(['network.job_searches' => true]);
        $saved = 'https://canadamb.ca/account/job-searches';
        $this->actingAs(User::factory()->create())->post($saved, ['name' => 'Nearby jobs', 'location' => 'Elkhorn', 'radius' => '50'])->assertRedirect()->assertSessionHasNoErrors();
        $search = JobSearch::sole();
        $this->assertSame(50, $search->filters['radius']);
        $this->get($saved)->assertOk()->assertSee('Distance: 50 km (straight-line)');
        $this->get($saved.'/'.$search->id.'?view=all')->assertOk()->assertSee('Nearby clerk')->assertDontSee('Far clerk')
            ->assertSee('Same community')->assertSee('Approx.');
        $this->get($saved.'/'.$search->id.'/edit')->assertOk()->assertSee('name="radius"', false);
        $this->put($saved.'/'.$search->id, ['name' => 'Wider search', 'location' => 'Elkhorn', 'radius' => '100', 'version' => $search->fresh()->editVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($saved.'/'.$search->id.'?view=all')->assertOk()->assertSee('Far clerk');
        Location::where('slug', 'elkhorn')->update(['latitude' => 49.9, 'longitude' => null]);
        $this->get($saved.'/'.$search->id.'?view=all')->assertOk()->assertDontSee('Far clerk')->assertDontSee('Nearby clerk');
    }

    public function test_saved_job_searches_are_private_scoped_and_show_only_new_visible_matches(): void
    {
        $member = User::factory()->create();
        $stranger = User::factory()->create();
        $business = Business::create(['name' => 'Alert employer', 'slug' => 'alert-employer', 'category' => 'retail', 'status' => 'active']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Alert Road']);
        $other = $business->locations()->create(['location_id' => Location::where('slug', 'winnipeg')->sole()->id, 'address' => '2 Alert Road']);
        $base = 'https://brandonmb.ca/account/job-searches';
        $filters = ['name' => 'Retail search', 'q' => 'clerk', 'employer' => 'Alert employer', 'type' => 'full-time', 'pay_unit' => 'hour', 'minimum_pay' => '25', 'alerts' => '1'];
        $this->actingAs($member)->post($base, $filters)->assertNotFound();
        config(['network.job_searches' => true]);
        $this->post($base, $filters + ['location' => ['invalid']])->assertRedirect()->assertSessionHasNoErrors();
        $search = JobSearch::sole();
        $this->assertArrayNotHasKey('location', $search->filters);
        $url = $base.'/'.$search->id;
        $this->post($base, array_replace($filters, ['minimum_pay' => '25.00']))->assertSessionHasErrors('name');
        $this->travelTo(now()->addMinutes(2)->startOfSecond());
        $make = function ($location, string $title, string $status, int $pay = 3000) {
            $job = JobPosting::create([
                'business_location_id' => $location->id, 'title' => $title, 'description' => 'A retail employment opportunity.',
                'employment_type' => 'full-time', 'workplace' => 'on-site', 'apply_url' => 'https://example.test/apply',
                'closing_on' => today()->addWeek()->toDateString(), 'pay_unit' => 'hour', 'pay_min' => $pay, 'pay_max' => $pay,
            ]);
            $job->forceFill(['status' => $status, 'published_at' => now()])->save();
        };
        $make($branch, 'Matching clerk', 'approved');
        $make($branch, 'Pending clerk', 'pending');
        $make($other, 'Other city clerk', 'approved');
        $make($branch, 'Low pay clerk', 'approved', 2000);
        $unrelated = Business::create(['name' => 'Other employer', 'slug' => 'other-alert-employer', 'category' => 'retail', 'status' => 'active']);
        $unrelatedBranch = $unrelated->locations()->create(['location_id' => $branch->location_id, 'address' => '3 Alert Road']);
        $make($unrelatedBranch, 'Unrelated employer clerk', 'approved');
        $preview = app(SearchAlertPreview::class)->inspect(25);
        $this->assertSame(1, $preview['jobs']['eligible_searches']);
        $this->assertSame(1, $preview['jobs']['searches_with_matches']);
        $this->assertSame(0, $preview['marketplace']['eligible_searches']);
        $this->assertFalse($preview['delivery_enabled']);
        $this->assertSame($search->checked_at->timestamp, $search->fresh()->checked_at->timestamp);
        $this->artisan('notifications:search-alert-preview', ['--limit' => 51])->assertFailed();
        $this->get($base)->assertOk()->assertSee('1 new match')->assertSee('Keywords: clerk')->assertSee('Employer: Alert employer')->assertSee('Minimum pay: $25.00');
        $this->get($url)->assertOk()->assertSee('Matching clerk')->assertDontSee('Pending clerk')->assertDontSee('Other city clerk')->assertDontSee('Low pay clerk')->assertDontSee('Unrelated employer clerk');
        $this->get($url.'?page=99999999')->assertRedirect('/account/job-searches/'.$search->id)->assertSessionHasErrors('page');
        $this->getJson($url.'?page%5B%5D=2')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->get($url.'?page=1')->assertOk()->assertSee('Matching clerk');
        $this->get('https://canadamb.ca/account/job-searches/'.$search->id.'?page=99999999')->assertNotFound();
        $this->actingAs($stranger)->get($url.'?page=99999999')->assertNotFound();
        $this->get($url)->assertNotFound();
        $this->post($url.'/read')->assertNotFound();
        // The displayed cutoff must exclude a posting published in the same second
        // after the page was rendered. The single and batch actions share this boundary.
        $this->travelTo(now()->addSecond()->startOfSecond());
        $page = $this->actingAs($member)->get($base)->assertOk();
        $cutoff = $page->viewData('cutoff');
        $this->assertSame(now()->timestamp - 1, $cutoff);
        $this->get($url)->assertOk()->assertViewHas('cutoff', fn ($value) => $value->timestamp === $cutoff);
        $make($branch, 'Same-second clerk', 'approved');
        $version = $search->fresh()->editVersion();
        $this->actingAs($stranger);
        $this->travelTo(now()->addMinutes(2)->startOfSecond());
        $make($branch, 'Later clerk', 'approved');
        $this->assertGreaterThan($cutoff, JobPosting::where('title', 'Later clerk')->sole()->published_at->timestamp);
        $batch = $base.'/read-selected';
        $selection = ['searches' => [$search->id], 'versions' => [$search->id => $version], 'cutoff' => $cutoff, 'confirm_read' => '1'];
        $this->post($batch, $selection)->assertNotFound();
        $this->actingAs($member)->post('https://canadamb.ca/account/job-searches/read-selected', $selection)->assertNotFound();
        $this->post($batch, array_replace($selection, ['versions' => [$search->id => str_repeat('0', 64)]]))->assertSessionHasErrors('searches');
        $this->assertLessThan($cutoff, $search->fresh()->checked_at->timestamp);
        $this->post($batch, $selection)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($cutoff, $search->fresh()->checked_at->timestamp);
        $this->get($url)->assertDontSee('Matching clerk')->assertSee('Later clerk')->assertSee('Same-second clerk');
        $this->get($url.'?view=all')->assertSee('Matching clerk');
        $this->get($base)->assertOk()->assertSee('Mark selected searches checked');
        $this->post($url.'/read', ['cutoff' => $cutoff, 'version' => $search->fresh()->editVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($url)->assertSee('Later clerk')->assertSee('Same-second clerk');
        $this->post($url.'/preferences', ['name' => 'Retail search', 'alerts' => '0'])->assertSessionHasErrors('version');
        $this->post($url.'/read', ['version' => $search->fresh()->editVersion()])->assertSessionHasErrors('cutoff');
        $this->post($url.'/read', ['cutoff' => now()->timestamp, 'version' => $search->fresh()->editVersion()])->assertSessionHasErrors('cutoff');
        $this->post($url.'/read', ['cutoff' => $cutoff])->assertSessionHasErrors('version');
        $this->post($url.'/preferences', ['name' => 'Retail search', 'alerts' => '0', 'version' => $search->fresh()->editVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base)->assertSee('Alerts paused');
        $this->assertSame(0, app(SearchAlertPreview::class)->inspect(25)['jobs']['eligible_searches']);
        $this->post($url.'/read')->assertConflict();
        $this->post($url.'/preferences', ['name' => 'Stale change', 'alerts' => '1', 'version' => $version])->assertSessionHasErrors('version');
        $this->travelTo(now()->addMinutes(2)->startOfSecond());
        $make($branch, 'While paused clerk', 'approved');
        $this->post($url.'/preferences', ['name' => 'Retail search', 'alerts' => '1', 'version' => $search->fresh()->editVersion()])->assertRedirect();
        $this->get($url)->assertDontSee('While paused clerk');
        $this->get($url.'/edit')->assertOk()->assertSee('Retail search');
        $this->actingAs($stranger)->put($url, $filters)->assertNotFound();
        $this->actingAs($member)->put($url, $filters)->assertSessionHasErrors('version');
        $this->put($url, array_replace($filters, ['name' => 'Lower pay search', 'minimum_pay' => '15', 'version' => $search->fresh()->editVersion(), 'location' => ['invalid']]))->assertRedirect()->assertSessionHasNoErrors();
        $this->get($url.'?view=all')->assertSee('Low pay clerk');
        $this->assertSame('15.00', $search->fresh()->filters['minimum_pay']);
        $this->delete($url)->assertSessionHasErrors('version');
        $this->delete($url, ['version' => $search->fresh()->editVersion()])->assertRedirect();
        $this->assertDatabaseCount('job_searches', 0);
    }
}
