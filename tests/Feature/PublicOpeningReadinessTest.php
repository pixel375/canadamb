<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\PublicOpeningReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicOpeningReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_phase_targets_keep_independent_opening_decisions_explicit(): void
    {
        foreach (['browse', 'signup', 'indexing'] as $phase) {
            $target = PublicOpeningReadiness::target($phase, false, false);
            $this->assertFalse($target['network.prelaunch']);
            $this->assertSame($phase !== 'browse', $target['network.public_registration_enabled']);
            $this->assertSame($phase === 'indexing', $target['network.public_indexing_enabled']);
            $this->assertFalse($target['network.real_estate_public_listings']);
            $this->assertFalse($target['network.public_activity_mail']);
            $this->assertFalse($target['network.commercial_test_checkout']);
            $this->assertFalse($target['network.news_polling']);
            $this->assertArrayNotHasKey('network.property_saves', $target);
            $this->assertSame('smtp', $target['mail.default']);
            config($target);
            $this->assertTrue(PublicOpeningReadiness::phaseMatches($phase, false, false));
            $this->assertFalse(PublicOpeningReadiness::phaseMatches($phase, true, true));
        }

        $target = PublicOpeningReadiness::target('signup', true, true);
        $this->assertTrue($target['network.real_estate_public_listings']);
        $this->assertTrue($target['network.property_saves']);
        $this->assertTrue($target['network.public_activity_mail']);
        config($target);
        $this->assertTrue(PublicOpeningReadiness::phaseMatches('signup', true, true));
        config(['network.property_saves' => false]);
        $this->assertFalse(PublicOpeningReadiness::phaseMatches('signup', true, true));
        config(['network.prelaunch' => true]);
        $this->assertFalse(PublicOpeningReadiness::phaseMatches('signup', true, true));
    }

    public function test_public_transition_and_reclosure_assignments_are_explicit_nonsecret_and_preserve_unrelated_settings(): void
    {
        $before = PublicOpeningReadiness::current();
        foreach (['browse', 'signup', 'indexing'] as $phase) {
            $plan = PublicOpeningReadiness::environmentTarget($phase, true, false);
            $this->assertFalse($plan['CANADAMB_PRELAUNCH']);
            $this->assertSame($phase !== 'browse', $plan['CANADAMB_PUBLIC_REGISTRATION_ENABLED']);
            $this->assertSame($phase === 'indexing', $plan['CANADAMB_PUBLIC_INDEXING_ENABLED']);
            $this->assertTrue($plan['CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS']);
            $this->assertTrue($plan['CANADAMB_PROPERTY_SAVES']);
            $this->assertFalse($plan['CANADAMB_PUBLIC_ACTIVITY_MAIL']);
            $this->assertSame('smtp', $plan['CANADAMB_PUBLIC_MAILER']);
            $this->assertArrayNotHasKey('MAIL_PASSWORD', $plan);
            $this->assertArrayNotHasKey('CANADAMB_PRELAUNCH_PASSWORD_HASH', $plan);
            $this->assertArrayNotHasKey('CANADAMB_PROPERTY_SAVES', PublicOpeningReadiness::environmentTarget($phase, false, false));
        }
        $closed = PublicOpeningReadiness::emergencyReclosure();
        $this->assertTrue($closed['CANADAMB_PRELAUNCH']);
        $this->assertFalse($closed['CANADAMB_PUBLIC_REGISTRATION_ENABLED']);
        $this->assertFalse($closed['CANADAMB_PUBLIC_INDEXING_ENABLED']);
        $this->assertFalse($closed['CANADAMB_REAL_ESTATE_PUBLIC_LISTINGS']);
        $this->assertFalse($closed['CANADAMB_PUBLIC_ACTIVITY_MAIL']);
        $this->assertArrayNotHasKey('CANADAMB_PROPERTY_SAVES', $closed);
        $this->assertArrayNotHasKey('CANADAMB_PUBLIC_MAILER', $closed);
        $this->assertSame($before, PublicOpeningReadiness::current());
    }

    public function test_readiness_is_fail_closed_and_counts_only_currently_visible_content(): void
    {
        Http::fake();
        Notification::fake();
        config(['network.prelaunch' => true, 'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false, 'network.real_estate_public_listings' => false,
            'network.public_activity_mail' => false, 'mail.default' => 'array']);
        $seller = User::factory()->create();
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        foreach ([$brandon, $winnipeg] as $location) {
            $listing = Listing::create(['user_id' => $seller->id, 'location_id' => $location->id,
                'category' => 'furniture', 'title' => 'Visible fixture', 'description' => 'Fixture', 'price_cents' => 1000,
                'condition' => 'good', 'status' => 'active']);
            $listing->forceFill(['expires_at' => now()->addDay()])->save();
        }
        $listing = Listing::create(['user_id' => $seller->id, 'location_id' => $brandon->id,
            'category' => 'furniture', 'title' => 'Hidden fixture', 'description' => 'Fixture',
            'price_cents' => 1000, 'condition' => 'good', 'status' => 'pending']);
        $listing->forceFill(['expires_at' => now()->addDay()])->save();
        $state = PublicOpeningReadiness::current();
        $migrations = DB::table('migrations')->count();
        $users = DB::table('users')->count();

        $report = app(PublicOpeningReadiness::class)->inspect('signup', true, true);
        $this->assertFalse($report['activation_authorized']);
        $this->assertFalse($report['technical_checks_passed']);
        $this->assertNotEmpty($report['blockers']);
        $this->assertSame(2, $report['content_inventory']['canadamb.ca']['marketplace']);
        $this->assertSame(1, $report['content_inventory']['brandonmb.ca']['marketplace']);
        $this->assertStringNotContainsString('Hidden fixture', json_encode($report, JSON_THROW_ON_ERROR));
        $this->assertSame($state, PublicOpeningReadiness::current());
        $this->assertSame($migrations, DB::table('migrations')->count());
        $this->assertSame($users, DB::table('users')->count());
        $this->assertDatabaseCount('listings', 3);
        Http::assertNothingSent();
        Notification::assertNothingSent();

        $active = app(PublicOpeningReadiness::class)->inspect('signup', true, true, active: true);
        $this->assertContains('Actual configuration matches the selected opening phase and independent switches', $active['blockers']);
        $this->assertFalse($active['activation_authorized']);
    }

    public function test_prospective_phase_evaluates_actual_feature_predicates_and_restores_configuration(): void
    {
        Http::fake();
        Notification::fake();
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.real_estate_public_listings' => false,
            'network.public_activity_mail' => false,
            'mail.default' => 'array',
            'mail.after_preview' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.hostinger.com',
            'mail.mailers.smtp.port' => 465,
            'mail.mailers.smtp.scheme' => 'smtps',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.username' => 'fixture@canadamb.ca',
            'mail.mailers.smtp.password' => 'synthetic-only-not-a-secret',
            'mail.from.address' => 'fixture@canadamb.ca',
            'mail.from.name' => 'CanadaMB',
        ]);
        $before = PublicOpeningReadiness::current();
        $beforeRows = DB::table('audit_logs')->count();
        $opening = app(PublicOpeningReadiness::class);
        foreach (['browse', 'signup', 'indexing'] as $phase) {
            $report = $opening->inspect($phase, false, true);
            $this->assertTrue($report['phase_checks']['Phase — identity email usable; existing members can recover accounts']);
            $this->assertTrue($report['phase_checks']['Phase — registration availability matches selected phase']);
            $this->assertTrue($report['phase_checks']['Phase — ordinary activity email matches independent selection']);
            $this->assertTrue($report['phase_checks']['Phase — real estate visibility matches independent selection on both portals']);
            $this->assertSame($before, PublicOpeningReadiness::current());
            $this->assertSame('array', config('mail.default'));
            $this->assertFalse($report['activation_authorized']);
            $this->assertStringNotContainsString('synthetic-only-not-a-secret', json_encode($report, JSON_THROW_ON_ERROR));
        }
        // An explicit future public profile can have its own sender name
        // without changing the currently effective preview mailer or name.
        config(['mail.prepared_public_profile' => true, 'mail.after_preview_sender_name' => 'CanadaMB',
            'mail.from.name' => 'Existing preview name']);
        $report = $opening->inspect('signup', false, true);
        $this->assertTrue($report['phase_checks']['Phase — identity email usable; existing members can recover accounts']);
        $this->assertSame('Existing preview name', config('mail.from.name'));
        $this->assertSame('array', config('mail.default'));

        config(['mail.after_preview' => 'array']);
        $report = $opening->inspect('signup', false, true);
        $this->assertFalse($report['phase_checks']['Phase — identity email usable; existing members can recover accounts']);
        $this->assertFalse($report['phase_checks']['Phase — ordinary activity email matches independent selection']);
        $this->assertSame('array', config('mail.after_preview'));
        $this->assertSame($before, PublicOpeningReadiness::current());

        config(['mail.after_preview' => 'smtp', 'mail.mailers.smtp.password' => null]);
        $report = $opening->inspect('signup', false, true);
        $this->assertFalse($report['phase_checks']['Phase — identity email usable; existing members can recover accounts']);
        $this->assertFalse($report['phase_checks']['Phase — ordinary activity email matches independent selection']);
        $this->assertContains('Phase — ordinary activity email matches independent selection', $report['blockers']);
        $this->assertSame($before, PublicOpeningReadiness::current());
        $this->assertSame($beforeRows, DB::table('audit_logs')->count());
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_opening_check_is_owner_only_and_does_not_enable_selected_features(): void
    {
        $this->withoutVite();
        config(['network.prelaunch' => false, 'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false, 'network.real_estate_public_listings' => false,
            'network.public_activity_mail' => false]);
        $url = 'https://canadamb.ca/admin/readiness/opening?phase=signup&property=1&activity_email=1';
        $state = PublicOpeningReadiness::current();
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get($url)->assertOk()
            ->assertSee('Public opening check')->assertSee('Current and required settings')
            ->assertSee('Final governance review')->assertSee('Approved retention review targets')
            ->assertSee('Legacy manual email verification')
            ->assertSee('No configuration, publication or data changes are made by this check.');
        $this->assertSame($state, PublicOpeningReadiness::current());
    }

    public function test_public_phase_never_bypasses_the_existing_private_deployment_guard(): void
    {
        config(['network.prelaunch' => true, 'network.staging' => false]);
        $this->artisan('network:public-opening-check')->expectsOutput('Select an explicit opening phase: browse, signup or indexing.')->assertFailed();
        $this->artisan('network:deployment-check', ['--public-phase' => 'signup'])->assertFailed();
        $options = ['--public-phase' => 'signup', '--production-database' => 'canadamb_test', '--hostinger' => true, '--database' => true];
        $this->artisan('network:deployment-check', $options)->expectsOutput('Active public verification requires the already-open environment and exact MariaDB production database name.')->assertFailed();
        $this->artisan('network:deployment-check', $options + ['--migration-state' => true])->assertFailed();
        config(['network.prelaunch' => false]);
        $this->artisan('network:deployment-check', ['--production-database' => 'canadamb_test'])->expectsOutput('Production-initial requires a prelaunch environment and the exact MariaDB production database name.')->assertFailed();
    }
}
