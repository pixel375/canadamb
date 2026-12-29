<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\CommunityRadius;
use App\Support\ListingPhotos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    private const MAIN = 'https://canadamb.ca';

    private const CITY = 'https://brandonmb.ca';

    public function test_failed_new_listing_explains_when_selected_photos_must_be_chosen_again(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $editor = self::CITY.'/marketplace/new';
        $this->actingAs($seller)->from($editor)->post(self::CITY.'/marketplace', array_replace($this->listing(''), [
            'new_photos_selected' => '1',
            'photos' => [UploadedFile::fake()->image('new.jpg')],
        ]))->assertRedirect($editor)->assertSessionHasErrors('title')->assertSessionHasInput('new_photos_selected', '1');

        $this->get($editor)->assertOk()
            ->assertSee('Choose your new photos again.')
            ->assertSee('Includes the table and chairs.')
            ->assertSee('data-new-photos-selected', false);
        $this->assertDatabaseCount('listings', 0);
    }

    public function test_listing_has_one_record_and_one_canonical_domain_across_both_feeds(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $this->actingAs($seller)->get(self::CITY.'/marketplace/new')->assertOk()->assertSee('readonly', false);
        $this->post(self::CITY.'/marketplace', $this->listing('Oak table'))->assertSessionHasNoErrors()->assertRedirect('/account/listings');
        $item = Listing::sole();
        $this->assertSame('brandon', $item->location->slug);
        $this->get(self::CITY.'/marketplace')->assertDontSee('Oak table');
        $this->actingAs($admin)->post(self::MAIN."/admin/moderation/$item->id", ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::CITY.'/marketplace?q=Oak&category=furniture')->assertOk()->assertSee('Oak table');
        $this->get(self::MAIN.'/marketplace?view=all')->assertOk()->assertSee('Oak table');
        $this->get(self::CITY."/marketplace/$item->id")->assertOk()->assertSee('Oak table');
        $this->get(self::MAIN."/marketplace/$item->id")
            ->assertOk()->assertSee('Oak table')
            ->assertSee('<link rel="canonical" href="'.self::CITY."/marketplace/$item->id".'">', false)
            ->assertSee('data-share-url="'.self::CITY."/marketplace/$item->id".'"', false)
            ->assertSee('href="#listing-seller"', false)
            ->assertSee('href="/marketplace?category=furniture"', false)
            ->assertDontSee('href="/marketplace?category=furniture&amp;location=brandon"', false)
            ->assertSee('Oak table for sale in Brandon MB | CanadaMB Marketplace')
            ->assertSee('Member since');
        $this->get(self::CITY."/marketplace/$item->id")
            ->assertOk()->assertSee('<link rel="canonical" href="'.self::CITY."/marketplace/$item->id".'">', false)
            ->assertSee('href="/marketplace?category=furniture"', false);
        $this->get(self::CITY.'/sitemap.xml')->assertSee(self::CITY."/marketplace/$item->id");
        $this->get(self::MAIN.'/sitemap.xml')->assertSee('<loc>'.self::MAIN.'/marketplace</loc>', false)
            ->assertDontSee("/marketplace/$item->id");

        $this->actingAs(User::factory()->withLaunchTerms()->create())->put(self::CITY."/account/listings/$item->id", [])->assertNotFound();
        $oldReview = $item->fresh()->reviewVersion();
        $this->actingAs($seller)->put(self::CITY."/account/listings/$item->id", $this->listing('Oak dining table') + ['version' => $oldReview])->assertRedirect();
        $this->actingAs($admin)->post(self::MAIN."/admin/moderation/$item->id", ['status' => 'active', 'version' => $oldReview])->assertConflict();
        $this->actingAs($seller);
        $this->get(self::MAIN.'/marketplace')->assertDontSee('Oak table');
        $this->actingAs($admin)->post(self::MAIN."/admin/moderation/$item->id", ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::MAIN.'/marketplace?view=all')->assertSee('Oak dining table');
        $this->get(self::CITY.'/marketplace?view=all')->assertSee('Oak dining table');

        $this->actingAs($seller)->post(self::CITY."/account/listings/$item->id/status", ['status' => 'removed'])->assertSessionHasErrors('version');
        $this->post(self::CITY."/account/listings/$item->id/status", ['status' => 'removed', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::CITY.'/marketplace')->assertDontSee('Oak dining table');
        $this->get(self::MAIN.'/marketplace')->assertDontSee('Oak dining table');
        $this->get(self::CITY."/marketplace/$item->id")->assertNotFound();
        $this->assertDatabaseCount('listings', 1);
        $this->assertDatabaseHas('listing_status_history', ['listing_id' => $item->id, 'status' => 'removed']);
        $this->actingAs($admin)->get(self::MAIN.'/admin/moderation?status=removed&location='.$item->location_id)->assertOk()
            ->assertSee('Oak dining table')->assertSee('Historical record')->assertDontSee('action="/admin/moderation/'.$item->id.'"', false);
        $this->get(self::MAIN.'/admin/moderation?status=removed&location='.Location::where('slug', 'elkhorn')->sole()->id)->assertOk()->assertDontSee('Oak dining table');
    }

    public function test_manitoba_feed_includes_rural_items_that_brandon_cannot_see(): void
    {
        $rural = Location::where('slug', 'elkhorn')->sole();
        $this->actingAs(User::factory()->withLaunchTerms()->create())->postJson(self::MAIN.'/api/v1/marketplace', $this->listing('Elkhorn patio set') + ['location_id' => $rural->id])
            ->assertCreated()->assertJsonPath('data.location', 'Elkhorn');
        $item = Listing::sole();
        $this->actingAs(User::factory()->withLaunchTerms()->create(['role' => 'network_admin']))
            ->post(self::MAIN."/admin/moderation/$item->id", ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::MAIN.'/marketplace?view=all&location=elkhorn')->assertSee('Elkhorn patio set');
        $this->get(self::MAIN.'/?location=elkhorn')->assertSee('Elkhorn patio set');
        $this->get(self::CITY.'/marketplace?location=elkhorn')->assertDontSee('Elkhorn patio set');
        $this->getJson(self::CITY.'/api/v1/marketplace?location=elkhorn')->assertJsonCount(0, 'data');
        $this->get(self::CITY."/marketplace/$item->id")->assertNotFound();
        $this->get(self::MAIN."/marketplace/$item->id")->assertOk();
        $this->get(self::MAIN.'/sitemap.xml')->assertSee(self::MAIN."/marketplace/$item->id");

        $this->travel(31)->days();
        $this->get(self::MAIN."/marketplace/$item->id")->assertNotFound();
        $this->artisan('marketplace:expire')->assertSuccessful();
        $this->assertDatabaseHas('listings', ['id' => $item->id, 'status' => 'expired']);
    }

    public function test_keyword_search_combines_public_fields_and_preserves_visibility(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $rural = Location::where('slug', 'elkhorn')->sole();

        $this->actingAs($seller)->postJson(self::MAIN.'/api/v1/marketplace',
            $this->listing('Oak dining set') + ['location_id' => $rural->id])->assertCreated();
        $item = Listing::sole();
        $this->getJson(self::MAIN.'/api/v1/marketplace?q=chairs%20OAK')->assertJsonCount(0, 'data');

        $this->actingAs($admin)->post(self::MAIN."/admin/moderation/$item->id", ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->getJson(self::MAIN.'/api/v1/marketplace?q=chairs%20OAK')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::MAIN.'/api/v1/marketplace?q=oak%20missingword')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::MAIN.'/api/v1/marketplace?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::MAIN.'/api/v1/marketplace?q=_')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::MAIN.'/api/v1/marketplace?q=chairs%20OAK&location=brandon')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::CITY.'/api/v1/marketplace?q=chairs%20OAK')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_category_detail_filters_match_only_public_scoped_listings_and_validate_ranges(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $brandon = Location::where('slug', 'brandon')->sole();
        $rural = Location::where('slug', 'elkhorn')->sole();
        foreach ([
            [$brandon, 'Matching car', '2020', '45000', 'active'],
            [$brandon, 'High mileage car', 2020, 200000, 'active'],
            [$brandon, 'Old car', 2005, 45000, 'active'],
            [$brandon, 'Private car', 2020, 20000, 'pending'],
            [$rural, 'Rural car', 2021, 30000, 'active'],
        ] as [$place, $title, $year, $mileage, $status]) {
            $item = Listing::create(['user_id' => $seller->id, 'location_id' => $place->id, 'title' => $title,
                'description' => 'A vehicle fixture.', 'category' => 'cars', 'condition' => 'good', 'price_cents' => 100000,
                'status' => $status, 'attributes' => ['make' => 'Honda', 'model' => 'Civic', 'year' => $year, 'mileage' => $mileage]]);
            $item->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        }
        $this->getJson(self::CITY.'/api/v1/marketplace?category=cars&make=HONDA&year_min=2018&mileage_max=50000')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Matching car');
        $this->get(self::MAIN.'/marketplace?category=cars&make=Honda&year_min=2018&mileage_max=50000')
            ->assertOk()->assertSee('Matching car')->assertSee('Rural car')->assertDontSee('Private car')->assertDontSee('High mileage car')
            ->assertDontSee('listing-card-details', false)->assertSee('href="/marketplace/new?category=cars"', false);
        $this->actingAs($seller)->get(self::MAIN.'/marketplace/new?category=cars&location=brandon')->assertOk()
            ->assertSee('value="cars" selected', false)->assertSee('name="details[mileage]"', false);
        $this->getJson(self::CITY.'/api/v1/marketplace?category=furniture&year_min=2018')->assertUnprocessable()->assertJsonValidationErrors('year_min');
        $this->getJson(self::CITY.'/api/v1/marketplace?category=cars&year_min=2020&year_max=2010')->assertUnprocessable()->assertJsonValidationErrors('year_max');
        $this->getJson(self::CITY.'/api/v1/marketplace?category=cars&mileage_max=-1')->assertUnprocessable();
    }

    public function test_browser_submission_replay_does_not_duplicate_a_listing(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $this->actingAs($seller);
        $page = $this->get(self::CITY.'/marketplace/new')->assertOk();
        $this->assertMatchesRegularExpression('/name="submission_token" value="[a-f0-9-]{36}"/', $page->getContent());
        $this->from(self::CITY.'/marketplace/new')->post(self::CITY.'/marketplace', $this->listing('Invalid token fixture') + ['submission_token' => ['invalid']])->assertSessionHasErrors('submission_token');
        $this->get(self::CITY.'/marketplace/new')->assertOk()->assertSee('name="submission_token"', false);
        $this->assertDatabaseCount('listings', 0);
        $token = (string) Str::uuid();
        $input = $this->listing('One browser form') + ['submission_token' => $token];
        $this->post(self::CITY.'/marketplace', $input)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(self::CITY.'/marketplace', $input)->assertRedirect()->assertSessionHas('status', 'This form was already submitted. Check My listings.');
        $this->assertDatabaseCount('listings', 1);
        $this->post(self::CITY.'/marketplace', array_replace($input, ['submission_token' => (string) Str::uuid()]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('listings', 2);
        $this->postJson(self::MAIN.'/api/v1/marketplace', $this->listing('Missing provincial location'))->assertUnprocessable()->assertJsonValidationErrors('location_id');
    }

    public function test_expanded_category_details_are_persisted_and_filtered_with_portal_scope(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $rural = Location::where('slug', 'elkhorn')->sole();
        $input = ['title' => 'Gaming console fixture', 'description' => 'A gaming console.', 'category' => 'gaming', 'condition' => 'good', 'price' => '200', 'details' => ['brand' => 'Sony', 'model' => 'PS5', 'platform' => 'PlayStation', 'mileage' => '100']];
        $this->actingAs($seller)->postJson(self::CITY.'/api/v1/marketplace', $input)->assertCreated();
        $item = Listing::sole();
        $this->assertEquals(['brand' => 'Sony', 'model' => 'PS5', 'platform' => 'PlayStation'], $item->getAttribute('attributes'));
        $item->forceFill(['status' => 'active', 'published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        foreach ([[$brandon, 'Different platform fixture', 'Xbox', 'active'], [$rural, 'Rural console fixture', 'PlayStation', 'active'], [$brandon, 'Pending console fixture', 'PlayStation', 'pending']] as [$place, $title, $platform, $status]) {
            $other = Listing::create(['user_id' => $seller->id, 'location_id' => $place->id, 'title' => $title, 'description' => 'Game fixture.', 'category' => 'gaming', 'condition' => 'good', 'price_cents' => 20000, 'status' => $status, 'attributes' => ['brand' => 'Sony', 'platform' => $platform]]);
            $other->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        }
        $this->getJson(self::CITY.'/api/v1/marketplace?category=gaming&platform=playstation')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', $item->title);
        $this->get(self::MAIN.'/marketplace?category=gaming&platform=PlayStation')->assertOk()->assertSee($item->title)->assertSee('Rural console fixture')->assertDontSee('Pending console fixture')->assertDontSee('Different platform fixture');
        $this->getJson(self::CITY.'/api/v1/marketplace?category=phones&platform=PlayStation')->assertUnprocessable()->assertJsonValidationErrors('platform');
        $this->get(self::CITY.'/marketplace/'.$item->id)->assertOk()->assertSee('Platform')->assertSee('PlayStation');
    }

    public function test_seller_dashboard_filters_own_listings_with_portal_scope(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $elkhorn = Location::where('slug', 'elkhorn')->sole();
        foreach ([
            [$seller, $brandon, 'Pending oak desk', 'pending'],
            [$seller, $brandon, 'Sold patio set', 'sold'],
            [$seller, $elkhorn, 'Rural bookshelf', 'expired'],
            [$other, $brandon, 'Private outsider inventory', 'pending'],
        ] as [$user, $place, $title, $status]) {
            Listing::create([
                'user_id' => $user->id, 'location_id' => $place->id,
                'title' => $title, 'description' => 'Local furniture', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 2500, 'status' => $status,
            ]);
        }

        $this->actingAs($seller)->get(self::MAIN.'/account/listings')->assertOk()
            ->assertSee('3 listings found')->assertSee('Pending oak desk')
            ->assertSee('Sold patio set')->assertSee('Rural bookshelf')->assertDontSee('Private outsider inventory');
        $this->get(self::CITY.'/account/listings')->assertOk()->assertSee('2 listings found')->assertDontSee('Rural bookshelf');
        $this->get(self::MAIN.'/account/listings?status=pending&q=oak')->assertOk()
            ->assertSee('1 listing found')->assertSee('Pending oak desk')->assertDontSee('Sold patio set');
        $this->get(self::MAIN.'/account/listings?status=sold&q=oak')->assertOk()->assertSee('No listings match these filters.');
        $sold = Listing::where('title', 'Sold patio set')->sole();
        $rural = Listing::where('title', 'Rural bookshelf')->sole();
        $this->get(self::CITY.'/account/listings/'.$sold->id.'/duplicate')->assertOk()->assertSee('A new listing using your previous details. Previous photos are not copied.')->assertSee('Sold patio set');
        $this->assertDatabaseCount('listings', 4);
        $this->get(self::CITY.'/account/listings/'.$sold->id.'/history')->assertRedirect('/account/listings?reference='.$sold->id);
        $this->get(self::CITY.'/account/listings/'.$rural->id.'/duplicate')->assertNotFound();
        $this->actingAs($other)->get(self::MAIN.'/account/listings/'.$sold->id.'/history')->assertNotFound();
        $this->actingAs($seller);
        $this->getJson(self::MAIN.'/account/listings?status=removed')->assertUnprocessable();
    }

    public function test_seller_filters_scope_expiry_reference_category_and_order_to_owned_listings(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $city = Location::where('slug', 'brandon')->sole();
        $rural = Location::where('slug', 'elkhorn')->sole();
        $items = collect();
        foreach ([[$seller, $city, 'Soon desk', 'furniture', 1000, now()->addDay()],
            [$seller, $city, 'Later desk', 'furniture', 2000, now()->addDays(20)],
            [$seller, $rural, 'Ended computer', 'computers', 3000, now()->subDay()],
            [$other, $city, 'Other private desk', 'furniture', 500, now()->addDay()]] as [$owner, $place, $title, $category, $price, $expiry]) {
            $item = Listing::create(['user_id' => $owner->id, 'location_id' => $place->id, 'title' => $title,
                'description' => 'Listing fixture', 'category' => $category, 'condition' => 'good', 'price_cents' => $price, 'status' => 'active']);
            $item->forceFill(['expires_at' => $expiry])->save();
            $items->push($item);
        }
        $base = self::MAIN.'/account/listings';
        $this->actingAs($seller)->get($base)->assertOk()->assertSee('class="more-filters" data-expanded="false"', false);
        $sorted = $this->get($base.'?location='.$city->id.'&category=furniture&status=active&q=desk&sort=price-high&browse=brandon&page=1')->assertOk()
            ->assertSee('class="more-filters" data-expanded="false"', false)->assertSee('2 listings found')->assertSeeInOrder(['Later desk', 'Soon desk'])->assertDontSee('Other private desk')->assertDontSee('Ended computer');
        $this->assertSame(1, preg_match('/<form\b[^>]*class="[^"]*\bbrowse-results-sort\b[^"]*"[^>]*>.*?<\/form>/s', $sorted->getContent(), $sortForm));
        foreach (['location' => $city->id, 'category' => 'furniture', 'q' => 'desk', 'status' => 'active', 'browse' => 'brandon'] as $key => $value) {
            $this->assertStringContainsString('name="'.$key.'" value="'.$value.'"', $sortForm[0]);
        }
        $this->assertStringNotContainsString('name="page"', $sortForm[0]);
        $this->assertStringContainsString('data-quick-filter', $sortForm[0]);
        $sorted->assertSee('type="hidden" name="sort" value="price-high"', false);
        $filtered = $this->get($base.'?expiry=soon&extra=discard')->assertOk()->assertSee('class="more-filters" data-expanded="true"', false)->assertSee('1 listing found')->assertSee('Soon desk')->assertDontSee('Later desk');
        $this->assertStringContainsString('expiry=soon', $filtered->viewData('items')->url(2));
        $this->assertStringNotContainsString('extra=', $filtered->viewData('items')->url(2));
        $this->get($base.'?expiry=ended&category=computers')->assertOk()->assertSee('Ended computer')->assertDontSee('Soon desk');
        $this->get($base.'?reference='.$items[3]->id)->assertOk()->assertSee('0 listings found')->assertDontSee('Other private desk');
        $this->getJson(self::CITY.'/account/listings?location='.$rural->id)->assertUnprocessable();
    }

    public function test_versioned_listing_edits_do_not_unpublish_unchanged_content(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $data = $this->listing('Oak desk');
        $this->actingAs($seller)->post(self::CITY.'/marketplace', $data)->assertRedirect();
        $item = Listing::sole();
        $path = self::CITY.'/account/listings/'.$item->id;
        $this->actingAs($admin)->post(self::MAIN.'/admin/moderation/'.$item->id, ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $version = $item->fresh()->reviewVersion();
        $this->actingAs($seller)->get($path.'/edit?return_filters%5Bq%5D=0&return_filters%5Bsort%5D=oldest')->assertOk()
            ->assertSee('name="return_filters[q]" value="0"', false)
            ->assertSee('href="/account/listings?q=0&amp;sort=oldest"', false);
        $this->get($path.'/history?return_filters%5Bsort%5D=oldest')->assertRedirect('/account/listings?reference='.$item->id);
        $this->put($path, $data + ['version' => $version, 'return_filters' => ['q' => '0', 'sort' => 'oldest']])
            ->assertRedirect('/account/listings?q=0&sort=oldest')->assertSessionHas('status', 'No changes. Your listing status is unchanged.');
        $this->assertSame('active', $item->fresh()->status);
        $this->put($path, array_replace($data, ['title' => 'Revised desk', 'version' => $version]))->assertRedirect()->assertSessionHas('status', 'Listing submitted for review.');
        $this->mock(ListingPhotos::class, function ($mock) {
            $mock->shouldNotReceive('store');
        });
        $this->put($path, ['version' => $version])->assertConflict();
        $this->put($path, $data)->assertSessionHasErrors('version');
        $this->post($path.'/status', ['status' => 'removed', 'version' => $version])->assertConflict();
        $this->assertSame('Revised desk', $item->fresh()->title);
        $this->assertSame('pending', $item->fresh()->status);
    }

    public function test_bulk_listing_status_changes_are_atomic_versioned_and_portal_scoped(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $items = collect();
        foreach ([[$seller, 'brandon'], [$seller, 'brandon'], [$seller, 'elkhorn'], [$other, 'brandon']] as [$member, $place]) {
            $item = Listing::create(['user_id' => $member->id, 'location_id' => Location::where('slug', $place)->sole()->id,
                'title' => 'Batch listing', 'description' => 'Local furniture', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 1000, 'status' => 'active']);
            $item->forceFill(['expires_at' => now()->addDay()])->save();
            $items->push($item->fresh());
        }
        $url = self::CITY.'/account/listings/batch-status';
        $versions = $items->mapWithKeys(fn ($item) => [$item->id => $item->reviewVersion()])->all();
        $input = ['status' => 'sold', 'listings' => [$items[0]->id, $items[1]->id], 'versions' => $versions, 'confirm_batch' => '1'];
        $this->actingAs($seller)->get(self::CITY.'/account/listings')->assertOk()->assertDontSee('Manage selected listings')
            ->assertDontSee('Mark active listings sold')->assertDontSee('Renew expired listings for 7 days');
        $this->post($url, array_replace($input, ['listings' => [$items[0]->id, $items[2]->id]]))->assertNotFound();
        $this->post($url, array_replace($input, ['listings' => [$items[0]->id, $items[3]->id]]))->assertNotFound();
        $this->post($url, array_replace($input, ['versions' => array_replace($versions, [$items[1]->id => str_repeat('0', 64)])]))->assertSessionHasErrors('listings');
        $this->assertSame('active', $items[0]->fresh()->status);
        $this->post($url, $input + ['return_filters' => ['q' => '0', 'sort' => 'oldest']])
            ->assertRedirect('/account/listings?q=0&sort=oldest')->assertSessionHasNoErrors();
        $this->get(self::CITY.'/account/listings?status=sold')->assertOk()->assertDontSee('Manage selected listings')
            ->assertSee('href="/account/listings/'.$items[0]->id.'/duplicate?return_filters%5Bstatus%5D=sold"', false);
        $this->get(self::CITY.'/account/listings/'.$items[0]->id.'/duplicate?return_filters%5Bstatus%5D=sold')->assertOk()
            ->assertSee('name="return_filters[status]" value="sold"', false);
        $this->assertSame('sold', $items[0]->fresh()->status);
        $this->assertSame('sold', $items[1]->fresh()->status);
        $this->assertSame('active', $items[2]->fresh()->status);
        $this->assertSame('active', $items[3]->fresh()->status);
        $this->assertDatabaseCount('listing_status_history', 2);
    }

    public function test_selected_moderation_is_independent_atomic_and_versioned(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $location = Location::where('slug', 'brandon')->sole()->id;
        $items = collect();
        foreach ([$seller, $seller, $reviewer] as $owner) {
            $items->push(Listing::create(['user_id' => $owner->id, 'location_id' => $location,
                'title' => 'Selected review item', 'description' => 'Local furniture', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 1000, 'status' => 'pending'])->fresh());
        }
        $url = self::MAIN.'/admin/moderation/selected';
        $versions = $items->mapWithKeys(fn ($item) => [$item->id => $item->reviewVersion()])->all();
        $data = ['status' => 'active', 'listings' => [$items[0]->id, $items[1]->id], 'versions' => $versions, 'confirm_review' => '1'];
        $this->actingAs($seller)->post($url, $data)->assertForbidden();
        $this->actingAs($reviewer)->get(self::MAIN.'/admin/moderation')->assertOk()->assertDontSee('Review selected listings');
        DB::enableQueryLog();
        try {
            foreach (['' => 2, '?status=pending' => 2, '?status=active' => 0, '?q=unmatched' => 0,
                '?location='.$location => 2, '?page=2&reports_page=2' => 2] as $suffix => $expected) {
                DB::flushQueryLog();
                $page = $this->get(self::MAIN.'/admin/moderation'.$suffix)->assertOk();
                $this->assertSame($expected, $page->viewData('items')->total());
                $this->assertSame(0, $page->viewData('reports')->total());
                $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                $this->assertCount(0, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select count(*) as aggregate from listings ')));
                $this->assertCount(1, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select status, count(*) as total from listings ')));
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->post($url, array_replace($data, ['listings' => [$items[0]->id, $items[2]->id]]))->assertForbidden();
        $this->post($url, array_replace($data, ['versions' => array_replace($versions, [$items[1]->id => str_repeat('0', 64)])]))->assertSessionHasErrors('listings');
        $this->post($url, array_replace($data, ['status' => 'rejected']))->assertSessionHasErrors('reason');
        $this->assertSame('pending', $items[0]->fresh()->status);
        $this->assertDatabaseCount('listing_status_history', 0);
        $this->get(self::MAIN.'/admin/moderation?status=pending&report_status=resolved&reports_page=2')->assertOk()->assertSee('name="return_filters[reports_page]" value="2"', false);
        $this->postJson($url, $data + ['return_filters' => ['q' => ['invalid']]])->assertUnprocessable();
        $this->post($url, $data + ['return_filters' => ['status' => 'pending', 'q' => '0', 'page' => '3', 'reports_page' => '2', 'redirect' => 'https://example.test']])->assertRedirect('/admin/moderation?status=pending&q=0&reports_page=2#listing-review-results')->assertSessionHasNoErrors();
        $this->assertSame('active', $items[0]->fresh()->status);
        $this->assertSame('active', $items[1]->fresh()->status);
        $this->assertSame('pending', $items[2]->fresh()->status);
        $this->assertNotNull($items[0]->fresh()->expires_at);
        $this->assertDatabaseCount('listing_status_history', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'listing.active', 'actor_id' => $reviewer->id]);
        $versions = $items->mapWithKeys(fn ($item) => [$item->id => $item->fresh()->reviewVersion()])->all();
        $this->post($url, array_replace($data, ['status' => 'removed', 'reason' => 'Duplicate public advertisements', 'versions' => $versions]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('removed', $items[0]->fresh()->status);
        $this->assertSame('removed', $items[1]->fresh()->status);
        $this->assertDatabaseCount('listing_status_history', 4);
    }

    public function test_member_inventory_is_paginated_searchable_and_never_includes_private_or_other_portal_listings(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $other = User::factory()->withLaunchTerms()->create();
        $brandon = Location::where('slug', 'brandon')->sole()->id;
        $rural = Location::where('slug', 'elkhorn')->sole()->id;
        foreach (range(1, 13) as $index) {
            $listing = Listing::create(['user_id' => $seller->id, 'location_id' => $brandon, 'title' => 'Local item '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
                'description' => 'A public item for sale.', 'category' => 'furniture', 'condition' => 'good', 'price_cents' => $index * 100]);
            $listing->forceFill(['status' => 'active', 'expires_at' => now()->addDay(), 'published_at' => now()])->save();
        }
        foreach ([[$seller, $brandon, 'Hidden pending listing', 'pending'], [$seller, $rural, 'Rural public listing', 'active'], [$other, $brandon, 'Different seller listing', 'active']] as [$owner, $place, $title, $status]) {
            $listing = Listing::create(['user_id' => $owner->id, 'location_id' => $place, 'title' => $title, 'description' => 'A fixture listing.',
                'category' => 'furniture', 'condition' => 'good', 'price_cents' => 100]);
            $listing->forceFill(['status' => $status, 'expires_at' => now()->addDay(), 'published_at' => now()])->save();
        }
        $url = self::CITY.'/users/'.$seller->id;
        $this->get($url.'?sort=price-low')->assertOk()->assertSee('13 active listings')->assertSee('Local item 01')->assertDontSee('Local item 13')
            ->assertDontSee('Hidden pending listing')->assertDontSee('Rural public listing')->assertDontSee('Different seller listing')->assertDontSee($seller->email);
        $this->get($url.'?sort=price-low&listing_page=2')->assertOk()->assertSee('Local item 13')->assertDontSee('Local item 01')
            ->assertSee('action="/users/'.$seller->id.'#member-listings"', false)->assertDontSee('type="hidden" name="listing_page"', false)
            ->assertDontSee('Remove Sort:');
        $this->get($url.'?q=Local%2003')->assertOk()->assertSee('Local item 03')->assertDontSee('Local item 04');
        $this->get(self::MAIN.'/users/'.$seller->id.'?q=Rural')->assertOk()->assertSee('Rural public listing');
    }

    public function test_expired_listing_renewal_after_review_is_seven_days_and_edits_do_not_extend_active_period(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $rural = Location::where('slug', 'elkhorn')->sole();
        $this->actingAs($owner)->postJson(self::MAIN.'/api/v1/marketplace', $this->listing('Renewal fixture') + ['location_id' => $rural->id])->assertCreated();
        $item = Listing::sole();
        $moderate = self::MAIN.'/admin/moderation/'.$item->id;
        $status = self::MAIN.'/account/listings/'.$item->id.'/status';
        $this->actingAs($admin)->post($moderate, ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->assertSame(now()->addDays(30)->timestamp, $item->fresh()->expires_at->timestamp);
        $this->travel(31)->days();
        $this->artisan('marketplace:expire')->assertSuccessful();
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post($status, ['status' => 'pending', 'version' => $item->fresh()->reviewVersion()])->assertNotFound();
        $this->actingAs($owner)->get(self::MAIN.'/account/listings?status=expired')->assertOk()->assertSee('Renew for 7 days');
        $version = $item->fresh()->reviewVersion();
        $this->post($status, ['status' => 'pending', 'version' => $version])->assertRedirect();
        $this->assertSame('pending', $item->fresh()->status);
        $this->post($status, ['status' => 'pending', 'version' => $version])->assertConflict();
        $this->actingAs($admin)->post($moderate, ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $expires = $item->fresh()->expires_at->timestamp;
        $this->assertSame(now()->addDays(7)->timestamp, $expires);
        $this->travel(1)->days();
        $item->refresh()->forceFill(['status' => 'pending'])->save();
        $this->post($moderate, ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->assertSame($expires, $item->fresh()->expires_at->timestamp);
    }

    public function test_seller_renewal_at_exact_expiry_is_consistent_for_single_and_batch_actions(): void
    {
        $this->freezeSecond();
        $seller = User::factory()->withLaunchTerms()->create();
        $items = collect();
        foreach (range(1, 2) as $index) {
            $item = Listing::create(['user_id' => $seller->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
                'title' => 'Expiry boundary '.$index, 'description' => 'A test listing.', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 1000, 'status' => 'active']);
            $item->forceFill(['published_at' => now()->subDays(30), 'expires_at' => now()])->save();
            $items->push($item->fresh());
        }
        $this->actingAs($seller)->get(self::CITY.'/marketplace/'.$items[0]->id)->assertNotFound();
        $this->get(self::CITY.'/account/listings?expiry=ended')->assertOk()
            ->assertDontSee('Renew expired listings for 7 days')->assertDontSee('Mark active listings sold');
        $path = self::CITY.'/account/listings/'.$items[0]->id.'/status';
        $version = $items[0]->reviewVersion();
        $this->post($path, ['status' => 'sold', 'version' => $version])->assertConflict();
        $this->post($path, ['status' => 'pending', 'version' => $version, 'return_filters' => ['expiry' => 'ended']])->assertRedirect('/account/listings?expiry=ended');
        $this->post(self::CITY.'/account/listings/batch-status', ['status' => 'pending', 'listings' => [$items[1]->id],
            'versions' => [$items[1]->id => $items[1]->reviewVersion()], 'confirm_batch' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('pending', $items[0]->fresh()->status);
        $this->assertSame('pending', $items[1]->fresh()->status);
    }

    public function test_seller_expiry_dashboard_is_accurate_before_scheduler_and_keeps_browse_context(): void
    {
        $this->freezeSecond();
        $seller = User::factory()->withLaunchTerms()->create();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $items = collect();
        foreach (['Due now desk' => now(), 'Still visible desk' => now()->addDay()] as $title => $expiry) {
            $item = Listing::create(['user_id' => $seller->id, 'location_id' => $winnipeg->id,
                'title' => $title, 'description' => 'Seller expiry fixture.', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 1000, 'status' => 'active']);
            $item->forceFill(['published_at' => now()->subDays(30), 'expires_at' => $expiry])->save();
            $items->push($item->fresh());
        }
        $base = self::MAIN.'/account/listings';
        $this->actingAs($seller)->withCookie('canadamb_community', 'winnipeg');
        DB::enableQueryLog();
        try {
            foreach ([self::MAIN => 2, self::CITY => 0] as $host => $total) {
                foreach (['' => $total, '?status=expired' => min(1, $total), '?status=active' => min(1, $total),
                    '?status=pending' => 0, '?expiry=ended' => min(1, $total), '?page=2' => $total] as $suffix => $expected) {
                    DB::flushQueryLog();
                    $page = $this->get($host.'/account/listings'.$suffix)->assertOk();
                    $this->assertSame($expected, $page->viewData('items')->total());
                    $this->assertSame($suffix === '?expiry=ended' ? 0 : min(1, $total), $page->viewData('soonCount'));
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from listings')));
                    $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'as effective_status, count(*) as total') && str_contains($sql, 'from listings')));
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $expired = $this->get($base.'?status=expired&browse=brandon')->assertOk()
            ->assertSee('Due now desk')->assertDontSee('Still visible desk')
            ->assertSee('data-status="expired"', false)
            ->assertSee('name="browse" value="brandon"', false)
            ->assertSee('href="/account/listings/'.$items[0]->id.'/duplicate?return_filters%5Bstatus%5D=expired&amp;browse=brandon"', false);
        $this->assertSame(1, (int) $expired->viewData('counts')['expired']);
        $this->assertSame(1, (int) $expired->viewData('counts')['active']);
        $expired->assertSee('owner-status-navigation')->assertSee('Expiring within 7 days (1)');
        $this->get($base.'?expiry=soon&browse=brandon')->assertOk()
            ->assertSee('Still visible desk')->assertDontSee('Due now desk')->assertSee('Clear expiry filter');
        $this->assertStringContainsString('browse=brandon', $expired->viewData('items')->url(2));
        $this->get($base.'?status=active&browse=brandon')->assertOk()->assertSee('Still visible desk')->assertDontSee('Due now desk');
        $this->get(self::CITY.'/account/listings?status=expired&browse=winnipeg')->assertOk()->assertDontSee('Due now desk');
        $this->assertSame('active', $items[0]->fresh()->status);
        $this->get($base.'/'.$items[0]->id.'/history?browse=brandon')->assertRedirect('/account/listings?reference='.$items[0]->id.'&browse=brandon');
        $this->get($base.'/'.$items[0]->id.'/duplicate?browse=brandon')->assertOk()
            ->assertSee('action="/marketplace?location=brandon"', false);
        $this->post(self::MAIN.'/marketplace?location=brandon', $this->listing('New Winnipeg desk') + ['location_id' => $winnipeg->id])
            ->assertRedirect('/account/listings?browse=brandon');
        $this->assertDatabaseHas('listings', ['title' => 'New Winnipeg desk', 'location_id' => $winnipeg->id, 'user_id' => $seller->id]);
        $this->post($base.'/'.$items[0]->id.'/status?browse=brandon', ['status' => 'pending', 'version' => $items[0]->reviewVersion(), 'return_filters' => ['status' => 'expired']])
            ->assertRedirect('/account/listings?status=expired&browse=brandon')
            ->assertSessionHas('status', 'Renewal submitted for review. Once approved, the listing is available for another 7 days.');
        $this->assertSame('pending', $items[0]->fresh()->status);
        $this->get(self::MAIN.'/marketplace')->assertRedirect('/marketplace?location=winnipeg');
    }

    public function test_active_listing_with_missing_deadline_can_be_reviewed_without_becoming_public(): void
    {
        $this->freezeSecond();
        $seller = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $place = Location::where('slug', 'brandon')->sole();
        $item = Listing::create(['user_id' => $seller->id, 'location_id' => $place->id,
            'title' => 'Missing deadline fixture', 'description' => 'A legacy listing without an expiry date.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 1000, 'status' => 'active']);
        $item->forceFill(['published_at' => now()->subDays(30), 'expires_at' => null])->save();
        $base = self::CITY.'/account/listings';
        $this->actingAs($seller)->get(self::CITY.'/marketplace/'.$item->id)->assertNotFound();
        $this->get($base.'?status=active')->assertOk()->assertDontSee('Missing deadline fixture');
        $this->get($base.'?status=expired&expiry=ended')->assertOk()
            ->assertSee('Missing deadline fixture')->assertSee('Publication deadline missing')
            ->assertSee('data-status="expired"', false);
        $this->get($base.'/'.$item->id.'/history')->assertRedirect('/account/listings?reference='.$item->id);
        $this->assertSame('active', $item->fresh()->status);
        $this->post($base.'/'.$item->id.'/status', ['status' => 'sold', 'version' => $item->fresh()->reviewVersion()])->assertConflict();
        $this->artisan('marketplace:expire')->assertSuccessful();
        $this->artisan('marketplace:expire')->assertSuccessful();
        $this->assertSame('expired', $item->fresh()->status);
        $this->assertDatabaseHas('listing_status_history', ['listing_id' => $item->id, 'status' => 'expired', 'reason' => 'Missing publication deadline; listing was not public.']);
        $this->assertDatabaseCount('listing_status_history', 1);
        $this->post($base.'/'.$item->id.'/status', ['status' => 'pending', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::CITY.'/marketplace/'.$item->id)->assertNotFound();
        $this->actingAs($admin)->post(self::MAIN.'/admin/moderation/'.$item->id, ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->assertSame(now()->addDays(7)->timestamp, $item->fresh()->expires_at->timestamp);
        $this->get(self::CITY.'/marketplace/'.$item->id)->assertOk();
    }

    public function test_condition_is_optional_and_can_be_cleared_without_changing_filters_or_review(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $admin = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $brandon = Location::where('slug', 'brandon')->sole();
        $data = $this->listing('Unspecified fixture');
        unset($data['condition']);
        $this->actingAs($seller)->get(self::CITY.'/marketplace/new')->assertOk()
            ->assertDontSee('Condition (optional)')->assertSee('Not applicable / not specified')
            ->assertDontSee('name="condition" required', false);
        $this->postJson(self::MAIN.'/api/v1/marketplace', $data + ['location_id' => $brandon->id, 'condition' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('condition');
        $this->postJson(self::MAIN.'/api/v1/marketplace', $data + ['location_id' => $brandon->id])
            ->assertCreated()->assertJsonPath('data.condition', '');
        $item = Listing::where('title', 'Unspecified fixture')->sole();
        $this->assertSame('', $item->condition);
        $this->post(self::CITY.'/marketplace', $this->listing('Condition fixture'))->assertSessionHasNoErrors()->assertRedirect();
        $other = Listing::where('title', 'Condition fixture')->sole();
        $this->actingAs($admin);
        foreach ([$item, $other] as $listing) {
            $this->post(self::MAIN.'/admin/moderation/'.$listing->id, ['status' => 'active', 'version' => $listing->fresh()->reviewVersion()])->assertRedirect();
        }
        foreach ([self::MAIN, self::CITY] as $host) {
            $this->get($host.'/marketplace/'.$item->id)->assertOk()->assertSee('Unspecified fixture')
                ->assertDontSee('<dt>Condition</dt>', false)->assertDontSee('class="attributes-list"', false);
            $this->get($host.'/marketplace/'.$other->id)->assertOk()->assertSee('<dt>Condition</dt>', false);
            $this->get($host.'/marketplace?view=all&condition=good')->assertOk()
                ->assertSee('Condition fixture')->assertDontSee('Unspecified fixture');
            $this->get($host.'/marketplace?view=all')->assertOk()->assertSee('Unspecified fixture');
        }
        $this->actingAs($seller)->put(self::CITY.'/account/listings/'.$other->id,
            array_replace($this->listing('Condition fixture'), ['condition' => '', 'version' => $other->fresh()->reviewVersion()]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('', $other->fresh()->condition);
        $this->assertSame('pending', $other->fresh()->status);
        $this->actingAs($admin)->post(self::MAIN.'/admin/moderation/'.$other->id,
            ['status' => 'active', 'version' => $other->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::CITY.'/marketplace/'.$other->id)->assertOk()->assertDontSee('<dt>Condition</dt>', false);
        $this->actingAs($seller)->put(self::CITY.'/account/listings/'.$item->id,
            array_replace($data, ['condition' => 'new', 'version' => $item->fresh()->reviewVersion()]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('new', $item->fresh()->condition);
        $this->actingAs($admin)->post(self::MAIN.'/admin/moderation/'.$item->id,
            ['status' => 'active', 'version' => $item->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::CITY.'/marketplace/'.$item->id)->assertOk()->assertSee('<dt>Condition</dt><dd>New</dd>', false);
        $this->actingAs($seller)->post(self::CITY.'/account/listings/'.$other->id.'/status',
            ['status' => 'sold', 'version' => $other->fresh()->reviewVersion()])->assertRedirect();
        $this->get(self::CITY.'/account/listings/'.$other->id.'/duplicate')->assertOk()->assertSee('Not applicable / not specified');
    }

    public function test_radius_search_preserves_public_filters_and_fixed_portal_scope(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $places = [
            'brandon' => [49.846944, -99.952222],
            'virden' => [49.85, -100.85],
            'elkhorn' => [49.85, -101.20],
            'winnipeg' => [49.884444, -97.146389],
            'dauphin' => [51.149444, null],
        ];
        foreach ($places as $slug => [$lat, $lon]) {
            $place = Location::where('slug', $slug)->sole();
            $place->update(['latitude' => $lat, 'longitude' => $lon]);
            $listing = Listing::create(['user_id' => $seller->id, 'location_id' => $place->id,
                'title' => 'Radius fixture '.$slug, 'description' => 'Distance fixture', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 1000, 'status' => 'active']);
            $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        }
        $this->get(self::MAIN.'/marketplace?location=virden&radius=100&condition=good')->assertOk()
            ->assertSee('100 km of Virden')->assertSee('Radius fixture brandon')->assertSee('Radius fixture elkhorn')
            ->assertSee('Radius fixture virden')->assertDontSee('Radius fixture winnipeg')->assertDontSee('Radius fixture dauphin')
            ->assertSee('name="radius"', false)->assertSee('Nearest first')->assertDontSee('Same community')->assertDontSee('Approx.');
        $nearest = $this->get(self::MAIN.'/marketplace?location=virden&radius=100&condition=good&sort=nearest')->assertOk()
            ->assertSee('Newest first')->viewData('items');
        $this->assertSame(['Radius fixture virden', 'Radius fixture elkhorn', 'Radius fixture brandon'], $nearest->pluck('title')->all());
        $filters = ['location' => 'virden', 'radius' => 100, 'condition' => 'good', 'sort' => 'nearest', 'view' => 'all'];
        $context = ['from_marketplace' => $filters];
        $listing = $nearest->first();
        $detail = '/marketplace/'.$listing->id;
        $this->get(self::MAIN.'/marketplace?'.http_build_query($filters))->assertOk()
            ->assertViewHas('browseContext', fn ($value) => $value == $context)
            ->assertSee('from_marketplace%5B', false);
        $detailQuery = '?'.http_build_query($context);
        $page = $this->get(self::MAIN.$detail.$detailQuery)->assertOk()->assertSee('Back to results');
        parse_str(parse_url($page->viewData('browseReturn'), PHP_URL_QUERY), $returned);
        $this->assertEquals($filters, $returned);
        $this->get(self::MAIN.$detail.'?from_marketplace%5Bq%5D%5B0%5D=invalid')->assertOk()->assertViewHas('browseReturn', null);
        $this->get(self::MAIN.$detail.'?'.http_build_query(['from_marketplace' => ['location' => 'virden', 'radius' => 12]]))->assertOk()->assertViewHas('browseReturn', null);
        $member = User::factory()->withLaunchTerms()->create();
        $savedResponse = $this->actingAs($member)->post(self::MAIN.$detail.'/save'.$detailQuery, ['return_to' => 'listing'])->assertRedirect();
        $this->assertStringContainsString('from_marketplace', $savedResponse->headers->get('Location'));
        $this->assertDatabaseHas('listing_favourites', ['user_id' => $member->id, 'listing_id' => $listing->id]);
        $this->get(self::MAIN.$detail.$detailQuery)->assertOk()->assertSee('Back to results');
        $this->delete(self::MAIN.$detail.'/save'.$detailQuery, ['return_to' => 'listing'])->assertRedirect();
        $this->assertDatabaseMissing('listing_favourites', ['user_id' => $member->id, 'listing_id' => $listing->id]);
        $this->getJson(self::MAIN.'/api/v1/marketplace?location=virden&radius=100&condition=good&sort=nearest')->assertOk()
            ->assertJsonPath('data.0.title', 'Radius fixture virden')->assertJsonPath('data.1.title', 'Radius fixture elkhorn')
            ->assertJsonPath('data.2.title', 'Radius fixture brandon');
        $this->get(self::MAIN.'/marketplace?location=virden&radius=25')->assertOk()
            ->assertSee('Radius fixture virden')->assertDontSee('Radius fixture brandon');
        $this->get(self::MAIN.'/marketplace?location=virden&view=all&sort=nearest')->assertOk()
            ->assertSee('Radius fixture virden')->assertDontSee('Radius fixture brandon')->assertDontSee('Same community')->assertDontSee('Nearest first');
        $this->getJson(self::MAIN.'/api/v1/marketplace?location=virden&radius=100&condition=good')->assertOk()
            ->assertJsonPath('meta.total', 3);
        $this->getJson(self::MAIN.'/api/v1/marketplace?location=virden&radius=900')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->getJson(self::MAIN.'/api/v1/marketplace?location=dauphin&radius=50')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->getJson(self::MAIN.'/api/v1/marketplace?radius=50')->assertUnprocessable()->assertJsonValidationErrors('radius');
        $this->get(self::CITY.'/marketplace?view=all&location=virden&radius=250&sort=nearest')->assertOk()
            ->assertSee('Radius fixture brandon')->assertDontSee('Radius fixture virden')->assertDontSee('Same community')->assertDontSee('Nearest first');
    }

    public function test_radius_uses_all_editorial_starter_points_and_preserves_pagination(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $places = Location::selectable()->get();
        $this->assertCount(10, $places);
        foreach ($places as $place) {
            $this->assertNotNull(CommunityRadius::point($place), $place->slug);
            $this->assertContains($place->id, CommunityRadius::within($place, 25));
        }
        $virden = $places->firstWhere('slug', 'virden');
        $elkhorn = $places->firstWhere('slug', 'elkhorn');
        $brandon = $places->firstWhere('slug', 'brandon');
        $this->assertContains($elkhorn->id, CommunityRadius::within($virden, 50));
        $this->assertNotContains($brandon->id, CommunityRadius::within($virden, 50));
        $this->assertContains($brandon->id, CommunityRadius::within($virden, 100));
        $this->assertSame('Same community', CommunityRadius::label($virden, $virden));
        $this->assertStringStartsWith('Approx. ', CommunityRadius::label($virden, $elkhorn));
        $this->assertNull(CommunityRadius::label(null, $elkhorn));
        $this->assertNull(CommunityRadius::point(new Location([
            'slug' => 'virden', 'name' => 'Different place', 'type' => 'town', 'province' => 'MB', 'selectable' => true,
        ])));
        foreach (range(1, 19) as $index) {
            $listing = Listing::create(['user_id' => $seller->id, 'location_id' => $index % 2 ? $virden->id : $elkhorn->id,
                'title' => 'Nearby fixture '.$index, 'description' => 'Distance pagination fixture', 'category' => 'furniture',
                'condition' => 'good', 'price_cents' => 1000, 'status' => 'active']);
            $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addWeek()])->save();
        }
        $path = self::MAIN.'/marketplace?location=virden&radius=50&category=furniture';
        $page = $this->get($path)->assertOk();
        $this->assertSame(19, $page->viewData('items')->total());
        $this->assertStringContainsString('radius=50', $page->viewData('items')->url(2));
        $this->assertStringContainsString('location=virden', $page->viewData('items')->url(2));
        $this->assertCount(1, $this->get($path.'&page=2')->assertOk()->viewData('items'));
        $nearestPage = $this->get($path.'&sort=nearest')->assertOk()->viewData('items');
        $this->assertSame(array_fill(0, 10, $virden->id), $nearestPage->pluck('location_id')->take(10)->all());
        $this->assertStringContainsString('sort=nearest', $nearestPage->nextPageUrl());
        $this->assertSame($elkhorn->id, $this->get($nearestPage->nextPageUrl())->assertOk()->viewData('items')->first()->location_id);
        $this->getJson(self::MAIN.'/api/v1/marketplace?location=virden&radius=50&category=furniture&page=2')->assertOk()
            ->assertJsonPath('meta.total', 19)->assertJsonCount(1, 'data');
    }

    private function listing(string $title): array
    {
        return ['title' => $title, 'description' => 'Includes the table and chairs.', 'category' => 'furniture',
            'condition' => 'good', 'price' => '200.25'];
    }
}
