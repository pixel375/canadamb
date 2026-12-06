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
