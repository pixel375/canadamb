<?php

namespace Tests\Feature;

use App\Http\Middleware\VerifyTurnstile;
use App\Mail\ContactSubmission;
use App\Models\Location;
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
            $this->post($origin.'/contact', ['topic' => 'general', 'email' => 'member@example.test', 'message' => 'Keep this note.'])
                ->assertRedirect('/contact#send-message')->assertSessionHasErrors('contact')
                ->assertSessionHasInput('message', 'Keep this note.');
        }

        Mail::assertNothingSent();
    }

    public function test_contact_requires_turnstile_and_sends_to_the_portal_inbox(): void
    {
        $this->enableFixtures();
        Http::fake([Turnstile::VERIFY_URL => Http::sequence()
            ->push(['success' => false, 'error-codes' => ['timeout-or-duplicate']])
            ->push(['success' => true, 'hostname' => 'brandonmb.ca', 'action' => 'contact'])
            ->push(['success' => true, 'hostname' => 'brandonmb.ca', 'action' => 'contact'])]);
        Site::where('code', 'network')->update(['contact_email' => 'support@canadamb.ca']);
        Site::where('code', 'brandon')->update(['contact_email' => 'westman@brandonmb.ca']);
        $member = User::factory()->create();
        $this->actingAs($member);
        $payload = ['topic' => 'news', 'email' => 'member@example.test', 'message' => 'A BrandonMB fixture.', 'to' => 'unrelated@example.test'];

        $this->get('https://brandonmb.ca/contact?topic=privacy')->assertOk()->assertViewHas('formAvailable', true)
            ->assertViewHas('selected', 'privacy')->assertSee('value="'.$member->email.'"', false)
            ->assertSee('data-turnstile-action="contact"', false);
        $this->post('https://brandonmb.ca/contact', $payload)->assertRedirect('/contact#send-message')
            ->assertSessionHasErrors(Turnstile::ERROR);
        Http::assertNothingSent();

        $this->post('https://brandonmb.ca/contact', $payload + [Turnstile::FIELD => 'expired-contact-token'])
            ->assertRedirect('/contact#send-message')->assertSessionHasErrors(Turnstile::ERROR)
            ->assertSessionHasInput('topic', 'news')->assertSessionHasInput('email', $payload['email'])
            ->assertSessionHasInput('message', $payload['message'])->assertSessionMissing('_old_input.'.Turnstile::FIELD);
        $this->get('https://brandonmb.ca/contact')->assertOk()->assertViewHas('selected', 'news')
            ->assertSee($payload['email'])->assertSee($payload['message']);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertCount(0, $transport->messages());

        $this->post('https://brandonmb.ca/contact', $payload + [Turnstile::FIELD => 'fresh-contact-token'])
            ->assertRedirect('/contact#send-message')->assertSessionHas('contact_status', 'Your message was sent.');
        $this->post('https://brandonmb.ca/contact', $payload + [Turnstile::FIELD => 'second-contact-token'])
            ->assertRedirect('/contact#send-message')->assertSessionHasErrors('contact')->assertSessionMissing('contact_status');
        $this->assertCount(1, $transport->messages());
        $message = $transport->messages()->sole()->getOriginalMessage();
        $this->assertSame(['westman@brandonmb.ca'], array_map(fn ($address) => $address->getAddress(), $message->getTo()));
        $this->assertSame($payload['email'], $message->getReplyTo()[0]->getAddress());
        $this->assertSame('BrandonMB contact form — News correction', $message->getSubject());
        $this->assertStringContainsString('Portal: BrandonMB', $message->getHtmlBody());
        $this->assertStringContainsString('Topic: News correction', $message->getHtmlBody());
        $this->assertStringContainsString($payload['message'], $message->getHtmlBody());
    }

    public function test_contact_stays_paused_with_captcha_off_and_keeps_validation_and_rate_limits(): void
    {
        $this->enableFixtures(protect: false);
        Http::fake();
        Mail::fake();
        Site::where('code', 'network')->update(['contact_email' => 'support@canadamb.ca']);
        $url = 'https://canadamb.ca/contact';
        $draft = ['topic' => 'appeal', 'email' => 'member@example.test', 'message' => 'A correction with page details.'];

        $this->get($url)->assertOk()->assertViewHas('formAvailable', false)->assertDontSee('data-turnstile-sitekey', false);
        $this->post($url, array_replace($draft, ['email' => 'invalid', 'topic' => 'unknown']))
            ->assertRedirect('/contact#send-message')->assertSessionHasErrors(['topic', 'email'])
            ->assertSessionHasInput('message', $draft['message']);
        $this->post($url, $draft + ['contact_confirmation' => 'filled'])
            ->assertRedirect('/contact#send-message')->assertSessionHasErrors('contact_confirmation');
        $this->post($url, array_replace($draft, ['message' => []]))
            ->assertRedirect('/contact#send-message')->assertSessionHasErrors('message');
        $this->post($url, array_replace($draft, ['topic' => []]))
            ->assertRedirect('/contact#send-message')->assertSessionHasErrors('topic');
        $this->post($url, $draft)->assertRedirect('/contact#send-message')->assertSessionHasErrors('contact')
            ->assertSessionHasInput('topic', 'appeal')->assertSessionHasInput('email', $draft['email'])
            ->assertSessionHasInput('message', $draft['message'])->assertHeader('Retry-After');
        $this->get($url)->assertOk()->assertViewHas('selected', 'appeal')->assertSee($draft['message']);
        Mail::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_contact_transport_failure_recovers_safe_input_without_flashing_the_token(): void
    {
        $this->enableFixtures();
        Site::where('code', 'network')->update(['contact_email' => 'support@canadamb.ca']);
        Http::fake([Turnstile::VERIFY_URL => Http::response(['success' => true, 'hostname' => 'canadamb.ca', 'action' => 'contact'])]);
        Mail::shouldReceive('mailer')->once()->with('array')->andThrow(new TransportException('Synthetic transport failure'));

        $this->post('https://canadamb.ca/contact', [
            'topic' => 'general', 'email' => 'member@example.test', 'message' => 'A retained draft.', Turnstile::FIELD => 'valid-contact-recovery-token',
        ])->assertRedirect('/contact#send-message')->assertSessionHasErrors('contact')
            ->assertSessionHasInput('message', 'A retained draft.')->assertSessionMissing('_old_input.'.Turnstile::FIELD);
    }

    public function test_turnstile_intent_is_present_on_member_writes_and_excluded_from_routine_operations(): void
    {
        $routes = app('router')->getRoutes();
        foreach ([
            '/marketplace' => 'marketplace-create',
            '/api/v1/marketplace' => 'marketplace-create',
            '/account/properties' => 'property-create',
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

    public function test_new_community_inherits_contact_and_requires_its_own_hostname(): void
    {
        $this->enableFixtures();
        Mail::fake();
        Site::where('code', 'network')->update(['contact_email' => 'support@canadamb.ca']);
        $site = Site::create([
            'code' => 'virden', 'name' => 'VirdenMB', 'status' => 'active',
            'location_id' => Location::where('slug', 'virden')->sole()->id,
            'description' => 'Virden community', 'subtitle' => 'Manitoba', 'tagline' => 'Virden community',
            'accent' => ['type' => 'solid', 'colors' => ['#123456'], 'thickness' => 4, 'direction' => 90],
        ]);
        $site->domain()->create(['host' => 'virdenmb.test']);
        $url = 'https://virdenmb.test/contact';
        Http::fake([Turnstile::VERIFY_URL => Http::sequence()
            ->push(['success' => true, 'hostname' => 'canadamb.ca', 'action' => 'contact'])
            ->push(['success' => true, 'hostname' => 'virdenmb.test', 'action' => 'contact'])]);

        $payload = ['topic' => 'general', 'email' => 'member@example.test', 'message' => 'Virden contact fixture.'];
        $this->get($url)->assertOk()->assertViewHas('formAvailable', true)->assertSee('mailto:support@canadamb.ca');
        $this->post($url, $payload + [Turnstile::FIELD => 'fixture-wrong-host'])
            ->assertSessionHasErrors(Turnstile::ERROR)->assertSessionHasInput('message', $payload['message']);
        Mail::assertNothingSent();
        $this->post($url, $payload + [Turnstile::FIELD => 'fixture-right-host'])
            ->assertSessionHasNoErrors()->assertSessionHas('contact_status');
        Mail::assertSent(ContactSubmission::class, fn ($mail) => $mail->hasTo('support@canadamb.ca'));
    }

    private function enableFixtures(bool $protect = true): void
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
            'turnstile' => ['site_key' => $siteKey, 'enabled' => true, 'groups' => ['contact' => $protect], 'profile' => $profile],
        ]));
    }
}
