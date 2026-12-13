<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OneSignalPilotTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_owner_test_is_explicit_scoped_single_attempt_and_revocable(): void
    {
        $original = storage_path();
        $directory = sys_get_temp_dir().'/cmb-onesignal-test-'.bin2hex(random_bytes(12));
        mkdir($directory.'/app/private', 0700, true);
        app()->useStoragePath($directory);
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['127.0.0.1'], 'network.prelaunch_password_hash' => null,
            'network.staging' => false, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        $owner = User::factory()->create(['role' => 'super_admin']);
        $member = User::factory()->create();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $api = 'os_v2_app_'.str_repeat('x', 64);
        $host = 'canadamb.ca';
        $base = 'https://'.$host.'/account/notifications/onesignal';
        $device = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
        $foreign = 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb';
        $receipt = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';
        try {
            OneSignalCredentials::change($host, 'replace', OneSignalCredentials::status()['version'], $pem, $api);
            $identity = OneSignalIdentity::ownerToken($host, $owner, manualTest: true);
            $this->assertNotNull($identity);
            $enabled = true;
            Http::fake(function ($request) use ($identity, $api, $device, $receipt, &$enabled) {
                if ($request->method() === 'GET' && str_contains($request->url(), '/users/by/external_id/')) {
                    $this->assertTrue(str_ends_with($request->url(), $identity['external_id']));
                    $this->assertStringStartsWith('Bearer ', $request->header('Authorization')[0]);

                    return Http::response(['identity' => ['external_id' => $identity['external_id']], 'subscriptions' => [
                        ['id' => $device, 'app_id' => $identity['app_id'], 'type' => 'ChromePush', 'enabled' => $enabled],
                    ]]);
                }
                $this->assertSame('https://api.onesignal.com/notifications?c=push', $request->url());
                $this->assertTrue($request->hasHeader('Authorization', 'Key '.$api));
                $this->assertSame([$device], $request['include_subscription_ids']);
                $this->assertSame($identity['app_id'], $request['app_id']);
                $this->assertArrayNotHasKey('included_segments', $request->data());

                return Http::response(['id' => $receipt]);
            });
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->actingAs($member)->get($base)->assertNotFound();
            $this->actingAs($owner)->get($base)->assertOk()->assertSee('Private OneSignal test')
                ->assertDontSee('cdn.onesignal.com', false)->assertDontSee($api);
            $this->postJson($base.'/send', ['subscription' => $device, 'confirm_send' => true])->assertConflict();
            $this->postJson($base.'/start', ['consent' => true])->assertUnprocessable();
            Http::assertNothingSent();
            $this->postJson($base.'/start', ['consent' => true, 'verification_enabled' => true])->assertOk()
                ->assertJsonPath('external_id', $identity['external_id'])->assertJsonMissingPath('api');
            $this->postJson($base.'/send', ['subscription' => $foreign, 'confirm_send' => true])->assertConflict();
            $this->postJson($base.'/send', ['subscription' => $device, 'confirm_send' => true])->assertStatus(429);
            $this->travel(2)->minutes();
            $this->postJson($base.'/send', ['subscription' => $device, 'confirm_send' => true])->assertOk()->assertExactJson(['accepted' => true]);
            $this->travel(2)->minutes();
            $this->postJson($base.'/send', ['subscription' => $device, 'confirm_send' => true])->assertConflict();
            $enabled = false;
            $this->postJson($base.'/stop', ['subscription' => $device])->assertOk()->assertExactJson(['disabled' => true]);
            $this->postJson($base.'/send', ['subscription' => $device, 'confirm_send' => true])->assertConflict();
            Http::assertSentCount(5);
            $this->get('https://brandonmb.ca/account/notifications/onesignal')->assertNotFound();
        } finally {
            app()->useStoragePath($original);
            File::deleteDirectory($directory);
        }
    }
}
