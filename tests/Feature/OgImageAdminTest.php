<?php

namespace Tests\Feature;

use App\Models\Site;
use App\Models\User;
use App\Support\OgFallbackImages;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

final class OgImageAdminTest extends TestCase
{
    use RefreshDatabase;

    protected $seeder = DatabaseSeeder::class;

    private const ADMIN = 'https://canadamb.ca/admin/og-images';

    private string $testStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testStorage = sys_get_temp_dir().'/canadamb-og-admin-'.Str::uuid();
        $this->app->useStoragePath($this->testStorage);
        Storage::fake('local');
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        try {
            if (isset($this->testStorage)) {
                File::deleteDirectory($this->testStorage);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_only_a_verified_owner_can_manage_and_preview_active_sites_from_network_admin(): void
    {
        $site = Site::where('code', 'network')->firstOrFail();
        $inactive = Site::where('code', 'steinbach')->firstOrFail();
        $url = self::ADMIN.'/'.$site->id;

        $this->get($url)->assertRedirect();
        $this->get($url.'/preview/main')->assertRedirect();

        foreach ([[], ['role' => 'network_admin'], ['role' => 'news_editor']] as $attributes) {
            $this->actingAs(User::factory()->create($attributes));
            $this->get($url)->assertForbidden();
            $this->post($url, $this->submission($site, 'main'))->assertForbidden();
            $this->get($url.'/preview/main')->assertForbidden();
        }
        $this->assertSame([], Storage::disk('local')->allFiles(OgFallbackImages::DIRECTORY));

        $this->actingAs(User::factory()->unverified()->create(['role' => 'super_admin']));
        $this->get($url)->assertRedirect();

        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->get(self::ADMIN)->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('CanadaMB')->assertSee('BrandonMB')->assertDontSee('/admin/og-images/'.$inactive->id)
            ->assertSee('Recommended: 1200 × 630 pixels — approximately 1.91:1 aspect ratio.');
        $this->get($url.'/preview/main')->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get($url.'/preview/unknown')->assertNotFound();
        $this->get(self::ADMIN.'/'.$inactive->id)->assertNotFound();
        $this->post(self::ADMIN.'/'.$inactive->id, $this->submission($inactive, 'main'))->assertNotFound();
        $this->get('https://brandonmb.ca/admin/og-images/'.$site->id)->assertNotFound();
    }

    public function test_validation_rejects_missing_invalid_and_oversized_images_and_unknown_sections(): void
    {
        $site = Site::where('code', 'network')->firstOrFail();
        $url = self::ADMIN.'/'.$site->id;
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));

        $this->from($url)->post($url, $this->submission($site, 'main'))->assertRedirect($url)->assertSessionHasErrors('photo');
        $this->postJson($url, $this->submission($site, 'main') + [
            'photo' => UploadedFile::fake()->create('picture.svg', 3, 'image/svg+xml'),
        ])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->postJson($url, $this->submission($site, 'main') + [
            'photo' => UploadedFile::fake()->image('large.jpg')->size(5121),
        ])->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->postJson($url, $this->submission($site, 'messages') + [
            'photo' => $this->photo(60, 120, 220),
        ])->assertUnprocessable()->assertJsonValidationErrors('section');

        $this->assertNull(OgFallbackImages::source($site->fresh(), 'main'));
        $this->assertSame([], Storage::disk('local')->allFiles(OgFallbackImages::DIRECTORY));
    }

    public function test_portals_save_independent_fallbacks_and_preview_the_generated_image(): void
    {
        $canada = Site::where('code', 'network')->firstOrFail();
        $brandon = Site::where('code', 'brandon')->firstOrFail();
        $canada->update(['overrides' => ['seo_description' => 'Keep this description.']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $canadaUrl = self::ADMIN.'/'.$canada->id;
        $brandonUrl = self::ADMIN.'/'.$brandon->id;

        $this->post($canadaUrl, $this->submission($canada, 'main') + [
            'photo' => $this->photo(60, 120, 220),
        ])->assertRedirect($canadaUrl)->assertSessionHasNoErrors();
        $this->post($brandonUrl, $this->submission($brandon, 'main') + [
            'photo' => $this->photo(230, 85, 40),
        ])->assertRedirect($brandonUrl)->assertSessionHasNoErrors();
        $canada->refresh();
        $brandon->refresh();
        $this->assertNotSame(OgFallbackImages::source($canada, 'main'), OgFallbackImages::source($brandon, 'main'));
        $this->assertSame('Keep this description.', $canada->overrides['seo_description']);
        $this->assertNull(OgFallbackImages::source($brandon, 'marketplace'));
        $this->assertSame([], Storage::disk('public')->allFiles());

        $brandonMain = $this->previewPath($brandonUrl.'/preview/main');
        $canadaMain = $this->previewPath($canadaUrl.'/preview/main');
        $this->assertSame($brandonMain, $this->previewPath($brandonUrl.'/preview/marketplace'));
        $this->assertNotSame(hash_file('sha256', $canadaMain), hash_file('sha256', $brandonMain));
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesize($brandonMain), 0, 3));

        $this->post($brandonUrl, $this->submission($brandon, 'marketplace') + [
            'photo' => $this->photo(85, 210, 60),
        ])->assertRedirect($brandonUrl)->assertSessionHasNoErrors();
        $brandon->refresh();
        $previous = OgFallbackImages::storedPath($brandon, 'marketplace');
        $first = $this->previewPath($brandonUrl.'/preview/marketplace');
        $this->assertNotSame($brandonMain, $first);
        $firstHash = hash_file('sha256', $first);
        $this->get($brandonUrl)->assertOk()->assertSee('Replace image')->assertSee('Remove image')->assertSee('Uses the Main fallback');

        $stale = $this->submission($brandon, 'marketplace', 'remove');
        $this->post($brandonUrl, $this->submission($brandon, 'marketplace') + [
            'photo' => $this->photo(210, 60, 215),
        ])->assertRedirect($brandonUrl)->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($previous);
        $second = $this->previewPath($brandonUrl.'/preview/marketplace');
        $this->assertNotSame($first, $second);
        $this->assertNotSame($firstHash, hash_file('sha256', $second));

        $this->postJson($brandonUrl, $stale)->assertUnprocessable()->assertJsonValidationErrors('slot_version');
        $this->assertSame($second, $this->previewPath($brandonUrl.'/preview/marketplace'));

        $brandon->refresh();
        $latest = OgFallbackImages::storedPath($brandon, 'marketplace');
        $this->post($brandonUrl, $this->submission($brandon, 'marketplace', 'remove'))->assertRedirect($brandonUrl)->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($latest);
        $this->assertNull(OgFallbackImages::source($brandon->fresh(), 'marketplace'));
        $this->assertCount(2, Storage::disk('local')->allFiles(OgFallbackImages::DIRECTORY));
        $this->assertSame($brandonMain, $this->previewPath($brandonUrl.'/preview/marketplace'));
        $this->assertSame($canadaMain, $this->previewPath($canadaUrl.'/preview/marketplace'));
        $this->assertDatabaseHas('audit_logs', ['site_id' => $brandon->id, 'action' => 'site.og-image']);
    }

    public function test_fallback_sources_reject_other_directories_and_symbolic_links(): void
    {
        $site = Site::where('code', 'network')->firstOrFail();
        $store = Storage::disk('local');
        $private = 'private/'.Str::uuid().'.webp';
        $store->put($private, 'private image bytes');
        $site->overrides = [OgFallbackImages::KEY => ['main' => $private]];
        $this->assertNull(OgFallbackImages::source($site, 'main'));

        $directory = OgFallbackImages::DIRECTORY;
        $path = $directory.'/'.Str::uuid().'.webp';
        $store->makeDirectory($directory);
        symlink($store->path($private), $store->path($path));
        $site->overrides = [OgFallbackImages::KEY => ['main' => $path]];
        $this->assertNull(OgFallbackImages::source($site, 'main'));
    }

    private function submission(Site $site, string $section, string $operation = 'save'): array
    {
        return [
            'section' => $section,
            'operation' => $operation,
            'slot_version' => OgFallbackImages::slotVersion($site, $section),
        ];
    }

    private function photo(int $red, int $green, int $blue): UploadedFile
    {
        $file = UploadedFile::fake()->image('portrait.png', 450, 800);
        $image = imagecreatetruecolor(450, 800);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, $green, $blue));
        imagepng($image, $file->getPathname());

        return $file;
    }

    private function previewPath(string $url): string
    {
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertInstanceOf(BinaryFileResponse::class, $response->baseResponse);

        return $response->baseResponse->getFile()->getPathname();
    }
}
