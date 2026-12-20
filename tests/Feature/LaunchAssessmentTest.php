<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\Audit;
use App\Support\LaunchAssessment;
use App\Support\LaunchGovernance;
use App\Support\OperationalObservations;
use App\Support\PublicOpeningReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LaunchAssessmentTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_operational_observations_distinguish_stale_logs_and_queue_blockers(): void
    {
        $monitor = app(OperationalObservations::class);
        $file = tempnam(sys_get_temp_dir(), 'cmb-ops-');
        try {
            file_put_contents($file, 'PRIVATE_LOG_FIXTURE');
            touch($file, now()->timestamp - 601);
            $result = $monitor->schedulerLog($file);
            $this->assertSame('Stale — review required', $result['state']);
            $this->assertFalse($result['execution_verified']);
            $this->assertStringNotContainsString('PRIVATE_LOG_FIXTURE', json_encode($result, JSON_THROW_ON_ERROR));
            touch($file, now()->timestamp - 10);
            $this->assertSame('Recent log activity only', $monitor->schedulerLog($file)['state']);
            touch($file, now()->timestamp + 60);
            $this->assertSame('Clock mismatch — review required', $monitor->schedulerLog($file)['state']);
        } finally {
            unlink($file);
        }
        $this->assertSame('Unavailable', $monitor->schedulerLog($file)['state']);
        config(['network.cron_queue_drain' => false]);
        $report = $monitor->inspect(['database_queue' => true, 'ready' => 2, 'failed' => 1, 'retryable_reservations' => 1, 'oldest_ready_seconds' => 900]);
        $this->assertSame('Review required', $report['queue_review']);
        $this->assertContains('Ready jobs exist but scheduled draining is disabled.', $report['observations']);
        $this->assertContains('Recorded failed jobs require private review.', $report['observations']);
        $this->assertContains('Reservations past retry window require private review.', $report['observations']);
        $this->assertContains('Ready job age exceeds five minutes.', $report['observations']);
        $this->assertFalse($report['restore_verified']);
    }

    public function test_delivery_setup_report_and_admin_page_never_reveal_credentials_or_claim_delivery(): void
    {
        config([
            'onesignal.member_delivery' => false,
            'network.prelaunch' => false,
            'mail.default' => 'array',
            'mail.from.address' => 'noreply@canadamb.ca',
            'mail.mailers.smtp.url' => 'smtps://test-user:PRIVATE_MAIL_FIXTURE@example.invalid',
            'network.push_private_key' => 'PRIVATE_PUSH_FIXTURE',
        ]);
        $report = app(LaunchAssessment::class)->deliveryConfiguration();
        $this->assertTrue($report['mail']['smtp_endpoint_configured']);
        $this->assertTrue($report['mail']['branded_sender_configured']);
        $this->assertTrue($report['mail']['non_delivering_transport']);
        $this->assertFalse($report['mail']['delivery_verified']);
        $this->assertFalse($report['web_push']['signing_configuration_valid']);
        $this->assertFalse($report['web_push']['physical_device_delivery_verified']);
        $this->assertFalse($report['support']['monitoring_verified']);
        $this->assertFalse($report['onesignal']['general_member_delivery_enabled']);
        $this->assertFalse($report['onesignal']['physical_device_delivery_verified']);
        $this->assertFalse($report['onesignal']['owner_activity_enabled']);
        $this->assertStringNotContainsString('PRIVATE_', json_encode($report, JSON_THROW_ON_ERROR));

        $this->actingAs(User::factory()->create())->get('https://canadamb.ca/admin/readiness')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('https://canadamb.ca/admin/readiness')
            ->assertOk()->assertSee('Property listings and bookmarks')->assertSee('No portals ready')
            ->assertSee('Email, support and Web Push')->assertSee('Non-delivering transport')->assertSee('Private scheduled monitoring')->assertSee('OneSignal managed Web Push')
            ->assertDontSee('PRIVATE_MAIL_FIXTURE')->assertDontSee('PRIVATE_PUSH_FIXTURE')
            ->assertDontSee('isolated backup restoration');
    }

    public function test_governance_reports_only_aggregate_evidence_and_matches_both_policy_portals(): void
    {
        $this->withoutVite();
        config(['network.prelaunch' => false, 'network.public_indexing_enabled' => false,
            'mail.mailers.smtp.host' => 'smtp.hostinger.com', 'mail.mailers.smtp.port' => 465,
            'mail.mailers.smtp.scheme' => 'smtps', 'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.username' => 'fixture@canadamb.ca', 'mail.mailers.smtp.password' => 'PRIVATE_GOVERNANCE_FIXTURE',
            'mail.from.address' => 'fixture@canadamb.ca']);
        Site::where('code', 'network')->update(['contact_email' => LaunchGovernance::SUPPORT]);
        Site::where('code', 'brandon')->update(['contact_email' => null]);
        $legacy = User::factory()->create(['role' => 'member', 'email_verified_at' => now()]);
        $ordinary = User::factory()->create(['role' => 'member', 'email_verified_at' => now()]);
        Audit::record('identity.prelaunch.registered', $legacy->id);
        Audit::record('identity.prelaunch.verified', null, context: ['user_id' => $legacy->id]);
        Audit::record('identity.prelaunch.verified', null, context: ['user_id' => $ordinary->id]);
        $before = DB::table('audit_logs')->count();

        $report = app(LaunchGovernance::class)->inspect();
        $this->assertTrue($report['primary_privacy_contact_matches']);
        $this->assertSame(['canadamb.ca' => true, 'brandonmb.ca' => true], $report['portal_support_contact_matches']);
        $this->assertTrue($report['hostinger_authenticated_smtp']);
        $this->assertSame(1, $report['legacy_preview_verification_outstanding']);
        $this->assertFalse($report['automatic_erasure_authorized']);
        $this->assertFalse($report['provider_regions_and_contracts_verified']);
        $this->assertFalse($report['launch_authorized']);
        $this->assertStringNotContainsString('PRIVATE_GOVERNANCE_FIXTURE', json_encode($report, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString($legacy->email, json_encode($report, JSON_THROW_ON_ERROR));

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get('https://'.$host.'/privacy-overview')->assertOk()
                ->assertSee('Hostinger')->assertSee('WeatherAPI')->assertSee('OneSignal')
                ->assertSee('How long we keep information')->assertSee('30 days')->assertSee('90 days')
                ->assertSee('12 months')->assertSee('At least 24 months')->assertSee('not automatic deletion dates')
                ->assertSee('/contact?topic=privacy', false)->assertSee(LaunchGovernance::SUPPORT);
            $this->get('https://'.$host.'/policies')->assertOk()
                ->assertSee('Real estate advertisements')->assertSee('neutral, free property classifieds')
                ->assertSee('charge commissions or referral fees')->assertSee('/terms/2026-12-v1', false);
            $this->get('https://'.$host.'/terms/2026-12-v1')->assertOk()->assertSee('18 or older');
            $this->get('https://'.$host.'/contact?topic=privacy')->assertOk()->assertSee(LaunchGovernance::SUPPORT);
        }
        $this->assertSame($before, DB::table('audit_logs')->count());
        $this->assertNotNull($legacy->fresh()->email_verified_at);

        Site::where('code', 'network')->update(['contact_email' => 'different@example.invalid']);
        $this->assertFalse(app(LaunchGovernance::class)->inspect()['primary_privacy_contact_matches']);
        $this->assertContains('Published privacy contact matches the approved support address', app(PublicOpeningReadiness::class)->inspect('signup')['blockers']);
    }

    public function test_launch_assessment_is_read_only_and_never_claims_authorization(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_password_hash' => password_hash('fixture-preview', PASSWORD_BCRYPT), 'app.debug' => false, 'session.secure' => true, 'session.http_only' => true, 'session.domain' => null, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $before = DB::table('migrations')->count();
        $result = app(LaunchAssessment::class)->inspect();
        $this->assertTrue($result['configuration']['checks']['Public registration switch off']);
        $this->assertTrue($result['configuration']['checks']['Password gate configured']);
        $this->assertArrayNotHasKey('Weather disabled', $result['configuration']['checks']);
        $this->assertTrue($result['configuration']['weather']['selected_scope']);
        $this->assertFalse($result['configuration']['weather']['live_acceptance_verified']);
        $this->assertSame(29, $result['staged']['core_count']);
        $this->assertSame([], $result['staged']['blockers']);
        $this->assertSame(8, $result['professional_profiles']['proposal_count']);
        $this->assertFalse($result['professional_profiles']['schema_ready']);
        $this->assertFalse($result['professional_profiles']['production_activation_authorized']);
        $this->assertSame([], $result['professional_profiles']['blockers']);
        $this->assertFalse($result['operations']['scheduler']['execution_verified']);
        $this->assertFalse($result['operations']['filesystem']['account_quota_verified']);
        $this->assertFalse($result['operations']['restore_verified']);
        $this->assertStringContainsString('does not authorize launch', $result['configuration']['manual_acceptance']);
        $this->assertStringNotContainsString(config('network.prelaunch_password_hash'), json_encode($result, JSON_THROW_ON_ERROR));
        $this->artisan('network:launch-assessment')->assertSuccessful();
        $state = PublicOpeningReadiness::current();
        $this->artisan('network:launch-assessment', ['--opening-projection' => true])
            ->expectsOutputToContain('"opening_projection"')->expectsOutputToContain('"activation_authorized":false')->assertSuccessful();
        $this->assertSame($state, PublicOpeningReadiness::current());
        $this->assertSame($before, DB::table('migrations')->count());
        config(['network.prelaunch' => false, 'app.debug' => true, 'network.public_registration_enabled' => true]);
        $checks = app(LaunchAssessment::class)->configuration()['checks'];
        $this->assertFalse($checks['Public registration switch off']);
        $this->assertFalse($checks['Debug disabled']);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('https://canadamb.ca/admin/readiness')
            ->assertOk()->assertSee('Private launch candidate')->assertSee('Review required')->assertSee('Operational observations')->assertSee('Professional profiles')->assertSee('Not applied')->assertSee('Weather — selected launch scope')->assertSee('Report index transition');
    }
}
