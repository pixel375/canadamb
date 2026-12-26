<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PrivateResetPassword;
use App\Support\NetworkSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PassOneAuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_prelaunch_password_recovery_discloses_no_delivery_and_creates_no_tokens(): void
    {
        Notification::fake();
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $member = User::factory()->create();
        $url = 'https://canadamb.ca/forgot-password';
        $this->get($url)->assertOk()->assertSee('Password reset email is unavailable during prelaunch')->assertDontSee('Send reset link');
        $this->post($url, ['email' => $member->email])->assertRedirect('/forgot-password')->assertSessionMissing('status');
        $this->post($url, ['email' => 'absent@example.test'])->assertRedirect('/forgot-password')->assertSessionMissing('status');
        $this->get('https://canadamb.ca/reset-password/synthetic-token')->assertRedirect('/forgot-password');
        $this->post('https://canadamb.ca/reset-password', [])->assertRedirect('/forgot-password');
        $this->post('https://brandonmb.ca/forgot-password', [])->assertNotFound();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_private_password_recovery_sends_only_to_controlled_member_and_redeems_link(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $other = User::factory()->create();
        config([
            'network.prelaunch' => true,
            'network.prelaunch_ips' => ['192.0.2.10'],
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
            'network.private_identity_mail' => true,
            'network.private_mail_recipient_sha256' => hash('sha256', strtolower($member->email)),
            'mail.default' => 'array',
        ]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $origin = 'https://canadamb.ca';
        $known = $this->postJson($origin.'/forgot-password', ['email' => $member->email])->assertOk()->json();
        $this->postJson($origin.'/forgot-password', ['email' => $other->email])->assertOk()->assertExactJson($known);
        Notification::assertNotSentTo($other, PrivateResetPassword::class);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        Notification::assertSentTo($member, PrivateResetPassword::class, function (PrivateResetPassword $notice) use ($member, $origin) {
            $link = $notice->toMail($member)->actionUrl;
            $this->get($link)->assertOk()->assertSee('Choose a new password');
            $this->post($origin.'/reset-password', [
                'email' => $member->email, 'token' => $notice->token,
                'password' => 'Replacement-test-42', 'password_confirmation' => 'Replacement-test-42',
            ])->assertRedirect('/login')->assertSessionHasNoErrors();

            return true;
        });
        $this->assertTrue(Hash::check('Replacement-test-42', $member->fresh()->password));
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_mail_enabled_reset_requests_and_invalid_tokens_do_not_disclose_account_existence(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $absent = 'absent@example.test';
        $origin = 'https://canadamb.ca';
        $known = $this->postJson($origin.'/forgot-password', ['email' => $member->email])->assertOk()->json();
        $this->postJson($origin.'/forgot-password', ['email' => $absent])->assertOk()->assertExactJson($known);
        $password = ['password' => 'Replacement-test-42', 'password_confirmation' => 'Replacement-test-42'];
        $knownFailure = $this->postJson($origin.'/reset-password', ['email' => $member->email, 'token' => 'invalid'] + $password)->assertUnprocessable()->json();
        $this->postJson($origin.'/reset-password', ['email' => $absent, 'token' => 'invalid'] + $password)->assertUnprocessable()->assertExactJson($knownFailure);
        Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notice) use ($origin, $member, $password) {
            $this->travel(config('auth.passwords.users.expire') + 1)->minutes();
            $this->postJson($origin.'/reset-password', ['email' => $member->email, 'token' => $notice->token] + $password)->assertUnprocessable();

            return true;
        });
        $this->assertTrue(Hash::check('password', $member->fresh()->password));
    }

    public function test_rendered_recovery_uses_central_mail_link_and_existing_reset_form(): void
    {
        Notification::fake();
        $member = User::factory()->create();
        $origin = 'https://canadamb.ca';
        $this->get($origin.'/login')->assertOk()->assertSee('href="/forgot-password"', false);
        $this->get($origin.'/forgot-password')->assertOk()
            ->assertSee('action="/forgot-password"', false)->assertSee('name="email"', false)->assertSee('Send reset link');
        $this->withSession(['_previous' => ['url' => $origin.'/']])->post($origin.'/forgot-password', ['email' => 'invalid-email'])
            ->assertRedirect('/forgot-password')->assertSessionHasErrors('email')->assertSessionHasInput('email', 'invalid-email');
        Notification::assertNothingSent();
        $this->post($origin.'/forgot-password', ['email' => $member->email])->assertRedirect('/forgot-password')->assertSessionHasNoErrors();
        Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notice) use ($member, $origin) {
            $link = $notice->toMail($member)->actionUrl;
            $this->assertStringStartsWith($origin.'/reset-password/', $link);
            $this->get($link)->assertOk()->assertSee('Choose a new password')
                ->assertSee('action="/reset-password"', false)
                ->assertSee('name="email" value="'.$member->email.'"', false)
                ->assertSee('name="token" value="'.$notice->token.'"', false)
                ->assertSee('name="password_confirmation"', false)
                ->assertSee('autocomplete="new-password"', false);
            $this->from($link)->post($origin.'/reset-password', [
                'email' => $member->email, 'token' => $notice->token,
                'password' => 'Replacement-test-42', 'password_confirmation' => 'Mismatch-test-42',
            ])->assertRedirect($link)->assertSessionHasErrors('password');
            $this->get($link)->assertOk()->assertSee('name="token" value="'.$notice->token.'"', false)
                ->assertDontSee('value="Replacement-test-42"', false);
            $this->post($origin.'/reset-password', [
                'email' => $member->email, 'token' => $notice->token,
                'password' => 'Replacement-test-42', 'password_confirmation' => 'Replacement-test-42',
            ])->assertRedirect('/login')->assertSessionHasNoErrors();

            return true;
        });
        $this->post($origin.'/login', ['email' => $member->email, 'password' => 'Replacement-test-42'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($member->fresh());
    }

    public function test_registration_and_manual_verification_require_csrf(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $account = User::factory()->unverified()->create();
        app(NetworkSettings::class)->saveDraft($admin->id, fn ($settings) => ['prelaunch_test_registration_enabled' => true] + $settings);
        app(NetworkSettings::class)->publish($admin->id);

        config(['network.prelaunch_password_hash' => password_hash('csrf-preview-fixture', PASSWORD_BCRYPT, ['cost' => 4])]);
        // Laravel skips CSRF while its application environment is testing.
        $this->app->instance('env', 'production');
        $this->post('https://canadamb.ca/register', [])->assertForbidden();
        $unlock = $this->post('https://canadamb.ca/prelaunch-access', ['preview_password' => 'csrf-preview-fixture'])->assertStatus(303);
        $cookie = collect($unlock->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === '__Host-canadamb-preview');
        $this->assertNotNull($cookie);
        $this->withUnencryptedCookie('__Host-canadamb-preview', $cookie->getValue());
        $expired = $this->post('https://canadamb.ca/register', [])->assertStatus(419)
            ->assertSee('This form has expired')->assertSee('Return to the website');
        $this->assertTrue($expired->headers->hasCacheControlDirective('private'));
        $this->assertTrue($expired->headers->hasCacheControlDirective('no-store'));
        $this->actingAs($admin)->post("https://canadamb.ca/admin/test-accounts/$account->id/verify", ['_token' => 'forged'])->assertStatus(419)
            ->assertSee('This form has expired');
        $this->assertFalse($account->fresh()->hasVerifiedEmail());
        $this->assertDatabaseCount('users', 2);
    }

    public function test_authenticated_password_change_requires_current_password_and_revokes_network_sessions(): void
    {
        $user = User::factory()->create();
        $url = 'https://canadamb.ca/account/settings/password';
        $replacement = ['password' => 'Change12', 'password_confirmation' => 'Change12'];
        $this->post($url, $replacement)->assertRedirect('/login');
        $this->actingAs($user)->post($url, ['current_password' => 'incorrect'] + $replacement)->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->post($url, ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($url, ['current_password' => 'password'] + $replacement)->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(1, $user->fresh()->session_version);
        $this->assertTrue(Hash::check('Change12', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password-changed', 'actor_id' => $user->id]);
        $this->actingAs($user->fresh())->withSession(['session_version' => 0, 'session_host' => 'brandonmb.ca'])
            ->get('https://brandonmb.ca/account/profile')->assertRedirect('/auth/start');
    }

    public function test_profile_name_changes_are_versioned_and_unchanged_saves_are_not_audited(): void
    {
        $user = User::factory()->create(['name' => 'Original Name']);
        $path = 'https://canadamb.ca/account/settings';
        $version = $user->profileVersion();
        $this->actingAs($user)->get($path)->assertOk()->assertSee($version)->assertSee('At least 8 characters')
            ->assertSee('aria-label="Show current password"', false)
            ->assertSee('aria-controls="password-field-current_password"', false);
        $this->post($path, ['name' => 'Missing version'])->assertSessionHasErrors('version');
        $this->post($path, ['name' => 'Original Name', 'version' => $version])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.profile-updated']);
        $this->post('https://brandonmb.ca/account/settings', ['name' => 'Changed Name', 'version' => $version])->assertRedirect()->assertSessionHasNoErrors();
        $this->post($path, ['name' => 'Stale Name', 'version' => $version])->assertSessionHasErrors('version');
        $this->assertSame('Changed Name', $user->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.profile-updated', 'actor_id' => $user->id]);
    }

    public function test_invalid_recovery_form_does_not_flash_secrets_into_session(): void
    {
        config(['network.prelaunch' => false]);
        $origin = 'https://canadamb.ca';
        $this->from($origin.'/reset-password/recovery-fixture')->post($origin.'/reset-password', [
            'email' => 'member@example.test',
            'token' => ['recovery-secret-fixture'],
            'password' => 'Replacement-test-42',
            'password_confirmation' => 'Replacement-test-42',
            'preview_password' => 'preview-secret-fixture',
            'weather_api_key' => 'weather-secret-fixture',
            'contact_confirmation' => 'trap-fixture',
            'access_token' => 'access-fixture', 'refresh_token' => 'refresh-fixture',
            'client_secret' => 'client-fixture', 'code_verifier' => 'verifier-fixture',
            'endpoint' => 'https://example.test/private-subscription', 'keys' => ['auth' => 'subscription-secret-fixture'],
        ])->assertRedirect()->assertSessionHasErrors('token')
            ->assertSessionHas('_old_input.email', 'member@example.test')
            ->assertSessionMissing('_old_input.token')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation')
            ->assertSessionMissing('_old_input.preview_password')
            ->assertSessionMissing('_old_input.weather_api_key')
            ->assertSessionMissing('_old_input.contact_confirmation')
            ->assertSessionMissing('_old_input.access_token')->assertSessionMissing('_old_input.refresh_token')
            ->assertSessionMissing('_old_input.client_secret')->assertSessionMissing('_old_input.code_verifier')
            ->assertSessionMissing('_old_input.endpoint')->assertSessionMissing('_old_input.keys');
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_password_input_shapes_and_bcrypt_byte_limits_are_validated_without_flashing_secrets(): void
    {
        $url = 'https://canadamb.ca/login';
        foreach ([['invalid'], "Password123\0", str_repeat('a', 73)] as $invalid) {
            $this->from($url)->post($url, ['email' => 'fixture@example.test', 'password' => $invalid])
                ->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
        }
        $this->assertGuest();
        $user = User::factory()->create();
        $this->actingAs($user)->post('https://canadamb.ca/account/settings/password', [
            'current_password' => 'password', 'password' => "Change12\0", 'password_confirmation' => "Change12\0",
        ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertSame(0, $user->fresh()->session_version);
    }

    public function test_failed_sign_in_returns_to_the_same_form_without_previous_navigation(): void
    {
        $login = 'https://canadamb.ca/login';
        $this->withSession(['_previous' => ['url' => 'https://canadamb.ca/']])->post($login, [
            'email' => 'member@example.test', 'password' => 'incorrect-password', 'remember' => '0',
            'return' => '/account/messages?browse=brandon',
        ])->assertRedirect('/login?return=%2Faccount%2Fmessages%3Fbrowse%3Dbrandon')->assertSessionHasErrors(['email' => __('auth.failed')])
            ->assertSessionHasInput('email', 'member@example.test')->assertSessionHasInput('remember', '0')
            ->assertSessionMissing('_old_input.password');
        $this->get($login.'?return=%2Faccount%2Fmessages%3Fbrowse%3Dbrandon')->assertOk()
            ->assertSee('member@example.test')->assertDontSee('incorrect-password');
        $this->post($login, ['email' => 'member@example.test', 'password' => 'incorrect-password', 'return' => 'https://outside.example'])
            ->assertRedirect('/login');
        $this->post('https://brandonmb.ca/login', ['email' => 'member@example.test', 'password' => 'incorrect-password'])->assertNotFound();
    }

    public function test_member_form_errors_return_to_the_editor_when_another_tab_was_used(): void
    {
        $member = User::factory()->withLaunchTerms()->create();
        $this->actingAs($member)->withSession(['_previous' => ['url' => 'https://canadamb.ca/jobs']])
            ->post('https://canadamb.ca/marketplace', ['title' => 'Keep this draft'])
            ->assertRedirect('/marketplace/new')->assertSessionHasErrors()->assertSessionHasInput('title', 'Keep this draft');
        $this->post('https://canadamb.ca/account/settings', ['name' => 'Keep this name'])
            ->assertRedirect('/account/settings')->assertSessionHasErrors('version')->assertSessionHasInput('name', 'Keep this name');
    }

    public function test_malformed_credentials_render_validation_and_login_is_throttled(): void
    {
        $url = 'https://canadamb.ca/login';
        $this->post($url, ['email' => ['invalid'], 'password' => 'example'])->assertSessionHasErrors('email');
        $this->get($url.'?email%5B%5D=ignored')->assertOk();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post($url, ['email' => 'guest@example.test', 'password' => 'invalid'])->assertSessionHasErrors('email');
        }
        $this->post($url, ['email' => 'GUEST@example.test', 'password' => 'invalid'])->assertTooManyRequests();
    }
}
