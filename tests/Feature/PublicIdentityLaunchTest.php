<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\IdentityMail;
use App\Support\LaunchAssessment;
use App\Support\LaunchTerms;
use App\Support\NetworkSettings;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class PublicIdentityLaunchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function configuredPublicMail(): void
    {
        config([
            'network.prelaunch' => false,
            'network.staging' => false,
            'network.public_registration_enabled' => true,
            'network.public_indexing_enabled' => false,
            'mail.default' => 'smtp',
            'mail.after_preview' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.hostinger.com',
            'mail.mailers.smtp.port' => 465,
            'mail.mailers.smtp.scheme' => 'smtps',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.username' => 'noreply@canadamb.ca',
            'mail.mailers.smtp.password' => 'synthetic-only-not-a-secret',
            'mail.from.address' => 'noreply@canadamb.ca',
            'mail.from.name' => 'CanadaMB',
        ]);
    }

    private function registration(string $email): array
    {
        return [
            'name' => 'Public registration fixture',
            'email' => $email,
            'password' => 'Launch-fixture-42',
            'password_confirmation' => 'Launch-fixture-42',
            'terms_accepted' => '1',
            'terms_version' => LaunchTerms::VERSION,
        ];
    }

    public function test_preview_inspection_reports_the_future_mailer_without_turning_on_sends_or_registration(): void
    {
        Notification::fake();
        $this->configuredPublicMail();
        config(['network.prelaunch' => true, 'network.public_registration_enabled' => false, 'mail.default' => 'array']);
        $report = app(LaunchAssessment::class)->deliveryConfiguration()['mail'];
        $this->assertTrue($report['public_identity_mail_configured_after_preview']);
        $this->assertTrue($report['non_delivering_transport']);
        $this->assertFalse($report['delivery_verified']);
        $this->assertFalse($report['public_activity_mail_ready']);
        $this->assertStringNotContainsString('synthetic-only-not-a-secret', json_encode($report, JSON_THROW_ON_ERROR));

        config(['mail.after_preview' => 'log']);
        $this->assertFalse(app(LaunchAssessment::class)->deliveryConfiguration()['mail']['public_identity_mail_configured_after_preview']);
        Notification::assertNothingSent();
    }

    public function test_public_registration_and_recovery_fail_closed_when_the_production_transport_is_not_ready(): void
    {
        Notification::fake();
        $this->configuredPublicMail();
        $this->withoutVite();
        $this->app->instance('env', 'production');
        try {
            config(['mail.default' => 'log', 'mail.after_preview' => 'log']);
            $this->assertFalse(app(NetworkSettings::class)->registrationAllowed());
            $host = 'https://canadamb.ca';
            $this->get($host.'/')->assertOk()->assertDontSee('class="text-link header-register"', false);
            $this->get($host.'/login')->assertOk()->assertSee('Account creation is temporarily unavailable');
            $this->get($host.'/register')->assertStatus(503);
            $csrf = 'public-opening-csrf-fixture';
            $this->withSession(['_token' => $csrf])->post($host.'/register', $this->registration('blocked-signup@example.test') + ['_token' => $csrf])->assertStatus(503);
            $this->assertDatabaseCount('users', 0);
            $user = User::factory()->create();
            $this->get($host.'/forgot-password')->assertOk()->assertSee('Account email is temporarily unavailable')->assertDontSee('Send reset link');
            $first = $this->withSession(['_token' => $csrf])->postJson($host.'/forgot-password', ['email' => $user->email, '_token' => $csrf])->assertStatus(503)->json();
            $this->withSession(['_token' => $csrf])->postJson($host.'/forgot-password', ['email' => 'unknown@example.test', '_token' => $csrf])->assertStatus(503)->assertExactJson($first);
            $this->assertDatabaseCount('password_reset_tokens', 0);
            $this->get($host.'/robots.txt')->assertSee('Disallow: /');
            Notification::assertNothingSent();

            $this->configuredPublicMail();
            $this->assertTrue(app(NetworkSettings::class)->registrationAllowed());
            $this->get($host.'/register')->assertOk();
            $this->withSession(['_token' => $csrf])->post($host.'/register', $this->registration('ready-signup@example.test') + ['_token' => $csrf])
                ->assertRedirect($host.'/email/verify')->assertSessionHasNoErrors();
            $member = User::where('email', 'ready-signup@example.test')->sole();
            $this->assertAuthenticatedAs($member);
            $this->assertFalse($member->hasVerifiedEmail());
            Notification::assertSentTo($member, VerifyEmail::class);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_transport_failure_during_signup_keeps_the_account_and_opens_the_verification_screen(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('synthetic SMTP failure with private details'));
        $host = 'https://canadamb.ca';
        $this->post($host.'/register', $this->registration('retry-signup@example.test'))
            ->assertRedirect($host.'/email/verify')->assertSessionHas('status', IdentityMail::VERIFICATION_UNAVAILABLE);
        $member = User::where('email', 'retry-signup@example.test')->sole();
        $this->assertAuthenticatedAs($member);
        $this->assertFalse($member->hasVerifiedEmail());
        $this->get($host.'/email/verify')->assertOk()->assertSee(IdentityMail::VERIFICATION_UNAVAILABLE)
            ->assertSee('Resend verification link')->assertDontSee('synthetic SMTP failure');
    }

    public function test_central_verification_resend_reports_transport_failure_without_verifying_member(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('synthetic failure'));
        $member = User::factory()->unverified()->create();
        $this->actingAs($member)->postJson('https://canadamb.ca/email/verification-notification')
            ->assertStatus(503)->assertExactJson(['message' => IdentityMail::VERIFICATION_UNAVAILABLE]);
        $this->assertFalse($member->fresh()->hasVerifiedEmail());
    }

    public function test_community_verification_resend_reports_transport_failure_and_keeps_the_original_portal(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('synthetic failure'));
        $member = User::factory()->unverified()->create();
        $host = 'https://brandonmb.ca';
        $this->actingAs($member)->post($host.'/account/verify-email/resend')
            ->assertStatus(303)->assertRedirect($host.'/account/verify-email')
            ->assertSessionHas('status', IdentityMail::VERIFICATION_UNAVAILABLE);
        $this->assertFalse($member->fresh()->hasVerifiedEmail());
    }

    public function test_reset_transport_failure_never_discloses_whether_an_account_exists(): void
    {
        Notification::shouldReceive('send')->once()->andThrow(new TransportException('synthetic failure'));
        $member = User::factory()->create();
        $host = 'https://canadamb.ca';
        $known = $this->postJson($host.'/forgot-password', ['email' => $member->email])->assertOk()->json();
        $this->postJson($host.'/forgot-password', ['email' => 'unknown@example.test'])->assertOk()->assertExactJson($known);
        $this->assertStringNotContainsString('synthetic failure', json_encode($known, JSON_THROW_ON_ERROR));
    }
}
