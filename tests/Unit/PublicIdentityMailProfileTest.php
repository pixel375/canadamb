<?php

namespace Tests\Unit;

use App\Support\PublicIdentityMailProfile;
use PHPUnit\Framework\TestCase;

class PublicIdentityMailProfileTest extends TestCase
{
    public function test_production_preview_stays_suppressed_and_prepares_only_future_identity_mail(): void
    {
        $preview = PublicIdentityMailProfile::resolve(true, true, 'array', 'Existing preview name', 'smtp');
        $this->assertTrue($preview['prepared_public_profile']);
        $this->assertSame('array', $preview['default']);
        $this->assertSame('Existing preview name', $preview['sender_name']);
        $this->assertSame('smtp', $preview['after_preview']);
        $this->assertSame('CanadaMB', $preview['after_preview_sender_name']);
        $public = PublicIdentityMailProfile::resolve(true, false, 'array', 'Existing preview name', 'smtp');
        $this->assertSame('smtp', $public['default']);
        $this->assertSame('CanadaMB', $public['sender_name']);
    }

    public function test_explicit_public_pause_and_nonproduction_legacy_profile_are_preserved(): void
    {
        foreach (['array', 'log', 'unexpected', null] as $disabled) {
            $public = PublicIdentityMailProfile::resolve(true, false, 'smtp', 'Preview name', $disabled);
            $this->assertSame('array', $public['default']);
            $this->assertSame('array', $public['after_preview']);
        }
        $fixture = PublicIdentityMailProfile::resolve(false, false, 'log', 'Fixture', 'smtp');
        $this->assertFalse($fixture['prepared_public_profile']);
        $this->assertSame('log', $fixture['default']);
        $this->assertSame('log', $fixture['after_preview']);
        $this->assertSame('Fixture', $fixture['sender_name']);
        $this->assertSame('array', PublicIdentityMailProfile::resolve(false, true, 'smtp', 'Fixture', 'smtp')['default']);
    }
}
