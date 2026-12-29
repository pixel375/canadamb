<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Location;
use App\Models\NewsArticle;
use App\Models\NewsSource;
use App\Models\Site;
use App\Models\User;
use App\Support\ListingPhotos;
use App\Support\NetworkSettings;
use App\Support\OgFallbackImages;
use App\Support\OgImageRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OgImagesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private const NETWORK = 'https://canadamb.ca';

    private const BRANDON = 'https://brandonmb.ca';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'network.prelaunch' => false, 'network.staging' => false,
            'network.public_indexing_enabled' => true, 'network.media_disk' => 'local',
        ]);
    }

    public function test_section_main_and_emergency_fallbacks_are_independent_by_portal(): void
    {
        $network = Site::where('code', 'network')->sole();
        $brandon = Site::where('code', 'brandon')->sole();
        $networkMain = $this->fallback($network, 'main');
        $brandonMain = $this->fallback($brandon, 'main');
        $networkMarket = $this->fallback($network, 'marketplace');
        $brandonMarket = $this->fallback($brandon, 'marketplace');
        $community = $this->fallback($brandon, 'communities');
        $news = $this->fallback($network, 'news');
        $this->assertNotSame($networkMain, $brandonMain);
        $this->assertNotSame($networkMarket, $brandonMarket);

        $this->assertImage(self::NETWORK, '/', $networkMain);
        $this->assertImage(self::BRANDON, '/', $brandonMain);
        $this->assertImage(self::NETWORK, '/marketplace', $networkMarket);
        $this->assertImage(self::BRANDON, '/marketplace', $brandonMarket);
        $this->assertImage(self::BRANDON, '/communities', $community);
        $this->assertImage(self::NETWORK, '/communities', $networkMain);
        $this->assertImage(self::BRANDON, '/events', $brandonMain);
        $this->assertImage(self::BRANDON, '/about', $brandonMain);

        $source = NewsSource::create(['name' => 'Local source fixture', 'url' => 'https://source.example.test', 'enabled' => true, 'reuse' => 'summary-permitted']);
        $article = NewsArticle::create([
            'source_id' => $source->id, 'location_id' => Location::where('slug', 'brandon')->sole()->id,
            'external_key' => 'sharing-example', 'source_url' => 'https://source.example.test/article',
            'source_hash' => hash('sha256', 'https://source.example.test/article'), 'input_hash' => hash('sha256', 'sharing-example'),
            'source_date' => today()->toDateString(), 'title' => 'Sharing image news fixture',
            'body' => 'A reviewed local story with no approved article image.',
            'category' => 'municipal', 'status' => 'published', 'published_at' => now()->subHour(),
        ]);
        $this->assertImage(self::NETWORK, '/news/'.$article->id, $news);
        $this->assertImage(self::BRANDON, '/news/'.$article->id, $brandonMain);

        $this->get(self::BRANDON.$networkMarket)->assertNotFound();
        $replacement = $this->fallback($brandon, 'marketplace');
        $this->assertNotSame($brandonMarket, $replacement);
        $this->get(self::BRANDON.$brandonMarket)->assertNotFound();
        $this->assertImage(self::BRANDON, '/marketplace', $replacement);
        $this->assertImage(self::NETWORK, '/marketplace', $networkMarket);

        $brandon->update(['overrides' => []]);
        $this->get(self::BRANDON.$replacement)->assertNotFound();
        $this->get(self::BRANDON.$brandonMain)->assertNotFound();
        $this->get(self::BRANDON.'/marketplace')->assertOk()
            ->assertSee('<meta property="og:image" content="'.self::BRANDON.'/pwa/icon/512.png?v=2">', false);

        $owner = User::factory()->create(['role' => 'super_admin']);
        app(NetworkSettings::class)->savePublished($owner->id, fn (array $current) => array_replace($current, ['pwa_install_enabled' => false]));
        $logo = '/branding/share-logo.png?v=2';
        $this->get(self::BRANDON.'/marketplace')->assertOk()
            ->assertSee('<meta property="og:image" content="'.self::BRANDON.$logo.'">', false)
            ->assertSee('<meta name="twitter:card" content="summary">', false);
        $this->get(self::BRANDON.$logo)->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_password_preview_protects_both_fallback_and_content_images(): void
    {
        config([
            'network.prelaunch' => true, 'network.public_indexing_enabled' => false,
            'network.prelaunch_ips' => ['127.0.0.1'], 'network.prelaunch_password_hash' => null,
        ]);
        $networkFallback = $this->fallback(Site::where('code', 'network')->sole(), 'main');
        $brandonFallback = $this->fallback(Site::where('code', 'brandon')->sole(), 'main');
        $location = Location::where('slug', 'brandon')->sole();
        $listing = Listing::create([
            'user_id' => User::factory()->create()->id, 'location_id' => $location->id, 'title' => 'Private preview listing',
            'description' => 'A locally stored approved listing photo.', 'category' => 'furniture',
            'price_cents' => 1000, 'condition' => 'good', 'status' => 'active',
        ]);
        $listing->forceFill(['published_at' => now()->subHour(), 'expires_at' => now()->addDay()])->save();
        $image = app(ListingPhotos::class)->store([UploadedFile::fake()->image('cover.png', 96, 192)]);
        $photo = $listing->media()->create($image[0]);
        $version = app(OgImageRenderer::class)->version(Storage::disk('local')->path($photo->image_path));
        $this->assertNotNull($version);
        $imagePath = "/share-images/content/marketplace/{$listing->id}/{$version}.jpg";
        $page = '/marketplace/'.$listing->id;

        foreach ([self::NETWORK => $networkFallback, self::BRANDON => $brandonFallback] as $host => $fallback) {
            config(['network.prelaunch_password_hash' => null]);
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
            $this->get($host.$page)->assertOk()
                ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
                ->assertSee('<meta property="og:image" content="'.$host.$imagePath.'">', false);
            $this->get($host.$imagePath)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            config(['network.prelaunch_password_hash' => bcrypt('Private demo password')]);
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.17']);
            $this->get($host.$page)->assertForbidden();
            $this->get($host.$imagePath)->assertForbidden();
            $this->get($host.$fallback)->assertForbidden();
        }
    }

    private function fallback(Site $site, string $section): string
    {
        $stored = app(ListingPhotos::class)->store(
            [UploadedFile::fake()->image('section.png', 175, 100)], OgFallbackImages::DIRECTORY, OgFallbackImages::DISK
        )[0]['image_path'];
        $images = $site->overrides[OgFallbackImages::KEY] ?? [];
        $images[$section] = $stored;
        $site->update(['overrides' => array_replace($site->overrides ?? [], [OgFallbackImages::KEY => $images])]);
        $source = Storage::disk(OgFallbackImages::DISK)->path($stored);
        $version = app(OgImageRenderer::class)->version($source);
        $this->assertNotNull($version);

        return "/share-images/fallback/$section/$version.jpg";
    }

    private function assertImage(string $host, string $page, string $image): void
    {
        $url = $host.$image;
        $this->get($host.$page)->assertOk()
            ->assertSee('<meta property="og:image" content="'.$url.'">', false)
            ->assertSee('<meta property="og:image:secure_url" content="'.$url.'">', false)
            ->assertSee('<meta property="og:image:type" content="image/jpeg">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta name="twitter:image" content="'.$url.'">', false)
            ->assertDontSee('Recommended: 1200', false);
        $this->call('HEAD', $url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame([1200, 630], array_slice(getimagesize($response->baseResponse->getFile()->getPathname()), 0, 2));
    }
}
