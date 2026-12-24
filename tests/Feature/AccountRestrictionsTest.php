<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AccountRestrictions;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountRestrictionsTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations()
    {
        $this->artisan('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class])->assertSuccessful();
        $this->artisan('migrate', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
        $this->beforeApplicationDestroyed(function () {
            DB::table('account_restrictions')->delete();
            $this->artisan('migrate:rollback', ['--path' => 'database/proposed-migrations'])->assertSuccessful();
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
        });
    }

    public function test_account_access_is_super_admin_only_revokes_sessions_and_survives_flag_off(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);
        $operator = User::factory()->create(['role' => 'network_admin']);
        $url = 'https://canadamb.ca/admin/members/'.$member->id.'/access';
        $data = ['status' => 'suspended', 'reason' => 'spam', 'version' => AccountRestrictions::version(null, 0), 'current_password' => 'password', 'confirm_change' => '1'];
        $this->actingAs($admin)->post($url, $data)->assertNotFound();
        config(['network.account_restrictions' => true, 'network.owner_notifications' => true]);
        $this->actingAs($operator)->post($url, $data)->assertForbidden();
        $this->actingAs($admin)->post($url, array_replace($data, ['current_password' => 'wrong']))->assertSessionHasErrors('current_password');
        $oldToken = Password::broker()->createToken($member->fresh());
        $this->post($url, $data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertFalse(Password::broker()->tokenExists($member->fresh(), $oldToken));
        $this->assertSame(1, $member->fresh()->session_version);
        $this->assertDatabaseHas('account_restrictions', ['user_id' => $member->id, 'status' => 'suspended']);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $admin->id, 'action' => 'user.access-changed']);
        $this->post($url, $data)->assertSessionHasErrors('version');
        $this->post('https://canadamb.ca/admin/members/'.$operator->id.'/access', $data)->assertForbidden();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->actingAs($member->fresh())->withSession(['session_version' => 1, 'session_host' => parse_url($host, PHP_URL_HOST)])
                ->get($host.'/account/settings')->assertRedirect();
            $this->assertGuest();
        }
        config(['network.account_restrictions' => false]);
        $this->post('https://canadamb.ca/login', ['email' => $member->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        Notification::fake();
        $this->post('https://canadamb.ca/forgot-password', ['email' => $member->email])->assertRedirect();
        Notification::assertNothingSent();
        $token = Password::broker()->createToken($member->fresh());
        $this->post('https://canadamb.ca/reset-password', ['email' => $member->email, 'token' => $token, 'password' => 'Reset567', 'password_confirmation' => 'Reset567'])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $member->fresh()->password));
        $this->assertGuest();
        config(['network.account_restrictions' => true, 'network.owner_notifications' => true]);
        $version = AccountRestrictions::version(DB::table('account_restrictions')->where('user_id', $member->id)->first(), (int) $member->fresh()->session_version);
        $this->actingAs($admin)->post($url, array_replace($data, ['status' => 'active', 'reason' => 'review', 'version' => $version]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $member->fresh()->session_version);
        $this->assertFalse(Password::broker()->tokenExists($member->fresh(), $token));
        // Earlier negative cases intentionally consume the real six-per-minute limit.
        $this->travel(61)->seconds();
        $this->post($url, array_replace($data, ['status' => 'banned', 'version' => $version]))->assertSessionHasErrors('version');
        $this->travelBack();
        $this->post('https://canadamb.ca/account/logout')->assertRedirect();
        $this->post('https://canadamb.ca/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($member->fresh());
        $this->assertDatabaseHas('owner_notifications', ['user_id' => $member->id, 'kind' => 'account', 'decision' => 'restored']);
        $this->assertDatabaseHas('owner_notifications', ['user_id' => $member->id, 'kind' => 'account', 'decision' => 'suspended']);
        $this->assertDatabaseCount('owner_notifications', 2);
        $alert = DB::table('owner_notifications')->where('decision', 'restored')->sole();
        foreach (['brandonmb.ca', 'canadamb.ca'] as $host) {
            // Model a valid host-bound session; switching hosts requires SSO in production.
            $this->actingAs($member->fresh())->withSession(['session_version' => 2, 'session_host' => $host])
                ->get('https://'.$host.'/account/notifications')->assertOk()->assertSee('Your account access was restored.');
        }
        $this->post('https://canadamb.ca/account/notifications/updates/'.$alert->id.'/open')->assertStatus(303)->assertRedirect('/account/settings');
        $this->assertNotNull(DB::table('owner_notifications')->where('id', $alert->id)->value('read_at'));
        $this->actingAs($operator)->withSession(['session_version' => 0, 'session_host' => 'canadamb.ca'])
            ->get('https://canadamb.ca/account/notifications')->assertOk()->assertDontSee('Your account access was restored.');
        $this->post('https://canadamb.ca/account/notifications/updates/'.$alert->id.'/open')->assertNotFound();
    }
}
