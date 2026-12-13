<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Location;
use App\Models\User;
use App\Support\Identity;
use App\Support\PushDelivery;
use App\Support\VapidPush;
use Database\Seeders\DatabaseSeeder;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class PushDeliveryTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config(['onesignal.member_delivery' => false]);
    }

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

    public function test_private_owner_can_test_only_own_registered_device_without_enabling_scheduler(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $ec = openssl_pkey_get_details($key)['ec'];
        $encode = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $point = $encode(chr(4).str_pad($ec['x'], 32, chr(0), STR_PAD_LEFT).str_pad($ec['y'], 32, chr(0), STR_PAD_LEFT));
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['127.0.0.1'], 'network.prelaunch_password_hash' => null,
            'network.staging' => false, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false,
            'network.private_push_test' => true, 'network.push_devices' => true, 'network.push_delivery' => false,
            'network.push_public_key' => $point, 'network.push_private_key' => base64_encode($pem), 'network.push_subject' => 'mailto:operator@example.test']);
        $transport = new class extends VapidPush
        {
            public array $endpoints = [];

            public function send(string $endpoint, OpenSSLAsymmetricKey $key): int
            {
                $this->endpoints[] = $endpoint;

                return 201;
            }
        };
        $this->app->instance(VapidPush::class, $transport);
        $owner = User::factory()->create();
        $owner->forceFill(['role' => 'super_admin'])->save();
        $member = User::factory()->create();
        $url = 'https://canadamb.ca/account/notifications/devices';
        $endpoint = 'https://fcm.googleapis.com/fcm/send/owner-fixture';
        $data = ['endpoint' => $endpoint, 'keys' => ['p256dh' => $point, 'auth' => $encode(str_repeat('b', 16))]];
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->actingAs($owner)->postJson($url, $data)->assertOk();
        $device = DB::table('push_devices')->where('user_id', $owner->id)->sole();
        $this->actingAs($member)->post($url.'/'.$device->id.'/test')->assertNotFound();
        $this->actingAs($owner)->get('https://canadamb.ca/account/notifications')->assertOk()->assertSee('Send one test notification')
            ->assertSee('Private owner test available. Ordinary activity push is off.');
        foreach (['canadamb.ca' => 'CanadaMB', 'brandonmb.ca' => 'BrandonMB'] as $host => $name) {
            $this->get("https://$host/sw.js")->assertOk()
                ->assertSee('showNotification(notificationIdentity.title', false)
                ->assertSee('"title":"'.$name.'"', false)
                ->assertSee('client.focus()', false)
                ->assertDontSee('event.data', false);
        }
        config(['network.private_push_test' => false]);
        $this->get('https://canadamb.ca/sw.js')->assertOk()->assertDontSee('showNotification', false);
        $this->post($url.'/'.$device->id.'/test')->assertNotFound();
        config(['network.private_push_test' => true]);
        $this->assertSame([], $transport->endpoints);
        $this->post($url.'/'.$device->id.'/test')->assertRedirect('/account/notifications');
        $this->assertSame([$endpoint], $transport->endpoints);
        $this->assertSame(0, app(PushDelivery::class)->run($transport)['examined']);
        $this->postJson($url.'/unsubscribe', ['endpoint' => $endpoint])->assertOk();
        // The owner test is deliberately limited to two requests per minute.
        $this->post($url.'/'.$device->id.'/test')->assertStatus(429);
        $this->travel(2)->minutes();
        $this->post($url.'/'.$device->id.'/test')->assertNotFound();
        $this->travelBack();
        $this->assertSame([$endpoint], $transport->endpoints);
        $this->assertDatabaseCount('push_devices', 0);
        $this->assertDatabaseCount('push_delivery_states', 0);
    }

    public function test_generic_delivery_is_opt_in_bounded_and_revocable_without_external_requests(): void
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        $this->assertTrue(openssl_pkey_export($key, $pem));
        $details = openssl_pkey_get_details($key);
        $base64url = fn (string $value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $point = $base64url(chr(4).str_pad($details['ec']['x'], 32, chr(0), STR_PAD_LEFT).str_pad($details['ec']['y'], 32, chr(0), STR_PAD_LEFT));
        config(['network.push_devices' => true, 'network.push_public_key' => $point, 'network.push_delivery' => true,
            'network.push_private_key' => base64_encode($pem), 'network.push_subject' => 'mailto:operator@example.test']);
        $signing = VapidPush::signingKey();
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $signing);
        $endpoint = 'https://fcm.googleapis.com/fcm/send/delivery-fixture';
        $headers = (new VapidPush)->headers($endpoint, $signing);
        $this->assertStringStartsWith('Authorization: vapid t=', $headers[0]);
        $token = explode(', k=', substr($headers[0], strlen('Authorization: vapid t=')))[0];
        $claims = JWT::decode($token, new Key($details['key'], 'ES256'));
        $this->assertSame('https://fcm.googleapis.com', $claims->aud);
        $this->assertSame('mailto:operator@example.test', $claims->sub);
        $this->assertContains('Content-Length: 0', $headers);
        $transport = new class extends VapidPush
        {
            public array $endpoints = [];

            public int $status = 201;

            public function send(string $endpoint, OpenSSLAsymmetricKey $key): int
            {
                $this->endpoints[] = $endpoint;

                return $this->status;
            }
        };
        $member = User::factory()->create();
        $sender = User::factory()->create();
        $listing = Listing::create(['user_id' => $sender->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'title' => 'Push fixture', 'description' => 'Private listing message fixture.', 'category' => 'furniture',
            'condition' => 'good', 'price_cents' => 100, 'status' => 'active']);
        $thread = Conversation::create(['listing_id' => $listing->id, 'buyer_id' => $member->id, 'seller_id' => $sender->id]);
        $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'Old activity']);
        $url = 'https://canadamb.ca/account/notifications/devices';
        $subscription = ['endpoint' => $endpoint, 'keys' => ['p256dh' => $point, 'auth' => $base64url(str_repeat('b', 16))]];
        $this->actingAs($member)->postJson($url, $subscription)->assertOk();
        $this->get('https://canadamb.ca/sw.js')->assertOk()->assertSee('showNotification', false)->assertDontSee('event.data', false)->assertDontSee($pem, false);
        $delivery = app(PushDelivery::class);
        $this->assertSame(1, $delivery->run($transport)['baseline']);
        $this->assertCount(0, $transport->endpoints);
        $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'New private activity']);
        $this->travel(6)->minutes();
        config(['network.prelaunch' => true]);
        $this->assertSame(0, $delivery->run($transport)['examined']);
        $this->assertCount(0, $transport->endpoints);
        config(['network.prelaunch' => false]);

        $otherKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, $otherKey);
        $this->assertTrue(openssl_pkey_export($otherKey, $otherPem));
        config(['network.push_private_key' => base64_encode($otherPem)]);
        $this->assertNull(VapidPush::signingKey());
        $this->assertSame(0, $delivery->run($transport)['examined']);

        config(['network.push_private_key' => base64_encode($pem), 'network.push_subject' => 'operator@example.test']);
        $this->assertNull(VapidPush::signingKey());
        $this->assertSame(0, $delivery->run($transport)['examined']);

        config(['network.push_subject' => 'mailto:operator@example.test', 'network.push_delivery' => false]);
        $this->assertInstanceOf(OpenSSLAsymmetricKey::class, VapidPush::signingKey());
        $this->assertSame(0, $delivery->run($transport)['examined']);
        $this->assertCount(0, $transport->endpoints);

        config(['network.push_delivery' => true]);
        $this->assertSame(1, $delivery->run($transport)['accepted']);
        $this->assertSame([$endpoint], $transport->endpoints);
        $this->travel(6)->minutes();
        $this->assertSame(1, $delivery->run($transport)['idle']);
        $this->assertCount(1, $transport->endpoints);
        $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'More activity']);
        $transport->status = 503;
        $this->travel(6)->minutes();
        $this->assertSame(1, $delivery->run($transport)['retry']);
        $this->assertSame(1, (int) DB::table('push_delivery_states')->value('attempts'));
        $this->assertSame(0, $delivery->run($transport)['examined']);
        $this->travel(6)->minutes();
        $transport->status = 410;
        $this->assertSame(1, $delivery->run($transport)['removed']);
        $this->assertDatabaseCount('push_devices', 0);
        $this->assertDatabaseCount('push_delivery_states', 0);
        $this->postJson($url, $subscription)->assertOk();
        $this->assertSame(1, $delivery->run($transport)['baseline']);
        $thread->messages()->create(['sender_id' => $sender->id, 'body' => 'Terminal failure fixture']);
        $transport->status = 403;
        $this->travel(6)->minutes();
        $this->assertSame(1, $delivery->run($transport)['failed']);
        $this->assertDatabaseHas('push_delivery_states', ['last_result' => 'failed', 'attempts' => 0]);
        $this->assertSame(0, $delivery->run($transport)['examined']);
        $this->travel(6)->hours();
        $this->assertSame(1, $delivery->run($transport)['idle']);
        DB::table('account_restrictions')->insert(['user_id' => $member->id, 'status' => 'banned', 'reason' => 'spam', 'updated_at' => now()]);
        $this->travel(6)->minutes();
        $this->assertSame(1, $delivery->run($transport)['removed']);
        $this->assertDatabaseCount('push_devices', 0);
        DB::table('account_restrictions')->delete();
        Identity::revoke($member);
        $this->assertDatabaseCount('push_devices', 0);
        $this->assertDatabaseCount('push_delivery_states', 0);
        config(['network.push_private_key' => base64_encode('invalid')]);
        $this->assertNull(VapidPush::signingKey());
        $this->assertSame(0, $delivery->run($transport)['examined']);
    }
}
