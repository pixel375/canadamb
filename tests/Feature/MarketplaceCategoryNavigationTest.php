<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\Marketplace;
use App\Support\MarketplaceCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketplaceCategoryNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const MAIN = 'https://canadamb.ca';

    private const CITY = 'https://brandonmb.ca';

    public function test_existing_leaf_taxonomy_maps_once_into_main_category_groups(): void
    {
        $flat = Marketplace::CATEGORIES;
        $grouped = MarketplaceCategories::grouped($flat);
        $leaf = [];
        foreach ($grouped as $group) {
            foreach ($group['available'] as $slug => $label) {
                $this->assertArrayNotHasKey($slug, $leaf, "A category is duplicated: $slug");
                $this->assertSame($flat[$slug], $label);
                $leaf[$slug] = $label;
            }
        }
        $this->assertEqualsCanonicalizing(array_keys($flat), array_keys($leaf));
        $this->assertSame(['cars', 'powersports', 'rvs', 'trailers', 'auto-parts'],
            MarketplaceCategories::childSlugs('vehicles', $flat));
        $this->assertSame([], MarketplaceCategories::childSlugs('real-estate', $flat));
    }

    public function test_first_visit_shows_main_categories_before_listings_with_explicit_view_all(): void
    {
        $seller = User::factory()->create();
        $this->published($seller, 'Visible Manitoba sports car', 'cars', 'brandon');
        $this->published($seller, 'Visible Manitoba loveseat', 'furniture', 'elkhorn');

        foreach ([self::MAIN, self::CITY] as $portal) {
            $this->get($portal.'/marketplace')->assertOk()
                ->assertSee('What are you looking for?')
                ->assertSee('Vehicles &amp; Motors', false)
                ->assertSee('Home &amp; Living', false)
                ->assertSee('href="/marketplace?view=all"', false)
                ->assertSee('href="/marketplace?group=vehicles"', false)
                ->assertSee('aria-label="Vehicles &amp; Motors subcategories"', false)
                ->assertSee('href="/marketplace?category=cars"', false)
                ->assertSee('href="/marketplace?category=rvs"', false)
                ->assertSee('class="market-category-card market-category-parent"', false)
                ->assertSee('Real Estate')
                ->assertSee('Coming later')
                ->assertSee('href="/real-estate"', false)
                ->assertSee('class="market-category-icon"', false)
                ->assertDontSee('🚗')
                ->assertDontSee('🧸')
                ->assertDontSee('Visible Manitoba sports car');
        }
        $this->get(self::MAIN.'/marketplace?view=all')->assertOk()
            ->assertSee('Visible Manitoba sports car')->assertSee('Visible Manitoba loveseat')
            ->assertSee('Browse categories instead');
        $this->get(self::CITY.'/marketplace?view=all')->assertOk()
            ->assertSee('Visible Manitoba sports car')->assertDontSee('Visible Manitoba loveseat');
    }

    public function test_location_only_visit_remains_category_first_and_keeps_location_scope(): void
    {
        $seller = User::factory()->create();
        $this->published($seller, 'Brandon family car', 'cars', 'brandon');
        $this->published($seller, 'Elkhorn family car', 'cars', 'elkhorn');

        $this->get(self::MAIN.'/marketplace?location=brandon')->assertOk()
            ->assertSee('What are you looking for?')
            ->assertSee('Browsing <strong>Brandon</strong> listings.', false)
            ->assertSee('href="/marketplace?group=vehicles&amp;location=brandon"', false)
            ->assertSee('href="/marketplace?category=cars&amp;location=brandon"', false)
            ->assertSee('href="/marketplace?view=all&amp;location=brandon"', false)
            ->assertSee('type="hidden" name="location" value="brandon"', false)
            ->assertDontSee('Brandon family car');

        $this->get(self::MAIN.'/marketplace?group=vehicles&location=brandon')->assertOk()
            ->assertSee('Cars &amp; Trucks', false)
            ->assertSee('href="/marketplace?category=cars&amp;location=brandon"', false)
            ->assertSee('href="/marketplace?group=vehicles&amp;view=all&amp;location=brandon"', false)
            ->assertSee('href="/marketplace?location=brandon"', false)
            ->assertDontSee('Brandon family car');

        $this->get(self::MAIN.'/marketplace?category=cars&location=brandon')->assertOk()
            ->assertSee('Brandon family car')
            ->assertDontSee('Elkhorn family car')
            ->assertSee('href="/marketplace?group=vehicles&amp;location=brandon"', false);

        $this->get(self::MAIN.'/marketplace?view=all&location=brandon')->assertOk()
            ->assertSee('Brandon family car')
            ->assertDontSee('Elkhorn family car')
            ->assertSee('href="/marketplace?location=brandon"', false);

        // City portals enforce their own scope even when a visitor supplies
        // another town in an unrecognized location query parameter.
        $this->get(self::CITY.'/marketplace?location=elkhorn')->assertOk()
            ->assertSee('What are you looking for?')
            ->assertDontSee('href="/marketplace?group=vehicles&amp;location=elkhorn"', false);
    }

    public function test_main_group_subcategory_direct_legacy_links_and_search_keep_city_permissions(): void
    {
        $seller = User::factory()->create();
        $this->published($seller, 'Used family car', 'cars', 'brandon');
        $this->published($seller, 'Kitchen sofa', 'furniture', 'brandon');
        $this->published($seller, 'Elkhorn truck', 'cars', 'elkhorn');

        $this->get(self::MAIN.'/marketplace?group=vehicles')->assertOk()
            ->assertSee('Cars &amp; Trucks', false)
            ->assertSee('Motorcycles &amp; Powersports', false)
            ->assertSee('href="/marketplace?category=cars"', false)
            ->assertSee('href="/marketplace?group=vehicles&amp;view=all"', false)
            ->assertDontSee('Used family car');
        $this->get(self::MAIN.'/marketplace?group=vehicles&view=all')->assertOk()
            ->assertSee('Used family car')->assertSee('Elkhorn truck')->assertDontSee('Kitchen sofa')
            ->assertSee('All in Vehicles &amp; Motors', false)->assertSee('1 active filter')
            ->assertSee('href="/marketplace?view=all">Search across all categories', false);
        $this->get(self::CITY.'/marketplace?group=vehicles&view=all')->assertOk()
            ->assertSee('Used family car')->assertDontSee('Elkhorn truck')->assertDontSee('Kitchen sofa');
        $this->get(self::MAIN.'/marketplace?category=cars')->assertOk()
            ->assertSee('Used family car')->assertSee('Elkhorn truck')->assertDontSee('Kitchen sofa');
        $this->get(self::MAIN.'/marketplace?group=vehicles&view=all&category=furniture')->assertOk()
            ->assertSee('Kitchen sofa')->assertDontSee('Used family car');
        $this->get(self::MAIN.'/marketplace?group=vehicles&view=all&q=Kitchen&location=brandon')->assertOk()
            ->assertSee('No listings match your search')
            ->assertSee('Search across all categories')
            ->assertSee('href="/marketplace?q=Kitchen&amp;view=all&amp;location=brandon', false);
        $this->get(self::MAIN.'/marketplace?q=Kitchen')->assertOk()
            ->assertSee('Kitchen sofa')->assertDontSee('Elkhorn truck');
        $this->getJson(self::MAIN.'/api/v1/marketplace?group=vehicles')->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->get(self::MAIN.'/marketplace?group=unrecognized')->assertSessionHasErrors('group');
    }

    public function test_negotiable_filter_and_individual_removal_preserve_portal_and_explicit_scope(): void
    {
        $seller = User::factory()->create();
        $car = $this->published($seller, 'Negotiable car fixture', 'cars', 'brandon');
        $car->forceFill(['negotiable' => true, 'attributes' => ['make' => 'Honda']])->save();
        $this->published($seller, 'Fixed price car fixture', 'cars', 'brandon');
        $remote = $this->published($seller, 'Remote negotiable fixture', 'cars', 'elkhorn');
        $remote->forceFill(['negotiable' => true, 'attributes' => ['make' => 'Honda']])->save();
        $path = '/marketplace?category=cars&make=Honda&negotiable=yes';
        $this->get(self::CITY.$path)->assertOk()->assertSee($car->title)
            ->assertDontSee($remote->title)->assertDontSee('Fixed price car fixture')
            ->assertSee('aria-label="Remove Negotiable price: Yes"', false)
            ->assertSee('aria-label="Remove Make / manufacturer: Honda"', false);
        $response = $this->withCookie('canadamb_community', 'brandon')->get(self::MAIN.$path.'&location=')
            ->assertOk()->assertSee($car->title)->assertSee($remote->title);
        $category = collect($response->viewData('removableFilters'))->firstWhere('label', 'Category: Cars & Trucks');
        $this->assertNotNull($category);
        $this->assertArrayNotHasKey('category', $category['params']);
        $this->assertArrayNotHasKey('make', $category['params']);
        $this->assertSame('yes', $category['params']['negotiable']);
        $response->assertSee('href="/marketplace?negotiable=yes&amp;view=all&amp;location="', false);
        $this->get(self::MAIN.'/marketplace?negotiable=yes&view=all&location=')->assertOk()
            ->assertSee($remote->title)->assertDontSee('Fixed price car fixture');
        $this->getJson(self::CITY.'/api/v1/marketplace?negotiable=yes')->assertOk()->assertJsonPath('meta.total', 1);
        $this->get(self::CITY.'/marketplace?negotiable=invalid')->assertSessionHasErrors('negotiable');
    }

    public function test_results_pagination_preserves_explicit_all_manitoba_and_category_group(): void
    {
        $seller = User::factory()->create();
        for ($i = 1; $i <= 19; $i++) {
            $this->published($seller, 'Car page fixture '.$i, 'cars', $i % 2 ? 'brandon' : 'elkhorn');
        }
        $this->published($seller, 'Excluded sofa fixture', 'furniture', 'brandon');
        $this->withCookie('canadamb_community', 'brandon')->get(self::MAIN.'/marketplace?group=vehicles&view=all&location=')
            ->assertOk()->assertSee('19 results')->assertSee('name="group" value="vehicles"', false)
            ->assertSee('name="view" value="all"', false)->assertSee('location=&amp;page=2', false)
            ->assertDontSee('Excluded sofa fixture');
        $this->get(self::MAIN.'/marketplace?group=vehicles&view=all&location=&page=2')
            ->assertOk()->assertSee('19 results')->assertSee('Car page fixture 1');
        $emptyPage = $this->get(self::MAIN.'/marketplace?group=vehicles&view=all&location=&page=3&unused=1')
            ->assertOk()->assertSee('No listings on this page')->assertSee('First page of listings')->assertDontSee('No listings match your search');
        $first = $emptyPage->viewData('items')->url(1);
        $emptyPage->assertSee($first);
        $this->assertStringContainsString('location=', $first);
        $this->assertStringNotContainsString('unused=', $first);
        $this->get($first)->assertOk()->assertSee('19 results');
        $this->get(self::MAIN.'/marketplace?view=all&location=winnipeg')->assertOk()->assertSee('No listings posted yet');
    }

    public function test_posting_select_uses_subcategories_but_real_estate_is_not_publicly_selectable(): void
    {
        $seller = User::factory()->create();
        $this->actingAs($seller)->get(self::MAIN.'/marketplace/new')->assertOk()
            ->assertSee('<optgroup label="Vehicles &amp; Motors">', false)
            ->assertSee('value="cars"', false)
            ->assertSee('value="rvs"', false)
            ->assertDontSee('value="real-estate"', false)
            ->assertDontSee('Public real estate listings are not yet available.');
    }

    public function test_posting_from_all_manitoba_does_not_preselect_remembered_location(): void
    {
        $member = User::factory()->create();
        $place = Location::where('slug', 'brandon')->sole();
        $this->actingAs($member)->withCookie('canadamb_community', 'brandon')
            ->get(self::MAIN.'/marketplace?location=')->assertOk()
            ->assertSee('href="/marketplace/new?location="', false);
        $this->get(self::MAIN.'/marketplace/new?location=')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location === null)
            ->assertDontSee('value="'.$place->id.'" selected', false)
            ->assertSee('href="/marketplace?location="', false);
        $this->get(self::MAIN.'/marketplace/new')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location?->id === $place->id);
        $this->get(self::CITY.'/marketplace/new?location=elkhorn')->assertOk()
            ->assertViewHas('suggestedLocation', fn ($location) => $location?->id === $place->id);
    }

    public function test_seller_profiles_keep_temporary_browse_scope_without_changing_inventory_permissions(): void
    {
        $seller = User::factory()->create();
        $first = $this->published($seller, 'Brandon seller fixture', 'cars', 'brandon');
        for ($i = 1; $i <= 12; $i++) {
            $this->published($seller, 'Elkhorn seller fixture '.$i, 'cars', 'elkhorn');
        }
        $profile = '/users/'.$seller->id;
        $this->withCookie('canadamb_community', 'brandon')->get(self::MAIN.'/marketplace/'.$first->id.'?browse=')
            ->assertOk()->assertSee('href="'.$profile.'?browse="', false);
        $page = $this->get(self::MAIN.$profile.'?browse=&category=cars')->assertOk()
            ->assertSee('name="browse" value=""', false)
            ->assertSee('href="'.$profile.'?browse=#member-listings"', false)
            ->assertSee('href="/marketplace?location="', false);
        $this->assertSame(13, $page->viewData('listings')->total());
        $next = $page->viewData('listings')->nextPageUrl();
        $this->assertStringContainsString('browse=', $next);
        $this->assertStringContainsString('listing_page=2', $next);
        $this->get(self::MAIN.$profile.'?browse=&listing_page=2')->assertOk()->assertSee('Brandon seller fixture')
            ->assertSee('href="/marketplace/'.$first->id.'?browse="', false);
        $this->get(self::CITY.$profile.'?browse=elkhorn')->assertOk()->assertSee('Brandon seller fixture')->assertDontSee('Elkhorn seller fixture');
    }

    public function test_hunting_and_trapping_discovery_and_posting_preserve_existing_scope(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $this->actingAs($seller)->get(self::CITY.'/marketplace/new?category=hunting-trapping')->assertOk()
            ->assertSee('value="hunting-trapping" selected', false);
        $this->postJson(self::CITY.'/api/v1/marketplace', [
            'title' => 'Brandon binoculars fixture', 'description' => 'Synthetic outdoor equipment listing.',
            'category' => 'hunting-trapping', 'condition' => 'good', 'price' => '50',
        ])->assertCreated();
        $item = Listing::where('title', 'Brandon binoculars fixture')->sole();
        app(Marketplace::class)->changeStatus($item, 'active', null);
        $this->published($seller, 'Elkhorn outdoor optics fixture', 'hunting-trapping', 'elkhorn');
        $this->published($seller, 'Legacy outdoor tent fixture', 'outdoor', 'brandon');
        foreach ([self::MAIN, self::CITY] as $portal) {
            $this->get($portal.'/marketplace?group=farm-outdoors')->assertOk()
                ->assertSee('Hunting &amp; Trapping', false)
                ->assertSee('href="/marketplace?category=hunting-trapping"', false)
                ->assertSee('href="/marketplace?category=outdoor"', false);
            $this->get($portal.'/marketplace?category=hunting-trapping&q=binoculars')->assertOk()
                ->assertSee($item->title)->assertDontSee('Legacy outdoor tent fixture');
            $this->get($portal.'/marketplace?category=outdoor')->assertOk()
                ->assertSee('Legacy outdoor tent fixture')->assertDontSee($item->title);
        }
        $this->getJson(self::MAIN.'/api/v1/marketplace?category=hunting-trapping')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson(self::CITY.'/api/v1/marketplace?category=hunting-trapping')->assertOk()->assertJsonPath('meta.total', 1);
        $this->get(self::CITY.'/marketplace?group=farm-outdoors&view=all')->assertOk()
            ->assertSee($item->title)->assertSee('Legacy outdoor tent fixture')->assertDontSee('Elkhorn outdoor optics fixture');
    }

    public function test_food_category_is_available_with_optional_condition_and_fixed_portal_scope(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $this->actingAs($seller)->get(self::CITY.'/marketplace/new?category=food')->assertOk()
            ->assertSee('value="food" selected', false)->assertSee('food listing rules');
        $this->postJson(self::CITY.'/api/v1/marketplace', [
            'title' => 'Brandon produce fixture', 'description' => 'Synthetic food listing.',
            'category' => 'food', 'price' => '5',
        ])->assertCreated();
        $item = Listing::where('title', 'Brandon produce fixture')->sole();
        $this->assertSame('', $item->condition);
        app(Marketplace::class)->changeStatus($item, 'active', null);
        $this->published($seller, 'Elkhorn produce fixture', 'food', 'elkhorn');
        $this->published($seller, 'Unrelated garden equipment fixture', 'home', 'brandon');
        foreach ([self::MAIN, self::CITY] as $portal) {
            $this->get($portal.'/marketplace')->assertOk()->assertSee('href="/marketplace?category=food"', false);
            $this->get($portal.'/marketplace?category=food')->assertOk()
                ->assertSee($item->title)->assertDontSee('Unrelated garden equipment fixture');
        }
        $this->getJson(self::MAIN.'/api/v1/marketplace?category=food')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson(self::CITY.'/api/v1/marketplace?category=food')->assertOk()->assertJsonPath('meta.total', 1);
        $this->get(self::CITY.'/marketplace?group=food&view=all')->assertOk()
            ->assertSee($item->title)->assertDontSee('Elkhorn produce fixture');
    }

    private function published(User $seller, string $title, string $category, string $town): Listing
    {
        $item = Listing::create([
            'user_id' => $seller->id,
            'location_id' => Location::where('slug', $town)->sole()->id,
            'category' => $category,
            'title' => $title,
            'description' => 'Synthetic community listing for category navigation tests.',
            'condition' => 'good',
            'price_cents' => 5000,
        ]);
        app(Marketplace::class)->changeStatus($item, 'active', null);

        return $item;
    }
}
