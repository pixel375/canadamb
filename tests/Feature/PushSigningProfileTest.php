<?php

namespace Tests\Feature;

use App\Support\PushSigningProfile;
use App\Support\VapidPush;
use RuntimeException;
use Tests\TestCase;

class PushSigningProfileTest extends TestCase
{
    public function test_profile_is_private_persistent_and_never_overwrites_existing_keys(): void
    {
        $path = sys_get_temp_dir().'/canadamb-push-'.bin2hex(random_bytes(12));
        try {
            $settings = ['prelaunch' => true, 'staging' => false, 'private_push_test' => false, 'push_public_key' => null,
                'push_private_key' => null, 'push_subject' => null];
            $this->assertSame($settings, PushSigningProfile::apply($settings, $path));
            $profile = PushSigningProfile::generate('mailto:operator@example.test');
            PushSigningProfile::create($path, $profile);
            $this->assertSame(0600, fileperms($path) & 0777);
            $loaded = PushSigningProfile::apply($settings, $path);
            $this->assertTrue($loaded['private_push_test']);
            config(['network' => $loaded]);
            $this->assertNotNull(VapidPush::signingKey());
            $this->assertFalse(PushSigningProfile::apply(array_replace($settings, ['prelaunch' => false]), $path)['private_push_test']);
            $partial = array_replace($settings, ['push_public_key' => 'existing']);
            $this->assertSame($partial, PushSigningProfile::apply($partial, $path));
            try {
                PushSigningProfile::create($path, PushSigningProfile::generate('mailto:other@example.test'));
                $this->fail('Existing profile must never be overwritten.');
            } catch (RuntimeException) {
                $this->assertSame($profile, PushSigningProfile::read($path));
            }
            chmod($path, 0644);
            $this->assertNull(PushSigningProfile::read($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_exclusive_creation_fallback_preserves_existing_and_incomplete_profiles(): void
    {
        $path = sys_get_temp_dir().'/canadamb-push-'.bin2hex(random_bytes(12));
        try {
            $profile = PushSigningProfile::generate('mailto:operator@example.test');
            PushSigningProfile::create($path, $profile, false);
            $this->assertSame(0600, fileperms($path) & 0777);
            $this->assertSame($profile, PushSigningProfile::read($path));
            try {
                PushSigningProfile::create($path, PushSigningProfile::generate('mailto:other@example.test'), false);
                $this->fail('Existing profile must not be replaced.');
            } catch (RuntimeException) {
                $this->assertSame($profile, PushSigningProfile::read($path));
            }
            file_put_contents($path, '{"schema":');
            $this->assertNull(PushSigningProfile::read($path));
            try {
                PushSigningProfile::create($path, $profile, false);
                $this->fail('Incomplete profile requires manual review.');
            } catch (RuntimeException) {
                $this->assertSame('{"schema":', file_get_contents($path));
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    public function test_external_profile_preserves_existing_configuration_and_refuses_partial_settings(): void
    {
        $path = sys_get_temp_dir().'/canadamb-push-'.bin2hex(random_bytes(12));
        try {
            PushSigningProfile::create($path, ['schema' => 1, 'mode' => 'external']);
            $settings = ['prelaunch' => true, 'staging' => false, 'private_push_test' => false,
                'push_public_key' => 'existing', 'push_private_key' => 'existing', 'push_subject' => 'mailto:operator@example.test'];
            $this->assertSame(array_replace($settings, ['private_push_test' => true]), PushSigningProfile::apply($settings, $path));
            $partial = array_replace($settings, ['push_private_key' => null]);
            $this->assertSame($partial, PushSigningProfile::apply($partial, $path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
