<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\Identity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrelaunchTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_only_allowed_peer_ips_can_reach_both_prelaunch_portals(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10']]);
        Identity::provision(Site::with('domain')->where('code', 'brandon')->sole());

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
                ->get("https://$host/", ['X-Forwarded-For' => '192.0.2.10'])
                ->assertForbidden()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeaderMissing('Server-Timing');
            foreach (['/safety', '/privacy-overview', '/contact', '/policies', '/admin/readiness', '/sitemap.xml'] as $path) {
                $this->get("https://$host".$path)->assertForbidden()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
            $this->call('HEAD', "https://$host/app.webmanifest")->assertOk()->assertHeaderMissing('Server-Timing');
            $this->call('OPTIONS', "https://$host/app.webmanifest")->assertForbidden();
            $this->get("https://$host/robots.txt")
                ->assertOk()->assertSee('Disallow: /', false)->assertDontSee('Sitemap:', false);
            $response = $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
                ->get("https://$host/")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
            $this->assertMatchesRegularExpression('/^canadamb;dur=[0-9]+[.][0-9]$/D', $response->headers->get('Server-Timing'));
            $this->get("https://$host/safety")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        $url = $this->get('https://brandonmb.ca/auth/start')->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://canadamb.ca/oauth/authorize?', $url);
        $this->get('https://canadamb.ca/register')->assertNotFound();
        $this->post('https://canadamb.ca/register', [])->assertNotFound();

        config(['network.prelaunch' => false]);
        $this->get('https://canadamb.ca/register')->assertOk()->assertHeaderMissing('Server-Timing');
    }

    public function test_password_gate_replaces_ip_access_and_uses_host_bound_secure_cookie(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['192.0.2.10'],
            'network.prelaunch_password_hash' => password_hash('preview-fixture', PASSWORD_BCRYPT, ['cost' => 4])]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get("https://$host/marketplace?view=all")->assertForbidden()->assertSee('Prelaunch access')
                ->assertSee('value="/marketplace?view=all"', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get("https://$host/robots.txt")->assertOk()->assertSee('Disallow: /');
            $this->getJson("https://$host/api/v1/marketplace")->assertForbidden();
        }
        $this->post('https://canadamb.ca/prelaunch-access', ['preview_password' => 'incorrect'])->assertForbidden()->assertSee('Incorrect password');
        $response = $this->post('https://canadamb.ca/prelaunch-access', ['preview_password' => 'preview-fixture', 'return_to' => '/marketplace?view=all']);
        $response->assertStatus(303)->assertRedirect('/marketplace?view=all');
        $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === '__Host-canadamb-preview');
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('/', $cookie->getPath());
        $this->assertSame('', (string) $cookie->getDomain());
        $this->withUnencryptedCookie('__Host-canadamb-preview', $cookie->getValue())
            ->get('https://canadamb.ca/')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://canadamb.ca/register')->assertNotFound();
        $this->get('https://brandonmb.ca/')->assertForbidden()->assertHeaderMissing('Server-Timing');
        $this->withUnencryptedCookie('__Host-canadamb-preview', $cookie->getValue().'x')->get('https://canadamb.ca/')->assertForbidden();
        $this->post('https://brandonmb.ca/prelaunch-access', ['preview_password' => 'preview-fixture', 'return_to' => '//external.example/'])
            ->assertStatus(303)->assertRedirect('/');
        config(['network.prelaunch_password_hash' => 'invalid']);
        $this->get('https://canadamb.ca/')->assertForbidden();
    }

    public function test_private_property_preview_discovery_matches_actual_availability_on_both_portals(): void
    {
        config([
            'network.prelaunch' => true,
            'network.prelaunch_password_hash' => password_hash('preview-fixture', PASSWORD_BCRYPT, ['cost' => 4]),
            'network.private_property_preview' => true,
            'network.real_estate_public_listings' => false,
            'network.public_registration_enabled' => false,
            'network.public_indexing_enabled' => false,
        ]);

        foreach (['canadamb.ca', 'brandonmb.ca'] as $host) {
            $this->get("https://$host/real-estate")->assertForbidden();
            $response = $this->post("https://$host/prelaunch-access", ['preview_password' => 'preview-fixture'])->assertStatus(303);
            $cookie = collect($response->headers->getCookies())->first(fn ($cookie) => $cookie->getName() === '__Host-canadamb-preview');
            $this->assertNotNull($cookie);
            $this->withUnencryptedCookie('__Host-canadamb-preview', $cookie->getValue());
            $this->get("https://$host/")->assertOk()->assertDontSee('Listings coming soon');
            $this->get("https://$host/marketplace")->assertOk()->assertSee('Browse Real Estate listings')->assertDontSee('Browse Real Estate categories, listings coming later');
            $this->get("https://$host/real-estate")->assertOk()->assertSee('Private preview — property browsing is available behind the site password.')
                ->assertSee('class="header-search" action="/real-estate"', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_public_switches_cannot_override_the_preview_gate(): void
    {
        config([
            'network.prelaunch' => true,
            'network.staging' => false,
            'network.prelaunch_password_hash' => password_hash('preview-fixture', PASSWORD_BCRYPT, ['cost' => 4]),
            'network.public_registration_enabled' => true,
            'network.public_indexing_enabled' => true,
        ]);

        $before = User::count();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            foreach (['/', '/register', '/sitemap.xml', '/account/messages', '/admin/readiness', '/sw.js'] as $path) {
                $this->get($host.$path)->assertForbidden()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            }
            $this->post($host.'/register', [])->assertForbidden();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
            $this->get($host.'/app.webmanifest')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }

        $this->assertDatabaseCount('users', $before);
    }

    public function test_news_polling_is_disabled_in_prelaunch_even_if_enabled_in_environment(): void
    {
        config(['network.prelaunch' => true, 'network.news_polling' => true]);

        $this->artisan('news:poll')->expectsOutput('News feed polling is disabled.')->assertSuccessful();
    }
}
