<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\Site;
use App\Models\User;
use App\Support\PropertySaves;
use App\Support\PublicOpeningReadiness;
use App\Support\PublicProperties;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RealEstateBrowsingTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php'])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations/2026_11_30_000029_create_property_saved_items.php'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('property_saved_items')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations/2026_11_30_000029_create_property_saved_items.php'])->assertSuccessful();
            DB::table('property_publication_photos')->delete();
            DB::table('property_publications')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_home_property_search_respects_publication_gate_and_community_radius(): void
    {
        $this->get('https://canadamb.ca/?location=brandon')->assertOk()
            ->assertDontSee('data-home-search-section="real-estate"', false);
        config(['network.real_estate_public_listings' => true]);
        $page = $this->get('https://canadamb.ca/?location=brandon')->assertOk()
            ->assertSee('data-home-search-section="real-estate" action="/real-estate" method="get"', false);
        $this->assertSame(5, substr_count($page->getContent(), 'name="radius"'));
        $this->get('https://canadamb.ca/?location=')->assertOk()->assertDontSee('name="radius"', false);
        $this->get('https://brandonmb.ca/')->assertOk()
            ->assertSee('data-home-search-section="real-estate" action="/real-estate" method="get"', false)
            ->assertDontSee('name="radius"', false);
    }

    public function test_both_hosts_have_a_real_property_browser_without_exposing_private_reviewed_drafts(): void
    {
        $private = $this->property('brandon', 'Private Brandon family home', 'reviewed');
        $private->forceFill([
            'private_address' => '999 Secret Road',
            'legal_land_description' => 'Secret legal lot details',
        ])->save();

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/real-estate')->assertOk()
                ->assertSee('<h1 id="property-heading">Real Estate</h1>', false)
                ->assertSee('Property listings are being prepared')
                ->assertSee('Browse by property type')
                ->assertSee('For sale')
                ->assertSee('For rent')
                ->assertDontSee('Private Brandon family home')
                ->assertDontSee('999 Secret Road')
                ->assertDontSee('Secret legal lot details');

            $this->get('https://'.$host.'/real-estate/'.$private->id)->assertNotFound();
            $this->get('https://'.$host.'/real-estate/'.$private->id.'/photo/1')->assertNotFound();
            $this->get('https://'.$host.'/marketplace')->assertOk()->assertSee('href="/real-estate"', false);
        }

        $this->get('https://canadamb.ca/real-estate?transaction=rent&property_type=apartment&location=brandon')
            ->assertOk()->assertSee('value="apartment" selected', false);
        $this->get('https://canadamb.ca/real-estate?location=brandon&transaction=rent&q=garage')->assertOk()
            ->assertSee('Townhouse')->assertSee('Duplex')->assertSee('Industrial')
            ->assertSee('name="transaction" value="rent"', false)
            ->assertSee('name="location" value="brandon"', false)
            ->assertSee('value="garage"', false);
        $this->get('https://brandonmb.ca/real-estate?location=elkhorn')->assertOk()
            ->assertDontSee('name="location"', false);
    }

    public function test_public_property_gate_and_review_status_are_both_required(): void
    {
        $listed = $this->property('brandon', 'Potential published ranch', 'published');
        $reviewed = $this->property('brandon', 'Never published private rental', 'reviewed', 'rent');
        $listed->forceFill(['private_address' => '100 Private Lane', 'legal_land_description' => 'NW secret quarter'])->save();
        $listed->photos()->create([
            'image_path' => 'property-drafts/11111111-1111-4111-8111-111111111111.webp',
            'thumbnail_path' => 'property-drafts/11111111-1111-4111-8111-111111111111-preview.webp',
            'position' => 0,
        ]);
        Storage::fake('local');
        Storage::disk('local')->put('property-drafts/11111111-1111-4111-8111-111111111111-preview.webp', 'fake webp bytes');
        Storage::disk('local')->put('property-drafts/11111111-1111-4111-8111-111111111111.webp', 'full fake webp bytes');
        $photo = $listed->photos()->first();
        $this->approve($listed);
        DB::table('property_publication_photos')->insert(['property_listing_id' => $listed->id, 'property_photo_id' => $photo->id, 'image_path' => $photo->image_path, 'thumbnail_path' => $photo->thumbnail_path, 'image_sha256' => hash('sha256', 'full fake webp bytes'), 'thumbnail_sha256' => hash('sha256', 'fake webp bytes')]);
        $unapproved = $this->property('brandon', 'Unapproved status only', 'published');
        $expired = $this->property('brandon', 'Expired approval fixture', 'published');
        $this->approve($expired);
        DB::table('property_publications')->where('property_listing_id', $expired->id)->update(['expires_at' => now()->subSecond()]);

        // A manually entered 'published' status alone cannot bypass rollout.
        $this->get('https://brandonmb.ca/real-estate')->assertDontSee('Potential published ranch');
        $this->get('https://brandonmb.ca/real-estate/'.$listed->id)->assertNotFound();
        $this->get('https://brandonmb.ca/real-estate/'.$listed->id.'/photo/'.$photo->id)->assertNotFound();

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/sitemap.xml')->assertOk()->assertDontSee('/real-estate');
        }

        // Future public visibility still needs an explicit approved status and city match.
        config(['network.real_estate_public_listings' => true]);
        $this->get('https://brandonmb.ca/real-estate')->assertOk()
            ->assertSee('Potential published ranch')
            ->assertDontSee('Never published private rental')->assertDontSee('Unapproved status only')->assertDontSee('Expired approval fixture')
            ->assertDontSee('100 Private Lane')
            ->assertDontSee('NW secret quarter');
        $this->get('https://canadamb.ca/real-estate/'.$listed->id)->assertOk()->assertSee('Potential published ranch')->assertDontSee('NW secret quarter');
        $this->get('https://canadamb.ca/real-estate/'.$reviewed->id)->assertNotFound();
        $this->get('https://canadamb.ca/real-estate/'.$unapproved->id)->assertNotFound();
        $this->get('https://canadamb.ca/real-estate/'.$expired->id)->assertNotFound();
        $listed->forceFill(['description' => 'Unreviewed private text change'])->save();
        $this->get('https://canadamb.ca/real-estate/'.$listed->id)->assertOk()->assertDontSee('Unreviewed private text change');
        $this->get('https://brandonmb.ca/sitemap.xml')->assertOk()
            ->assertSee('<loc>https://brandonmb.ca/real-estate/'.$listed->id.'</loc>', false)
            ->assertDontSee('/real-estate/'.$reviewed->id);
        $this->get('https://canadamb.ca/sitemap.xml')->assertOk()
            ->assertSee('<loc>https://canadamb.ca/real-estate</loc>', false)
            ->assertDontSee('/real-estate/'.$listed->id)->assertDontSee('/real-estate/'.$reviewed->id);
        $this->get('https://brandonmb.ca/real-estate/'.$listed->id)->assertOk()
            ->assertSee('Potential published ranch')
            ->assertDontSee('100 Private Lane')
            ->assertDontSee('NW secret quarter');
        $url = 'https://brandonmb.ca/real-estate/'.$listed->id.'/photo/'.$photo->id;
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get($url.'?size=full')->assertOk()->assertSee('full fake webp bytes');
        Storage::disk('local')->put($photo->image_path, 'replacement private bytes');
        $this->get($url.'?size=full')->assertNotFound();
        Storage::disk('local')->put($photo->thumbnail_path, 'replacement thumbnail');
        $this->get($url)->assertNotFound();
        Storage::disk('local')->put($photo->thumbnail_path, 'fake webp bytes');
        $unapprovedPhoto = $listed->photos()->create(['image_path' => 'property-drafts/22222222-2222-4222-8222-222222222222.webp', 'thumbnail_path' => 'property-drafts/22222222-2222-4222-8222-222222222222-preview.webp', 'position' => 1]);
        Storage::disk('local')->put($unapprovedPhoto->thumbnail_path, 'unapproved private fixture');
        $this->get('https://brandonmb.ca/real-estate/'.$listed->id.'/photo/'.$unapprovedPhoto->id)->assertNotFound();

        // The public relation itself must fail closed, even if a model was
        // selected independently or before public advertising was disabled.
        foreach (['network', 'brandon'] as $code) {
            $site = Site::where('code', $code)->sole();
            $relations = PublicProperties::relations($site);
            $this->assertSame([$photo->id], PropertyListing::with($relations)->findOrFail($listed->id)->photos->modelKeys());
            config(['network.real_estate_public_listings' => false]);
            $this->assertTrue(PropertyListing::with($relations)->findOrFail($listed->id)->photos->isEmpty());
            $this->assertSame(2, $listed->photos()->count(), 'Private draft photos remain intact.');
            config(['network.real_estate_public_listings' => true]);
        }

        $photo->update(['thumbnail_path' => 'unrelated.webp']);
        Storage::disk('local')->put('unrelated.webp', 'private fixture');
        $this->get($url)->assertNotFound();
        $photo->update(['thumbnail_path' => 'property-drafts/11111111-1111-4111-8111-111111111111-preview.webp']);
        $absolute = Storage::disk('local')->path($photo->thumbnail_path);
        unlink($absolute);
        symlink(Storage::disk('local')->path('unrelated.webp'), $absolute);
        $this->get($url)->assertNotFound();
        unlink($absolute);
        $this->get('https://brandonmb.ca/real-estate/'.$reviewed->id)->assertNotFound();
        $this->get('https://canadamb.ca/real-estate?transaction=rent')->assertDontSee('Potential published ranch');
        $this->get('https://canadamb.ca/real-estate?location=elkhorn')->assertDontSee('Potential published ranch');
        $this->get('https://canadamb.ca/real-estate?property_type=house&min_price=350001')->assertDontSee('Potential published ranch');
        $this->get('https://canadamb.ca/real-estate?property_type=house&max_price=350000')
            ->assertSee('Potential published ranch');
        DB::table('property_publications')->where('property_listing_id', $listed->id)->update(['revoked_at' => now()]);
        $this->get('https://brandonmb.ca/real-estate/'.$listed->id)->assertNotFound();
        $this->get($url)->assertNotFound();
        $this->get('https://brandonmb.ca/sitemap.xml')->assertDontSee('/real-estate/'.$listed->id);
    }

    public function test_private_property_preview_requires_the_password_and_never_enables_public_ads(): void
    {
        $listed = $this->property('brandon', 'Password preview listing', 'published');
        $this->approve($listed);
        $member = User::factory()->create();
        config([
            'network.prelaunch' => true,
            'network.prelaunch_password_hash' => password_hash('property-preview-fixture', PASSWORD_BCRYPT, ['cost' => 4]),
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.real_estate_public_listings' => false,
            'network.property_saves' => false,
            'network.private_property_preview' => true,
        ]);

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $root = 'https://'.$host;
            $detail = '/real-estate/'.$listed->id;
            $saved = '/account/saved-properties';
            $this->withUnencryptedCookie('__Host-canadamb-preview', 'locked')->get($root.$detail)->assertForbidden();
            $this->get($root.$saved)->assertForbidden();
            $response = $this->post($root.'/prelaunch-access', ['preview_password' => 'property-preview-fixture']);
            $response->assertStatus(303);
            $cookie = collect($response->headers->getCookies())->first(fn ($item) => $item->getName() === '__Host-canadamb-preview');
            $this->assertNotNull($cookie);
            $this->withUnencryptedCookie('__Host-canadamb-preview', $cookie->getValue());
            $this->actingAs($member)->get($root.$detail)->assertOk()->assertSee('Password preview listing')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->post($root.$saved.'/properties/'.$listed->id)->assertRedirect();
            $this->get($root.$saved)->assertOk()->assertSee('Password preview listing');
        }
        config(['network.prelaunch' => false]);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/real-estate/'.$listed->id)->assertNotFound();
            $this->get('https://'.$host.'/account/saved-properties')->assertNotFound();
        }
        $this->assertFalse(config('network.real_estate_public_listings'));

        // Select property browsing independently of registration and indexing.
        config(PublicOpeningReadiness::target('browse', true, false));
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $root = 'https://'.$host;
            $this->get($root.'/real-estate/'.$listed->id)->assertOk()->assertSee('Password preview listing')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($root.'/account/saved-properties')->assertOk()->assertSee('Password preview listing');
            $this->get($root.'/sitemap.xml')->assertNotFound();
        }

        // Emergency reclosure must protect advertising and the account even
        // if the public phase switches have not yet been reset.
        config(['network.prelaunch' => true, 'network.public_registration_enabled' => true, 'network.public_indexing_enabled' => true]);
        $this->withUnencryptedCookie('__Host-canadamb-preview', 'locked');
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/real-estate/'.$listed->id)->assertForbidden();
            $this->get('https://'.$host.'/account/saved-properties')->assertForbidden();
            $this->get('https://'.$host.'/sitemap.xml')->assertForbidden();
        }
        $this->assertDatabaseHas('property_publications', ['property_listing_id' => $listed->id]);
    }

    public function test_advanced_property_filters_respect_publication_gate_and_explicit_features(): void
    {
        $rental = $this->property('brandon', 'Pet friendly rental fixture', 'published', 'rent');
        $rental->forceFill(['bathrooms' => 2.5, 'floor_area' => 1200, 'acreage' => 0.2, 'year_built' => 2015,
            'available_on' => '2027-01-01', 'pets_allowed' => true])->save();
        $this->approve($rental);
        $other = $this->property('brandon', 'Unspecified rental fixture', 'published', 'rent');
        $this->approve($other);
        $this->property('brandon', 'Private rental fixture', 'reviewed', 'rent')->forceFill(['pets_allowed' => true])->save();
        $url = 'https://brandonmb.ca/real-estate?pets=allowed&bathrooms=2&min_floor_area=1000&year_min=2010&available_by=2027-02-01';
        $this->get($url)->assertOk()->assertDontSee('Pet friendly rental fixture');
        config(['network.real_estate_public_listings' => true]);
        $this->get($url)->assertOk()->assertSee('Pet friendly rental fixture')->assertDontSee('Unspecified rental fixture')->assertDontSee('Private rental fixture');
        $this->get('https://brandonmb.ca/real-estate?min_acreage=1')->assertOk()->assertDontSee('Pet friendly rental fixture');
        $this->get('https://brandonmb.ca/real-estate?available_by=2026-12-31')->assertOk()->assertDontSee('Pet friendly rental fixture');
        $this->getJson('https://brandonmb.ca/real-estate?min_price=100&max_price=50')->assertUnprocessable()->assertJsonValidationErrors('max_price');
    }

    public function test_radius_uses_only_approved_property_locations_and_preserves_local_scope(): void
    {
        $near = $this->property('virden', 'Near approved home', 'published');
        $origin = $this->property('elkhorn', 'Origin approved home', 'published');
        $far = $this->property('brandon', 'Far approved home', 'published');
        foreach ([$near, $origin, $far] as $item) {
            $this->approve($item);
        }
        $this->property('virden', 'Unapproved nearby home', 'reviewed');
        $expired = $this->property('virden', 'Expired nearby home', 'published');
        $this->approve($expired);
        DB::table('property_publications')->where('property_listing_id', $expired->id)->update(['expires_at' => now()->subSecond()]);
        $base = 'https://canadamb.ca/real-estate';
        $query = '?location=elkhorn&radius=50';
        $this->get($base.$query)->assertOk()->assertDontSee($near->title);
        config(['network.real_estate_public_listings' => true, 'network.property_saves' => true, 'network.property_searches' => true]);
        $this->get($base.$query)->assertOk()->assertSee($near->title)->assertSee($origin->title)
            ->assertDontSee($far->title)->assertDontSee('Unapproved nearby home')->assertDontSee($expired->title)
            ->assertSee('Within 50 km', false)->assertSee('Same community')->assertSee('Approx.')->assertSee('Nearest first')
            ->assertViewHas('items', fn ($items) => $items->total() === 2);
        $nearest = $this->get($base.'?location=elkhorn&radius=100&property_type=house&sort=nearest')->assertOk()
            ->assertSee('Newest first')->viewData('items');
        $this->assertSame([$origin->title, $near->title, $far->title], $nearest->pluck('title')->all());
        $this->get($base.'?location=elkhorn&sort=nearest')->assertOk()->assertSee($origin->title)->assertDontSee($near->title)
            ->assertDontSee('Same community')->assertDontSee('Nearest first');
        $this->get($base.'?location=elkhorn&radius=100&property_type=house')->assertOk()->assertSee($far->title);
        $this->get('https://brandonmb.ca/real-estate'.$query.'&sort=nearest')->assertOk()->assertSee($far->title)
            ->assertDontSee($near->title)->assertDontSee('name="radius"', false)->assertDontSee('Same community')->assertDontSee('Nearest first');
        $this->getJson($base.'?location=&radius=50')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->getJson($base.'?location=elkhorn&radius=12')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $member = User::factory()->create();
        $saved = 'https://canadamb.ca/account/saved-properties';
        $this->actingAs($member)->post($saved.'/searches', ['name' => 'Nearby homes', 'location' => 'elkhorn', 'radius' => '50'])->assertRedirect()->assertSessionHasNoErrors();
        $search = DB::table('property_saved_items')->where('kind', 'search')->sole();
        $this->assertSame(50, json_decode($search->filters, true)['radius']);
        $this->get($saved)->assertOk()->assertSee('Distance: 50 km (straight-line)');
        $this->get($base.'?'.http_build_query(json_decode($search->filters, true)))->assertOk()->assertSee($near->title)->assertDontSee($far->title);
    }

    public function test_pagination_preserves_explicit_province_scope_and_validated_filters(): void
    {
        config(['network.real_estate_public_listings' => true]);
        for ($i = 0; $i < 19; $i++) {
            $this->approve($this->property($i === 0 ? 'elkhorn' : 'brandon', 'Scope property '.$i, 'published'));
        }
        $response = $this->withCookie('canadamb_community', 'brandon')
            ->get('https://canadamb.ca/real-estate?location=&q=Scope&unused=1')->assertOk();
        $items = $response->viewData('items');
        $this->assertSame(19, $items->total());
        $this->assertStringContainsString('location=', $items->nextPageUrl());
        $this->assertStringContainsString('q=Scope', $items->nextPageUrl());
        $this->assertStringNotContainsString('unused', $items->nextPageUrl());
        $second = $this->get($items->nextPageUrl())->assertOk()->assertSee('Scope property 0');
        $second->assertSee('from_properties%5B', false);
        $context = $second->viewData('browseContext');
        $this->assertEquals(['from_properties' => ['q' => 'Scope', 'location' => '', 'page' => 2]], $context);
        $detail = '/real-estate/'.$second->viewData('items')->first()->id;
        $detailQuery = '?'.http_build_query($context).'&browse=';
        $detailPage = $this->get('https://canadamb.ca'.$detail.$detailQuery)->assertOk()->assertSee('Back to results');
        $this->assertSame('/real-estate?q=Scope&location=&page=2', $detailPage->viewData('browseReturn'));
        $this->get('https://canadamb.ca'.$detail.'?from_properties%5Bpage%5D=10000000')->assertOk()->assertViewHas('browseReturn', null);
        $this->get('https://brandonmb.ca/real-estate?location=elkhorn')->assertOk()
            ->assertViewHas('items', fn ($items) => $items->total() === 18);
    }

    public function test_property_detail_only_checks_bookmarks_for_verified_members_when_available(): void
    {
        $verified = User::factory()->create();
        $unverified = User::factory()->create(['email_verified_at' => null]);
        $listed = $this->property('brandon', 'Save availability fixture', 'published');
        $this->approve($listed);
        config(['network.real_estate_public_listings' => true, 'network.property_saves' => true]);
        $detail = '/real-estate/'.$listed->id;
        $action = '/account/saved-properties/properties/'.$listed->id;
        $saveQueries = fn () => collect(DB::getQueryLog())->filter(fn (array $query) => str_contains(strtolower($query['query'].' '.json_encode($query['bindings'])), 'property_saved_items'));
        DB::enableQueryLog();
        try {
            // Schema introspection differs by database driver. Measure a
            // single guard independently rather than hard-code SQLite's count.
            DB::flushQueryLog();
            $this->assertTrue(PropertySaves::manageable());
            $guardQueries = $saveQueries()->count();
            $this->assertGreaterThan(0, $guardQueries);
            foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
                DB::flushQueryLog();
                $this->actingAs($unverified)->get($host.$detail)->assertOk()
                    ->assertViewHas('canSave', false)->assertViewHas('saved', false)->assertDontSee('Save property');
                $this->assertCount(0, $saveQueries(), 'Unverified visitor must not query property bookmarks.');
                DB::flushQueryLog();
                $this->actingAs($verified)->get($host.$detail)->assertOk()
                    ->assertViewHas('canSave', true)->assertViewHas('saved', false)->assertSee('Save property');
                // One availability check, one independent owned() guard,
                // and one scoped bookmark existence query.
                $this->assertCount(2 * $guardQueries + 1, $saveQueries(), 'Property detail must reuse save availability.');
                $bookmarkQueries = $saveQueries()->filter(function (array $query) {
                    $sql = strtolower(str_replace(['"', chr(96)], '', $query['query']));

                    return str_contains($sql, 'from property_saved_items') && str_contains($sql, 'user_id') && str_contains($sql, 'site_id');
                });
                $this->assertCount(1, $bookmarkQueries, 'Only one scoped bookmark lookup is needed.');
                $this->post($host.$action)->assertRedirect();
                $this->get($host.$detail)->assertOk()->assertViewHas('saved', true)->assertSee('Remove saved property');
            }
            config(['network.property_saves' => false]);
            DB::flushQueryLog();
            $this->get('https://brandonmb.ca'.$detail)->assertOk()
                ->assertViewHas('canSave', false)->assertViewHas('saved', false)->assertDontSee('Remove saved property');
            $this->assertCount(0, $saveQueries());
            $this->post('https://brandonmb.ca'.$action)->assertNotFound();
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertDatabaseCount('property_saved_items', 2);
    }

    public function test_saved_properties_and_searches_are_private_portal_scoped_and_expiry_safe(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $listed = $this->property('brandon', 'Saved property fixture', 'published');
        $this->approve($listed);
        $remote = $this->property('elkhorn', 'Remote property fixture', 'published');
        $this->approve($remote);
        $base = 'https://brandonmb.ca/account/saved-properties';
        $this->actingAs($member)->post($base.'/properties/'.$listed->id)->assertNotFound();
        config(['network.real_estate_public_listings' => true, 'network.property_saves' => true]);
        $this->post($base.'/properties/'.$remote->id)->assertNotFound();
        $this->post($base.'/properties/'.$listed->id)->assertRedirect();
        $this->post($base.'/properties/'.$listed->id)->assertRedirect();
        $this->post($base.'/searches', ['name' => 'Brandon homes', 'property_type' => 'house', 'location' => 'elkhorn', 'max_price' => '350000'])->assertRedirect();
        $this->post($base.'/searches', ['name' => 'Duplicate', 'property_type' => 'house', 'max_price' => '350000.00'])->assertSessionHasErrors('name');
        $search = DB::table('property_saved_items')->where('kind', 'search')->sole();
        $this->assertArrayNotHasKey('location', json_decode($search->filters, true));
        $this->get($base)->assertOk()->assertSee('Saved property fixture')->assertSee('Saved properties (1)')
            ->assertDontSee('Unavailable saved properties')->assertSee('Brandon homes')->assertSee('Property type: Detached house')->assertDontSee('Remote property fixture');
        $this->post('https://brandonmb.ca/account/data-export', ['current_password' => 'password', 'section' => 'property-saved-items'])
            ->assertOk()->assertJsonCount(2, 'records');
        $this->get('https://canadamb.ca/account/saved-properties')->assertOk()->assertDontSee('Brandon homes')->assertDontSee('Saved property fixture');
        $detail = '/real-estate/'.$listed->id;
        $action = '/account/saved-properties/properties/'.$listed->id;
        $this->withCookie('canadamb_community', 'winnipeg')->get('https://canadamb.ca'.$detail.'?browse=')->assertOk()
            ->assertSee('href="/real-estate?location="', false)->assertSee('action="'.$action.'?browse="', false);
        $this->post('https://canadamb.ca'.$action.'?browse=', ['return_to' => 'property'])->assertRedirect($detail.'?browse=');
        $this->delete('https://canadamb.ca'.$action.'?browse=', ['return_to' => 'property'])->assertRedirect($detail.'?browse=');
        $this->get('https://canadamb.ca/real-estate')->assertRedirect('/real-estate?location=winnipeg');
        $this->get('https://brandonmb.ca'.$detail.'?browse=winnipeg')->assertOk()->assertSee('href="/real-estate"', false)
            ->assertDontSee('action="'.$action.'?browse=winnipeg"', false);
        // Retiring saved searches must not retire bookmarks or destroy existing data.
        config(['network.property_searches' => false]);
        $this->get('https://brandonmb.ca/real-estate')->assertOk()->assertDontSee('Save this property search');
        $this->post($base.'/searches', ['name' => 'Retired search'])->assertNotFound();
        $this->get($base)->assertOk()->assertSee('Saved property fixture')->assertSee('Brandon homes')->assertDontSee('Run search');
        $this->assertDatabaseCount('property_saved_items', 2);
        $this->delete($base.'/properties/'.$listed->id)->assertRedirect();
        $this->post($base.'/properties/'.$listed->id)->assertRedirect();
        $this->actingAs($other)->delete($base.'/searches/'.$search->id)->assertNotFound();
        $this->get($base)->assertOk()->assertDontSee('Brandon homes');
        DB::table('property_publications')->where('property_listing_id', $listed->id)->update(['expires_at' => now()->subSecond()]);
        $this->actingAs($member)->get($base)->assertOk()->assertSee('Property no longer available')
            ->assertSee('Saved properties (0)')->assertSee('Unavailable saved properties (1)')
            ->assertSee('href="#unavailable-saved"', false)->assertDontSee('Saved property fixture');
        config(['network.real_estate_public_listings' => false]);
        $this->get($base)->assertOk()->assertDontSee('Saved property fixture')->assertDontSee('Run search');
        $this->post($base.'/searches', ['name' => 'Paused search'])->assertNotFound();
        $this->delete($base.'/properties/'.$listed->id)->assertRedirect();
        $this->delete($base.'/searches/'.$search->id)->assertRedirect();
        $this->assertDatabaseCount('property_saved_items', 0);
    }

    public function test_brokerage_disclosure_and_related_results_share_publication_gate(): void
    {
        config(['network.real_estate_public_listings' => true]);
        $listing = $this->property('brandon', 'Brokerage disclosure fixture', 'published');
        $listing->forceFill(['seller_type' => 'agent'])->save();
        $this->approve($listing);
        $related = $this->property('brandon', 'Related public fixture', 'published');
        $this->approve($related);
        $other = $this->property('elkhorn', 'Remote public fixture', 'published');
        $this->approve($other);
        $invalid = $this->property('brandon', 'Self approved fixture', 'published');
        $this->approve($invalid);
        DB::table('property_publications')->where('property_listing_id', $invalid->id)->update(['reviewer_id' => $invalid->owner_id]);
        $base = 'https://canadamb.ca/real-estate';
        $this->get($base)->assertOk()->assertDontSee($listing->title)->assertDontSee($invalid->title);
        DB::table('property_publications')->where('property_listing_id', $listing->id)->update(['brokerage_name' => 'Example Realty', 'registration_reference' => '   ']);
        $this->get($base.'/'.$listing->id)->assertNotFound();
        DB::table('property_publications')->where('property_listing_id', $listing->id)->update(['registration_reference' => 'private-reference-fixture']);
        // Brokerage text and a registration reference alone are no longer
        // sufficient: the new agent association must be independently verified.
        $this->get($base)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertDontSee('Example Realty')->assertDontSee('private-reference-fixture');
        $this->get($base.'/'.$listing->id)->assertNotFound();
        $this->get($base.'/'.$related->id)->assertOk()->assertDontSee($other->title)->assertDontSee($invalid->title)->assertDontSee('private-reference-fixture');
        DB::table('property_publications')->where('property_listing_id', $related->id)->update(['expires_at' => now()]);
        $this->get($base.'/'.$related->id)->assertNotFound();
    }

    public function test_filters_are_validated_and_only_supported_cities_are_allowed(): void
    {
        $this->get('https://canadamb.ca/real-estate?transaction=illegal')->assertSessionHasErrors('transaction');
        $this->get('https://canadamb.ca/real-estate?property_type=unknown')->assertSessionHasErrors('property_type');
        $this->get('https://canadamb.ca/real-estate?min_price=-1')->assertSessionHasErrors('min_price');
        $this->get('https://canadamb.ca/real-estate?sort=sql')->assertSessionHasErrors('sort');
        $this->get('https://canadamb.ca/real-estate?location=outside-province')->assertSessionHasErrors('location');
    }

    public function test_discovery_and_sitemap_follow_real_estate_module_availability(): void
    {
        config(['network.real_estate_public_listings' => true]);
        $local = $this->property('brandon', 'Local property above the fold', 'published');
        $remote = $this->property('elkhorn', 'Provincial property outside Brandon', 'published');
        $this->approve($local);
        $this->approve($remote);
        $this->get('https://brandonmb.ca/')->assertOk()->assertSee($local->title)->assertDontSee($remote->title);
        $this->get('https://brandonmb.ca/communities')->assertOk()->assertSee($local->title)->assertDontSee($remote->title);
        $this->get('https://canadamb.ca/?location=brandon')->assertOk()->assertSee($local->title)->assertDontSee($remote->title);
        $this->get('https://canadamb.ca/real-estate/'.$local->id)->assertOk()
            ->assertSee('RealEstateListing')->assertSee('Details');

        $brandon = Site::where('code', 'brandon')->sole();
        $brandon->update(['overrides' => array_replace_recursive($brandon->overrides ?? [], ['modules' => ['real-estate' => false]])]);
        $this->get('https://brandonmb.ca/real-estate')->assertNotFound();
        $this->get('https://brandonmb.ca/marketplace')->assertOk();
        $this->get('https://brandonmb.ca/sitemap.xml')->assertOk()->assertDontSee('/real-estate');
        $this->get('https://canadamb.ca/sitemap.xml')->assertOk()->assertSee('<loc>https://canadamb.ca/real-estate/'.$local->id.'</loc>', false);
    }

    private function approve(PropertyListing $item): void
    {
        DB::table('property_publications')->insert($item->only(['location_id', 'title', 'description', 'transaction', 'property_type', 'seller_type', 'price_cents', 'bedrooms', 'bathrooms', 'floor_area', 'acreage', 'year_built', 'available_on', 'pets_allowed']) + [
            'property_listing_id' => $item->id, 'reviewer_id' => User::factory()->create(['role' => 'network_admin'])->id,
            'authority_reference' => 'synthetic-test-approval', 'approved_at' => now(), 'expires_at' => now()->addWeek(),
        ]);
    }

    private function property(string $slug, string $title, string $status, string $transaction = 'sale'): PropertyListing
    {
        $item = PropertyListing::create([
            'owner_id' => User::factory()->create()->id,
            'location_id' => Location::where('slug', $slug)->sole()->id,
            'title' => $title,
            'description' => 'A property record used to test public visibility and filters.',
            'transaction' => $transaction,
            'property_type' => 'house',
            'seller_type' => 'owner',
            'price_cents' => 35_000_000,
            'bedrooms' => 3,
        ]);
        $item->forceFill(['status' => $status])->save();

        return $item;
    }
}
