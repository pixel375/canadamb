<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Support\Identity;
use App\Support\OneSignalActivity;
use App\Support\OneSignalCredentials;
use App\Support\OneSignalIdentity;
use App\Support\OneSignalPilot;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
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

    public function test_managed_delivery_measures_oldest_due_check_during_a_simulated_device_burst(): void
    {
        $original = storage_path();
        $directory = sys_get_temp_dir().'/cmb-push-burst-'.bin2hex(random_bytes(12));
        mkdir($directory.'/app/private', 0700, true);
        app()->useStoragePath($directory);
        $start = Carbon::parse('2026-12-01 12:00:00', 'UTC');
        $this->travelTo($start);
        try {
            config([
                'network.prelaunch' => true,
                'network.staging' => false,
                'network.public_registration_enabled' => false,
                'network.public_indexing_enabled' => false,
                'network.push_devices' => true,
                'network.owner_notifications' => true,
                'onesignal.member_delivery' => true,
                'onesignal.apps' => [
                    'canadamb.ca' => ['id' => '11111111-1111-4111-8111-111111111111'],
                    'brandonmb.ca' => ['id' => '22222222-2222-4222-8222-222222222222'],
                ],
            ]);

            $slow = 161;
            $retry = 162;
            $rejected = 163;
            $uncertain = 164;
            $revoked = 165;
            $muted = 166;
            $activityOnly = 167;
            $rollback = 168;
            [$devices, $aliases, $sender, $rollbackThread] = $this->seedPushBurst($muted, $activityOnly, $rollback);
            $ownershipChecks = [];
            $attempts = [];
            $destinations = [];
            Http::preventStrayRequests();
            Http::fake([
                'https://api.onesignal.com/apps/*' => function (Request $request) use ($devices, $aliases, $slow, $retry, $revoked, &$ownershipChecks) {
                    $alias = basename($request->url());
                    $number = $aliases[$alias];
                    $firstCheck = ! in_array($number, $ownershipChecks, true);
                    $ownershipChecks[] = $number;
                    if ($number === $slow) {
                        usleep(250_000);
                    }
                    if ($number === $retry && $firstCheck) {
                        return Http::response([], 503);
                    }

                    return Http::response([
                        'identity' => ['external_id' => $alias],
                        'subscriptions' => [[
                            'id' => $devices[$number]['subscription'],
                            'app_id' => $devices[$number]['app'],
                            'type' => 'ChromePush',
                            'enabled' => $number !== $revoked,
                        ]],
                    ]);
                },
                'https://api.onesignal.com/notifications?c=push' => function (Request $request) use ($devices, $rejected, $uncertain, &$attempts, &$destinations) {
                    $number = array_search($request['include_subscription_ids'][0], array_column($devices, 'subscription', 'number'), true);
                    $attempts[$number][] = $request['idempotency_key'];
                    $destinations[$number] = $request['url'];
                    if ($number === $uncertain) {
                        throw new ConnectionException('Synthetic response lost after submission.');
                    }

                    return $number === $rejected
                        ? Http::response([], 503)
                        : Http::response(['id' => 'cccccccc-cccc-4ccc-8ccc-cccccccccccc']);
                },
            ]);

            $activity = app(OneSignalActivity::class);
            $transport = app(OneSignalPilot::class);
            $initial = OneSignalActivity::readiness()['portals'];
            $this->assertSame([160, 160], array_column($initial, 'devices'));
            $this->assertSame([600, 600], array_column($initial, 'oldest_due_seconds'));
            $totals = ['examined' => 0, 'accepted' => 0, 'idle' => 0, 'removed' => 0, 'failed' => 0];
            $durations = [];
            for ($pass = 1; $pass <= 13; $pass++) {
                $began = hrtime(true);
                $counts = $activity->run($transport);
                $durations[] = (hrtime(true) - $began) / 1_000_000;
                $this->assertSame($pass === 13 ? 20 : 25, $counts['examined']);
                foreach ($counts as $result => $count) {
                    $totals[$result] += $count;
                }
                if ($pass === 7) {
                    $this->assertSame([120, 120], array_column(OneSignalActivity::readiness()['portals'], 'oldest_due_seconds'));
                }
            }

            $this->assertSame(['examined' => 320, 'accepted' => 315, 'idle' => 1, 'removed' => 1, 'failed' => 3], $totals);
            $expectedOrder = array_merge(range(161, 320), range(1, 160));
            $this->assertSame(array_values(array_diff($expectedOrder, [$muted])), $ownershipChecks);
            $this->assertCount(317, $attempts);
            foreach ([$muted, $revoked, $retry] as $number) {
                $this->assertArrayNotHasKey($number, $attempts);
            }
            $this->assertSame('https://'.$devices[$slow]['host'].'/account/messages', $destinations[$slow]);
            $this->assertSame('https://'.$devices[$activityOnly]['host'].'/account/notifications', $destinations[$activityOnly]);
            $this->assertSame([null, null], array_column(OneSignalActivity::readiness()['portals'], 'oldest_due_seconds'));
            $this->assertDatabaseMissing('push_devices', ['id' => $devices[$revoked]['id']]);

            $dueFor = fn (int $number) => DB::table('push_delivery_states')->where('device_id', $devices[$number]['id']);
            $this->assertSame('retry', $dueFor($retry)->value('last_result'));
            $this->assertEquals(0, $dueFor($retry)->value('message_cursor'));
            $this->assertSame($start->copy()->addMinutes(5)->toDateTimeString(), $dueFor($retry)->value('next_check_at'));
            foreach ([$rejected, $uncertain] as $number) {
                $this->assertSame('failed', $dueFor($number)->value('last_result'));
                $this->assertGreaterThan(0, (int) $dueFor($number)->value('message_cursor'));
            }

            $this->travelTo($start->copy()->addMinutes(4));
            $activity->run($transport);
            $this->assertArrayNotHasKey($retry, $attempts);
            $this->assertCount(319, $ownershipChecks);

            $this->travelTo($start->copy()->addMinutes(5));
            for ($pass = 0; $pass < 13; $pass++) {
                $activity->run($transport);
            }
            $this->assertSame('accepted', $dueFor($retry)->value('last_result'));
            $this->assertSame($retry, $ownershipChecks[319]);
            $this->assertCount(320, $ownershipChecks);
            $this->assertCount(318, $attempts);

            $this->travelTo($start->copy()->addMinutes(20));
            for ($pass = 0; $pass < 13; $pass++) {
                $activity->run($transport);
            }
            $this->assertSame('idle', $dueFor($rejected)->value('last_result'));
            $this->assertSame('idle', $dueFor($uncertain)->value('last_result'));
            $this->assertCount(320, $ownershipChecks);
            $keys = array_merge(...array_values($attempts));
            $this->assertCount(318, $keys);
            $this->assertCount(318, array_unique($keys));

            $rollbackThread->messages()->create(['sender_id' => $sender->id, 'body' => 'Later fixture activity']);
            $dueFor($rollback)->update(['next_check_at' => now()]);
            DB::beginTransaction();
            try {
                $this->assertSame(1, $activity->run($transport)['accepted']);
            } finally {
                DB::rollBack();
            }
            $this->assertEquals(1, $dueFor($rollback)->value('accepted_count'));
            $this->assertSame(1, $activity->run($transport)['accepted']);
            $this->assertCount(3, $attempts[$rollback]);
            $this->assertNotSame($attempts[$rollback][0], $attempts[$rollback][1]);
            $this->assertSame($attempts[$rollback][1], $attempts[$rollback][2]);
            $this->assertEquals(2, $dueFor($rollback)->value('accepted_count'));

            fwrite(STDOUT, sprintf(
                "\nOneSignal fixture (%s): 320 devices, 13 initial passes, %.0f ms total, %.0f ms slowest, oldest due 600/120/none seconds, 320 ownership checks and 318 send attempts through recovery.\n",
                DB::connection()->getDriverName(),
                array_sum($durations),
                max($durations),
            ));
        } finally {
            $this->travelBack();
            app()->useStoragePath($original);
            File::deleteDirectory($directory);
        }
    }

    private function seedPushBurst(int $muted, int $activityOnly, int $rollback): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $hosts = ['canadamb.ca', 'brandonmb.ca'];
        $sites = [];
        foreach ($hosts as $host) {
            OneSignalCredentials::change($host, 'replace', OneSignalCredentials::status()['version'], $pem, 'os_v2_app_'.str_repeat('x', 64));
            $sites[$host] = Site::whereHas('domain', fn ($query) => $query->where('host', $host))->sole();
        }

        $sender = User::factory()->create();
        $listing = Listing::create(['user_id' => $sender->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Push burst fixture', 'description' => 'Private listing fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $devices = [];
        $aliases = [];
        $rollbackThread = null;
        foreach (User::factory()->count(320)->create(['session_version' => 1])->values() as $index => $member) {
            $number = $index + 1;
            $host = $hosts[$index % count($hosts)];
            $identity = OneSignalIdentity::memberToken($host, $member);
            $this->assertNotNull($identity);
            $aliases[$identity['external_id']] = $number;
            $app = $identity['app_id'];
            $subscription = sprintf('aaaaaaaa-aaaa-4aaa-8aaa-%012x', $number);
            $data = [
                'provider' => 'onesignal-v1',
                'app' => $app,
                'id' => $subscription,
                'session_version' => (int) $member->session_version,
                'preferences' => ['messages' => ! in_array($number, [$muted, $activityOnly], true), 'activity' => $number === $activityOnly],
            ];
            $id = DB::table('push_devices')->insertGetId([
                'user_id' => $member->id,
                'site_id' => $sites[$host]->id,
                'endpoint_hash' => OneSignalActivity::hash($app, $subscription),
                'subscription' => Crypt::encryptString(json_encode($data, JSON_THROW_ON_ERROR)),
                'created_at' => now()->subDay(),
                'updated_at' => now(),
            ]);
            DB::table('push_delivery_states')->insert([
                'device_id' => $id,
                'next_check_at' => now()->subMinutes($number <= 160 ? 2 : 10),
                'last_result' => 'idle',
                'updated_at' => now(),
            ]);
            $devices[$number] = ['number' => $number, 'id' => $id, 'app' => $app, 'host' => $host, 'subscription' => $subscription];
            $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $member->id, 'seller_id' => $sender->id]);
            $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'Fixture activity']);
            if ($number === $rollback) {
                $rollbackThread = $thread;
            }
            if ($number === $activityOnly) {
                DB::table('owner_notifications')->insert([
                    'user_id' => $member->id, 'target_id' => $member->id,
                    'kind' => 'account', 'decision' => 'restored', 'created_at' => now(),
                ]);
            }
        }

        return [$devices, $aliases, $sender, $rollbackThread];
    }
}
