<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LaunchAssessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaunchAssessmentTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_launch_assessment_is_read_only_and_never_claims_authorization(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_password_hash' => password_hash('fixture-preview', PASSWORD_BCRYPT), 'app.debug' => false, 'session.secure' => true, 'session.http_only' => true, 'session.domain' => null, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $before = DB::table('migrations')->count();
        $result = app(LaunchAssessment::class)->inspect();
        $this->assertTrue($result['configuration']['checks']['Public registration switch off']);
        $this->assertTrue($result['configuration']['checks']['Password gate configured']);
        $this->assertSame(29, $result['staged']['core_count']);
        $this->assertSame([], $result['staged']['blockers']);
        $this->assertStringContainsString('does not authorize launch', $result['configuration']['manual_acceptance']);
        $this->assertStringNotContainsString(config('network.prelaunch_password_hash'), json_encode($result, JSON_THROW_ON_ERROR));
        $this->artisan('network:launch-assessment')->assertSuccessful();
        $this->assertSame($before, DB::table('migrations')->count());
        config(['network.prelaunch' => false, 'app.debug' => true, 'network.public_registration_enabled' => true]);
        $checks = app(LaunchAssessment::class)->configuration()['checks'];
        $this->assertFalse($checks['Public registration switch off']);
        $this->assertFalse($checks['Debug disabled']);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('https://canadamb.ca/admin/readiness')
            ->assertOk()->assertSee('Private launch candidate')->assertSee('Review required');
    }
}
