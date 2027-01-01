<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessUpdate;
use App\Models\JobPosting;
use App\Models\Location;
use App\Models\User;
use App\Support\BusinessDirectory;
use App\Support\NetworkSettings;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    public function test_active_profile_changes_can_require_review_without_hiding_the_business(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->create(['role' => 'super_admin']);
        $business = Business::create(['name' => 'Reviewable profile', 'slug' => 'reviewable-profile', 'category' => 'retail',
            'status' => 'active', 'description' => 'Existing public business description.']);
        $business->members()->attach($member->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Review Road']);
        app(NetworkSettings::class)->savePublished($reviewer->id, function (array $values) {
            $values['publication_policy']['businesses_edit'] = 'manual';

            return $values;
        });
        $this->actingAs($member)->put('https://brandonmb.ca/account/businesses/'.$business->id, [
            'version' => $business->profileVersion(), 'description' => 'A newly proposed business description.',
        ])->assertSessionHas('status', 'Business profile changes submitted for review.');
        $this->get('https://brandonmb.ca/businesses/'.$business->slug)->assertOk()
            ->assertSee('Existing public business description.')->assertDontSee('A newly proposed business description.');
        $review = DB::table('profile_publication_reviews')->sole();
        $this->actingAs($reviewer)->post('https://canadamb.ca/admin/publication-policy/profiles/'.$review->id, ['decision' => 'approved'])
            ->assertRedirect('/admin/publication-policy#profile-reviews');
        $this->get('https://brandonmb.ca/businesses/'.$business->slug)->assertOk()->assertSee('A newly proposed business description.');
        $this->assertDatabaseCount('profile_publication_reviews', 0);
    }

    public function test_directory_radius_uses_open_branch_locations_and_preserves_search_context(): void
    {
        $business = Business::create(['slug' => 'radius-workshop', 'name' => 'Radius Workshop', 'category' => 'services', 'status' => 'active']);
        foreach (['virden', 'brandon'] as $slug) {
            $business->locations()->create(['location_id' => Location::where('slug', $slug)->sole()->id, 'address' => '1 Radius Road']);
        }
        $closed = Business::create(['slug' => 'radius-closed', 'name' => 'Radius Closed', 'category' => 'services', 'status' => 'active']);
        $closed->locations()->create(['location_id' => Location::where('slug', 'elkhorn')->sole()->id, 'address' => '2 Radius Road'])->update(['location_status' => 'closed']);
        $closed->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '3 Radius Road']);
        $base = 'https://canadamb.ca/businesses';
        $filters = ['location' => 'elkhorn', 'radius' => 50];
        $page = $this->get($base.'?'.http_build_query($filters))->assertOk()->assertSee('Radius Workshop')->assertDontSee('Radius Closed');
        $this->assertSame(1, $page->viewData('businesses')->total());
        $this->assertSame(1, (int) $page->viewData('categoryCounts')->sum());
        $this->assertSame(['Virden'], $page->viewData('businesses')->first()->openLocations->pluck('location.name')->all());
        $this->get($base.'/radius-workshop?'.http_build_query(['from_businesses' => $filters]))->assertOk()
            ->assertViewHas('searchReturn', fn ($url) => str_contains($url, 'location=elkhorn') && str_contains($url, 'radius=50'));
        $this->get($base.'?location=elkhorn')->assertOk()->assertDontSee('Radius Workshop');
        $this->get($base.'?location=elkhorn&radius=100')->assertOk()->assertSee('Radius Closed');
        $nearest = $this->get($base.'?location=elkhorn&radius=100&sort=nearest')->assertOk()->assertSee('Nearest first');
        $this->assertSame(['Radius Workshop', 'Radius Closed'], $nearest->viewData('businesses')->pluck('name')->all());
        $this->get($base.'/radius-workshop?'.http_build_query(['from_businesses' => $filters + ['sort' => 'nearest']]))->assertOk()
            ->assertViewHas('searchReturn', fn ($url) => str_contains($url, 'sort=nearest'));
        $this->get($base.'?location=&sort=nearest')->assertOk()->assertDontSee('Nearest first');
        $categoryContext = ['from_businesses' => ['category' => 'services', 'sort' => 'name-desc', 'location' => '']];
        $this->get($base.'?'.http_build_query($categoryContext['from_businesses']))->assertOk()
            ->assertViewHas('searchContext', fn ($value) => $value == $categoryContext['from_businesses']);
        $returned = $this->get($base.'/radius-workshop?'.http_build_query($categoryContext))->assertOk()->viewData('searchReturn');
        parse_str(parse_url($returned, PHP_URL_QUERY), $actual);
        $this->assertEquals($categoryContext['from_businesses'], $actual);
        $updateContext = ['from_business_updates' => ['type' => 'promotion', 'q' => 'sale', 'location' => 'virden', 'page' => 2]];
        $profile = $this->get($base.'/radius-workshop?'.http_build_query($updateContext))->assertOk();
        $this->assertStringStartsWith('/business-updates?', $profile->viewData('searchReturn'));
        $this->get('https://canadamb.ca/business-updates?location=virden&type=promotion&q=sale')->assertOk()
            ->assertSee('3 active filters')->assertSee('No matching business updates.')->assertSee('Search all Manitoba');
        $this->getJson($base.'?location=&radius=50')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->getJson($base.'?location=elkhorn&radius=12')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->get('https://brandonmb.ca/businesses?location=elkhorn&radius=50')->assertOk()->assertSee('Radius Closed')->assertDontSee('name="radius"', false);
    }

    public function test_large_directory_profiles_substring_category_and_branch_scope(): void
    {
        $locations = Location::whereIn('slug', ['brandon', 'virden', 'winnipeg'])->pluck('id', 'slug');
        for ($start = 0; $start < 4800; $start += 100) {
            $profiles = [];
            $branches = [];
            foreach (range($start, $start + 99) as $index) {
                $slot = $index % 8;
                $slug = 'scale-business-'.$index;
                $profiles[] = [
                    'slug' => $slug,
                    'name' => sprintf('Large %sworkshop %05d', $slot < 4 ? '%_' : 'AB', $index),
                    'description' => 'Exact synthetic repair service',
                    'category' => $slot % 2 === 0 ? 'services' : 'retail',
                    'status' => $slot === 3 ? 'pending' : 'active',
                ];
                $branches[$slug] = [
                    'location_id' => $locations[match ($slot) {
                        0, 2 => 'brandon',
                        1, 3 => 'virden',
                        default => 'winnipeg',
                    }],
                    'address' => 'Synthetic branch '.$index,
                    'location_status' => $slot === 2 ? 'closed' : 'user_selected',
                ];
            }
            DB::table('businesses')->insert($profiles);
            $ids = Business::whereIn('slug', array_keys($branches))->pluck('id', 'slug');
            foreach ($branches as $slug => &$branch) {
                $branch['business_id'] = $ids[$slug];
            }
            unset($branch);
            DB::table('business_locations')->insert(array_values($branches));
        }
        Business::where('slug', 'scale-business-0')->sole()->locations()->create([
            'location_id' => $locations['virden'], 'address' => 'Second matching branch',
        ]);

        $network = 'https://canadamb.ca/businesses';
        $filters = ['q' => '%_work exact'];
        [$province, $provinceSql] = $this->profileDirectoryPage('province-substring', $network.'?'.http_build_query($filters + ['location' => '', 'page' => 2]));
        $this->assertSame(1200, $province->viewData('businesses')->total());
        $this->assertCount(18, $province->viewData('businesses')->items());
        $this->assertSame(600, (int) $province->viewData('categoryCounts')['services']);
        $this->assertSame(600, (int) $province->viewData('categoryCounts')['retail']);
        $this->assertStringContainsString('group by category', $provinceSql[0]);
        $this->assertStringContainsString('in (select business_id from business_locations', $provinceSql[0]);

        [$local, $localSql] = $this->profileDirectoryPage('brandon-category', 'https://brandonmb.ca/businesses?'.http_build_query(
            $filters + ['location' => 'virden', 'radius' => 100, 'category' => 'services']
        ));
        $this->assertSame(600, $local->viewData('businesses')->total());
        $this->assertFalse($local->viewData('businesses')->first()->relationLoaded('openLocations'));
        $local->assertDontSee('name="radius"', false);
        $this->assertStringContainsString('group by category', $localSql[0]);
        $this->assertStringNotContainsString('select count(*) as aggregate', $localSql[0]);

        [$exact, $exactSql] = $this->profileDirectoryPage('canonical-community', $network.'?'.http_build_query(
            $filters + ['location' => 'virden', 'category' => 'services']
        ));
        $this->assertSame(1, $exact->viewData('businesses')->total());
        $this->assertSame('scale-business-0', $exact->viewData('businesses')->first()->slug);
        $this->assertFalse($exact->viewData('businesses')->first()->relationLoaded('openLocations'));
        $this->assertStringNotContainsString('from locations', $exactSql[0]);
        $this->assertSame(1, substr_count($exactSql[0], 'from business_locations'));

        $this->addDenseRadiusCommunities(1200);
        [$radius] = $this->profileDirectoryPage('radius-nearest', $network.'?'.http_build_query(
            $filters + ['location' => 'elkhorn', 'radius' => 100, 'sort' => 'nearest']
        ));
        $this->assertSame(1200, $radius->viewData('businesses')->total());
        $first = $radius->viewData('businesses')->first();
        $this->assertSame('scale-business-0', $first->slug);
        $this->assertEqualsCanonicalizing(['Virden', 'Brandon'], $first->openLocations->pluck('location.name')->all());
        $radius->assertSee('Nearest first')->assertDontSee('Large ABworkshop');
    }

    public function test_over_limit_directory_radius_reports_a_filter_error(): void
    {
        $this->addDenseRadiusCommunities(5001);

        $community = '/businesses?q=Workshop&category=services&location=elkhorn';
        $url = 'https://canadamb.ca'.$community.'&radius=25&sort=nearest';
        $message = 'This radius covers too many communities. Choose a smaller radius or the selected community only.';
        $this->getJson($url)->assertUnprocessable()->assertJsonPath('errors.radius.0', $message);
        $response = $this->get($url)->assertRedirect($community)->assertSessionHasErrors('radius');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($response->headers->get('Location'))->assertOk()
            ->assertSee('<p class="field-note radius-help" role="alert">'.$message.'</p>', false)
            ->assertViewHas('selectedPlace', fn (Location $place) => $place->slug === 'elkhorn');
    }

    private function addDenseRadiusCommunities(int $count): void
    {
        $source = Location::where('slug', 'elkhorn')->sole()->source_id;
        for ($start = 0; $start < $count; $start += 100) {
            $places = [];
            foreach (range($start, min($count - 1, $start + 99)) as $index) {
                $places[] = ['source_id' => $source, 'slug' => 'dense-radius-'.$index, 'name' => 'Dense Radius '.$index,
                    'type' => 'town', 'latitude' => 49.975556, 'longitude' => -101.239440];
            }
            DB::table('locations')->insert($places);
        }
    }

    private function profileDirectoryPage(string $scenario, string $url): array
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $page = $this->get($url)->assertOk();
            $queries = collect(DB::getQueryLog())->filter(function (array $query) {
                $sql = strtolower(str_replace(['"', chr(96)], '', $query['query']));

                return str_contains($sql, ' from businesses where ') && str_contains($sql, 'from business_locations');
            })->values();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertCount(2, $queries);
        $driver = DB::getDriverName();
        $prefix = $driver === 'sqlite' ? 'EXPLAIN QUERY PLAN ' : 'EXPLAIN ';
        $evidence = $queries->map(function (array $query) use ($prefix) {
            $plan = DB::select($prefix.$query['query'], $query['bindings']);

            return [
                'ms' => $query['time'],
                'plan' => array_map(fn ($step) => $step->detail ?? [
                    'table' => $step->table, 'access' => $step->type, 'index' => $step->key, 'rows' => $step->rows,
                ], $plan),
            ];
        });
        fwrite(STDERR, "\nCatalog scale $driver $scenario ".json_encode($evidence, JSON_THROW_ON_ERROR)."\n");

        return [$page, $queries->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])))->all()];
    }

    public function test_business_update_retries_do_not_duplicate_posts_or_consume_daily_limit(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'retry-workshop', 'name' => 'Retry Workshop', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Retry Road']);
        $url = 'https://brandonmb.ca/account/businesses/'.$business->id.'/updates';
        $data = ['business_location_id' => $branch->id, 'type' => 'announcement', 'title' => 'Workshop hours', 'body' => 'Open from nine to five.'];
        $this->actingAs($owner)->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'This update was already submitted.');
        $this->assertDatabaseCount('business_updates', 1);
        $this->post($url, array_replace($data, ['body' => 'Open from Nine to five.']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('business_updates', 2);
        $this->travel(2)->minutes();
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, array_replace($data, ['type' => 'promotion']))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($url, array_replace($data, ['title' => 'Weekend hours']))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('business_updates', 5);
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'This update was already submitted.');
        $this->post($url, array_replace($data, ['title' => 'Another announcement']))->assertSessionHasErrors('title');
        $this->assertDatabaseCount('business_updates', 5);
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post($url, $data)->assertNotFound();
        $this->assertDatabaseCount('business_updates', 5);
    }

    public function test_public_directory_update_and_job_pagination_preserves_explicit_provincial_scope(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $local = Location::where('slug', 'brandon')->sole();
        $rural = Location::where('slug', 'elkhorn')->sole();
        for ($i = 1; $i <= 19; $i++) {
            $business = Business::create(['slug' => 'scope-fixture-'.$i, 'name' => sprintf('Scope fixture %02d', $i),
                'category' => 'services', 'status' => 'active']);
            $branch = $business->locations()->create(['location_id' => $i === 19 ? $rural->id : $local->id, 'address' => '1 Test Road']);
            BusinessUpdate::create(['business_location_id' => $branch->id, 'author_id' => $owner->id, 'title' => 'Scope update '.$i,
                'body' => 'A published scope fixture.', 'type' => 'announcement', 'status' => 'approved', 'published_at' => now()]);
            $job = JobPosting::create(['business_location_id' => $branch->id, 'title' => 'Scope job '.$i,
                'description' => 'A published scope fixture.', 'employment_type' => 'full-time', 'workplace' => 'on-site',
                'apply_url' => 'https://example.test/apply', 'closing_on' => today('America/Winnipeg')->addWeek()->toDateString()]);
            $job->forceFill(['status' => 'approved', 'published_at' => now()])->save();
        }
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca' => 19, 'https://brandonmb.ca' => 18] as $host => $total) {
                foreach (['', '&category=services', '&category=health', '&page=2'] as $suffix) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/businesses?q=Scope&location=&sort=newest'.$suffix)->assertOk();
                    $this->assertSame($total, (int) $page->viewData('categoryCounts')->sum());
                    $this->assertSame($suffix === '&category=health' ? 0 : $total, $page->viewData('businesses')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from businesses')));
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'category, count(*) as total') && str_contains($sql, 'from businesses')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->withCookie('canadamb_community', 'brandon');
        foreach (['businesses' => 'businesses', 'business-updates' => 'updates', 'jobs' => 'items'] as $path => $variable) {
            $page = $this->get('https://canadamb.ca/'.$path.'?q=Scope&location=&unused=1')->assertOk();
            $paginator = $page->viewData($variable);
            $this->assertSame(19, $paginator->total());
            $next = $paginator->nextPageUrl();
            $this->assertStringContainsString('location=', $next);
            $this->assertStringNotContainsString('unused=', $next);
            $second = $this->get($next)->assertOk()->viewData($variable);
            $this->assertSame(19, $second->total());
            $this->assertSame(1, $second->count());
            $this->assertSame(18, $this->get('https://brandonmb.ca/'.$path.'?q=Scope&location=')->assertOk()->viewData($variable)->total());
            if ($path !== 'jobs') {
                $label = $path === 'businesses' ? 'businesses' : 'updates';
                $emptyPage = $this->get('https://canadamb.ca/'.$path.'?q=Scope&location=&page=3&unused=1')
                    ->assertOk()->assertSee('No '.$label.' on this page')->assertSee('First page of '.$label);
                $first = $emptyPage->viewData($variable)->url(1);
                $emptyPage->assertSee($first);
                $this->assertStringContainsString('location=', $first);
                $this->assertStringNotContainsString('unused=', $first);
                $this->assertSame(19, $this->get($first)->assertOk()->viewData($variable)->total());
                $this->get('https://brandonmb.ca/'.$path.'?q=Scope&location=elkhorn&page=3')->assertOk()
                    ->assertSee('First page of '.$label);
            }
        }
        $this->get('https://canadamb.ca/businesses?location=winnipeg')->assertOk()
            ->assertSee('Discover local businesses')->assertDontSee('No matching businesses.');
    }

    public function test_dashboard_includes_pending_admin_submissions(): void
    {
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $other = User::factory()->withLaunchTerms()->create();
        foreach ([$admin, $other] as $owner) {
            $business = Business::create(['slug' => 'review-count-'.$owner->id, 'name' => 'Review Count '.$owner->id, 'category' => 'services', 'status' => 'pending']);
            $business->members()->attach($owner->id, ['role' => 'owner']);
            $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => $owner->id.' Review Road']);
            BusinessUpdate::create(['business_location_id' => $branch->id, 'author_id' => $owner->id, 'title' => 'Review count update', 'body' => 'A pending update for review.', 'type' => 'announcement']);
        }
        $this->actingAs($admin)->get('https://canadamb.ca/admin')->assertOk()->assertViewHas('queues', function ($queues) {
            $counts = collect($queues)->pluck('count', 'label');

            $totals = collect($queues)->pluck('total', 'label');

            return $counts['Business profiles'] === 2 && $counts['Business updates'] === 2 && $totals['Business profiles'] === 2 && $totals['Business updates'] === 2;
        });
        $this->get('https://canadamb.ca/admin?review_type=business-profiles')->assertOk()
            ->assertViewHas('inbox', fn ($items) => $items->total() === 2 && $items->first()['kind'] === 'business-profiles')
            ->assertSee('Pending reviews')->assertSee('Business profiles')->assertSee('Business updates');
        $this->get('https://canadamb.ca/admin?queue=invalid')->assertSessionHasErrors('queue');
        $own = Business::where('slug', 'review-count-'.$admin->id)->sole();
        $foreign = Business::where('slug', 'review-count-'.$other->id)->sole();
        $review = 'https://canadamb.ca/admin/business-review';
        $this->get($review.'?kind=profiles&reference='.$own->id)->assertOk()->assertViewHas('businesses', fn ($items) => $items->total() === 1);
        $this->get($review.'?kind=profiles&reference='.$foreign->id)->assertOk()->assertViewHas('businesses', fn ($items) => $items->total() === 1);
        $ownUpdate = BusinessUpdate::where('author_id', $admin->id)->sole();
        $this->get($review.'?kind=updates&reference='.$ownUpdate->id)->assertOk()->assertViewHas('updates', fn ($items) => $items->total() === 1);
    }

    public function test_individual_business_update_deletion_is_versioned_and_role_scoped(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $editor = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'batch-updates', 'name' => 'Batch Updates', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->members()->attach($editor->id, ['role' => 'editor']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '10 Update Road']);
        $other = $business->locations()->create(['location_id' => Location::where('slug', 'elkhorn')->sole()->id, 'address' => '20 Update Road']);
        $records = collect();
        foreach ([[$branch, $owner], [$branch, $editor], [$other, $owner]] as [$place, $author]) {
            $records->push(BusinessUpdate::create(['business_location_id' => $place->id, 'author_id' => $author->id,
                'title' => 'Update fixture '.$author->id.' '.$place->id, 'body' => 'A sample update.', 'type' => 'announcement', 'status' => 'approved', 'published_at' => now()]));
        }
        $base = 'https://brandonmb.ca/account/businesses/'.$business->id.'/updates';
        $url = $base.'/'.$records[0]->id.'/withdraw';
        $data = ['version' => $records[0]->fresh()->reviewVersion()];
        $this->actingAs($editor)->post($url, $data)->assertNotFound();
        $this->actingAs($owner)->get($base.'?type=announcement&branch='.$branch->id)->assertOk()
            ->assertSee('2 matching updates')->assertSee('Delete update?')->assertDontSee('withdraw-selected', false)
            ->assertSee('2 active filters')->assertSee('name="return_filters[type]" value="announcement"', false);
        $this->post($base.'/withdraw-selected')->assertNotFound();
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca' => 3, 'https://brandonmb.ca' => 2] as $host => $total) {
                foreach (['' => $total, '?status=approved' => $total, '?status=pending' => 0, '?q=unmatched' => 0,
                    '?branch='.$branch->id.'&type=announcement&sort=oldest' => 2, '?page=2' => $total] as $suffix => $expected) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/account/businesses/'.$business->id.'/updates'.$suffix)->assertOk();
                    $this->assertSame($expected, $page->viewData('updates')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from business_updates')));
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'status, count(*) as total') && str_contains($sql, 'from business_updates')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->postJson($base.'/'.$records[2]->id.'/withdraw', ['version' => $records[2]->fresh()->reviewVersion()])
            ->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->post($url, ['version' => str_repeat('0', 64)])->assertConflict();
        $this->assertSame('approved', $records[0]->fresh()->status);
        $this->postJson($url, $data + ['return_filters' => ['status' => 'invalid']])->assertUnprocessable();
        $this->post($url, $data + ['return_filters' => ['status' => 'approved', 'q' => '0', 'type' => 'announcement', 'branch' => $branch->id, 'redirect' => 'https://example.test']])
            ->assertRedirect('/account/businesses/'.$business->id.'/updates?status=approved&q=0&type=announcement&branch='.$branch->id.'#business-update-results')
            ->assertSessionHas('status', 'Update deleted.');
        $this->assertSame('withdrawn', $records[0]->fresh()->status);
        $this->assertNull($records[0]->fresh()->published_at);
        $this->assertSame('approved', $records[1]->fresh()->status);
        $this->assertSame('approved', $records[2]->fresh()->status);
    }

    public function test_approved_business_updates_explain_closed_branch_visibility_in_both_management_views(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'visibility-fixture', 'name' => 'Visibility Fixture', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '10 Visibility Road']);
        $update = BusinessUpdate::create(['business_location_id' => $branch->id, 'author_id' => $owner->id,
            'title' => 'Visibility fixture announcement', 'body' => 'A public business announcement.', 'type' => 'announcement', 'status' => 'approved', 'published_at' => now()]);
        $base = 'https://brandonmb.ca';
        $dashboard = $base.'/account/businesses/'.$business->id;
        $manage = $dashboard.'/updates?reference='.$update->id;
        $this->actingAs($owner)->get($dashboard)->assertOk()->assertSee('Your profile is public on this portal.')
            ->assertSee('Published on this portal.')->assertSee('href="/account/businesses/'.$business->id.'/updates?reference='.$update->id.'"', false);
        $this->get($manage)->assertOk()->assertSee('Published on this portal.')->assertSee('View public business profile');
        $this->get($base.'/business-updates')->assertOk()->assertSee($update->title);

        $branch->update(['location_status' => 'closed']);
        $this->get($dashboard)->assertOk()->assertSee('Your profile is approved but has no open branches on this portal.')
            ->assertSee('Hidden because this branch is closed.')->assertDontSee('Published on this portal.');
        $this->get($manage)->assertOk()->assertSee('Hidden because this branch is closed.')
            ->assertDontSee('View public business profile')->assertDontSee('Edit and submit for review')->assertSee('Delete update?');
        $this->get($base.'/business-updates')->assertOk()->assertDontSee($update->title);
        $this->get('https://canadamb.ca/business-updates')->assertOk()->assertDontSee($update->title);
        $this->assertSame('approved', $update->fresh()->status);
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get($manage)->assertNotFound();
    }

    public function test_pending_business_update_requires_current_eligible_author_for_approval(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $editor = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $business = Business::create(['slug' => 'revoked-update', 'name' => 'Revoked Update', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->members()->attach($editor->id, ['role' => 'editor']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Review Road']);
        $update = BusinessUpdate::create(['business_location_id' => $branch->id, 'author_id' => $editor->id, 'type' => 'announcement',
            'title' => 'Pending business update', 'body' => 'A pending business announcement.', 'status' => 'pending'])->fresh();
        $url = 'https://canadamb.ca/admin/business-updates/'.$update->id;
        $decision = ['decision' => 'approved', 'notes' => 'Independent review completed.', 'version' => $update->reviewVersion()];
        $editor->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($reviewer)->post($url, $decision)->assertConflict();
        $editor->forceFill(['email_verified_at' => now()])->save();
        $business->members()->detach($editor->id);
        $this->post($url, $decision)->assertConflict();
        $this->assertSame('pending', $update->fresh()->status);
        $this->assertNull($update->fresh()->published_at);
        $this->post($url, array_replace($decision, ['decision' => 'rejected']))->assertRedirect();
        $this->assertSame('rejected', $update->fresh()->status);
    }

    public function test_business_team_permissions_are_owner_controlled_and_revocable(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $member = User::factory()->withLaunchTerms()->create();
        $stranger = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'team-test', 'name' => 'Team Test', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Team Road']);
        $path = 'https://canadamb.ca/account/businesses/'.$business->id.'/team';
        $grant = ['email' => $member->email, 'role' => 'editor', 'consent' => '1'];
        $this->actingAs($stranger)->get($path)->assertNotFound();
        $this->post($path, $grant)->assertNotFound();
        $this->actingAs($owner)->post($path, array_replace($grant, ['role' => 'owner']))->assertSessionHasErrors('role');
        $this->post($path, $grant)->assertRedirect()->assertSessionHasNoErrors();
        $this->get($path)->assertOk()->assertSee($member->name)->assertDontSee($member->email);
        $this->actingAs($member)->get($path)->assertOk()->assertDontSee('Grant access')
            ->assertSee('business-management-navigation')
            ->assertSee('href="/account/businesses/'.$business->id.'/updates"', false)
            ->assertDontSee('href="/account/businesses/'.$business->id.'/jobs"', false);
        $this->get('https://canadamb.ca/account/businesses/'.$business->id.'/jobs')->assertNotFound();
        $this->put($path.'/'.$member->id, ['role' => 'manager'])->assertNotFound();
        $this->actingAs($owner)->put($path.'/'.$member->id, ['role' => 'manager'])->assertSessionHasErrors('expected_role');
        $this->put($path.'/'.$member->id, ['role' => 'manager', 'expected_role' => 'editor'])->assertRedirect()->assertSessionHasNoErrors();
        $this->delete($path.'/'.$owner->id)->assertNotFound();
        $this->actingAs($member)->get('https://canadamb.ca/account/businesses/'.$business->id.'/jobs')->assertOk();
        $this->actingAs($owner)->delete($path.'/'.$member->id)->assertSessionHasErrors('expected_role');
        $this->delete($path.'/'.$member->id, ['expected_role' => 'manager'])->assertRedirect();
        $this->actingAs($member)->get($path)->assertNotFound();
        $this->put('https://canadamb.ca/account/businesses/'.$business->id, ['description' => 'Unauthorized change'])->assertNotFound();
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.member-removed', 'actor_id' => $owner->id]);
        $this->assertDatabaseCount('business_memberships', 1);
        $this->get('https://canadamb.ca/admin/business-ownership')->assertForbidden();
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']))->get('https://canadamb.ca/admin/business-ownership?q=Team&ownership=claimed')->assertOk()->assertSee('Team Test')->assertSee($owner->name)->assertDontSee($owner->email);
        $this->get('https://canadamb.ca/admin/business-ownership?q=Team&ownership=unclaimed')->assertOk()->assertSee('No matching businesses.');
        $this->get('https://canadamb.ca/admin/business-ownership?member='.$owner->id.'&status=active')->assertOk()->assertSee('Team Test')->assertDontSee($owner->email);
        $this->get('https://canadamb.ca/admin/business-ownership?member='.$owner->id.'&ownership=ambiguous')->assertOk()->assertSee('No matching businesses.');
        $business->members()->attach($stranger->id, ['role' => 'owner']);
        $this->get('https://canadamb.ca/admin/business-ownership?reference='.$business->id.'&ownership=ambiguous')->assertOk()->assertSee('Multiple owner records.');
        $business->members()->detach($stranger->id);
    }

    public function test_team_members_can_leave_but_owners_cannot_and_stale_role_changes_are_rejected(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $editor = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'leave-team', 'name' => 'Leave Team', 'category' => 'services', 'status' => 'active']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->members()->attach($editor->id, ['role' => 'editor']);
        $url = 'https://canadamb.ca/account/businesses/'.$business->id.'/team';
        $this->actingAs($owner)->put($url.'/'.$editor->id, ['role' => 'editor', 'expected_role' => 'editor'])->assertRedirect();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'business.member-role-changed']);
        $this->put($url.'/'.$editor->id, ['role' => 'manager', 'expected_role' => 'editor'])->assertRedirect();
        $this->delete($url.'/'.$editor->id, ['expected_role' => 'editor'])->assertSessionHasErrors('expected_role');
        $this->post($url.'/leave', [])->assertNotFound();
        $this->post($url.'/leave', ['expected_role' => 'manager', 'confirm_leave' => '1'])->assertNotFound();
        $this->actingAs($editor)->get($url)->assertOk()->assertSee('Leave business team');
        $this->post($url.'/leave', ['expected_role' => 'editor', 'confirm_leave' => '1'])->assertSessionHasErrors('expected_role');
        $this->post($url.'/leave', ['expected_role' => 'manager'])->assertSessionHasErrors('confirm_leave');
        $this->post($url.'/leave', ['expected_role' => 'manager', 'confirm_leave' => '1'])->assertRedirect('/account/businesses');
        $this->get($url)->assertNotFound();
        $this->assertDatabaseCount('business_memberships', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.member-left', 'actor_id' => $editor->id]);
    }

    public function test_business_profile_editor_preserves_concurrent_changes_and_audits_real_edits(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $editor = User::factory()->withLaunchTerms()->create();
        $business = Business::create(['slug' => 'concurrent-profile', 'name' => 'Concurrent Profile', 'category' => 'services', 'status' => 'active', 'description' => 'Original profile']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $business->members()->attach($editor->id, ['role' => 'editor']);
        $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Test Road']);
        $url = 'https://canadamb.ca/account/businesses/'.$business->id;
        $version = $business->profileVersion();
        $this->actingAs($owner)->get($url)->assertOk()->assertSee($version);
        $this->put($url, ['description' => 'Missing version'])->assertSessionHasErrors('version');
        $this->assertSame('Original profile', $business->fresh()->description);
        $this->put($url, ['description' => 'Original profile', 'version' => $version])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'business.profile-updated']);
        $this->actingAs($editor)->put($url, ['description' => 'Editor changed profile', 'version' => $version])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($owner)->put($url, ['description' => 'Stale owner edit', 'version' => $version])->assertSessionHasErrors('version');
        $this->assertSame('Editor changed profile', $business->fresh()->description);
        $this->assertDatabaseHas('audit_logs', ['action' => 'business.profile-updated', 'actor_id' => $editor->id]);
    }

    public function test_pending_business_review_is_versioned_and_searchable_by_community(): void
    {
        $owner = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $business = Business::create(['slug' => 'pending-repair', 'name' => 'Pending Repair', 'category' => 'services', 'status' => 'pending', 'description' => 'Original description']);
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Review Road']);
        $url = 'https://canadamb.ca/admin/business-review';
        $version = $business->profileVersion();
        $this->actingAs($admin)->get($url.'?q=Repair&location='.$branch->location_id)->assertOk()->assertSee('Pending Repair')->assertSee($version);
        $this->get($url.'?location='.Location::where('slug', 'winnipeg')->sole()->id)->assertOk()->assertDontSee('Pending Repair');
        $business->update(['description' => 'Revised description']);
        $decision = ['decision' => 'approved', 'notes' => 'Independent profile review completed.'];
        $this->post($url.'/'.$business->id, $decision)->assertSessionHasErrors('version');
        $this->post($url.'/'.$business->id, $decision + ['version' => $version])->assertConflict();
        $this->post($url.'/'.$business->id, ['version' => $version])->assertConflict();
        $this->assertSame('pending', $business->fresh()->status);
        $input = $decision + ['version' => $business->fresh()->profileVersion()];
        $this->post($url.'/'.$business->id, $input + ['return_filters' => ['location' => 'invalid']])->assertSessionHasErrors('return_filters.location');
        $this->assertSame('pending', $business->fresh()->status);
        $this->get($url.'?q=Repair&updates_page=2')->assertOk()->assertSee('name="return_filters[updates_page]" value="2"', false);
        $this->get($url.'?kind=profiles&reference='.$business->id)->assertOk()->assertSee('Business #'.$business->id)
            ->assertSee('name="return_filters[reference]" value="'.$business->id.'"', false)
            ->assertViewHas('businesses', fn ($items) => $items->total() === 1)
            ->assertViewHas('updates', fn ($items) => $items->total() === 0)->assertViewHas('imports', fn ($items) => $items->total() === 0);
        $this->getJson($url.'?reference='.$business->id)->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson($url.'/'.$business->id, $input + ['return_filters' => ['reference' => $business->id]])->assertUnprocessable()->assertJsonValidationErrors('return_filters.kind');
        $this->post($url.'/'.$business->id, $input + ['return_filters' => ['q' => '0', 'page' => '2', 'updates_page' => '2', 'redirect' => 'https://example.com']])
            ->assertRedirect('/admin/business-review?q=0&updates_page=2#profiles');
        $this->get($url.'?history=completed&q=Repair')->assertOk()->assertSee('Pending Repair')->assertSee('Remove from public view')->assertSee('action="/admin/business-review/'.$business->id.'"', false);
        $this->get($url.'?history=completed&kind=profiles&reference='.$business->id)->assertOk()->assertViewHas('businesses', fn ($items) => $items->total() === 1);
        $this->actingAs($owner)->get($url.'?history=completed&kind=profiles&reference='.$business->id)->assertForbidden();
    }

    public function test_import_preview_and_explicit_branch_grouping_do_not_merge_unrelated_profiles(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-group-');
        $options = ['file' => $file, '--source' => 'QA grouped source', '--license' => 'Test fixture', '--url' => 'https://example.test', '--pending' => true];
        try {
            file_put_contents($file, "external_key,name,category,location,address,website,business_key\nb-1,Example Repair,services,brandon,123 Test Street,https://example.test,g-1\nb-2,Example Repair,services,elkhorn,456 Test Road,https://example.test,g-1\nb-3,Example Repair,services,brandon,999 Other Road,https://independent.example.test,g-2\n");
            $this->artisan('businesses:import', $options + ['--dry-run' => true])->assertSuccessful();
            $this->assertDatabaseCount('businesses', 0);
            $this->assertDatabaseCount('business_sources', 0);
            $this->assertDatabaseCount('business_import_runs', 0);
            $this->artisan('businesses:import', $options)->assertSuccessful();
            $this->artisan('businesses:import', $options)->assertSuccessful();
            $this->assertDatabaseCount('businesses', 2);
            $this->assertDatabaseCount('business_locations', 3);
            $this->assertSame(1, Business::has('locations', '=', 2)->count());
            $this->get('https://canadamb.ca/businesses')->assertOk()->assertDontSee('Example Repair');
            $business = Business::has('locations', '=', 2)->sole();
            $version = $business->profileVersion();
            file_put_contents($file, "external_key,name,category,location,address,website,business_key\nb-1,Example Repair,services,brandon,123 Test Street,https://example.test,g-1\nb-2,Example Repair,services,elkhorn,456 Test Road,https://example.test,g-2\n");
            $this->artisan('businesses:import', $options)->assertFailed();
            $this->assertDatabaseCount('business_locations', 3);
            file_put_contents($file, "external_key,name,category,location,address,website,business_key\nb-1,Example Repair,services,brandon,123 Test Street,https://example.test,g-1\nb-4,Example Repair,services,elkhorn,555 New Road,https://example.test,g-1\n");
            $this->artisan('businesses:import', $options)->assertSuccessful();
            $this->assertNotSame($version, $business->fresh()->profileVersion());
            $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']))->post('https://canadamb.ca/admin/business-review/'.$business->id, ['version' => $version, 'decision' => 'approved', 'notes' => 'Independent source review.'])->assertConflict();
            $business->members()->attach(User::factory()->withLaunchTerms()->create()->id, ['role' => 'owner']);
            $this->artisan('businesses:import', $options)->assertFailed();
            $this->assertDatabaseCount('business_locations', 4);
        } finally {
            unlink($file);
        }
    }

    public function test_business_import_rejects_reused_keys_empty_and_invalid_rows_without_partial_writes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-import-conflict-');
        $options = ['file' => $file, '--source' => 'QA conflicting source', '--license' => 'Test fixture', '--url' => 'https://example.test', '--pending' => true];
        $header = "external_key,name,category,location,address,website\n";
        try {
            file_put_contents($file, "\xEF\xBB\xBF".$header."key-1,Example Repair,services,brandon,123 Test Street,https://example.test\n");
            $this->artisan('businesses:import', $options)->assertSuccessful();
            $branch = Business::sole()->locations()->sole();
            file_put_contents($file, $header."key-1,Example Repair,services,brandon,123 Test St.,https://example.test\n");
            $this->artisan('businesses:import', $options)->expectsOutput('Created 0 branches. Skipped 1 duplicates.')->assertSuccessful();
            $runCount = DB::table('business_import_runs')->count();
            file_put_contents($file, $header."key-2,New Repair,services,elkhorn,456 Test Road,https://example.test\nkey-1,Example Repair,services,elkhorn,789 Different Road,https://example.test\n");
            $this->artisan('businesses:import', $options + ['--dry-run' => true])->assertFailed();
            $this->assertDatabaseCount('business_import_runs', $runCount);
            $this->artisan('businesses:import', $options)->assertFailed();
            $this->assertDatabaseCount('businesses', 1);
            $this->assertSame('123 Test Street', $branch->fresh()->address);
            file_put_contents($file, $header);
            $this->artisan('businesses:import', $options + ['--dry-run' => true])->assertFailed();
            file_put_contents($file, $header."key-3,Invalid\xFF,services,brandon,1 Test Road,https://example.test\n");
            $this->artisan('businesses:import', $options + ['--dry-run' => true])->assertFailed();
            $this->assertDatabaseCount('business_locations', 1);
        } finally {
            unlink($file);
        }
    }

    public function test_business_import_rehearses_all_requested_communities_without_editing_claimed_profiles(): void
    {
        $places = [
            'winnipeg' => 'Winnipeg', 'brandon' => 'Brandon', 'steinbach' => 'Steinbach',
            'thompson' => 'Thompson', 'portage-la-prairie' => 'Portage la Prairie', 'selkirk' => 'Selkirk',
            'winkler' => 'Winkler', 'morden' => 'Morden', 'dauphin' => 'Dauphin', 'the-pas' => 'The Pas',
            'flin-flon' => 'Flin Flon', 'virden' => 'Virden', 'elkhorn' => 'Elkhorn',
        ];
        $brandon = Location::where('slug', 'brandon')->sole();
        $owner = User::factory()->create();
        $claimed = Business::create([
            'slug' => 'claimed-brandon-import-fixture', 'name' => 'Brandon Import Fixture', 'category' => 'services',
            'description' => 'Independently managed public profile.', 'website' => 'https://owner.example.test', 'status' => 'active',
        ]);
        $claimed->members()->attach($owner->id, ['role' => 'owner']);
        $branch = $claimed->locations()->create([
            'location_id' => $brandon->id, 'address' => '100 Fixture Road',
            'address_key' => BusinessDirectory::addressKey($claimed->name, '100 Fixture Road'),
        ]);
        $file = tempnam(sys_get_temp_dir(), 'canadamb-coverage-');
        $options = ['file' => $file, '--source' => 'Synthetic Manitoba import coverage', '--license' => 'Test fixture',
            '--url' => 'https://import.example.test', '--pending' => true];
        $csv = "external_key,name,category,location,address,website\n";
        try {
            foreach ($places as $slug => $name) {
                Location::firstOrCreate(['slug' => $slug], [
                    'name' => $name, 'type' => 'locality', 'province' => 'MB',
                    'source_id' => $brandon->source_id, 'selectable' => true,
                ]);
                $website = $slug === 'brandon' ? 'https://other.example.test' : '';
                $csv .= "fixture-$slug,$name Import Fixture,services,$slug,100 Fixture Road,$website\n";
            }
            file_put_contents($file, $csv);
            $this->artisan('businesses:import', $options + ['--dry-run' => true])
                ->expectsOutput('Created 12 branches. Skipped 0 duplicates.')
                ->expectsOutput('Held 1 row for duplicate review.')
                ->expectsOutput('Dry run: no records retained.')->assertSuccessful();
            $this->assertDatabaseCount('businesses', 1);
            $this->assertDatabaseCount('business_sources', 0);
            $this->assertDatabaseCount('business_import_runs', 0);

            $this->artisan('businesses:import', $options)->assertSuccessful();
            $this->artisan('businesses:import', $options)->expectsOutput('Created 0 branches. Skipped 12 duplicates.')->assertSuccessful();
            $this->assertSame(12, Business::where('status', 'pending')->whereDoesntHave('members')->count());
            $this->assertSame('https://owner.example.test', $claimed->fresh()->website);
            $this->assertNull($branch->fresh()->source_id);
            $this->get('https://canadamb.ca/businesses')->assertOk()
                ->assertSee('Brandon Import Fixture')->assertDontSee('Winnipeg Import Fixture');
            $this->get('https://brandonmb.ca/businesses/claimed-brandon-import-fixture')->assertOk()
                ->assertDontSee('Claim your business listing for free');
        } finally {
            unlink($file);
        }
    }

    public function test_import_is_idempotent_and_directory_respects_physical_branch_location(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'canadamb-business-');
        try {
            file_put_contents($file, "external_key,name,category,location,address,website\nb-1,Brandon Bicycle Repair,services,brandon,123 Test Street,https://example.test\nr-1,Elkhorn Farm Repairs,services,elkhorn,456 Test Road,https://elkhorn.example.test\n");
            foreach ([1, 2] as $attempt) {
                $this->artisan('businesses:import', ['file' => $file, '--source' => 'QA licensed input', '--license' => 'Test fixture', '--url' => 'https://example.test'])->assertSuccessful();
            }
        } finally {
            unlink($file);
        }
        $this->assertDatabaseCount('businesses', 2);
        $this->assertDatabaseCount('business_locations', 2);
        $this->assertDatabaseCount('business_import_runs', 2);
        $this->get('https://canadamb.ca/businesses')->assertOk()->assertSee('Brandon Bicycle Repair')->assertSee('Elkhorn Farm Repairs');
        $this->get('https://brandonmb.ca/businesses')->assertOk()->assertSee('Brandon Bicycle Repair')->assertDontSee('Elkhorn Farm Repairs');
        $this->get('https://canadamb.ca/businesses?location=brandon&category=services')->assertOk()
            ->assertDontSee('Browse by category')->assertSee('1 result')->assertSee('Brandon Bicycle Repair')->assertDontSee('Elkhorn Farm Repairs');
        $this->getJson('https://canadamb.ca/businesses?location=not-a-community')->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->get('https://brandonmb.ca/businesses?location=not-a-community')->assertOk()->assertSee('Brandon Bicycle Repair')->assertDontSee('Elkhorn Farm Repairs');
        $this->get('https://canadamb.ca/businesses?q=Repair&category=retail')->assertOk()
            ->assertDontSee('Browse by category')->assertSee('0 results')->assertSee('No matching businesses.');
        $business = Business::where('name', 'Brandon Bicycle Repair')->sole();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $page = $this->get($host.'/businesses/'.$business->slug)->assertOk()
                ->assertSee('<title>Brandon Bicycle Repair in Brandon MB | CanadaMB Businesses</title>', false)
                ->assertSee('<link rel="canonical" href="https://brandonmb.ca/businesses/'.$business->slug.'">', false)
                ->assertSee('Own this business?')
                ->assertSee('Sign in to claim this listing')->assertSee('Own this business?')->assertSee('Visit website')
                ->assertSee('123 Test Street')->assertSee('QA licensed input')
                ->assertDontSee('Email business')->assertDontSee('Message business')->assertDontSee('Verified business ownership');
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $matches));
            $schema = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('LocalBusiness', $schema['@type']);
            $this->assertSame('Brandon', $schema['address']['addressLocality']);
            $this->assertArrayNotHasKey('email', $schema);
            $this->assertArrayNotHasKey('aggregateRating', $schema);
        }
        $this->get('https://brandonmb.ca/sitemap.xml')->assertSee('https://brandonmb.ca/businesses/'.$business->slug);
        $this->get('https://canadamb.ca/sitemap.xml')->assertDontSee('businesses/'.$business->slug);
    }

    public function test_multicommunity_profiles_preserve_local_branches_and_provincial_canonical_profile(): void
    {
        $brandon = Location::where('slug', 'brandon')->sole();
        $rural = Location::where('slug', 'elkhorn')->sole();
        $business = Business::create(['slug' => 'multi-repair', 'name' => 'Multi Repair', 'category' => 'services', 'status' => 'active', 'phone' => '204-555-0123']);
        $business->locations()->create(['location_id' => $brandon->id, 'address' => '1 Brandon Fixture Road']);
        $business->locations()->create(['location_id' => $rural->id, 'address' => '2 Elkhorn Fixture Road']);
        $other = Business::create(['slug' => 'other-repair', 'name' => 'Other Repair', 'category' => 'services', 'status' => 'active', 'website' => 'https://example.test']);
        $other->locations()->create(['location_id' => $brandon->id, 'address' => '3 Fixture Road']);
        $this->get('https://brandonmb.ca/businesses/multi-repair')->assertOk()->assertSee('1 Brandon Fixture Road')->assertDontSee('2 Elkhorn Fixture Road')
            ->assertSee('Showing only branches in this community.')->assertDontSee('<a class="text-link" href="https://canadamb.ca/businesses/multi-repair">', false)
            ->assertSee('<link rel="canonical" href="https://canadamb.ca/businesses/multi-repair">', false);
        $this->get('https://canadamb.ca/businesses/multi-repair')->assertOk()->assertSee('1 Brandon Fixture Road')->assertSee('2 Elkhorn Fixture Road');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $html = $this->get($host.'/businesses/multi-repair')->assertOk()->getContent();
            $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches));
            $schema = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('Organization', $schema['@type']);
            $this->assertSame('https://canadamb.ca/businesses/multi-repair', $schema['url']);
            $this->assertArrayNotHasKey('address', $schema);
            $this->assertSame('204-555-0123', $schema['telephone']);
            $this->assertSame($host === 'https://brandonmb.ca' ? ['Brandon'] : ['Brandon', 'Elkhorn'], array_column($schema['location'], 'addressLocality'));
        }
        $this->get('https://canadamb.ca/sitemap.xml')->assertSee('https://canadamb.ca/businesses/multi-repair');
        $this->get('https://brandonmb.ca/sitemap.xml')->assertDontSee('businesses/multi-repair');
        $this->get('https://brandonmb.ca/businesses')->assertOk()->assertSee('class="more-filters" data-expanded="false"', false);
        $this->get('https://brandonmb.ca/businesses?contact=phone')->assertOk()->assertSee('class="more-filters" data-expanded="true"', false)->assertSee('Multi Repair')->assertDontSee('Other Repair');
        $this->get('https://canadamb.ca/businesses?location=brandon&sort=name-desc')->assertOk()->assertSeeInOrder(['Other Repair', 'Multi Repair']);
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get('https://canadamb.ca/account/businesses/new?location=elkhorn')->assertOk()
            ->assertSee('value="'.$rural->id.'" selected', false);
    }

    public function test_new_business_location_respects_explicit_all_manitoba_browsing(): void
    {
        $place = Location::where('slug', 'brandon')->sole();
        $this->actingAs(User::factory()->withLaunchTerms()->create())->withCookie('canadamb_community', 'brandon')
            ->get('https://canadamb.ca/businesses?location=')->assertOk()
            ->assertSee('href="/account/businesses/new?location="', false);
        $this->get('https://canadamb.ca/account/businesses/new?location=')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location === null)
            ->assertDontSee('value="'.$place->id.'" selected', false);
        $this->get('https://canadamb.ca/account/businesses/new')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location?->id === $place->id);
    }

    public function test_business_profile_update_pages_preserve_browsing_scope_and_branch_visibility(): void
    {
        $business = Business::create(['slug' => 'branch-update-pages', 'name' => 'Branch Update Pages', 'category' => 'services', 'status' => 'active']);
        $owner = User::factory()->withLaunchTerms()->create();
        $business->members()->attach($owner->id, ['role' => 'owner']);
        $brandon = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Local Road']);
        $rural = $business->locations()->create(['location_id' => Location::where('slug', 'elkhorn')->sole()->id, 'address' => '2 Rural Road']);
        for ($i = 1; $i <= 13; $i++) {
            BusinessUpdate::create(['business_location_id' => $brandon->id, 'author_id' => $owner->id,
                'title' => 'Local update fixture '.$i, 'body' => 'A published business update.', 'type' => 'announcement',
                'status' => 'approved', 'published_at' => now()]);
        }
        BusinessUpdate::create(['business_location_id' => $rural->id, 'author_id' => $owner->id,
            'title' => 'Rural branch fixture update', 'body' => 'A published business update.', 'type' => 'announcement',
            'status' => 'approved', 'published_at' => now()]);
        $path = '/businesses/'.$business->slug;
        $this->withCookie('canadamb_community', 'winnipeg')->get('https://canadamb.ca'.$path.'?browse=')
            ->assertOk()->assertSee('Rural branch fixture update')->assertSee('Announcement · Elkhorn')
            ->assertSee('browse=&amp;page=2', false);
        $this->get('https://canadamb.ca'.$path.'?browse=&page=2')->assertOk()
            ->assertSee('Local update fixture 1')->assertSee('href="/businesses?location="', false);
        $this->get('https://brandonmb.ca'.$path)->assertOk()->assertSee('Announcement · Brandon')
            ->assertDontSee('Rural branch fixture update');
    }

    public function test_claim_checks_local_visibility_before_evidence_validation(): void
    {
        $business = Business::create(['slug' => 'remote-claim-fixture', 'name' => 'Remote Claim Fixture', 'category' => 'services', 'status' => 'active']);
        $business->locations()->create(['location_id' => Location::where('slug', 'winnipeg')->sole()->id, 'address' => '1 Fixture Road']);
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post('https://brandonmb.ca/businesses/remote-claim-fixture/claim', [])->assertNotFound();
        $this->post('https://canadamb.ca/businesses/remote-claim-fixture/claim', [])->assertSessionHasErrors(['contact_email', 'evidence']);
        $this->assertDatabaseCount('business_claims', 0);
    }

    public function test_verified_claim_requires_review_and_grants_business_editing_to_the_claimant(): void
    {
        $business = Business::create(['slug' => 'test-repair', 'name' => 'Test Repair', 'category' => 'services', 'status' => 'active']);
        $branch = $business->locations()->create(['location_id' => Location::where('slug', 'brandon')->sole()->id, 'address' => '1 Test Road']);
        $claimant = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($claimant)->post('https://brandonmb.ca/businesses/test-repair/claim', [
            'contact_email' => 'owner@example.test', 'evidence' => 'I can supply the registration document and respond from our business address.',
        ])->assertRedirect();
        $claimId = DB::table('business_claims')->value('id');
        $competitor = User::factory()->withLaunchTerms()->create();
        $this->actingAs($competitor)->post('https://brandonmb.ca/businesses/test-repair/claim', [
            'contact_email' => 'competing@example.test', 'evidence' => 'I have independent evidence for another ownership request.',
        ])->assertRedirect();
        $competing = DB::table('business_claims')->where('user_id', $competitor->id)->value('id');
        $this->post('https://brandonmb.ca/account/business-claims/'.$claimId.'/withdraw')->assertNotFound();
        $this->post('https://brandonmb.ca/account/business-claims/'.$competing.'/withdraw')->assertRedirect();
        $this->assertDatabaseHas('business_claims', ['id' => $competing, 'status' => 'withdrawn']);
        $this->post('https://brandonmb.ca/businesses/test-repair/claim', [
            'contact_email' => 'competing@example.test', 'evidence' => 'I have independent evidence for another ownership request.',
        ])->assertRedirect();
        $this->actingAs($claimant);
        $this->put("https://brandonmb.ca/account/businesses/$business->id", ['description' => 'Repairs bicycles.'])->assertNotFound();
        $this->actingAs($admin)->get('https://canadamb.ca/admin/business-review?kind=claims&reference='.$claimId)
            ->assertRedirect('/admin/business-claims?reference='.$claimId);
        $this->get('https://canadamb.ca/admin/business-claims?reference='.$claimId)->assertOk()
            ->assertSee('href="/businesses/test-repair"', false)->assertSee('Approve')->assertSee('Decline')
            ->assertViewHas('claims', fn ($items) => $items->total() === 1);
        $this->post("https://canadamb.ca/admin/business-claims/$claimId", [
            'decision' => 'approved', 'notes' => 'Matched the registration and confirmed control of contact email.',
            'return_filters' => ['q' => 'Repair', 'claims_page' => '2', 'reference' => $claimId],
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/business-claims?q=Repair&reference='.$claimId);
        $this->assertDatabaseHas('business_memberships', ['business_id' => $business->id, 'user_id' => $claimant->id, 'role' => 'owner']);
        $this->assertDatabaseHas('business_claims', ['user_id' => $competitor->id, 'status' => 'superseded']);
        $this->actingAs($claimant)->put("https://brandonmb.ca/account/businesses/$business->id", [
            'description' => 'Repairs bicycles.', 'public_email' => 'repairs@example.test', 'version' => $business->fresh()->profileVersion(),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get('https://brandonmb.ca/businesses/test-repair')->assertSee('Repairs bicycles.')->assertDontSee('owner@example.test');

        $this->post("https://brandonmb.ca/account/businesses/$business->id/updates", [
            'business_location_id' => $branch->id, 'type' => 'announcement', 'title' => 'Workshop opens Saturday',
            'body' => 'Bring your bike for a tune-up.',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get('https://brandonmb.ca/')->assertSee('Workshop opens Saturday');
        $this->get('https://brandonmb.ca/business-updates?q=Workshop')->assertOk()->assertSee('Workshop opens Saturday');
        $this->get('https://brandonmb.ca/businesses/test-repair')->assertOk()->assertSee('Workshop opens Saturday');
        $this->get('https://canadamb.ca/businesses/test-repair')->assertOk()->assertSee('Workshop opens Saturday');
        $this->get('https://brandonmb.ca/account/businesses')->assertOk()->assertSee('Manage jobs')->assertSee('Test Repair');
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                foreach ([
                    ['', 1, 1, 1, 0],
                    ['?role=editor', 0, 1, 2, 0],
                    ['?q=0', 0, 1, 2, 0],
                    ['?claim_status=approved', 1, 1, 1, 0],
                    ['?claim_status=withdrawn', 1, 0, 1, 0],
                    ['?claim_reference='.$claimId, 1, 1, 1, 1],
                    ['?claim_reference='.$competing, 1, 0, 1, 1],
                    ['?page=2&claims_page=2', 1, 1, 1, 0],
                ] as [$suffix, $profiles, $claims, $profileQueries, $claimQueries]) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/account/businesses'.$suffix)->assertOk();
                    $this->assertSame($profiles, $page->viewData('businesses')->total());
                    $this->assertSame($claims, $page->viewData('claims')->total());
                    $this->assertSame(1, $page->viewData('total'));
                    $this->assertSame(1, (int) $page->viewData('claimCounts')->sum());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount($profileQueries, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from businesses')));
                    $this->assertCount($claimQueries, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from business_claims')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->get('https://brandonmb.ca/account/businesses?q=Repair&role=owner')->assertOk()->assertSee('Manage jobs')->assertSee('1 matching')->assertSee('2 active filters');
        $this->get('https://brandonmb.ca/account/businesses?role=editor')->assertOk()->assertSee('No managed profiles match your filters.')->assertDontSee('Manage jobs');
        $this->get('https://brandonmb.ca/account/businesses?claim_status=withdrawn')->assertOk()->assertSee('No claims match this status.');
        $this->get('https://brandonmb.ca/account/businesses?claim_reference='.$claimId)->assertOk()->assertSee('Reference #'.$claimId);
        $this->get('https://brandonmb.ca/account/businesses?claim_reference='.$competing)->assertOk()->assertDontSee('Reference #'.$competing);
        $this->actingAs($competitor)->get('https://brandonmb.ca/account/businesses?claim_status=withdrawn')->assertOk()->assertSee('Test Repair')->assertDontSee('Manage jobs');
        $this->actingAs($claimant);
        $this->get("https://brandonmb.ca/account/businesses/$business->id")->assertOk()->assertSee('Recent business updates')->assertSee('Workshop opens Saturday');
        $update = DB::table('business_updates')->value('id');
        $this->assertDatabaseHas('business_updates', ['id' => $update, 'status' => 'approved']);
        $this->get('https://brandonmb.ca/')->assertSee('Workshop opens Saturday');
        $this->get('https://canadamb.ca/')->assertSee('Workshop opens Saturday');
        $this->get('https://canadamb.ca/business-updates?location=brandon&type=announcement&q=bike%20Workshop')->assertOk()->assertSee('Workshop opens Saturday');
        $this->get('https://canadamb.ca/business-updates?location=elkhorn&q=Workshop')->assertOk()->assertDontSee('Workshop opens Saturday');
        $this->get('https://brandonmb.ca/business-updates?type=promotion')->assertOk()->assertDontSee('Workshop opens Saturday');
        $this->assertDatabaseCount('business_updates', 1);
        $record = BusinessUpdate::findOrFail($update);
        $version = $record->reviewVersion();
        $manage = "https://brandonmb.ca/account/businesses/$business->id/updates";
        $revision = ['type' => 'announcement', 'title' => 'Workshop opens Sunday', 'body' => 'Updated public workshop hours.', 'version' => $version];
        $this->actingAs($competitor)->put($manage.'/'.$update, $revision)->assertNotFound();
        $this->put($manage.'/'.$update)->assertNotFound();
        $this->post($manage.'/'.$update.'/withdraw')->assertNotFound();
        $this->actingAs($claimant)->get($manage)->assertOk()->assertSee('Workshop opens Saturday');
        $this->get('https://brandonmb.ca/account/businesses')->assertOk()->assertSee('href="/account/businesses/'.$business->id.'/updates"', false);
        $this->get($manage.'?q=Workshop&status=pending')->assertOk()->assertDontSee('Workshop opens Saturday')
            ->assertViewHas('counts', fn ($counts) => (int) $counts->get('approved') === 1);
        $this->get($manage.'?q=Unmatched')->assertOk()
            ->assertViewHas('counts', fn ($counts) => $counts->isEmpty());
        $this->put($manage.'/'.$update, ['type' => $record->type, 'title' => $record->title, 'body' => $record->body, 'version' => $version])
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', 'No changes. Your update status is unchanged.');
        $this->assertSame('approved', $record->fresh()->status);
        $this->assertSame($version, $record->fresh()->reviewVersion());
        $this->put($manage.'/'.$update, $revision)->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Business update published.');
        $this->get('https://brandonmb.ca/')->assertSee('Workshop opens Sunday')->assertDontSee('Workshop opens Saturday');
        $this->actingAs($admin)->post("https://canadamb.ca/admin/business-updates/$update", ['decision' => 'approved', 'notes' => 'Old approval attempt.', 'version' => $version])->assertConflict();
        $this->post("https://canadamb.ca/admin/business-updates/$update", ['version' => $version])->assertConflict();
        $this->get('https://brandonmb.ca/')->assertSee('Workshop opens Sunday');
        $this->actingAs($claimant)->post($manage.'/'.$update.'/withdraw', ['version' => $record->fresh()->reviewVersion()])->assertRedirect();
        $this->get('https://brandonmb.ca/')->assertDontSee('Workshop opens Sunday');
        $this->get($manage.'?status=withdrawn')->assertSee('Workshop opens Sunday');
    }
}
