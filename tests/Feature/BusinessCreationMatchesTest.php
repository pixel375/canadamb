<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessCreationMatchesTest extends TestCase
{
    use RefreshDatabase;

    private const NETWORK = 'https://canadamb.ca';

    private const LOCAL = 'https://brandonmb.ca';

    private const NEW = '/account/businesses/new';

    protected $seeder = DatabaseSeeder::class;

    public function test_formatted_duplicate_is_blocked_and_claim_link_selects_the_matched_branch(): void
    {
        $business = $this->profile('lakeview-bikes', 'Lakeview Bikes Ltd.');
        $branch = $this->branch($business, 'brandon', 'Unit 02, 123 Main St., Brandon MB R7A 1B2');
        $remote = $this->branch($business, 'winnipeg', '90 Main Street');
        $draft = $this->input('LAKEVIEW BIKES L.T.D.', '2-123 Main Street, Brandon, Manitoba R7A1B2');
        $this->actingAs(User::factory()->withLaunchTerms()->create())->get(self::NETWORK.self::NEW)
            ->assertOk()->assertSee('id="create-business"', false)->assertSee('name="name"', false);
        $this->post(self::NETWORK.'/account/businesses', $draft + ['confirm_match' => 'forged'])
            ->assertSessionHasErrors('address')->assertRedirect(self::NEW.'#business-matches');
        $this->get(self::NETWORK.self::NEW)->assertOk()->assertSee('Is this your business?')
            ->assertSee('Lakeview Bikes Ltd.')->assertSee('Claim this business')
            ->assertSee('href="/businesses/lakeview-bikes?claim_location='.$branch->id.'#claim-business-heading"', false)
            ->assertDontSee('This is not my business')->assertSee($draft['description']);
        $profile = $this->get(self::NETWORK.'/businesses/lakeview-bikes?claim_location='.$branch->id)->assertOk();
        $this->assertMatchesRegularExpression('/name="branch_ids\[\]" value="'.$branch->id.'"\s+checked/', $profile->getContent());
        $this->assertDoesNotMatchRegularExpression('/name="branch_ids\[\]" value="'.$remote->id.'"\s+checked/', $profile->getContent());
        $this->get(self::NETWORK.self::NEW)->assertOk()->assertSee($draft['description']);
        $this->assertDatabaseCount('businesses', 1);
    }

    public function test_name_typo_with_formatted_phone_and_website_still_blocks_a_duplicate(): void
    {
        $business = $this->profile('avenue-workshop', 'Avenue Motors');
        $this->branch($business, 'brandon', '98 First Ave.', [
            'phone' => '+1 (204) 555-0142 ext. 13', 'website' => 'http://www.avenuemotors.example/',
        ]);
        $input = $this->input('Avenue Motrs', '98 First Avenue') + [
            'phone' => '204-555-0142', 'website' => 'https://avenuemotors.example/?utm_source=test',
        ];
        $this->actingAs(User::factory()->withLaunchTerms()->create())->postJson(self::LOCAL.'/account/businesses', $input)
            ->assertUnprocessable()->assertJsonValidationErrors('address');
        $this->get(self::LOCAL.self::NEW)->assertOk()->assertSee('Avenue Motors')->assertDontSee('This is not my business');
        $this->assertDatabaseCount('businesses', 1);
    }

    public function test_acknowledged_shared_address_creates_a_distinct_business_and_rechecks_on_replay(): void
    {
        $existing = $this->profile('colour-studio', 'Colour Studio');
        $this->branch($existing, 'brandon', '24 Main St');
        $draft = $this->input('Maple Tailor', '24 Main Street');
        $member = User::factory()->withLaunchTerms()->create();
        $url = self::LOCAL.'/account/businesses';
        $this->actingAs($member)->post($url, $draft)->assertRedirect(self::NEW.'#business-matches');
        $screen = $this->get(self::LOCAL.self::NEW)->assertOk()->assertSee('Colour Studio')->assertSee('This is not my business — Continue')
            ->assertSee($draft['description'])->assertSee('24 Main Street');
        $this->assertSame(1, preg_match('/name="confirm_match" value="([^"]+)"/', $screen->getContent(), $token));
        $this->assertDatabaseCount('businesses', 1);
        $this->post($url, $draft + ['confirm_match' => $token[1]])->assertRedirect('/account/businesses')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('businesses', ['name' => 'Maple Tailor']);
        $this->assertDatabaseCount('businesses', 2);
        $this->post($url, $draft + ['confirm_match' => $token[1]])->assertSessionHasErrors('address');
        $this->assertDatabaseCount('businesses', 2);
    }

    public function test_pending_duplicates_remain_private_and_different_units_can_continue(): void
    {
        $pending = $this->profile('hidden-pending', 'HIDDEN Dental Group, Ltd.', 'pending');
        $this->branch($pending, 'brandon', 'Suite 4, 62 King Ave');
        $owner = User::factory()->withLaunchTerms()->create();
        $url = self::LOCAL.'/account/businesses';
        $this->actingAs($owner)->post($url, $this->input('Hidden Dental Group', '#4 62 King Avenue'))
            ->assertSessionHasErrors('address')->assertRedirect(self::NEW.'#business-matches');
        $this->get(self::LOCAL.self::NEW)->assertOk()->assertDontSee('hidden-pending')->assertDontSee('HIDDEN Dental Group, Ltd.');
        $this->post($url, $this->input('Hidden Dental Group', '#5 62 King Avenue'))
            ->assertRedirect('/account/businesses')->assertSessionHasNoErrors();
        $this->assertDatabaseCount('businesses', 2);
    }

    public function test_new_potential_matches_invalidate_an_earlier_acknowledgment(): void
    {
        $existing = $this->profile('violet-repair', 'Violet Repair');
        $this->branch($existing, 'brandon', '10 Drew Street');
        $draft = $this->input('Drew Bookshop', '10 Drew St');
        $this->actingAs(User::factory()->withLaunchTerms()->create())
            ->post(self::LOCAL.'/account/businesses', $draft)->assertRedirect(self::NEW.'#business-matches');
        $screen = $this->get(self::LOCAL.self::NEW);
        $this->assertSame(1, preg_match('/name="confirm_match" value="([^"]+)"/', $screen->getContent(), $token));
        $new = $this->profile('crane-florist', 'Crane Florist');
        $this->branch($new, 'brandon', '10 Drew Street');
        $this->post(self::LOCAL.'/account/businesses', $draft + ['confirm_match' => $token[1]])
            ->assertRedirect(self::NEW.'#business-matches');
        $this->get(self::LOCAL.self::NEW)->assertOk()->assertSee('Crane Florist')->assertSee('Violet Repair');
        $this->assertDatabaseCount('businesses', 2);
    }

    public function test_closed_location_offers_a_reopening_request_instead_of_a_second_profile(): void
    {
        $business = $this->profile('closed-workshop', 'Closed Workshop');
        $this->branch($business, 'brandon', '44 Bridge St', ['location_status' => 'closed']);
        $this->actingAs(User::factory()->withLaunchTerms()->create())->post(self::LOCAL.'/account/businesses',
            $this->input('Closed Workshop', '44 Bridge Street'))->assertSessionHasErrors('address');
        $this->get(self::LOCAL.self::NEW)->assertOk()->assertSee('Closed Workshop')->assertSee('Request reopening')
            ->assertSee('href="/contact?topic=business"', false)->assertDontSee('Claim this business');
        $this->assertDatabaseCount('businesses', 1);
    }

    private function profile(string $slug, string $name, string $status = 'active'): Business
    {
        return Business::create(['slug' => $slug, 'name' => $name, 'category' => 'services', 'status' => $status]);
    }

    private function branch(Business $business, string $place, string $address, array $attributes = [])
    {
        return $business->locations()->create($attributes + [
            'location_id' => Location::where('slug', $place)->sole()->id, 'address' => $address,
        ]);
    }

    private function input(string $name, string $address): array
    {
        return [
            'name' => $name, 'address' => $address, 'category' => 'services', 'description' => 'The original creation draft.',
            'location_id' => Location::where('slug', 'brandon')->sole()->id, 'business_editor' => '1',
        ];
    }
}
