<?php

namespace Tests\Feature;

use App\Models\CommunityThread;
use App\Models\Listing;
use App\Models\Location;
use App\Models\NewsSource;
use App\Models\Site;
use App\Models\User;
use App\Support\ListingPhotos;
use App\Support\OgImageRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    public function test_a_new_portal_uses_public_scope_and_canonical_inventory_only_after_opening(): void
    {
        $site = $this->thirdPortal();
        $host = 'https://virdenmb.test';
        $network = 'https://canadamb.ca';
        $seller = User::factory()->create();
        $listing = function (string $status, $published, $expires, ?int $place = null) use ($site, $seller): Listing {
            $item = Listing::create([
                'user_id' => $seller->id, 'location_id' => $place ?? $site->location_id,
                'title' => 'Scope fixture', 'description' => 'A disposable listing scope fixture.',
                'category' => 'furniture', 'price_cents' => 1200, 'condition' => 'good', 'status' => $status,
            ]);
            $item->forceFill(['published_at' => $published, 'expires_at' => $expires])->save();

            return $item;
        };
        $public = $listing('active', now()->subHour(), now()->addDay());
        $removed = $listing('removed', now()->subHour(), now()->addDay());
        $rejected = $listing('rejected', null, null);
        $expired = $listing('active', now()->subDays(3), now()->subDay());
        $future = $listing('active', now()->addHour(), now()->addDay());
        $undated = $listing('active', null, now()->addDay());
        $other = $listing('active', now()->subHour(), now()->addDay(), Location::where('slug', 'winnipeg')->sole()->id);
        $thread = CommunityThread::create([
            'author_id' => $seller->id, 'location_id' => $site->location_id, 'title' => 'Private thread fixture',
            'body' => 'This discussion is still pending.', 'category' => 'general',
        ]);

        config([
            'network.prelaunch' => true, 'network.prelaunch_password_hash' => null,
            'network.prelaunch_ips' => ['127.0.0.1'], 'network.staging' => false, 'network.public_indexing_enabled' => false,
        ]);
        foreach ([$network, $host] as $origin) {
            $this->get($origin.'/sitemap.xml')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($origin.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
        }

        config(['network.prelaunch' => false, 'network.public_indexing_enabled' => true]);
        $path = '/marketplace/'.$public->id;
        $this->get($network.$path)->assertOk()->assertSee('<link rel="canonical" href="'.$host.$path.'">', false);
        $this->get($host.$path)->assertOk()->assertSee('<link rel="canonical" href="'.$host.$path.'">', false);
        $this->get($host.'/robots.txt')->assertOk()->assertSee('Sitemap: '.$host.'/sitemap.xml');
        $local = $this->get($host.'/sitemap.xml')->assertOk()->assertSee('<loc>'.$host.$path.'</loc>', false);
        $main = $this->get($network.'/sitemap.xml')->assertOk()->assertDontSee($path.'</loc>', false)
            ->assertSee('<loc>'.$network.'/marketplace/'.$other->id.'</loc>', false);
        $local->assertDontSee('/marketplace/'.$other->id.'</loc>', false);
        foreach ([$removed, $rejected, $expired, $future, $undated] as $ineligible) {
            $local->assertDontSee('/marketplace/'.$ineligible->id.'</loc>', false);
            $main->assertDontSee('/marketplace/'.$ineligible->id.'</loc>', false);
        }
        foreach ([$local, $main] as $response) {
            $response->assertDontSee('/community/'.$thread->id.'</loc>', false)->assertDontSee('/account/')->assertDontSee('/users/');
        }

        $site->update(['status' => 'disabled']);
        $this->get($host.'/sitemap.xml')->assertNotFound();
        $this->get($network.'/sitemap.xml')->assertOk()->assertSee('<loc>'.$network.$path.'</loc>', false);
    }

    private function thirdPortal(): Site
    {
        $site = Site::create([
            'code' => 'sitemap-virden', 'location_id' => Location::where('slug', 'virden')->sole()->id, 'name' => 'Virden fixture',
            'subtitle' => 'Manitoba', 'tagline' => 'Synthetic portal', 'description' => 'A disposable sitemap fixture.', 'status' => 'active',
            'accent' => ['type' => 'solid', 'colors' => ['#225555'], 'thickness' => 4, 'direction' => 90],
        ]);
        $site->domain()->create(['host' => 'virdenmb.test']);

        return $site;
    }

    public function test_large_sitemap_inventories_segment_after_publication_and_canonical_filtering(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        $this->thirdPortal();
        $source = NewsSource::create(['name' => 'Sitemap synthetic source', 'url' => 'https://sitemap.example.test', 'enabled' => true, 'reuse' => 'summary-permitted']);
        $locations = Location::whereIn('slug', ['virden', 'winnipeg'])->pluck('id', 'slug');
        $now = now();
        $date = $now->toDateString();
        $rows = [];
        foreach ($locations as $name => $location) {
            foreach (range(1, 7005) as $number) {
                $key = $name.'-'.$number;
                $url = 'https://sitemap.example.test/'.$key;
                $rows[] = [
                    'source_id' => $source->id, 'location_id' => $location, 'external_key' => $key,
                    'source_url' => $url, 'source_hash' => hash('sha256', $url), 'input_hash' => hash('sha256', $url),
                    'source_date' => $date, 'title' => 'Sitemap inventory fixture', 'body' => 'Reviewed synthetic fixture.',
                    'category' => 'municipal', 'status' => $number === 7003 ? 'withdrawn' : ($number === 7004 ? 'draft' : 'published'),
                    'published_at' => $number === 7005 ? $now->copy()->addDay() : $now,
                ];
                if (count($rows) === 50) {
                    DB::table('news_articles')->insert($rows);
                    $rows = [];
                }
            }
        }
        if ($rows !== []) {
            DB::table('news_articles')->insert($rows);
        }

        foreach (['https://canadamb.ca' => 'winnipeg', 'https://virdenmb.test' => 'virden'] as $host => $name) {
            $index = simplexml_load_string($this->get($host.'/sitemap.xml')->assertOk()->getContent(), options: LIBXML_NONET);
            $this->assertNotFalse($index);
            $this->assertSame('sitemapindex', $index->getName());
            $indexUrls = [];
            foreach ($index->sitemap as $segment) {
                $indexUrls[] = (string) $segment->loc;
                $this->assertStringStartsWith($host.'/', (string) $segment->loc);
            }
            $this->assertContains($host.'/sitemap-pages-1.xml', $indexUrls);
            $this->assertContains($host.'/sitemap-news-1.xml', $indexUrls);
            $this->assertContains($host.'/sitemap-news-2.xml', $indexUrls);
            $this->get($host.'/sitemap-pages-1.xml')->assertOk()->assertSee('<loc>'.$host.'/news</loc>', false);
            $published = DB::table('news_articles')->where('location_id', $locations[$name])
                ->where('source_id', $source->id)->orderBy('id')->limit(7002)->pluck('id')
                ->map(fn ($id) => $host.'/news/'.$id)->all();
            $actual = [];
            foreach ([1 => 7000, 2 => 2] as $page => $size) {
                $xml = simplexml_load_string($this->get($host.'/sitemap-news-'.$page.'.xml')->assertOk()
                    ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent(), options: LIBXML_NONET);
                $this->assertNotFalse($xml);
                $this->assertSame('urlset', $xml->getName());
                $this->assertCount($size, $xml->url);
                foreach ($xml->url as $entry) {
                    $actual[] = (string) $entry->loc;
                }
            }
            $this->assertSame($published, $actual);
            $this->get($host.'/sitemap-news-3.xml')->assertNotFound();
        }

        config(['network.public_indexing_enabled' => false]);
        foreach (['https://canadamb.ca', 'https://virdenmb.test'] as $host) {
            $this->get($host.'/sitemap-news-1.xml')->assertNotFound()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->get($host.'/sitemap.xml')->assertNotFound();
            $this->get($host.'/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');
        }
    }

    public function test_marketplace_shares_a_versioned_image_and_keeps_its_canonical_url(): void
    {
        config(['network.prelaunch' => false, 'network.staging' => false, 'network.public_indexing_enabled' => true]);
        $location = Location::where('slug', 'brandon')->sole();
        $seller = User::factory()->create();
        $listing = Listing::create([
            'user_id' => $seller->id, 'location_id' => $location->id, 'title' => 'Sharing fixture',
            'description' => 'A public marketplace fixture.', 'category' => 'furniture',
            'price_cents' => 2500, 'condition' => 'good', 'status' => 'active',
        ]);
        $listing->forceFill(['published_at' => now(), 'expires_at' => now()->addDay()])->save();
        $path = '/marketplace/'.$listing->id;
        $this->get('https://brandonmb.ca'.$path)->assertOk()
            ->assertSee('property="og:image" content="https://brandonmb.ca/pwa/icon/512.png?', false);
        Storage::fake(config('network.media_disk'));
        $media = app(ListingPhotos::class)->store([UploadedFile::fake()->image('sharing.png', 64, 64)]);
        $photo = $listing->media()->create($media[0]);
        $source = Storage::disk(config('network.media_disk'))->path($photo->image_path);
        $version = app(OgImageRenderer::class)->version($source);
        $this->assertNotNull($version);
        $imagePath = '/share-images/content/marketplace/'.$listing->id.'/'.$version.'.jpg';
        $this->get('https://brandonmb.ca'.$path.'/photo/'.$photo->id)->assertOk()->assertHeader('Content-Type', 'image/webp');
        foreach (['https://canadamb.ca', 'https://brandonmb.ca'] as $host) {
            $shareImage = $host.$imagePath;
            $this->get($host.$path)->assertOk()
                ->assertSee('<link rel="canonical" href="https://brandonmb.ca'.$path.'">', false)
                ->assertSee('property="og:url" content="https://brandonmb.ca'.$path.'"', false)
                ->assertSee('property="og:image" content="'.$shareImage.'"', false)
                ->assertSee('property="og:image:width" content="1200"', false)
                ->assertSee('property="og:image:height" content="630"', false)
                ->assertSee('name="twitter:image" content="'.$shareImage.'"', false);
            $this->get($shareImage)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        }
        config(['network.public_indexing_enabled' => false]);
        $this->get('https://brandonmb.ca'.$path)->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('property="og:image" content="https://brandonmb.ca'.$imagePath.'"', false);
        $listing->forceFill(['expires_at' => now()->subSecond()])->save();
        $this->get('https://brandonmb.ca'.$path)->assertNotFound();
        $this->get('https://brandonmb.ca'.$imagePath)->assertNotFound();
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
        $this->get('https://canadamb.ca/')->assertForbidden()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('https://canadamb.ca/app.webmanifest')->assertForbidden();
        $this->get('https://canadamb.ca/sw.js')->assertForbidden();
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
