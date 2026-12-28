<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\ListingCategory;
use App\Models\Location;
use App\Models\User;
use App\Support\Marketplace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class MarketplacePresentationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const NETWORK = 'https://canadamb.ca';

    private const BRANDON = 'https://brandonmb.ca';

    public function test_existing_listings_show_only_their_configured_specifications_on_both_portals(): void
    {
        $location = Location::where('slug', 'brandon')->sole();
        $seller = User::factory()->create();
        $values = [
            'make' => 'Manitoba Motor Works', 'brand' => 'Prairie Electronics', 'model' => 'Fixture 21',
            'year' => '2020', 'mileage' => '0', 'fuel' => 'Diesel', 'transmission' => 'Manual',
            'length' => '20.75', 'slides' => 0, 'type' => 'Fixture type', 'specifications' => '256 GB storage',
            'platform' => 'Fixture console', 'hours' => 1250, 'attachments' => 'Front loader',
        ];
        $formatted = array_replace($values, ['mileage' => '0 km', 'length' => '20.75 ft', 'slides' => '0', 'hours' => '1,250 h']);
        $labels = ['mileage' => 'Mileage', 'length' => 'Length', 'fuel' => 'Fuel type'];

        foreach (ListingCategory::orderBy('slug')->pluck('slug') as $category) {
            $item = $this->published($seller, $location, 'Fixture '.$category, $category, $values + ['old_field' => 'Hidden legacy specification']);
            $expected = [];
            foreach (Marketplace::FIELDS[$category] ?? [] as $field => $label) {
                $expected[$labels[$field] ?? $label] = $formatted[$field];
            }
            if ($category !== 'food') {
                $expected['Condition'] = 'Good';
            }

            foreach ([self::NETWORK, self::BRANDON] as $host) {
                $page = $this->get($host.'/marketplace/'.$item->id)->assertOk()
                    ->assertDontSee('Hidden legacy specification')
                    ->assertDontSee('listing-key-facts', false);
                $this->assertSame($expected, $this->rows($page), $category.' on '.$host);
                $this->assertSame($expected !== [], str_contains($page->getContent(), 'id="listing-details"'));
            }
        }

        $legacy = $this->published($seller, $location, 'Legacy sparse fixture', 'cars', [
            'make' => ' — ', 'model' => 'n/a', 'year' => null, 'mileage' => false,
            'transmission' => ' --- ', 'fuel' => 'unknown',
        ], condition: '');
        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $this->get($host.'/marketplace/'.$legacy->id)->assertOk()
                ->assertDontSee('id="listing-details"', false)->assertDontSee('additionalProperty', false);
        }
    }

    public function test_created_and_edited_specifications_reach_the_live_view_after_moderation(): void
    {
        $seller = User::factory()->withLaunchTerms()->create();
        $reviewer = User::factory()->withLaunchTerms()->create(['role' => 'network_admin']);
        $location = Location::where('slug', 'brandon')->sole();
        $data = [
            'title' => 'Fixture Corolla', 'category' => 'cars', 'condition' => 'good', 'price' => '18500.25',
            'description' => 'A public listing description for the Corolla.',
            'details' => ['make' => 'Toyota', 'model' => 'Corolla', 'year' => '2020', 'mileage' => '0', 'transmission' => 'Automatic', 'fuel' => 'Gasoline'],
        ];
        $this->actingAs($seller)->post(self::BRANDON.'/marketplace', $data)->assertSessionHasNoErrors()->assertRedirect();
        $item = Listing::sole();
        $path = '/marketplace/'.$item->id;
        $this->assertSame($location->id, $item->location_id);
        $this->approve($item, $reviewer);

        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $page = $this->get($host.$path)->assertOk()
                ->assertSee('<link rel="canonical" href="'.self::BRANDON.$path.'">', false)
                ->assertSee('<title>Fixture Corolla for sale in Brandon MB | CanadaMB Marketplace</title>', false)
                ->assertSee('<meta name="description" content="'.$data['description'].'">', false);
            $this->assertSame([
                'Make' => 'Toyota', 'Model' => 'Corolla', 'Year' => '2020', 'Mileage' => '0 km',
                'Fuel type' => 'Gasoline', 'Transmission' => 'Automatic', 'Condition' => 'Good',
            ], $this->rows($page));

            $metadata = $this->metadata($page);
            $this->assertSame('Product', $metadata['@type']);
            $this->assertSame(self::BRANDON.$path, $metadata['url']);
            $this->assertSame('Toyota', $metadata['brand']['name']);
            $this->assertSame('Corolla', $metadata['model']);
            $this->assertSame('18500.25', $metadata['offers']['price']);
            $this->assertSame('CAD', $metadata['offers']['priceCurrency']);
            $this->assertContains(['@type' => 'PropertyValue', 'name' => 'Mileage', 'value' => '0 km'], $metadata['additionalProperty']);
        }

        $this->actingAs($seller)->get(self::NETWORK.'/account/listings/'.$item->id.'/edit')->assertOk()
            ->assertSee('name="details[mileage]" value="0"', false);
        $data['details'] = ['make' => 'Toyota', 'model' => 'Corolla SE', 'mileage' => '45001'];
        $this->put(self::NETWORK.'/account/listings/'.$item->id, $data + [
            'version' => $item->fresh()->reviewVersion(), 'location_id' => $location->id,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get(self::BRANDON.$path)->assertNotFound();
        $this->approve($item, $reviewer);

        foreach ([self::NETWORK, self::BRANDON] as $host) {
            $page = $this->get($host.$path)->assertOk();
            $this->assertSame(['Make' => 'Toyota', 'Model' => 'Corolla SE', 'Mileage' => '45,001 km', 'Condition' => 'Good'], $this->rows($page));
            $metadata = $this->metadata($page);
            $this->assertSame('Corolla SE', $metadata['model']);
            $this->assertSame([['@type' => 'PropertyValue', 'name' => 'Mileage', 'value' => '45,001 km']], $metadata['additionalProperty']);
        }
        $this->get(self::BRANDON.'/sitemap.xml')->assertSee(self::BRANDON.$path);
        $this->get(self::NETWORK.'/sitemap.xml')->assertDontSee(self::NETWORK.$path);
    }

    public function test_public_and_saved_cards_share_the_same_three_lines_on_both_portals(): void
    {
        $location = Location::where('slug', 'brandon')->sole();
        $seller = User::factory()->create();
        $buyer = User::factory()->withLaunchTerms()->create();
        $item = $this->published($seller, $location, 'Fixture electronics card', 'electronics', [
            'brand' => 'Fixture brand', 'model' => 'Fixture model', 'specifications' => '512 GB',
        ], price: 1850000);
        $related = $this->published($seller, $location, 'Related fixture card', 'electronics');
        $this->actingAs($buyer)->post(self::BRANDON.'/marketplace/'.$item->id.'/save')->assertRedirect();

        foreach ([self::NETWORK, self::BRANDON] as $host) {
            foreach (['/', '/marketplace?q=Fixture+electronics', '/marketplace?category=electronics', '/account/saved', '/marketplace/'.$related->id] as $path) {
                $page = $this->get($host.$path)->assertOk();
                $document = $this->document($page);
                $card = $document->query('//article[@class="listing-card"][.//a[@aria-label="View Fixture electronics card"]]')->item(0);
                $this->assertNotNull($card, $host.$path);
                $content = $document->query('./div[@class="listing-content"]/*', $card);
                $this->assertSame(['h3', 'p', 'p'], array_map(fn ($node) => $node->nodeName, iterator_to_array($content)));
                $this->assertSame($item->title, Str::squish($content->item(0)->textContent));
                $this->assertSame('$18,500', Str::squish($content->item(1)->textContent));
                $this->assertSame('Brandon · 2 days ago', Str::squish($content->item(2)->textContent));
            }
            $this->get($host.'/account/saved')->assertOk()->assertSee('Unsave listing');
        }
    }

    private function published(User $seller, Location $location, string $title, string $category, array $attributes = [], string $condition = 'good', int $price = 1000): Listing
    {
        $item = (new Listing)->forceFill([
            'user_id' => $seller->id, 'location_id' => $location->id, 'title' => $title,
            'description' => 'Public fixture description.', 'category' => $category, 'condition' => $condition,
            'price_cents' => $price, 'attributes' => $attributes, 'status' => 'active',
            'published_at' => now()->subDays(2), 'expires_at' => now()->addDays(28),
        ]);
        $item->save();

        return $item;
    }

    private function approve(Listing $item, User $reviewer): void
    {
        $this->actingAs($reviewer)->post(self::NETWORK.'/admin/moderation/'.$item->id, [
            'status' => 'active', 'version' => $item->fresh()->reviewVersion(),
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    private function document(TestResponse $response): \DOMXPath
    {
        $document = new \DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new \DOMXPath($document);
    }

    private function rows(TestResponse $response): array
    {
        $rows = [];
        $xpath = $this->document($response);
        foreach ($xpath->query('//section[@aria-labelledby="listing-details"]//dl/div') as $row) {
            $rows[$xpath->evaluate('string(dt)', $row)] = $xpath->evaluate('string(dd)', $row);
        }

        return $rows;
    }

    private function metadata(TestResponse $response): array
    {
        $json = $this->document($response)->evaluate('string(//head/script[@type="application/ld+json"])');

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
