<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use App\Support\CommunitySuggestions;
use App\Support\CustomCommunities;
use App\Support\RetentionInventory;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommunitySuggestionsTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:rollback', ['--path' => 'database/review-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_known_names_resolve_and_unknown_names_group_by_distinct_member(): void
    {
        $first = User::factory()->withLaunchTerms()->create();
        $second = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $this->assertSame(['location_id' => $brandon->id, 'suggestion_id' => null], CommunitySuggestions::submit($first, '  bRaNdOn  '));
        $this->assertDatabaseCount('community_suggestions', 0);
        $a = CommunitySuggestions::submit($first, 'Fixture  Rural');
        $this->assertSame($a, CommunitySuggestions::submit($first, 'fixture rural'));
        $this->assertSame($a, CommunitySuggestions::submit($second, 'FIXTURE RURAL'));
        CommunitySuggestions::submit($first, 'Another fixture');
        $this->assertDatabaseCount('community_suggestions', 2);
        $this->assertDatabaseCount('community_suggestion_members', 3);
        $this->assertDatabaseMissing('locations', ['name' => 'Fixture Rural']);
        $rank = CommunitySuggestions::ranked()->get();
        $this->assertSame('Fixture Rural', $rank[0]->name);
        $this->assertSame(2, (int) $rank[0]->request_count);
        $this->assertSame(1, (int) $rank[1]->request_count);
        $second->forceFill(['email_verified_at' => null])->save();
        $this->assertSame(1, (int) CommunitySuggestions::ranked()->first()->request_count);
    }

    public function test_large_catalog_lookup_batches_exact_names_and_checks_ambiguity(): void
    {
        $source = Location::where('slug', 'brandon')->sole()->source_id;
        for ($start = 0; $start < 1200; $start += 100) {
            $places = [];
            foreach (range($start, $start + 99) as $index) {
                $places[] = ['source_id' => $source, 'slug' => 'scale-community-'.$index,
                    'name' => 'Synthetic Community '.$index, 'type' => 'town'];
            }
            DB::table('locations')->insert($places);
        }
        $fixture = ['source_id' => $source, 'type' => 'town'];
        Location::create($fixture + ['name' => 'Lac Etoile', 'slug' => 'scale-unaccented']);
        Location::create($fixture + ['name' => 'Lac Étoile', 'slug' => 'scale-other-province', 'province' => 'SK']);
        Location::create($fixture + ['name' => 'Lac Étoile', 'slug' => 'scale-hidden', 'selectable' => false]);
        $canonical = Location::create($fixture + ['name' => 'Lac  Étoile', 'slug' => 'scale-canonical']);
        $member = User::factory()->withLaunchTerms()->create();

        DB::enableQueryLog();
        DB::flushQueryLog();
        try {
            $this->assertSame($canonical->id, CustomCommunities::useName($member, '  LAC étoile  ')->id);
            $scans = collect(DB::getQueryLog())->map(function (array $query) {
                $query['sql'] = strtolower(str_replace(['"', chr(96)], '', $query['query']));

                return $query;
            })->filter(fn (array $query) => str_starts_with($query['sql'], 'select id, name from locations where '))->values();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertGreaterThanOrEqual(5, $scans->count());
        $this->assertTrue($scans->every(fn (array $scan) => str_ends_with($scan['sql'], 'limit 250')));
        $this->assertTrue($scans->skip(1)->every(fn (array $scan) => str_contains($scan['sql'], 'id > ?')));
        fwrite(STDERR, sprintf("\nCatalog scale %s canonical-name %d batches %.2f ms SQL\n",
            DB::getDriverName(), $scans->count(), $scans->sum('time')));
        $this->assertSame(['location_id' => $canonical->id, 'suggestion_id' => null], CommunitySuggestions::submit($member, 'Lac Étoile'));

        Location::create($fixture + ['name' => 'lac étoile', 'slug' => 'scale-duplicate']);
        $this->assertCount(2, CommunitySuggestions::matches('Lac Étoile'));
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('More than one community has this name.');
        CustomCommunities::useName($member, 'Lac Étoile');
    }

    public function test_ambiguous_names_and_invalid_input_do_not_create_suggestions(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        Location::create(['name' => 'Brandon', 'slug' => 'brandon-fixture', 'type' => 'locality',
            'province' => 'MB', 'selectable' => true, 'source_id' => $brandon->source_id]);
        foreach (['Brandon', [], '12345', '<script>', "bad\nname", str_repeat('x', 151)] as $value) {
            try {
                CommunitySuggestions::submit($member, $value);
                $this->fail('Invalid or ambiguous name accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('custom_community', $exception->errors());
            }
        }
        $this->assertDatabaseCount('community_suggestions', 0);
        $this->assertDatabaseCount('community_suggestion_members', 0);
    }

    public function test_admin_can_promote_a_hidden_location_without_changing_its_identity(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $place = CustomCommunities::useName($member, '  rEVIEW fixture  ');
        $this->assertSame('Review Fixture', $place->name);
        $this->assertFalse((bool) $place->selectable);
        $this->assertSame($place->id, CustomCommunities::useName($member, 'REVIEW FIXTURE')->id);
        $this->assertDatabaseCount('community_suggestion_members', 1);
        $id = DB::table('community_suggestions')->where('location_id', $place->id)->value('id');
        $url = 'https://canadamb.ca/admin/community-suggestions';
        $this->actingAs($admin)->get($url)->assertNotFound();
        config(['network.community_suggestions' => true]);
        $this->actingAs($member)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Review Fixture')->assertDontSee($member->email);
        $this->get('https://brandonmb.ca/admin/community-suggestions')->assertNotFound();
        $this->postJson($url.'/'.$id, ['action' => 'reject'])->assertUnprocessable();
        $this->get($url.'?q=review&reference='.$id)->assertOk()->assertSee('1 matching custom communities')->assertSee('name="return_filters[reference]" value="'.$id.'"', false);
        $this->get($url.'?q=nonexistent')->assertOk()->assertSee('0 matching custom communities')->assertDontSee('Review Fixture');
        $this->postJson($url.'/'.$id, ['action' => 'add', 'return_filters' => ['page' => 0]])->assertUnprocessable()->assertJsonValidationErrors('return_filters.page');
        $this->post($url.'/'.$id, ['action' => 'add', 'return_filters' => ['q' => 'review', 'reference' => $id, 'page' => 2, 'redirect' => 'https://example.test']])->assertRedirect('/admin/community-suggestions?q=review&reference='.$id.'&page=2')->assertSessionHasNoErrors();
        $this->assertTrue((bool) $place->fresh()->selectable);
        $this->assertSame($place->id, CustomCommunities::useName($member, 'review fixture')->id);
        $this->assertDatabaseHas('community_suggestions', ['id' => $id, 'location_id' => $place->id, 'status' => 'approved']);
        $this->post($url.'/'.$id, ['action' => 'add'])->assertStatus(409);
        $this->assertDatabaseHas('audit_logs', ['action' => 'community-suggestion.promoted', 'actor_id' => $admin->id]);
    }

    public function test_distinct_member_ranking_does_not_require_location_verification(): void
    {
        $first = User::factory()->withLaunchTerms()->create();
        $second = User::factory()->withLaunchTerms()->create(['email_verified_at' => null]);
        $place = CustomCommunities::useName($first, 'ranking fixture');
        CustomCommunities::useName($first, 'RANKING FIXTURE');
        CustomCommunities::useName($second, 'Ranking Fixture');
        $this->assertSame(2, (int) CustomCommunities::ranked()->first()->request_count);
        $this->assertFalse((bool) $place->fresh()->selectable);
        $this->assertSame($place->id, CustomCommunities::lookup('ranking fixture')->id);
    }

    public function test_custom_preference_and_public_filters_use_hidden_location(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $url = 'https://canadamb.ca/communities';
        $data = ['location' => 'other-rural', 'custom_community' => 'rural preference fixture'];
        $this->actingAs($member)->get($url)->assertOk()->assertDontSee('Other / Custom');
        $this->post($url.'/preference', $data)->assertForbidden();
        config(['network.community_suggestions' => true]);
        $this->get($url)->assertOk()->assertSee('Other / Custom');
        $this->post($url.'/preference', ['location' => 'other-rural'])->assertSessionHasErrors('custom_community');
        $this->post($url.'/preference', array_replace($data, ['custom_community' => '  bRaNdOn  ']))->assertRedirect('/?location=brandon');
        $response = $this->post($url.'/preference', $data);
        $place = Location::where('name', 'Rural Preference Fixture')->sole();
        $response->assertRedirect('/?location='.$place->slug)->assertSessionHasNoErrors();
        $this->assertFalse((bool) $place->selectable);
        $this->assertDatabaseCount('community_suggestion_members', 1);
        $this->withCookie('canadamb_community', 'winnipeg')->get($url.'?browse='.$place->slug)->assertOk()
            ->assertSee('value="other-rural" selected', false)->assertSee('value="Rural Preference Fixture"', false)
            ->assertSee('Saved location: Winnipeg')->assertCookieMissing('canadamb_community');
        $this->assertDatabaseCount('community_suggestion_members', 1);
        foreach (['marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news'] as $path) {
            $value = $path === 'jobs' ? 'place:'.$place->slug : $place->slug;
            $query = http_build_query(['location' => 'other-rural', 'custom_community' => 'RURAL preference fixture'], '', '&', PHP_QUERY_RFC3986);
            $this->get('https://canadamb.ca/'.$path.'?'.$query)->assertRedirect('/'.$path.'?'.http_build_query(['location' => $value], '', '&', PHP_QUERY_RFC3986));
            $this->get('https://canadamb.ca/'.$path.'?'.http_build_query(['location' => $value]))->assertOk();
        }
        $this->get('https://canadamb.ca/news?location=other-rural&custom_community=Unknown+unused+fixture')
            ->assertRedirect('/news?location=')->assertSessionHasErrors('custom_community');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get('https://canadamb.ca/news?location=')->assertOk()->assertSee('Unknown unused fixture')->assertSee('No matching community.');
        $this->getJson('https://canadamb.ca/news?location=other-rural&custom_community=Unknown+unused+fixture')->assertUnprocessable();
        $this->assertDatabaseMissing('locations', ['name' => 'Unknown Unused Fixture']);
        $this->post('https://brandonmb.ca/communities/preference', $data)->assertNotFound();
    }

    public function test_invalid_html_filters_recover_on_the_same_page_without_asset_redirects(): void
    {
        config(['network.community_suggestions' => true]);
        $main = 'https://canadamb.ca';
        foreach (['marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news'] as $path) {
            $response = $this->withSession(['_previous' => ['url' => $main.'/sw.js']])
                ->get($main.'/'.$path.'?location=other-rural&custom_community=Unmatched+partial');
            $response->assertRedirect($path === 'marketplace' ? '/marketplace?location=&view=all' : '/'.$path.'?location=')
                ->assertSessionHasErrors('custom_community')->assertSessionHasInput('custom_community', 'Unmatched partial');
            $this->withCookie(config('session.cookie'), session()->getId())
                ->get($response->headers->get('Location'))->assertOk()->assertSee('Unmatched partial')->assertSee('No matching community.');
        }
        $this->withSession(['_previous' => ['url' => $main.'/sw.js']])->get($main.'/marketplace?view=all&location=other-rural')
            ->assertRedirect('/marketplace?view=all&location=')->assertSessionHasErrors('custom_community');
        $this->get($main.'/marketplace?view=all&location=')->assertOk();
        $this->withSession(['_previous' => ['url' => $main.'/sw.js']])->get($main.'/marketplace?min_price=100&max_price=1')
            ->assertRedirect('/marketplace?location=&view=all')->assertSessionHasErrors('max_price');
        $this->get($main.'/marketplace?location=&view=all')->assertOk();
        $this->get($main.'/marketplace?view=all&q=&location=&category=&min_price=&max_price=')->assertOk();
        $this->assertDatabaseMissing('locations', ['name' => 'Unmatched Partial']);
        foreach (['marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news'] as $path) {
            $response = $this->get($main.'/'.$path.'?q%5B%5D=fixture');
            $response->assertRedirect()->assertSessionHasErrors('q');
            $this->get($response->headers->get('Location'))->assertOk();
            $response = $this->get($main.'/'.$path.'?page=999999999999999999999999');
            $response->assertRedirect()->assertSessionHasErrors('page');
            $this->get($response->headers->get('Location'))->assertOk();
            $this->get('https://brandonmb.ca/'.$path.'?location=other-rural&custom_community=Unmatched+partial')->assertOk();
        }
        $response = $this->get($main.'/marketplace?view=all&location=other-rural&custom_community=Unmatched+partial&min_price=100&max_price=1');
        $response->assertRedirect()->assertSessionHasErrors('custom_community');
        $second = $this->withCookie(config('session.cookie'), session()->getId())->get($response->headers->get('Location'));
        $second->assertRedirect()->assertSessionHasErrors(['custom_community', 'max_price']);
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($second->headers->get('Location'))->assertOk()->assertSee('Unmatched partial');
    }

    public function test_pwa_resources_do_not_replace_the_previous_document(): void
    {
        $main = 'https://canadamb.ca';
        $this->get($main.'/marketplace?view=all')->assertOk();
        foreach (['/sw.js', '/app.webmanifest', '/pwa/icon/192.png'] as $path) {
            $this->get($main.$path)->assertOk();
        }
        $this->assertSame($main.'/marketplace?view=all', session()->previousUrl());
    }

    public function test_cross_section_search_links_keep_hidden_community_scope(): void
    {
        config(['network.community_suggestions' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $place = CustomCommunities::useName($member, 'cross section fixture');
        $main = 'https://canadamb.ca';
        $slug = $place->slug;
        $this->get($main.'/marketplace?view=all&q=fixture&location='.$slug)->assertOk()
            ->assertSee('Cross Section Fixture')
            ->assertSee('href="/news?q=fixture&amp;location='.$slug.'"', false)
            ->assertSee('href="/jobs?q=fixture&amp;location=place%3A'.$slug.'"', false)
            ->assertDontSee('Your location filter could not be matched');
        $this->get($main.'/jobs?q=fixture&location=place%3A'.$slug)->assertOk()
            ->assertSee('href="/marketplace?q=fixture&amp;location='.$slug.'"', false)
            ->assertSee('href="/news?q=fixture&amp;location='.$slug.'"', false)
            ->assertDontSee('Your location filter could not be matched');
        $this->get($main.'/businesses?q=fixture&location='.$slug)->assertOk()
            ->assertSee('Find businesses and services in Cross Section Fixture')
            ->assertSee('href="/businesses?location='.$slug.'"', false)
            ->assertSee('Search all Manitoba');
        $this->assertFalse((bool) $place->fresh()->selectable);
    }

    public function test_account_and_admin_filters_resolve_existing_custom_ids_without_creating_locations(): void
    {
        config(['network.community_suggestions' => true, 'network.signup_locations' => true]);
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $place = CustomCommunities::useName($admin, 'hidden filter fixture');
        $this->actingAs($admin);
        foreach (['/account/listings', '/account/events', '/account/properties', '/admin/moderation', '/admin/members'] as $path) {
            $field = $path === '/admin/members' ? 'signup_location' : 'location';
            $this->get('https://canadamb.ca'.$path.'?'.$field.'=other-rural&custom_community=HIDDEN+FILTER+FIXTURE')
                ->assertRedirect($path.'?'.$field.'='.$place->id);
        }
        $this->assertSame(1, Location::where('name', 'Hidden Filter Fixture')->count());
        $this->assertFalse((bool) $place->fresh()->selectable);
    }

    public function test_community_request_export_is_private_and_works_when_intake_is_disabled(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $mine = CommunitySuggestions::submit($member, 'My rural fixture')['suggestion_id'];
        CommunitySuggestions::submit($other, 'Private other fixture');
        $url = 'https://canadamb.ca/account/data-export';
        $this->actingAs($member)->get($url)->assertOk()->assertSee('Community requests (1)');
        $this->post($url, ['section' => 'community-requests', 'current_password' => 'password', 'user_id' => $other->id])
            ->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.export_id', $mine)
            ->assertJsonPath('records.0.name', 'My rural fixture')->assertJsonMissingPath('records.0.reviewer_id')
            ->assertJsonMissingPath('records.0.review_note')->assertDontSee('Private other fixture');
    }

    public function test_publication_custom_names_use_immediately_available_hidden_location(): void
    {
        config(['network.community_suggestions' => true, 'network.property_drafts' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $main = 'https://canadamb.ca';
        $this->actingAs($member);
        foreach (['/marketplace/new', '/community/new', '/community/new?type=event', '/account/properties/new'] as $path) {
            $this->get($main.$path)->assertOk()->assertSee('Other / Custom');
        }
        $this->get('https://brandonmb.ca/marketplace/new')->assertOk()->assertDontSee('Other / Custom');
        $forms = [
            '/marketplace' => ['listings', ['title' => 'Rural table fixture', 'description' => 'A solid wood table.', 'category' => 'furniture', 'condition' => 'good', 'price' => '20']],
            '/community' => ['community_threads', ['title' => 'Rural discussion fixture', 'body' => 'A sufficiently long discussion body.', 'category' => 'general']],
            '/events' => ['community_events', ['title' => 'Rural event fixture', 'body' => 'A sufficiently long event description.', 'category' => 'community', 'organizer' => 'Fixture organizer', 'venue' => 'Fixture hall', 'starts_at' => now('America/Winnipeg')->addWeek()->setTime(12, 0)->format('Y-m-d\\TH:i')]],
            '/account/properties' => ['property_listings', ['title' => 'Rural property fixture', 'description' => 'A sufficiently long property description.', 'transaction' => 'sale', 'property_type' => 'house', 'seller_type' => 'owner', 'price' => '100000']],
        ];
        foreach ($forms as $path => [$table, $data]) {
            $this->post($main.$path, $data + ['location_id' => 'other-rural', 'custom_community' => 'Unlisted publication fixture'])
                ->assertRedirect()->assertSessionHasNoErrors();
            $place = Location::where('name', 'Unlisted Publication Fixture')->sole();
            $this->assertFalse((bool) $place->selectable);
            $this->assertDatabaseHas($table, ['title' => $data['title'], 'location_id' => $place->id]);
        }
        $this->assertDatabaseCount('community_suggestions', 1);
        $this->assertDatabaseCount('community_suggestion_members', 1);
        $this->assertSame(1, Location::where('name', 'Unlisted Publication Fixture')->count());
    }

    public function test_publication_custom_names_are_rejected_on_local_portals_and_when_disabled(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $this->actingAs($member);
        config(['network.community_suggestions' => true]);
        $discussion = ['title' => 'Rural bypass fixture', 'body' => 'A sufficiently long discussion body.', 'category' => 'general', 'location_id' => 'other-rural', 'custom_community' => 'Local bypass fixture'];
        $this->postJson('https://brandonmb.ca/community', $discussion)
            ->assertUnprocessable()->assertJsonValidationErrors('location_id');
        config(['network.community_suggestions' => false]);
        $this->postJson('https://canadamb.ca/community', array_replace($discussion, ['custom_community' => 'Disabled bypass fixture']))
            ->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->assertDatabaseCount('community_suggestions', 0);
        $this->assertDatabaseCount('community_suggestion_members', 0);
        $this->assertDatabaseCount('community_threads', 0);
    }

    public function test_inline_request_only_returns_canonical_choice_or_pending_without_content(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $this->actingAs($member);
        $url = 'https://canadamb.ca/communities/request';
        $this->postJson($url, ['custom_community' => 'Inline rural fixture'])->assertNotFound();
        config(['network.community_suggestions' => true]);
        $brandon = Location::where('slug', 'brandon')->sole();
        $this->postJson($url, ['custom_community' => '  bRaNdOn  '])->assertOk()
            ->assertJsonPath('status', 'available')->assertJsonPath('location_id', $brandon->id)->assertJsonPath('exact', true);
        $this->postJson($url, ['custom_community' => 'Inline rural fixture', 'title' => 'Do not persist this', 'user_id' => 99999])
            ->assertOk()->assertJsonPath('status', 'available')->assertJsonPath('name', 'Inline Rural Fixture')->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($url, ['custom_community' => 'INLINE rural fixture'])->assertOk()->assertJsonPath('status', 'available')->assertJsonPath('name', 'Inline Rural Fixture');
        $this->assertDatabaseCount('community_suggestions', 1);
        $this->assertDatabaseCount('community_suggestion_members', 1);
        $this->assertDatabaseCount('community_threads', 0);
        $this->assertDatabaseCount('listings', 0);
        $this->postJson('https://brandonmb.ca/communities/request', ['custom_community' => 'Local inline fixture'])->assertNotFound();
        $unverified = User::factory()->withLaunchTerms()->create(['email_verified_at' => null]);
        $this->actingAs($unverified)->postJson($url, ['custom_community' => 'Unverified inline fixture'])->assertForbidden();
        $this->assertDatabaseCount('community_suggestions', 1);
    }

    public function test_new_business_uses_only_canonical_reviewed_communities(): void
    {
        config(['network.community_suggestions' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $this->actingAs($member);
        $url = 'https://canadamb.ca/account/businesses';
        $this->get($url.'/new')->assertOk()->assertSee('Other / Custom');
        $this->get('https://brandonmb.ca/account/businesses/new')->assertOk()->assertDontSee('Other / Custom');
        $data = ['name' => 'Rural business fixture', 'category' => 'services', 'address' => '123 Fixture Road', 'location_id' => 'other-rural'];
        $this->post($url, $data + ['custom_community' => 'Unlisted business fixture'])->assertRedirect()->assertSessionHasNoErrors();
        $place = Location::where('name', 'Unlisted Business Fixture')->sole();
        $this->assertFalse((bool) $place->selectable);
        $this->assertDatabaseCount('community_suggestions', 1);
        $this->assertDatabaseHas('businesses', ['name' => $data['name'], 'status' => 'pending']);
        $this->assertDatabaseHas('business_locations', ['location_id' => $place->id, 'address' => $data['address']]);
        $this->assertDatabaseCount('community_suggestion_members', 1);
    }

    public function test_retention_inventory_counts_old_requests_without_removing_records(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $orphan = CommunitySuggestions::submit($member, 'Orphan rural fixture')['suggestion_id'];
        $linked = CommunitySuggestions::submit($other, 'Referenced rural fixture')['suggestion_id'];
        DB::table('community_suggestions')->update(['created_at' => now()->subDays(91)]);
        DB::table('community_suggestion_members')->update(['created_at' => now()->subDays(91)]);
        DB::table('pending_signup_communities')->insert(['user_id' => $other->id, 'suggestion_id' => $linked, 'created_at' => now()->subDays(91)]);
        $member->delete();
        $other->forceFill(['email_verified_at' => null])->save();
        DB::table('community_suggestion_members')->where('user_id', $other->id)->delete();
        $counts = RetentionInventory::inspect(90);
        $this->assertSame(2, $counts['Pending community suggestions']);
        $this->assertSame(1, $counts['Pending community suggestions without member or signup references']);
        $this->assertSame(1, $counts['Pending signup community references']);
        $this->assertDatabaseHas('community_suggestions', ['id' => $orphan]);
        $this->assertDatabaseHas('community_suggestions', ['id' => $linked]);
        $this->assertDatabaseHas('pending_signup_communities', ['user_id' => $other->id, 'suggestion_id' => $linked]);
    }

    public function test_request_limit_and_cascade_removal(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        for ($i = 1; $i <= 5; $i++) {
            CommunitySuggestions::submit($member, 'Rural fixture '.$i);
        }
        CommunitySuggestions::submit($member, 'rural fixture 1');
        try {
            CommunitySuggestions::submit($member, 'Rural fixture 6');
            $this->fail('Request limit not enforced.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('custom_community', $exception->errors());
        }
        $this->assertDatabaseCount('community_suggestion_members', 5);
        $member->delete();
        $this->assertDatabaseCount('community_suggestion_members', 0);
        $this->assertCount(0, CommunitySuggestions::ranked()->get());
    }
}
