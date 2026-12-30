<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OneSignalCredentialsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_an_active_community_can_enable_its_own_provider_worker_without_exposing_other_routes(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_password_hash' => null, 'network.prelaunch_ips' => []]);
        $site = Site::create([
            'code' => 'virden', 'name' => 'VirdenMB', 'status' => 'active',
            'location_id' => Location::where('slug', 'virden')->sole()->id,
            'description' => 'Virden community', 'subtitle' => 'Manitoba', 'tagline' => 'Virden community',
            'accent' => ['type' => 'solid', 'colors' => ['#123456'], 'thickness' => 4, 'direction' => 90],
        ]);
        $site->domain()->create(['host' => 'virdenmb.test']);
        $origin = 'https://virdenmb.test';
        $worker = $origin.OneSignalIdentity::WORKER_PATH;
        $existing = OneSignalIdentity::appId('canadamb.ca');
        $app = '8eb0713c-5496-40ab-9267-eeac9475e242';

        $this->get($worker)->assertForbidden();
        config(['onesignal.additional_app_ids' => json_encode([
            'canadamb.ca' => $app, 'virdenmb.test' => $app,
            'duplicate.test' => $existing, 'invalid.test/path' => $app,
        ], JSON_THROW_ON_ERROR)]);
        $this->assertSame($existing, OneSignalIdentity::appId('canadamb.ca'));
        $this->assertSame($app, OneSignalIdentity::appId('virdenmb.test'));
        $this->assertNull(OneSignalIdentity::appId('duplicate.test'));
        $this->assertNull(OneSignalIdentity::appId('invalid.test/path'));
        $this->get($worker)->assertOk()->assertHeader('Service-Worker-Allowed', OneSignalIdentity::SCOPE);
        $this->get($origin.'/sw.js')->assertForbidden();
        $this->get($origin.'/contact')->assertForbidden();
        $site->update(['status' => 'disabled']);
        $this->get($worker)->assertNotFound();
    }

    public function test_private_owner_credential_intake_is_encrypted_isolated_and_never_sends(): void
    {
        $original = storage_path();
        $directory = sys_get_temp_dir().'/cmb-onesignal-'.bin2hex(random_bytes(12));
        mkdir($directory.'/app/private', 0700, true);
        app()->useStoragePath($directory);
        Http::fake();
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['127.0.0.1'], 'network.prelaunch_password_hash' => null,
            'network.staging' => false, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $url = 'https://canadamb.ca/admin/onesignal';
        $owner = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $api = 'os_v2_app_'.str_repeat('a', 64);
        try {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->actingAs($admin)->get($url)->assertForbidden();
            $this->actingAs($owner)->get('https://brandonmb.ca/admin/onesignal')->assertNotFound();
            $this->get($url)->assertOk()->assertSee('Not configured')->assertSee('OneSignal');
            $version = OneSignalCredentials::status()['version'];
            $data = ['host' => 'canadamb.ca', 'action' => 'replace', 'version' => $version, 'confirm_change' => '1',
                'onesignal_identity_key' => $pem, 'onesignal_api_key' => $api, 'current_password' => 'password'];
            $this->post($url, array_replace($data, ['host' => 'invalid.example']))->assertSessionHasErrors('host')
                ->assertSessionMissing('_old_input.onesignal_identity_key')->assertSessionMissing('_old_input.onesignal_api_key')->assertSessionMissing('_old_input.current_password');
            $this->post($url, array_replace($data, ['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
            $this->assertFileDoesNotExist(OneSignalCredentials::path());
            $this->post($url, $data)->assertRedirect('/admin/onesignal');
            $this->assertSame(0600, fileperms(OneSignalCredentials::path()) & 0777);
            $bytes = file_get_contents(OneSignalCredentials::path());
            $this->assertStringNotContainsString($api, $bytes);
            $this->assertStringNotContainsString('PRIVATE KEY', $bytes);
            $this->assertSame(trim($pem), OneSignalCredentials::identity('canadamb.ca'));
            $this->assertNull(OneSignalCredentials::identity('brandonmb.ca'));
            $this->get($url)->assertOk()->assertSee('Configured (hidden)')->assertDontSee($api)->assertDontSee(trim($pem));
            $this->post($url, array_replace($data, ['host' => 'brandonmb.ca']))->assertSessionHasErrors('credentials');
            $this->travel(2)->minutes();
            $this->post($url, array_replace($data, ['host' => 'brandonmb.ca', 'version' => OneSignalCredentials::status()['version']]))->assertRedirect('/admin/onesignal');
            $this->assertNotNull(OneSignalCredentials::identity('brandonmb.ca'));
            $this->post($url, array_replace($data, ['action' => 'remove', 'version' => OneSignalCredentials::status()['version']]))->assertRedirect('/admin/onesignal');
            $this->assertNull(OneSignalCredentials::identity('canadamb.ca'));
            $this->assertNotNull(OneSignalCredentials::identity('brandonmb.ca'));
            config(['network.prelaunch' => false, 'network.public_registration_enabled' => true, 'network.public_indexing_enabled' => true]);
            $this->get($url)->assertOk()->assertSee('Configured (hidden)')->assertDontSee($api);
            config(['onesignal.private_pilot' => true]);
            $this->get($url)->assertNotFound();
            Http::assertNothingSent();
        } finally {
            app()->useStoragePath($original);
            File::deleteDirectory($directory);
        }
    }
}
