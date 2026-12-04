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
