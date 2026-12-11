<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\MarketplaceSearch;
use App\Models\Site;
use App\Models\User;
use App\Support\MarketplaceSearches;
use App\Support\StagedFeatures;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\TestCase;

class MarketplaceSearchesTest extends TestCase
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

    public function test_optional_marketplace_alerts_are_private_scoped_and_keep_later_matches(): void
    {
        config(['network.marketplace_searches' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        $base = 'https://brandonmb.ca/account/marketplace-searches';
        $location = Location::where('slug', 'brandon')->sole()->id;
        $makeListing = function (User $owner, int $place, string $title, string $status = 'active') {
            $listing = Listing::create(['user_id' => $owner->id, 'location_id' => $place, 'category' => 'furniture',
                'title' => $title, 'description' => 'Furniture fixture', 'status' => $status, 'condition' => 'good', 'price_cents' => 2000]);
            $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();

            return $listing;
        };
        $makeListing($seller, $location, 'Oak old');
        $this->actingAs($member)->post($base, ['name' => 'Oak search', 'q' => 'Oak'])->assertRedirect()->assertSessionHasNoErrors();
        $search = MarketplaceSearch::sole();
        $path = $base.'/'.$search->id;
        $this->post($path.'/alerts', ['alerts' => 1, 'version' => $search->editVersion()])->assertNotFound();
        config(['network.marketplace_search_alerts' => true]);
        $this->get($base)->assertOk()->assertSee('Enable new-match alerts');
        $this->travel(2)->seconds();
        $this->post($path.'/alerts', ['alerts' => 1, 'version' => $search->editVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base)->assertOk()->assertViewHas('newCounts', fn ($counts) => $counts[$search->id] === 0);
        $this->travel(2)->seconds();
        $makeListing($seller, $location, 'Oak first new');
        $makeListing($member, $location, 'Oak own');
        $makeListing($seller, $location, 'Oak pending', 'pending');
        $makeListing($seller, Location::where('slug', 'elkhorn')->sole()->id, 'Oak remote');
        $this->travel(2)->seconds();
        $page = $this->get($base)->assertOk()->assertViewHas('newCounts', fn ($counts) => $counts[$search->id] === 1);
        $cutoff = $page->viewData('cutoff');
        $version = $search->fresh()->editVersion();
        // Saved-search alerts are no longer part of the unified notification feed.
        $local = Site::findOrFail($search->site_id);
        $network = Site::whereNull('location_id')->sole();
        $this->assertSame(1, MarketplaceSearches::alertingSearchCount($member->id, $local));
        $this->assertSame(0, MarketplaceSearches::alertingSearchCount($member->id, $network));
        $this->assertSame(0, MarketplaceSearches::alertingSearchCount($seller->id, $local));
        $this->get('https://brandonmb.ca/account/notifications')->assertOk()->assertDontSee('Oak search');
        $this->get('https://canadamb.ca/account/notifications')->assertOk()->assertDontSee('Oak search');
        $this->post('https://canadamb.ca/account/marketplace-searches/'.$search->id.'/checked', ['version' => $version, 'cutoff' => $cutoff])->assertNotFound();
        $this->actingAs($seller)->post($path.'/checked', ['version' => $version, 'cutoff' => $cutoff])->assertNotFound();
        $makeListing($seller, $location, 'Oak same second');
        $this->travel(2)->seconds();
        $makeListing($seller, $location, 'Oak later');
        $this->actingAs($member)->post($path.'/checked', ['version' => $version, 'cutoff' => $cutoff])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base)->assertOk()->assertViewHas('newCounts', fn ($counts) => $counts[$search->id] === 2);
        $this->post($path.'/alerts', ['alerts' => 0, 'version' => $version])->assertSessionHasErrors('version');
        $this->post('https://canadamb.ca/account/data-export', ['current_password' => 'password', 'section' => 'marketplace-searches'])
            ->assertOk()->assertJsonCount(1, 'records')->assertJsonPath('records.0.id', $search->id)
            ->assertJsonStructure(['records' => [['alerts', 'checked_at']]]);
        $this->post($path.'/alerts', ['alerts' => 0, 'version' => $search->fresh()->editVersion()])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base)->assertOk()->assertViewHas('newCounts', fn ($counts) => $counts[$search->id] === 0);
        $this->assertFalse($search->fresh()->alerts);
        $this->assertNull($search->fresh()->checked_at);
    }

    public function test_saved_radius_search_preserves_origin_and_can_be_edited(): void
    {
        config(['network.marketplace_searches' => true]);
        $member = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        foreach (['virden', 'elkhorn', 'brandon', 'winnipeg'] as $slug) {
            $listing = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', $slug)->sole()->id,
                'title' => 'Radius saved '.$slug, 'description' => 'Saved radius fixture', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 1000, 'status' => 'active']);
            $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        }
        $base = 'https://canadamb.ca/account/marketplace-searches';
        $filters = ['name' => 'Nearby furniture', 'location' => 'virden', 'radius' => '50', 'category' => 'furniture'];
        $this->actingAs($member)->post($base, $filters)->assertRedirect()->assertSessionHasNoErrors();
        $search = MarketplaceSearch::sole();
        $this->assertSame(50, $search->filters['radius']);
        $this->get($base)->assertOk()->assertSee('2 matching listings')->assertSee('Distance: 50 km (straight-line)');
        $this->get('https://canadamb.ca/marketplace?'.http_build_query($search->filters))->assertOk()
            ->assertSee('Radius saved elkhorn')->assertDontSee('Radius saved brandon');
        $this->get($base.'/'.$search->id.'/edit')->assertOk()->assertSee('name="radius"', false);
        $this->put($base.'/'.$search->id, array_replace($filters, ['radius' => '100', 'version' => $search->editVersion()]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base)->assertOk()->assertSee('3 matching listings');
        $this->get('https://brandonmb.ca/account/marketplace-searches/'.$search->id.'/edit')->assertNotFound();
        Location::where('slug', 'virden')->update(['selectable' => false]);
        $this->get($base)->assertOk()->assertSee('0 matching listings');
    }

    public function test_saved_marketplace_filters_are_private_and_match_public_scope(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $seller = User::factory()->withLaunchTerms()->create();
        foreach ([
            ['brandon', 'Oak desk', 'active', 2000],
            ['brandon', 'Oak hidden', 'pending', 2000],
            ['elkhorn', 'Oak rural', 'active', 2000],
            ['brandon', 'Oak expensive', 'active', 9000],
        ] as [$place, $title, $status, $price]) {
            $listing = Listing::create([
                'user_id' => $seller->id, 'location_id' => Location::where('slug', $place)->sole()->id,
                'category' => 'furniture', 'title' => $title, 'description' => 'Furniture fixture',
                'status' => $status, 'condition' => 'good', 'price_cents' => $price,
            ]);
            $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        }
        $base = 'https://brandonmb.ca/account/marketplace-searches';
        $filters = ['name' => 'My furniture', 'q' => 'Oak', 'category' => 'furniture', 'max_price' => '50', 'location' => 'elkhorn'];
        $this->actingAs($member)->post($base, $filters)->assertNotFound();
        config(['network.marketplace_searches' => true, 'network.extended_messaging' => true, 'network.commercial_planning_records' => true, 'network.broadcast_previews' => true, 'network.push_devices' => true, 'network.real_estate_public_listings' => true]);
        $inventory = StagedFeatures::inspect();
        foreach ($inventory as $feature) {
            $this->assertSame([], $feature['problems'], $feature['label']);
            $this->assertTrue($feature['ready'], $feature['label']);
        }
        $this->post($base, $filters)->assertRedirect()->assertSessionHasNoErrors();
        $search = MarketplaceSearch::sole();
        $this->assertArrayNotHasKey('location', $search->filters);
        $this->post($base, array_replace($filters, ['max_price' => '50.00', 'sort' => 'price_asc']))->assertSessionHasErrors('name');
        $this->get($base)->assertOk()->assertSee('1 matching listing')->assertSee('My furniture')->assertSee('Keywords: Oak')->assertSee('Maximum price: $50.00');
        $this->get('https://brandonmb.ca/account/profile')->assertSee('Saved Marketplace searches');
        $this->get('https://brandonmb.ca/account/saved')->assertSee('Marketplace searches');
        $this->get('https://brandonmb.ca/marketplace?'.http_build_query($search->filters))->assertSee('Oak desk')->assertDontSee('Oak hidden')->assertDontSee('Oak rural')->assertDontSee('Oak expensive');
        $path = $base.'/'.$search->id;
        $this->actingAs($seller)->post($path.'/rename', ['name' => 'Stolen'])->assertNotFound();
        $this->delete($path)->assertNotFound();
        $version = $search->fresh()->editVersion();
        $this->actingAs($member)->post($path.'/rename', ['name' => 'Updated furniture', 'version' => $version])->assertRedirect();
        $this->put($path, ['version' => $version, 'category' => ['invalid']])->assertSessionHasErrors('version')->assertSessionDoesntHaveErrors(['name', 'category']);
        $this->delete($path, ['version' => $version])->assertSessionHasErrors('version');
        $this->get($base)->assertSee('Updated furniture');
        $this->delete('https://canadamb.ca/account/marketplace-searches/'.$search->id)->assertNotFound();
        $this->get($path.'/edit')->assertOk()->assertSee('Updated furniture');
        $this->actingAs($seller)->put($path, $filters)->assertNotFound();
        $this->actingAs($member)->put($path, $filters)->assertSessionHasErrors('version');
        $this->post($path.'/rename', ['name' => 'Missing version'])->assertSessionHasErrors('version');
        $this->delete($path)->assertSessionHasErrors('version');
        $this->put($path, array_replace($filters, ['name' => 'Expanded furniture', 'max_price' => '100', 'version' => $search->fresh()->editVersion()]))->assertRedirect()->assertSessionHasNoErrors();
        $this->get($base)->assertSee('2 matching listings')->assertSee('Expanded furniture');
        $this->delete($path, ['version' => $search->fresh()->editVersion()])->assertRedirect();
        $this->assertDatabaseCount('marketplace_searches', 0);
        $car = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'cars', 'title' => 'Search detail car', 'description' => 'Vehicle fixture',
            'status' => 'active', 'condition' => 'good', 'price_cents' => 500000,
            'attributes' => ['make' => 'Honda', 'year' => '2020', 'mileage' => '45000']]);
        $car->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        $this->post($base, ['name' => 'Vehicle filters', 'category' => 'cars', 'make' => 'Honda', 'year_min' => '2018', 'mileage_max' => '50000'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $vehicleSearch = MarketplaceSearch::sole();
        $this->get($base)->assertOk()->assertSee('1 matching listing')->assertSee('Earliest model year: 2018');
        $this->get($base.'/'.$vehicleSearch->id.'/edit')->assertOk()->assertSee('name="mileage_max" value="50000"', false);
        $this->get('https://brandonmb.ca/marketplace?'.http_build_query($vehicleSearch->filters))->assertOk()->assertSee('Search detail car');
        $console = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'category' => 'gaming', 'title' => 'Saved console fixture', 'description' => 'Gaming fixture', 'status' => 'active', 'condition' => 'good', 'price_cents' => 20000,
            'attributes' => ['brand' => 'Sony', 'platform' => 'PlayStation']]);
        $console->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek(), 'negotiable' => true])->save();
        $this->post($base, ['name' => 'Console filters', 'category' => 'gaming', 'platform' => 'PlayStation', 'negotiable' => 'yes'])->assertRedirect()->assertSessionHasNoErrors();
        $consoleSearch = MarketplaceSearch::where('name', 'Console filters')->sole();
        $this->get($base)->assertOk()->assertSee('Gaming platform: PlayStation')->assertSee('Negotiable price: Yes')->assertSee('1 matching listing');
        $this->get('https://brandonmb.ca/marketplace?'.http_build_query($consoleSearch->filters))->assertOk()->assertSee($console->title)->assertDontSee('Search detail car');
        $this->get($base.'/'.$consoleSearch->id.'/edit')->assertOk()->assertSee('name="platform" value="PlayStation"', false)->assertSee('name="negotiable" value="yes" checked', false);
        $network = 'https://canadamb.ca/account/marketplace-searches';
        $this->post($network, ['name' => 'All Manitoba desks', 'q' => 'Oak', 'location' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->withCookie('canadamb_community', 'brandon')->get($network)->assertOk()
            ->assertSee('3 matching listings')->assertSee('href="/marketplace?q=Oak&amp;view=all&amp;location="', false);
        $this->get('https://canadamb.ca/marketplace?q=Oak&view=all&location=')->assertOk()->assertSee('Oak rural')->assertDontSee('Oak hidden');
        $networkSearch = MarketplaceSearch::where('name', 'All Manitoba desks')->sole();
        $this->get($network.'?browse=winnipeg')->assertOk()
            ->assertSee('href="/marketplace?q=Oak&amp;view=all&amp;location="', false)
            ->assertSee('href="/account/marketplace-searches/'.$networkSearch->id.'/edit?browse=winnipeg"', false)
            ->assertSee('href="/marketplace?view=all&amp;location=winnipeg"', false);
        $this->get($network.'/'.$networkSearch->id.'/edit?browse=winnipeg')->assertOk()
            ->assertSee('action="/account/marketplace-searches/'.$networkSearch->id.'?browse=winnipeg"', false);
        $this->post($network.'/'.$networkSearch->id.'/rename?browse=winnipeg', ['name' => 'Manitoba desks revised', 'version' => $networkSearch->editVersion()])
            ->assertRedirect('/account/marketplace-searches?browse=winnipeg');
        $this->get('https://canadamb.ca/marketplace')->assertRedirect('/marketplace?location=brandon');
    }
}
