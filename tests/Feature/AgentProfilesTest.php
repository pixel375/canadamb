<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AgentProfiles;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AgentProfilesTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/review-agent-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('real_estate_agent_profiles')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/review-agent-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_agent_approval_is_separate_from_login_and_public_fields(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $this->assertNull(AgentProfiles::approvedCard($member->id));
        config(['network.agent_profiles' => true]);
        AgentProfiles::submit($member, $this->application());
        $profile = DB::table('real_estate_agent_profiles')->where('user_id', $member->id)->sole();
        $this->assertSame('pending', $profile->status);
        $this->assertNull(AgentProfiles::approvedCard($member->id));
        $version = AgentProfiles::version($profile);
        try {
            AgentProfiles::approve($admin, $member->id, $version, true, false);
            $this->fail('Approval without email confirmation accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('verification', $exception->errors());
        }
        try {
            AgentProfiles::approve($member, $member->id, $version, true, true);
            $this->fail('Self approval accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        AgentProfiles::approve($admin, $member->id, $version, true, true);
        $this->assertSame([
            'name' => 'Fixture Agent', 'brokerage' => 'Fixture Brokerage', 'designation' => 'Real estate salesperson',
        ], AgentProfiles::approvedCard($member->id));
        $this->assertSame($member->email, $member->fresh()->email);
        $this->assertSame('member', $member->fresh()->role);
        $this->travel(31)->days();
        $this->assertNull(AgentProfiles::approvedCard($member->id));
    }

    public function test_disabled_feature_does_not_accept_application(): void
    {
        $member = User::factory()->create();
        $this->expectException(HttpException::class);
        AgentProfiles::submit($member, $this->application());
    }

    public function test_application_and_review_routes_require_eligible_members_and_confirmations(): void
    {
        $member = User::factory()->create();
        $other = User::factory()->create();
        $admin = User::factory()->create(['role' => 'network_admin']);
        $url = 'https://canadamb.ca/account/agent-profile';
        $review = 'https://canadamb.ca/admin/agent-profiles';
        $this->actingAs($member)->get($url)->assertNotFound();
        config(['network.agent_profiles' => true, 'network.property_drafts' => true]);
        $this->get($url)->assertOk()->assertSee('Business email');
        foreach (['sale', 'rent'] as $transaction) {
            $this->get('https://canadamb.ca/account/properties/new?transaction='.$transaction)
                ->assertOk()->assertSee('data-property-advertiser', false);
        }
        $this->post($url, $this->application())->assertRedirect('/account/agent-profile')->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('pending approval')->assertSee('support@canadamb.ca');
        $profile = AgentProfiles::record($member->id);
        $version = AgentProfiles::version($profile);
        $this->actingAs($other)->get($url)->assertOk()->assertDontSee('agent@example.test');
        $this->get($review)->assertForbidden();
        $this->get($review.'?reference=bad')->assertForbidden();
        $this->actingAs($admin)->get($review.'?reference=bad')->assertRedirect('/admin/agent-profiles')
            ->assertSessionHasErrors('reference');
        $this->get($review)->assertOk()->assertSee('agent@example.test');
        $this->getJson($review.'?page=99999999')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->get($review.'?q=fixture%20brokerage&reference='.$member->id)->assertOk()->assertSee('1 matching agent profiles')->assertSee('name="return_filters[q]" value="fixture brokerage"', false);
        $this->get($review.'?q=nonexistent')->assertOk()->assertSee('0 matching agent profiles')->assertDontSee('agent@example.test');
        $this->get($review.'?reference='.$other->id)->assertOk()->assertSee('0 matching agent profiles');
        $this->postJson($review.'/'.$member->id, ['version' => $version, 'action' => 'approve'])->assertUnprocessable();
        $this->post($review.'/'.$member->id, ['version' => $version, 'action' => 'approve',
            'registry_confirmed' => 1, 'email_confirmed' => 1, 'return_filters' => ['q' => 'fixture brokerage', 'reference' => $member->id, 'page' => 2, 'redirect' => 'https://example.test']])->assertRedirect('/admin/agent-profiles?q=fixture%20brokerage&reference='.$member->id.'&page=2');
        $this->assertNotNull(AgentProfiles::approvedCard($member->id));
        $this->postJson($review.'/'.$member->id, ['version' => $version, 'action' => 'revoke'])->assertStatus(409);
        $version = AgentProfiles::version(AgentProfiles::record($member->id));
        $this->get($review.'?status=approved')->assertOk()->assertSee('name="return_status" value="approved"', false);
        $this->postJson($review.'/'.$member->id, ['version' => $version, 'action' => 'revoke', 'return_status' => 'https://example.test'])->assertUnprocessable();
        $this->post($review.'/'.$member->id, ['version' => $version, 'action' => 'revoke', 'return_status' => 'approved'])->assertRedirect('/admin/agent-profiles?status=approved');
        $this->assertNull(AgentProfiles::approvedCard($member->id));
        $this->actingAs($member)->postJson($url, $this->application() + ['version' => AgentProfiles::version(AgentProfiles::record($member->id))])->assertStatus(409);
        $this->assertSame($member->email, $member->fresh()->email);
    }

    private function application(): array
    {
        return [
            'registered_name' => 'Fixture Agent', 'brokerage_name' => 'Fixture Brokerage',
            'designation' => 'salesperson', 'registration_reference' => 'FIXTURE-123',
            'business_email' => 'agent@example.test', 'business_phone' => '204-555-0100',
            'registration_expires_on' => now()->addYear()->toDateString(),
        ];
    }
}
