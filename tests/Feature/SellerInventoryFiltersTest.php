<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->get($url.'?browse=brandon&inventory_location=elkhorn&condition=good&max_price=0')
            ->assertOk()->assertSee('class="more-filters" data-expanded="true"', false)->assertSee('Elkhorn free table')->assertDontSee('Brandon free table')
            ->assertDontSee('Elkhorn priced table')->assertDontSee('Elkhorn worn table')
            ->assertDontSee('Hidden pending table')->assertDontSee('Hidden expired table')
            ->assertSee('4 active listings across Manitoba')
            ->assertSee('1 matching listings')->assertSee('name="browse" value="brandon"', false)
            ->assertSee('value="0"', false)->assertDontSee($seller->email);

        $this->get('https://brandonmb.ca/users/'.$seller->id.'?inventory_location=elkhorn&max_price=0')
            ->assertOk()->assertSee('Brandon free table')->assertDontSee('Elkhorn free table')
            ->assertDontSee('name="inventory_location"', false);
        $this->getJson($url.'?min_price=20&max_price=10')->assertUnprocessable()->assertJsonValidationErrors('max_price');
        $this->getJson($url.'?inventory_location=not-a-community')->assertUnprocessable()->assertJsonValidationErrors('inventory_location');
        $this->getJson($url.'?condition=unknown')->assertUnprocessable()->assertJsonValidationErrors('condition');
    }
}
