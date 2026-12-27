<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyTurnstile;
use App\Mail\ContactSubmission;
use App\Models\Site;
use App\Models\User;
use App\Support\NetworkSettings;
use App\Support\Turnstile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_contact_email_links_remain_available_while_delivery_defaults_off(): void
    {
        Mail::fake();
        Site::where('code', 'network')->update(['contact_email' => 'support@canadamb.ca']);

        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $origin) {
            $this->get($origin.'/contact')->assertOk()->assertSee('mailto:support@canadamb.ca')
                ->assertViewHas('formAvailable', false);
            $this->post($origin.'/contact', ['email' => 'member@example.test', 'message' => 'Keep this note.'])
                ->assertRedirect('/contact#send-message')->assertSessionHasErrors('message')
                ->assertSessionHasInput('message', 'Keep this note.');
        }

        Mail::assertNothingSent();
    }

    public function test_contact_requires_turnstile_and_sends_to_the_portal_inbox(): void
    {
        Mail::fake();
        $this->enableFixtures();
        Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => true, 'hostname' => 'brandonmb.ca', 'action' => 'contact'])]);
        Site::where('code', 'network')->update(['contact_email' => 'support@canadamb.ca']);
        Site::where('code', 'brandon')->update(['contact_email' => 'westman@brandonmb.ca']);
        $payload = ['email' => 'member@example.test', 'message' => 'A BrandonMB fixture.', 'to' => 'unrelated@example.test'];

        $this->get('https://brandonmb.ca/contact')->assertOk()->assertViewHas('formAvailable', true);
        $this->post('https://brandonmb.ca/contact', $payload)
            ->assertRedirect('/contact#send-message')->assertSessionHasErrors(Turnstile::ERROR)
            ->assertSessionHasInput('message', $payload['message']);
        Mail::assertNothingSent();
        Http::assertNothingSent();

        $this->post('https://brandonmb.ca/contact', $payload + [Turnstile::FIELD => 'valid-contact-token'])
            ->assertRedirect('/contact#send-message')->assertSessionHas('contact_status', 'Your message was sent.');
        Mail::assertSent(ContactSubmission::class, fn ($mail) => $mail->hasTo('westman@brandonmb.ca')
            && ! $mail->hasTo('unrelated@example.test') && $mail->replyAddress === $payload['email']
            && $mail->note === $payload['message']);
    }

    public function test_contact_transport_failure_recovers_safe_input_without_flashing_the_token(): void
    {
        $this->enableFixtures();
        Site::where('code', 'network')->update(['contact_email' => 'support@canadamb.ca']);
        Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => true, 'hostname' => 'canadamb.ca', 'action' => 'contact'])]);
        Mail::shouldReceive('mailer')->once()->with('array')->andThrow(new TransportException('Synthetic transport failure'));

        $this->post('https://canadamb.ca/contact', [
            'email' => 'member@example.test', 'message' => 'A retained draft.', Turnstile::FIELD => 'valid-contact-recovery-token',
        ])->assertRedirect('/contact#send-message')->assertSessionHasErrors('message')
            ->assertSessionHasInput('message', 'A retained draft.')->assertSessionMissing('_old_input.'.Turnstile::FIELD);
    }

    public function test_turnstile_intent_is_present_on_member_writes_and_excluded_from_routine_operations(): void
    {
        $routes = app('router')->getRoutes();
        foreach ([
            '/marketplace' => 'marketplace-create',
            '/api/v1/marketplace' => 'marketplace-create',
            '/account/properties' => 'property-create',
            '/account/properties/submit-selected' => 'property-submit',
            '/account/properties/1/submit' => 'property-submit',
            '/account/properties/1/publish' => 'property-submit',
            '/account/businesses' => 'business-create',
            '/businesses/example/claim' => 'business-claim',
            '/account/businesses/1/updates' => 'business-update',
            '/account/businesses/1/jobs' => 'job-create',
            '/community' => 'discussion-create',
            '/community/1/replies' => 'discussion-reply',
            '/events' => 'event-create',
            '/account/report/reply/1' => 'content-report',
            '/marketplace/1/report' => 'marketplace-report',
            '/contact' => 'contact',
        ] as $path => $action) {
            $middleware = $routes->match(Request::create($path, 'POST'))->gatherMiddleware();
            $this->assertContains(VerifyTurnstile::class.':'.$action, $middleware, $path);
        }

        foreach (['/account/messages/1', '/account/settings', '/account/notifications/preferences',
            '/marketplace/1/save', '/jobs/1/save', '/admin/settings'] as $path) {
            $middleware = $routes->match(Request::create($path, 'POST'))->gatherMiddleware();
            $this->assertFalse(collect($middleware)->contains(fn ($item) => str_starts_with($item, VerifyTurnstile::class)), $path);
        }
    }

    private function enableFixtures(): void
    {
        config([
            'mail.contact_form_enabled' => true,
            'mail.mailers.smtp.host' => 'smtp.hostinger.com',
            'mail.mailers.smtp.port' => 465,
            'mail.mailers.smtp.scheme' => 'smtps',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.username' => 'mail@canadamb.ca',
            'mail.mailers.smtp.password' => 'fixture-password',
            'mail.from.address' => 'mail@canadamb.ca',
            'turnstile.secret_key' => 'test-secret',
        ]);
        $owner = User::factory()->create(['role' => 'super_admin']);
        $siteKey = 'test-site-key';
        $profile = app(Turnstile::class)->credentialProfile($siteKey);
        app(NetworkSettings::class)->savePublished($owner->id, fn ($current) => array_replace($current, [
            'turnstile' => ['site_key' => $siteKey, 'enabled' => true, 'groups' => ['contact' => true], 'profile' => $profile],
        ]));
    }
}
