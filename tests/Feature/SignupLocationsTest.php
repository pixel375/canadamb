<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SignupLocationsTest extends TestCase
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

    public function test_registration_bot_trap_rejects_filled_or_malformed_values_on_both_portals(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true]);
        $brandon = Location::where('slug', 'brandon')->sole();
        $data = ['name' => 'New member', 'email' => 'trap-test@example.test', 'password' => 'Test4567',
            'password_confirmation' => 'Test4567', 'location_id' => $brandon->id, 'location_public' => '1'];
        foreach (['https://canadamb.ca/register', 'https://brandonmb.ca/register'] as $url) {
            $this->get($url)->assertOk()->assertSee('name="contact_confirmation"', false);
            $this->postJson($url, $data + ['contact_confirmation' => 'filled'])->assertUnprocessable()->assertJsonValidationErrors('name');
            $this->postJson($url, $data + ['contact_confirmation' => ['']])->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_signup_locations', 0);
        Notification::assertNothingSent();
        $this->post('https://canadamb.ca/register', $data + ['contact_confirmation' => ''])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_provincial_signup_requires_selectable_community_and_public_acknowledgment(): void
    {
        Notification::fake();
        config(['network.signup_locations' => true]);
        $url = 'https://canadamb.ca/register';
        $brandon = Location::where('slug', 'brandon')->sole();
        $this->get($url)->assertOk()->assertSee('Select a Manitoba community')->assertSee('will be shown on your public profile');
        $data = ['name' => 'New member', 'email' => 'new@example.test', 'password' => 'Test4567', 'password_confirmation' => 'Test4567'];
        $this->post($url, $data)->assertSessionHasErrors(['location_id', 'location_public']);
        $this->post($url, $data + ['location_id' => 999999, 'location_public' => '1'])->assertSessionHasErrors('location_id');
        $this->post($url, $data + ['location_id' => $brandon->id])->assertSessionHasErrors('location_public');
        $this->post($url, $data + ['location_id' => $brandon->id, 'location_public' => '1'])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('email', 'new@example.test')->sole();
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $brandon->id]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($user)->get('https://canadamb.ca/account/settings')->assertOk()->assertSee('Signup community')->assertSee('Brandon')->assertSee('Request a privacy review');
        $this->post('https://canadamb.ca/communities/preference', ['location' => 'winnipeg'])->assertRedirect();
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $brandon->id]);
        $this->actingAs($user)->post('https://canadamb.ca/account/data-export', ['section' => 'profile', 'current_password' => 'Test4567'])
            ->assertOk()->assertJsonPath('records.0.signup_location_id', $brandon->id);
        $this->post('https://canadamb.ca/account/logout')->assertRedirect();
        $this->get('https://canadamb.ca/users/'.$user->id)->assertOk()->assertSee('Brandon, Manitoba')->assertSee('Signup community')->assertDontSee($user->email);
    }

    public function test_local_signup_cannot_change_its_location_and_uses_central_verification_link(): void
    {
        Notification::fake();
        $url = 'https://brandonmb.ca/register';
        $this->get($url)->assertNotFound();
        config(['network.signup_locations' => true]);
        $brandon = Location::where('slug', 'brandon')->sole();
        $winnipeg = Location::where('slug', 'winnipeg')->sole();
        $this->get($url)->assertOk()->assertSee('This signup is for Brandon')->assertDontSee('name="location_id"', false);
        $data = ['name' => 'Brandon member', 'email' => 'local@example.test', 'password' => 'Test4567', 'password_confirmation' => 'Test4567', 'location_public' => '1'];
        $this->post($url, $data + ['location_id' => $winnipeg->id])->assertSessionHasErrors('location_id');
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect('https://canadamb.ca/email/verify');
        $user = User::where('email', 'local@example.test')->sole();
        $this->assertDatabaseHas('user_signup_locations', ['user_id' => $user->id, 'location_id' => $brandon->id]);
        $link = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $mail) use ($user, &$link) {
            $link = $mail->toMail($user)->actionUrl;
            $this->assertStringStartsWith('https://canadamb.ca/email/verify/', $link);

            return true;
        });
        $this->post('https://brandonmb.ca/account/logout')->assertRedirect();
        $this->post('https://canadamb.ca/login', ['email' => $user->email, 'password' => 'Test4567'])->assertRedirect();
        $this->get($link)->assertRedirect();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get('https://canadamb.ca/users/'.$user->id)->assertOk()->assertSee('Signup community');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_members_can_filter_public_signup_communities_without_exposing_private_fields(): void
    {
        config(['network.signup_locations' => true]);
        $admin = User::factory()->create(['role' => 'network_admin']);
        $local = User::factory()->create(['name' => 'Local signup fixture']);
        $rural = User::factory()->create(['name' => 'Rural signup fixture']);
        $legacy = User::factory()->create(['name' => 'Legacy signup fixture']);
        $brandon = Location::where('slug', 'brandon')->sole();
        $elkhorn = Location::where('slug', 'elkhorn')->sole();
        DB::table('user_signup_locations')->insert([
            ['user_id' => $local->id, 'location_id' => $brandon->id, 'created_at' => now()],
            ['user_id' => $rural->id, 'location_id' => $elkhorn->id, 'created_at' => now()],
        ]);
        $url = 'https://canadamb.ca/admin/members';
        $this->actingAs($local)->get($url.'?signup_location='.$brandon->id)->assertForbidden();
        $this->actingAs($admin)->get($url.'?signup_location='.$brandon->id)->assertOk()
            ->assertSee($local->name)->assertSee('Signup community: Brandon')
            ->assertDontSee($rural->name)->assertDontSee($legacy->name)->assertDontSee($local->email);
        $this->get($url.'?reference='.$legacy->id)->assertOk()->assertSee('Not recorded or unavailable');
        $this->getJson($url.'?signup_location=99999999')->assertUnprocessable()->assertJsonValidationErrors('signup_location');
        $this->get('https://brandonmb.ca/admin/members?signup_location='.$brandon->id)->assertNotFound();

        config(['network.signup_locations' => false]);
        $this->get($url.'?signup_location='.$brandon->id)->assertOk()
            ->assertSee($local->name)->assertSee($rural->name)->assertDontSee('name="signup_location"', false)
            ->assertDontSee('Signup community: Brandon');
    }

    public function test_prelaunch_gate_and_legacy_profile_remain_safe(): void
    {
        config(['network.signup_locations' => true, 'network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $legacy = User::factory()->create();
        $this->get('https://canadamb.ca/users/'.$legacy->id)->assertOk()->assertDontSee('Signup community');
        foreach (['https://canadamb.ca/register', 'https://brandonmb.ca/register'] as $url) {
            $this->get($url)->assertNotFound();
            $this->post($url, [])->assertNotFound();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->get('https://brandonmb.ca/register')->assertForbidden();
        $this->assertDatabaseCount('user_signup_locations', 0);
    }
}
