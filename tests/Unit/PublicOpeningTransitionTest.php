<?php

namespace Tests\Unit;

use App\Support\PublicOpeningReadiness;
use App\Support\PublicOpeningTransition;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PublicOpeningTransitionTest extends TestCase
{
    private function state(string $phase, bool $property = false, bool $activity = false): array
    {
        if ($phase !== 'private') {
            return PublicOpeningReadiness::target($phase, $property, $activity) + ['network.property_saves' => true];
        }

        return array_replace(PublicOpeningReadiness::target('browse', false, false), ['network.prelaunch' => true, 'network.property_saves' => true]);
    }

    public function test_only_cumulative_public_phases_and_independent_scope_changes_are_permitted(): void
    {
        foreach (PublicOpeningTransition::PHASES as $i => $source) {
            $this->assertSame($source, PublicOpeningTransition::source($this->state($source), $source === 'private' ? 'array' : 'smtp'));
            foreach (PublicOpeningTransition::PHASES as $j => $target) {
                $this->assertSame($j > 0 && ($j === $i || $j === $i + 1), PublicOpeningTransition::permits($source, $target));
            }
        }
        $this->assertNull(PublicOpeningTransition::source($this->state('signup'), 'array'));
        $this->assertNull(PublicOpeningTransition::source(array_replace($this->state('private'), ['network.public_registration_enabled' => true]), 'array'));
        $this->assertNull(PublicOpeningTransition::source(array_replace($this->state('signup', true), ['network.property_saves' => false]), 'smtp'));
        $this->assertNull(PublicOpeningTransition::source(array_replace($this->state('indexing'), ['network.news_polling' => true]), 'smtp'));
    }

    public function test_pending_and_expired_boundaries_fail_closed_and_trial_allows_only_matching_read_requests(): void
    {
        $sha = str_repeat('a', 40);
        $state = $this->state('signup', true, true);
        $blocked = PublicOpeningTransition::boundary('blocked', $sha, '123', 'signup', true, true);
        $trial = PublicOpeningTransition::boundary('trial', $sha, '123', 'signup', true, true, 1900);
        $stable = PublicOpeningTransition::boundary('stable', $sha, '123', 'signup', true, true);
        $private = PublicOpeningTransition::boundary('stable', $sha, '123', 'private', false, false);
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($blocked, $state, 'smtp', 'GET', 1000));
        $this->assertTrue(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 1000));
        $this->assertTrue(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'HEAD', 1000));
        $this->assertTrue(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 1000, '/auth/start'));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 1000, '/email/verify/1/signed'));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 1000, '/auth/callback'));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 1000, '/', false));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 1000, '/', true, true));
        foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $this->assertFalse(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', $method, 1000));
            $this->assertTrue(PublicOpeningTransition::allowsTraffic($stable, $state, 'smtp', $method, 2000));
        }
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 1900));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($trial, $state, 'smtp', 'GET', 999));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($stable, $this->state('signup', false, true), 'smtp', 'GET', 1000));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic($private, $state, 'smtp', 'GET', 1000));
        $this->assertTrue(PublicOpeningTransition::allowsTraffic($private, $this->state('private'), 'array', 'GET', 1000));
        $this->assertFalse(PublicOpeningTransition::allowsTraffic([], $state, 'smtp', 'GET', 1000));
    }

    public function test_environment_preserves_unrelated_assignments_and_reclosure_keeps_saved_property_and_credentials(): void
    {
        $original = "APP_NAME=CanadaMB\r\nMAIL_PASSWORD='synthetic # secret'\r\nCANADAMB_PRELAUNCH=true\r\nCANADAMB_PUBLIC_REGISTRATION_ENABLED=\"false\" # old\r\nOTHER=\"\${APP_NAME}\"\r\n";
        $public = PublicOpeningTransition::rewriteEnvironment($original, PublicOpeningReadiness::environmentTarget('signup', true, true));
        $this->assertStringContainsString("MAIL_PASSWORD='synthetic # secret'\r\n", $public);
        $this->assertStringContainsString("OTHER=\"\${APP_NAME}\"\r\n", $public);
        $this->assertStringContainsString("CANADAMB_PRELAUNCH=false\r\n", $public);
        $this->assertStringContainsString("CANADAMB_PUBLIC_REGISTRATION_ENABLED=true\r\n", $public);
        $this->assertStringContainsString("CANADAMB_PUBLIC_MAILER=smtp\n", $public);
        $closed = PublicOpeningTransition::rewriteEnvironment($public, PublicOpeningReadiness::emergencyReclosure());
        $this->assertStringContainsString("CANADAMB_PRELAUNCH=true\r\n", $closed);
        $this->assertStringContainsString("CANADAMB_PUBLIC_ACTIVITY_MAIL=false\n", $closed);
        $this->assertStringContainsString("CANADAMB_PROPERTY_SAVES=true\n", $closed);
        $this->assertStringContainsString("MAIL_PASSWORD='synthetic # secret'\r\n", $closed);
        $this->assertSame($closed, PublicOpeningTransition::rewriteEnvironment($closed, PublicOpeningReadiness::emergencyReclosure()));
    }

    public function test_environment_rejects_duplicate_opening_assignment(): void
    {
        $this->expectException(RuntimeException::class);
        PublicOpeningTransition::rewriteEnvironment("CANADAMB_PRELAUNCH=true\nCANADAMB_PRELAUNCH=false\n", PublicOpeningReadiness::emergencyReclosure());
    }

    public function test_environment_rejects_changes_to_interpolated_unrelated_setting(): void
    {
        $this->expectException(RuntimeException::class);
        PublicOpeningTransition::rewriteEnvironment("CANADAMB_PRELAUNCH=true\nOTHER=\"\${CANADAMB_PRELAUNCH}\"\n", PublicOpeningReadiness::environmentTarget('browse', false, false));
    }
}
