<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\PropertyListing;
use App\Models\User;
use App\Support\AgentPortfolios;
use App\Support\AgentProfiles;
use App\Support\MemberProfiles;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AgentPortfoliosTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        foreach ($this->paths() as $path) {
            $this->artisan('migrate', ['--path' => $path])->assertSuccessful();
        }
        $this->beforeApplicationDestroyed(function () {
            foreach (['agent_property_links', 'member_profile_preferences', 'real_estate_agent_profiles', 'property_publication_photos', 'property_publications'] as $table) {
                DB::table($table)->delete();
            }
            foreach (array_reverse($this->paths()) as $path) {
                $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
            }
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    private function paths(): array
    {
        return ['database/proposed-migrations/2026_11_30_000028_create_property_publication_snapshots.php',
            'database/review-agent-migrations', 'database/review-profile-migrations', 'database/review-portfolio-migrations'];
    }

    public function test_professional_association_privacy_and_sold_transition(): void
    {
        config(['network.agent_profiles' => true, 'network.agent_portfolios' => true,
            'network.member_profiles' => true, 'network.real_estate_public_listings' => true, 'network.property_drafts' => true]);
        $agent = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        AgentProfiles::submit($agent, ['registered_name' => 'Fixture Agent', 'brokerage_name' => 'Fixture Realty',
            'designation' => 'salesperson', 'registration_reference' => 'PRIVATE-123',
            'business_email' => 'private@example.test', 'business_phone' => '204-555-0100',
            'registration_expires_on' => now()->addYear()->toDateString()]);
        AgentProfiles::approve($admin, $agent->id, AgentProfiles::version(AgentProfiles::record($agent->id)), true, true);
        $property = PropertyListing::create(['owner_id' => $agent->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Fixture agent home', 'description' => 'Fixture description.', 'transaction' => 'sale',
            'seller_type' => 'agent', 'property_type' => 'house', 'price_cents' => 20000000, 'private_address' => 'Secret address']);
        $property->forceFill(['status' => 'published'])->save();
        DB::table('property_publications')->insert($property->only(['location_id', 'title', 'description', 'transaction', 'seller_type', 'property_type', 'price_cents']) + [
            'property_listing_id' => $property->id, 'reviewer_id' => $admin->id, 'brokerage_name' => 'Fixture Realty',
            'registration_reference' => 'PRIVATE-123', 'authority_reference' => 'fixture-authority', 'approved_at' => now(), 'expires_at' => now()->addWeek(),
        ]);
        $detail = 'https://brandonmb.ca/real-estate/'.$property->id;
        $profile = 'https://canadamb.ca/users/'.$agent->id;
        $this->get($detail)->assertNotFound();
        DB::transaction(fn () => AgentPortfolios::bind($property));
        $this->get($detail)->assertOk()->assertSee('Fixture Agent')->assertSee('Fixture Realty')->assertDontSee('PRIVATE-123')->assertDontSee('private@example.test');
        $this->get($profile)->assertOk()->assertSee('Fixture agent home');
        // A replacement approval in the same second must not inherit the previous agent association.
        DB::table('property_publications')->where('property_listing_id', $property->id)->update(['authority_reference' => 'replacement-authority']);
        $this->get($detail)->assertNotFound();
        $this->get($profile)->assertOk()->assertDontSee('Fixture agent home');
        DB::table('property_publications')->where('property_listing_id', $property->id)->update(['authority_reference' => 'fixture-authority']);
        $this->get($detail)->assertOk();
        $version = AgentPortfolios::saleVersion($property->id);
        $sold = 'https://brandonmb.ca/account/properties/'.$property->id.'/sold';
        $this->actingAs(User::factory()->create())->postJson($sold, ['version' => $version, 'confirm_sold' => 1])->assertNotFound();
        $this->actingAs($agent)->post('https://canadamb.ca/account/settings/public-profile', [
            'profile_version' => MemberProfiles::version(MemberProfiles::preferences($agent->id)), 'sold_properties' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($profile)->assertOk()->assertDontSee('Fixture agent home');
        $this->get($detail)->assertOk()->assertSee('Fixture Agent');
        $this->post($sold, ['version' => $version, 'confirm_sold' => 1, 'show_sold' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($detail)->assertNotFound();
        $this->get($profile)->assertOk()->assertSee('Sold properties')->assertSee('Agent-reported sold')->assertDontSee('Secret address')->assertDontSee('Fixture agent home');
        DB::table('property_publications')->where('property_listing_id', $property->id)->update(['authority_reference' => 'replacement-authority']);
        $this->get($profile)->assertOk()->assertDontSee('Agent-reported sold');
        DB::table('property_publications')->where('property_listing_id', $property->id)->update(['authority_reference' => 'fixture-authority']);
        $this->get($profile)->assertOk()->assertSee('Agent-reported sold');
        $visibility = $sold.'-visibility';
        $workspace = 'https://brandonmb.ca/account/properties/'.$property->id;
        $this->get($workspace)->assertOk()->assertSee('Hide from sold portfolio');
        $token = hash('sha256', AgentPortfolios::soldPreference($property->fresh())->generation);
        $this->actingAs(User::factory()->create())->postJson($visibility, ['version' => $token, 'show_sold' => 0])->assertNotFound();
        $this->actingAs($agent)->post($visibility, ['version' => $token, 'show_sold' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($profile)->assertOk()->assertDontSee('Agent-reported sold');
        $this->get('https://brandonmb.ca/users/'.$agent->id)->assertOk()->assertDontSee('Agent-reported sold');
        $this->postJson($visibility, ['version' => $token, 'show_sold' => 0])->assertStatus(409);
        $token = hash('sha256', AgentPortfolios::soldPreference($property->fresh())->generation);
        $this->postJson($visibility, ['version' => $token, 'show_sold' => 1])->assertUnprocessable();
        $this->post($visibility, ['version' => $token, 'show_sold' => 1, 'authority_confirmed' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($profile)->assertOk()->assertSee('Agent-reported sold');
        $this->get($detail)->assertNotFound();
        config(['network.real_estate_public_listings' => false]);
        $this->get($profile)->assertOk()->assertDontSee('Agent-reported sold');
        $this->get($workspace)->assertOk()->assertSee('Hide from sold portfolio');
        $token = hash('sha256', AgentPortfolios::soldPreference($property->fresh())->generation);
        $this->post($visibility, ['version' => $token, 'show_sold' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $token = hash('sha256', AgentPortfolios::soldPreference($property->fresh())->generation);
        $this->postJson($visibility, ['version' => $token, 'show_sold' => 1, 'authority_confirmed' => 1])->assertStatus(409);
        config(['network.real_estate_public_listings' => true]);
        $this->post($visibility, ['version' => $token, 'show_sold' => 1, 'authority_confirmed' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('https://canadamb.ca/account/settings/public-profile', [
            'profile_version' => MemberProfiles::version(MemberProfiles::preferences($agent->id)), 'hide_all' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($profile)->assertOk()->assertDontSee('Agent-reported sold');
        AgentProfiles::reviewStatus($admin, $agent->id, AgentProfiles::version(AgentProfiles::record($agent->id)), 'revoke');
        $this->get($profile)->assertOk()->assertDontSee('Verified real estate agent');
    }
}
