<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\Identity;
use App\Support\OneSignalActivity;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use App\Support\OneSignalPilot;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OneSignalActivityTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_private_activity_opt_in_baselines_preferences_and_logout_without_real_sends(): void
    {
        $original = storage_path();
        $directory = sys_get_temp_dir().'/cmb-managed-'.bin2hex(random_bytes(12));
        mkdir($directory.'/app/private', 0700, true);
        app()->useStoragePath($directory);
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['127.0.0.1'], 'network.prelaunch_password_hash' => null,
            'network.staging' => false, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false,
            'network.push_devices' => true, 'network.push_delivery' => false, 'onesignal.owner_activity' => true, 'onesignal.member_delivery' => false]);
        $owner = User::factory()->create(['role' => 'super_admin']);
        $sender = User::factory()->create();
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $api = 'os_v2_app_'.str_repeat('x', 64);
        $devices = ['canadamb.ca' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'brandonmb.ca' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'];
        $identities = [];
        $listing = Listing::create(['user_id' => $sender->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Managed push fixture', 'description' => 'Private listing fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $owner->id, 'seller_id' => $sender->id]);
        $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'Historical activity']);
        try {
            foreach ($devices as $host => $device) {
                OneSignalCredentials::change($host, 'replace', OneSignalCredentials::status()['version'], $pem, $api);
                $identities[$host] = OneSignalIdentity::ownerToken($host, $owner, manualTest: true);
                $this->assertNotNull($identities[$host]);
            }
            $sent = [];
            $enabled = true;
            Http::fake(function ($request) use ($devices, $identities, $api, &$sent, &$enabled) {
                if ($request->method() === 'GET') {
                    $this->assertTrue($request->hasHeader('Authorization', 'Key '.$api));
                    foreach ($identities as $host => $identity) {
                        if (str_ends_with($request->url(), $identity['external_id'])) {
                            return Http::response(['identity' => ['external_id' => $identity['external_id']], 'subscriptions' => [
                                ['id' => $devices[$host], 'app_id' => $identity['app_id'], 'type' => 'ChromePush', 'enabled' => $enabled],
                            ]]);
                        }
                    }

                    return Http::response([], 404);
                }
                $this->assertSame('https://api.onesignal.com/notifications?c=push', $request->url());
                $this->assertTrue($request->hasHeader('Authorization', 'Key '.$api));
                $this->assertSame([$devices['canadamb.ca']], $request['include_subscription_ids']);
                $this->assertSame($identities['canadamb.ca']['app_id'], $request['app_id']);
                $this->assertSame('https://canadamb.ca/account/messages', $request['url']);
                $this->assertSame('You have new activity. Open the app to view it.', $request['contents']['en']);
                $this->assertTrue(OneSignalPilot::uuid($request['idempotency_key']));
                $sent[] = $request['idempotency_key'];

                return Http::response(['id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc']);
            });
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->actingAs($owner);
            foreach ($devices as $host => $device) {
                $base = 'https://'.$host.'/account/notifications/onesignal';
                $this->postJson($base.'/start', ['consent' => true, 'verification_enabled' => true])->assertOk();
                $this->postJson($base.'/enroll', ['subscription' => $device, 'confirm_activity' => true,
                    'messages' => $host === 'canadamb.ca', 'activity' => true])->assertOk();
            }
            $this->assertDatabaseCount('push_devices', 2);
            $this->assertDatabaseCount('push_delivery_states', 2);
            $readiness = OneSignalActivity::readiness();
            $this->assertTrue($readiness['owner_activity_enabled']);
            $this->assertFalse($readiness['general_member_delivery_enabled']);
            $this->assertFalse($readiness['physical_device_delivery_verified']);
            foreach ($devices as $host => $device) {
                $this->assertTrue($readiness['portals'][$host]['credentials_configured']);
                $this->assertTrue($readiness['portals'][$host]['owner_activity_available']);
                $this->assertSame(1, $readiness['portals'][$host]['devices']);
                $this->assertSame(0, $readiness['portals'][$host]['accepted']);
                $this->assertStringNotContainsString($device, json_encode($readiness, JSON_THROW_ON_ERROR));
            }
            $this->assertStringNotContainsString($api, json_encode($readiness, JSON_THROW_ON_ERROR));
            $this->get('https://canadamb.ca/account/notifications')->assertOk()->assertSee('Device notifications')->assertDontSee('OneSignal');
            $this->assertStringNotContainsString($devices['canadamb.ca'], DB::table('push_devices')->first()->subscription);
            $activity = app(OneSignalActivity::class);
            $transport = app(OneSignalPilot::class);
            $this->travel(2)->minutes();
            $this->assertSame(0, $activity->run($transport)['accepted']);
            $this->assertSame([], $sent);
            $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'New private activity']);
            $this->travel(2)->minutes();
            $this->assertSame(1, $activity->run($transport)['accepted']);
            $this->assertCount(1, $sent);
            $this->assertSame(1, OneSignalActivity::readiness()['portals']['canadamb.ca']['accepted']);
            $this->assertSame(0, OneSignalActivity::readiness()['portals']['brandonmb.ca']['accepted']);
            $this->travel(2)->minutes();
            $this->assertSame(0, $activity->run($transport)['accepted']);
            $this->assertCount(1, $sent);
            config(['network.public_indexing_enabled' => true]);
            $this->assertSame(0, $activity->run($transport)['examined']);
            config(['network.public_indexing_enabled' => false]);
            $enabled = false;
            $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'Revoked device activity']);
            $this->travel(2)->minutes();
            $this->assertSame(1, $activity->run($transport)['removed']);
            $this->assertCount(1, $sent);
            $this->assertDatabaseCount('push_devices', 1);
            Identity::revoke($owner);
            $this->assertDatabaseCount('push_devices', 0);
            $this->assertDatabaseCount('push_delivery_states', 0);
            $this->assertSame(0, OneSignalActivity::readiness()['portals']['canadamb.ca']['devices']);
            $this->assertSame(0, OneSignalActivity::readiness()['portals']['brandonmb.ca']['devices']);
            $this->assertSame(0, $activity->run($transport)['examined']);
        } finally {
            app()->useStoragePath($original);
            File::deleteDirectory($directory);
        }
    }
}
