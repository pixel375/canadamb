<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SellerInventoryFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_seller_filters_are_independent_of_browsing_scope_and_never_expose_hidden_inventory(): void
    {
        $seller = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $elkhorn = Location::where('slug', 'elkhorn')->sole();
        foreach ([
            [$brandon, 'Brandon free table', 'good', 0, 'active', true],
            [$elkhorn, 'Elkhorn free table', 'good', 0, 'active', true],
            [$elkhorn, 'Elkhorn priced table', 'good', 1000, 'active', true],
            [$elkhorn, 'Elkhorn worn table', 'fair', 0, 'active', true],
            [$elkhorn, 'Hidden pending table', 'good', 0, 'pending', true],
            [$elkhorn, 'Hidden expired table', 'good', 0, 'active', false],
        ] as [$place, $title, $condition, $price, $status, $future]) {
            $item = Listing::create(['user_id' => $seller->id, 'location_id' => $place->id,
                'title' => $title, 'description' => 'Fixture table for inventory.', 'category' => 'furniture',
                'condition' => $condition, 'price_cents' => $price, 'status' => $status]);
            $item->forceFill(['published_at' => now(), 'expires_at' => $future ? now()->addWeek() : now()->subDay()])->save();
        }

        $url = 'https://canadamb.ca/users/'.$seller->id;
        $this->get($url)->assertOk()->assertSee('class="more-filters" data-expanded="false"', false);
        DB::enableQueryLog();
        try {
            foreach (['https://canadamb.ca' => 4, 'https://brandonmb.ca' => 1] as $host => $total) {
                $profile = $host.'/users/'.$seller->id;
                foreach (['', '?sort=price-high', '?listing_page=2', '?condition=good'] as $suffix) {
                    DB::flushQueryLog();
                    $page = $this->get($profile.$suffix)->assertOk()->assertViewHas('listingCount', $total);
                    $filtered = $suffix === '?condition=good';
                    $this->assertSame($filtered && $total === 4 ? 3 : $total, $page->viewData('listings')->total());
                    $queries = collect(DB::getQueryLog())->map(fn (array $query) => strtolower(str_replace(['"', chr(96)], '', $query['query'])));
                    $counts = $queries->filter(fn (string $sql) => str_contains($sql, 'select count(*) as aggregate from listings'));
                    $this->assertCount($filtered ? 2 : 1, $counts, 'Only narrowed inventory needs a second count.');
                    $this->assertCount(0, $queries->filter(fn (string $sql) => str_starts_with($sql, 'select distinct category from listings')), 'Category lookup must use a subquery.');
                    $this->assertSame(['furniture'], $page->viewData('categories')->keys()->all());
                    $page->assertDontSee('Hidden pending table')->assertDontSee('Hidden expired table');
                }
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $filteredPage = $this->get($url.'?browse=brandon&inventory_location=elkhorn&condition=good&max_price=0')
            ->assertOk()->assertSee('class="more-filters" data-expanded="true"', false)->assertSee('Elkhorn free table')->assertDontSee('Brandon free table')
            ->assertDontSee('Elkhorn priced table')->assertDontSee('Elkhorn worn table')
            ->assertDontSee('Hidden pending table')->assertDontSee('Hidden expired table')
            ->assertSee('4 active listings across Manitoba')
            ->assertSee('<p class="field-note">1 matching listing</p>', false)->assertSee('name="browse" value="brandon"', false)
            ->assertSee('value="0"', false)->assertDontSee($seller->email)
            ->assertSee('aria-label="Applied filters"', false)
            ->assertSee('Remove Community: Elkhorn filter')
            ->assertSee('Remove Maximum price: $0 filter')
            ->assertSee('href="/users/'.$seller->id.'?condition=good&amp;inventory_location=elkhorn&amp;browse=brandon#member-listings"', false);
        $this->assertMatchesRegularExpression('/<details class="more-filters" data-expanded="true"\s+open\s*>/', $filteredPage->getContent());
        $this->get($url.'?browse=brandon&inventory_location=elkhorn&condition=good')
            ->assertOk()->assertSee('Elkhorn free table')->assertSee('Elkhorn priced table')
            ->assertDontSee('Elkhorn worn table')->assertDontSee('Brandon free table');

        $this->get('https://brandonmb.ca/users/'.$seller->id.'?inventory_location=elkhorn&max_price=0')
            ->assertOk()->assertSee('Brandon free table')->assertDontSee('Elkhorn free table')
            ->assertDontSee('name="inventory_location"', false);
        $this->getJson($url.'?min_price=20&max_price=10')->assertUnprocessable()->assertJsonValidationErrors('max_price');
        $this->getJson($url.'?inventory_location=not-a-community')->assertUnprocessable()->assertJsonValidationErrors('inventory_location');
        $this->getJson($url.'?condition=unknown')->assertUnprocessable()->assertJsonValidationErrors('condition');

        $this->withCookie('canadamb_community', 'winnipeg')->get($url.'?browse=brandon&condition=unknown')
            ->assertRedirect('/users/'.$seller->id.'?browse=brandon')->assertSessionHasErrors('condition');
        $this->get($url.'?browse=brandon')->assertOk()->assertSee('Brandon free table')->assertSee('Elkhorn free table')
            ->assertDontSee('Hidden pending table');
        $this->get($url.'?browse=&listing_page=99999999')->assertRedirect('/users/'.$seller->id.'?browse=')
            ->assertSessionHasErrors('listing_page');
        $this->get('https://brandonmb.ca/users/'.$seller->id.'?browse=winnipeg&condition=unknown')
            ->assertRedirect('/users/'.$seller->id)->assertSessionHasErrors('condition');
        $this->get($url.'?browse=not-a-location&condition=unknown')->assertRedirect('/users/'.$seller->id)
            ->assertSessionHasErrors('condition');
        $this->actingAs($seller)->get('https://canadamb.ca/account/profile?browse=brandon&condition=unknown')
            ->assertRedirect('/account/profile?browse=brandon')->assertSessionHasErrors('condition');
        $this->get('https://canadamb.ca/account/profile?browse=brandon')->assertOk()->assertSee('Elkhorn free table');
        $this->get('https://brandonmb.ca/account/profile?browse=winnipeg&condition=unknown')
            ->assertRedirect('/account/profile')->assertSessionHasErrors('condition');
        config(['network.member_profiles' => false]);
        $this->get($url.'?listing_page=99999999')->assertRedirect('/users/'.$seller->id)->assertSessionHasErrors('listing_page');
        $this->getJson($url.'?listing_page[]=1')->assertUnprocessable()->assertJsonValidationErrors('listing_page');
    }
}
