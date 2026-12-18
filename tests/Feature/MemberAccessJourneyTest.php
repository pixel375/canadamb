<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\Identity;
use App\Support\LaunchTerms;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MemberAccessJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_sign_in_preserves_an_explicit_browsing_destination_and_filters(): void
    {
        $host = 'https://canadamb.ca';
        $target = '/marketplace?location=brandon&q=desk';
        $query = '?return='.rawurlencode($target);
        $user = User::factory()->create();

        $this->get($host.'/login'.$query)->assertOk()
            ->assertSee('name="return" value="/marketplace?location=brandon&amp;q=desk"', false)
            ->assertSee('href="/register'.$query.'"', false);
        $this->get($host.'/register'.$query)->assertOk()
            ->assertSee('href="/login'.$query.'"', false);

        $this->post($host.'/login', ['email' => $user->email, 'password' => 'password', 'return' => $target])
            ->assertRedirect($host.$target);
        $this->assertAuthenticatedAs($user);
    }

    public function test_unsafe_return_locations_are_ignored_in_auth_forms_and_after_sign_in(): void
    {
        $host = 'https://canadamb.ca';
        $user = User::factory()->create();
        foreach (['https://outside.example/', '//outside.example/', '/%2foutside.example/', '/marketplace/../login', '/marketplace?x=%0a', '/account/logout', '/oauth/authorize', '/account/data-export'] as $target) {
            $this->get($host.'/login?return='.rawurlencode($target))->assertOk()
                ->assertDontSee('name="return"', false);
        }

        $response = $this->post($host.'/login', ['email' => $user->email, 'password' => 'password', 'return' => '//outside.example/'])
            ->assertRedirect();
        $this->assertStringStartsWith($host.'/', $response->headers->get('Location'));
    }

    public function test_community_sso_preserves_the_originating_page_and_rejects_external_destinations(): void
    {
        $site = Site::with('domain')->where('code', 'brandon')->sole();
        Identity::provision($site);
        $host = 'https://brandonmb.ca';
        $target = '/community/123?location=brandon';
        $this->get($host.'/auth/start?return='.rawurlencode($target))->assertRedirect();
        $flows = session('community_oauth');
        $this->assertSame($target, end($flows)['path']);

        $this->get($host.'/auth/start?return='.rawurlencode('//outside.example'))->assertRedirect();
        $flows = session('community_oauth');
        $this->assertSame('/account/listings', end($flows)['path']);
    }

    public function test_community_verification_can_be_resent_and_checked_without_leaving_the_portal(): void
    {
        Notification::fake();
        $host = 'https://brandonmb.ca';
        $user = User::factory()->unverified()->create();
        $this->actingAs($user);
        $target = '/account/listings?tab=active';
        $this->get($host.$target)->assertRedirect($host.'/account/verify-email');
        $this->get($host.'/account/verify-email')->assertOk()
            ->assertSee('action="/account/verify-email/resend"', false)
            ->assertSee('href="/account/verify-email">Check verification', false);
        $this->post($host.'/account/verify-email/resend')->assertStatus(303)->assertRedirect($host.'/account/verify-email');
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notice) use ($user) {
            $this->assertStringStartsWith('https://canadamb.ca/email/verify/', $notice->toMail($user)->actionUrl);

            return true;
        });
        $this->get($host.'/account/verify-email')->assertOk();
        $user->markEmailAsVerified();
        $this->get($host.'/account/verify-email')->assertRedirect($host.$target);
        $this->assertSessionMissing('url.intended');

        $this->withSession(['url.intended' => 'https://outside.example/'])->get($host.'/account/verify-email')
            ->assertRedirect($host.'/account/listings');
    }

    public function test_terms_acceptance_returns_to_the_original_form_without_replaying_a_submission(): void
    {
        $host = 'https://canadamb.ca';
        $this->actingAs(User::factory()->create());
        $target = '/marketplace/new?location=brandon';
        $query = '?continue='.rawurlencode($target);
        $this->get($host.$target)->assertOk()->assertSee('/account/terms'.$query);
        $this->post($host.'/marketplace', ['title' => 'Not saved'])->assertStatus(303)
            ->assertRedirect($host.'/account/terms'.$query);
        $this->get($host.'/account/terms'.$query)->assertOk()
            ->assertSee('name="continue" value="'.$target.'"', false);
        $input = ['terms_version' => LaunchTerms::VERSION, 'terms_accepted' => '1'];
        $this->post($host.'/account/terms', $input + ['continue' => $target])->assertStatus(303)->assertRedirect($host.$target);
        $this->post($host.'/account/terms', $input + ['continue' => '//outside.example'])->assertStatus(303)->assertRedirect($host.'/account/settings');
    }

    public function test_expired_password_reset_recovers_at_the_request_form(): void
    {
        $host = 'https://canadamb.ca';
        $user = User::factory()->create();
        $this->from($host.'/reset-password/invalid')->post($host.'/reset-password', [
            'email' => $user->email,
            'token' => 'invalid',
            'password' => 'Replacement-42',
            'password_confirmation' => 'Replacement-42',
        ])->assertRedirect($host.'/forgot-password')->assertSessionHasErrors('email')->assertSessionMissing('_old_input.token');
    }
}
