<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeoSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_sitemap_is_valid_xml_with_unique_same_host_public_urls(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $response = $this->get($host.'/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
            $xml = simplexml_load_string($response->getContent(), options: LIBXML_NONET);
            $this->assertNotFalse($xml);
            $this->assertSame('urlset', $xml->getName());
            $this->assertSame('http://www.sitemaps.org/schemas/sitemap/0.9', $xml->getDocNamespaces()['']);
            $urls = [];
            foreach ($xml->url as $entry) {
                $url = (string) $entry->loc;
                $this->assertStringStartsWith($host.'/', rtrim($url, '/').'/');
                $this->assertNull(parse_url($url, PHP_URL_QUERY));
                $this->assertNull(parse_url($url, PHP_URL_FRAGMENT));
                $this->assertDoesNotMatchRegularExpression('~/(account|admin|auth|oauth|users|login|register|policies)(/|$)~', $url);
                $urls[] = $url;
            }
            $this->assertNotEmpty($urls);
            $this->assertSame($urls, array_values(array_unique($urls)));
            $this->assertLessThanOrEqual(50000, count($urls));
            $this->assertLessThanOrEqual(50 * 1024 * 1024, strlen($response->getContent()));
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Sitemap: '.$host.'/sitemap.xml');
        }
    }

    public function test_filtered_discovery_pages_do_not_create_indexable_variants(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/marketplace')->assertOk()
                ->assertSee('<link rel="canonical" href="'.$host.'/marketplace">', false)
                ->assertDontSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee('<meta property="og:locale" content="en_CA">', false)
                ->assertSee('<meta name="twitter:card" content="summary">', false);
            foreach (['/marketplace?group=vehicles', '/marketplace?view=all&page=2', '/businesses?category=services', '/jobs?type=full-time', '/events?location='] as $path) {
                $this->get($host.$path)->assertOk()
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                    ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
            }
        }
        $this->get('https://brandonmb.ca/events?location%5B%5D=invalid')->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('<link rel="canonical" href="https://brandonmb.ca/events">', false);
    }

    public function test_public_api_responses_are_not_indexable_or_cacheable_on_either_host(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $paths = ['/api/v1/marketplace', '/api/v1/marketplace?view=all'];
            if ($host === 'https://canadamb.ca') {
                $paths[] = '/api/v1/locations';
            } else {
                $this->getJson($host.'/api/v1/locations')->assertNotFound();
            }
            foreach ($paths as $path) {
                $this->getJson($host.$path)->assertOk()
                    ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                    ->assertHeader('Cache-Control', 'no-store, private')
                    ->assertHeader('Referrer-Policy', 'no-referrer')
                    ->assertHeader('X-Content-Type-Options', 'nosniff');
            }
            $this->get($host.'/marketplace')->assertOk()->assertHeaderMissing('X-Robots-Tag');
            $this->get($host.'/sitemap.xml')->assertOk()->assertDontSee('/api/');
        }
    }

    public function test_member_profiles_remain_browsable_but_not_indexable(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        $member = User::factory()->create();
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/users/'.$member->id)->assertOk()->assertSee($member->name)
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
            $this->get($host.'/marketplace')->assertOk()->assertHeaderMissing('X-Robots-Tag');
            $this->get($host.'/sitemap.xml')->assertOk()->assertDontSee('/users/');
        }
    }

    public function test_authenticated_public_page_metadata_matches_http_indexing_directives(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/marketplace')->assertOk()
                ->assertHeaderMissing('X-Robots-Tag')
                ->assertDontSee('<meta name="robots" content="noindex, nofollow">', false);
        }
        $this->actingAs(User::factory()->create());
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/marketplace')->assertOk()
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee('<link rel="canonical" href="'.$host.'/marketplace">', false);
        }
    }

    public function test_policy_review_pages_and_staging_are_not_indexable_and_public_help_has_host_metadata(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/policies')->assertOk()->assertSee('Community policies')->assertSee('Ask for a moderation review')
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
            $this->get($host.'/contact?topic=copyright')->assertOk()->assertSee('Copyright complaint')
                ->assertSee('noindex, nofollow');
            $this->get($host.'/about')->assertOk()
                ->assertSee('<link rel="canonical" href="'.$host.'/about">', false)
                ->assertSee('<meta property="og:image" content="'.$host.'/pwa/icon/512.png?v=2">', false);
            $this->get($host.'/sitemap.xml')->assertOk()->assertSee($host.'/privacy-overview')->assertDontSee('/policies');
        }
        config(['network.staging' => true]);
        $this->get('https://canadamb.ca/')->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get('https://canadamb.ca/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
    }

    public function test_public_registration_and_indexing_are_independent_of_preview_access(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_registration_enabled' => false, 'network.public_indexing_enabled' => false]);
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $this->get($host.'/')->assertOk()->assertDontSee('header-register')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($host.'/register')->assertNotFound();
            $this->post($host.'/register', [])->assertNotFound();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
        }
        config(['network.public_registration_enabled' => true]);
        $this->get('https://canadamb.ca/register')->assertOk();
        $this->get('https://canadamb.ca/robots.txt')->assertDontSee('Sitemap:');
        config(['network.public_registration_enabled' => false, 'network.public_indexing_enabled' => true]);
        $this->get('https://canadamb.ca/register')->assertNotFound();
        $this->get('https://canadamb.ca/robots.txt')->assertSee('Sitemap:');
        $this->get('https://canadamb.ca/')->assertDontSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_metadata_is_audited_and_does_not_change_indexing_or_other_portals(): void
    {
        config(['network.prelaunch' => true, 'network.prelaunch_ips' => ['127.0.0.1']]);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $site = Site::where('code', 'network')->sole();
        $url = 'https://canadamb.ca/admin/seo/'.$site->id;
        $data = ['version' => $site->configurationVersion(), 'seo_title' => 'Manitoba community test title', 'seo_description' => 'Manitoba community test description.'];
        $this->actingAs(User::factory()->create(['role' => 'network_admin']))->post($url, $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('https://canadamb.ca/admin/seo')->assertOk();
        $this->post($url, $data)->assertRedirect('/admin/seo')->assertSessionHasNoErrors();
        $this->post($url, $data)->assertSessionHasErrors('version');
        $this->assertDatabaseHas('audit_logs', ['action' => 'site.seo.updated', 'site_id' => $site->id]);
        $this->get('https://canadamb.ca/')->assertOk()->assertSee('<title>Manitoba community test title</title>', false)
            ->assertSee('Manitoba community test description.')->assertSee('noindex, nofollow');
        $this->get('https://brandonmb.ca/')->assertOk()->assertDontSee('Manitoba community test title');
    }
}
