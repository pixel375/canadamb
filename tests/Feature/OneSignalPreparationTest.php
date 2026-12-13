<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\OneSignalIdentity;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OneSignalPreparationTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_exact_worker_is_public_but_root_worker_and_private_pages_remain_gated(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10']]);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $base = 'https://'.$host;
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
                ->get($base.OneSignalIdentity::WORKER_PATH)
                ->assertOk()->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
                ->assertHeader('Service-Worker-Allowed', OneSignalIdentity::SCOPE)
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('importScripts("https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.sw.js");', false);
            $this->call('HEAD', $base.OneSignalIdentity::WORKER_PATH)->assertOk();
            $this->post($base.OneSignalIdentity::WORKER_PATH)->assertForbidden();
            foreach (['/', '/sw.js', '/account/messages', '/admin', '/push/onesignal/', '/push/onesignal/OneSignalSDKUpdaterWorker.js', '/OneSignalSDKWorker.js'] as $path) {
                $this->get($base.$path)->assertForbidden();
            }
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get($base.'/')
                ->assertOk()->assertDontSee('cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js', false);
            $this->get($base.'/sw.js')->assertOk()->assertDontSee('cdn.onesignal.com', false);
        }
    }

    public function test_identity_signing_is_off_by_default_and_scoped_to_verified_owner_and_app(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $public = openssl_pkey_get_details($key)['key'];
        $owner = User::factory()->create(['role' => 'super_admin']);
        $member = User::factory()->create();
        $apps = config('onesignal.apps');
        foreach ($apps as &$app) {
            $app['identity_key'] = base64_encode($pem);
        }
        unset($app);
        config(['onesignal.apps' => $apps, 'network.prelaunch' => true, 'network.staging' => false,
            'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $this->assertNull(OneSignalIdentity::ownerToken('canadamb.ca', $owner));
        config(['onesignal.private_pilot' => true]);
        $this->assertNull(OneSignalIdentity::ownerToken('canadamb.ca', $member));
        $this->assertNull(OneSignalIdentity::ownerToken('unknown.example', $owner));
        $aliases = [];
        foreach (array_keys($apps) as $host) {
            $result = OneSignalIdentity::ownerToken($host, $owner);
            $this->assertNotNull($result);
            $decoded = JWT::decode($result['token'], new Key($public, 'ES256'));
            $this->assertSame($apps[$host]['id'], $decoded->iss);
            $this->assertSame($result['external_id'], $decoded->identity->external_id);
            $this->assertSame(now()->addMinutes(10)->timestamp, $decoded->exp);
            $this->assertSame(['external_id'], array_keys((array) $decoded->identity));
            $this->assertSame($result['external_id'], OneSignalIdentity::ownerToken($host, $owner)['external_id']);
            $aliases[] = $result['external_id'];
        }
        $this->assertNotSame($aliases[0], $aliases[1]);
        config(['network.public_indexing_enabled' => true]);
        $this->assertNull(OneSignalIdentity::ownerToken('canadamb.ca', $owner));
    }
}
