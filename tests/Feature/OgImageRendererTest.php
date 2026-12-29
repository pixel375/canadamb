<?php

namespace Tests\Feature;

use App\Support\OgImageRenderer;
use GdImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OgImageRendererTest extends TestCase
{
    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspace = sys_get_temp_dir().'/canadamb-og-'.Str::random(16);
        mkdir($this->workspace, 0700);
        $this->app->useStoragePath($this->workspace.'/storage');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->workspace);

        parent::tearDown();
    }

    public static function sourceShapes(): array
    {
        return [
            'portrait' => [320, 640, 442, 0, 315, 630],
            'square' => [500, 500, 285, 0, 630, 630],
            'wide landscape' => [900, 300, 0, 115, 1200, 400],
        ];
    }

    #[DataProvider('sourceShapes')]
    public function test_it_centers_the_whole_source_with_blur_in_the_unused_space(
        int $width,
        int $height,
        int $left,
        int $top,
        int $fitWidth,
        int $fitHeight,
    ): void {
        $source = $this->workspace.'/source.webp';
        imagewebp($this->photo($width, $height), $source, 90);
        $renderer = new OgImageRenderer;
        $version = $renderer->version($source);

        $this->assertNotNull($version);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $version);
        $this->assertDirectoryDoesNotExist(storage_path('app/og-image-cache'));

        $path = $renderer->render($source, $version);
        $this->assertNotNull($path);
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesize($path), 0, 3));
        $image = imagecreatefromjpeg($path);

        if ($top > 0) {
            $this->assertColor('green', $image, 25, $top + 8);
            $this->assertColor('green', $image, 25, $top + $fitHeight - 8);
            $this->assertColor('green', $image, 1175, 315);
            $this->assertColor('red', $image, 25, $top - 8);
            $this->assertColor('red', $image, 25, $top + $fitHeight + 8);
            $blurred = imagecolorsforindex($image, imagecolorat($image, 599, 20));
        } else {
            $this->assertColor('green', $image, $left + 8, 25);
            $this->assertColor('green', $image, $left + $fitWidth - 8, 25);
            $this->assertColor('green', $image, 600, 605);
            $this->assertColor('red', $image, $left - 8, 25);
            $this->assertColor('red', $image, $left + $fitWidth + 8, 25);
            $blurred = imagecolorsforindex($image, imagecolorat($image, 20, 314));
        }

        $this->assertGreaterThan(60, $blurred['red']);
        $this->assertGreaterThan(60, $blurred['blue']);
        $this->assertLessThan(80, $blurred['green']);
    }

    public function test_it_applies_jpeg_orientation_before_fitting_the_photo(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('The EXIF extension is required to test JPEG orientation.');
        }

        $source = $this->workspace.'/oriented.jpg';
        imagejpeg($this->photo(900, 300), $source, 95);
        $original = file_get_contents($source);
        $exif = "Exif\0\0II".pack('vVv', 42, 8, 1).pack('vvVv', 0x0112, 3, 1, 6)."\0\0".pack('V', 0);
        file_put_contents($source, substr($original, 0, 2)."\xff\xe1".pack('n', strlen($exif) + 2).$exif.substr($original, 2));

        $renderer = new OgImageRenderer;
        $path = $renderer->render($source, $renderer->version($source));
        $this->assertNotNull($path);
        $image = imagecreatefromjpeg($path);
        $this->assertColor('green', $image, 502, 25);
        $this->assertColor('red', $image, 480, 25);
        $this->assertColor('red', $image, 600, 125);
        $this->assertColor('blue', $image, 600, 500);
    }

    public function test_it_keeps_a_transparent_logo_readable_on_the_jpeg_canvas(): void
    {
        $source = $this->workspace.'/logo.png';
        $logo = imagecreatetruecolor(300, 300);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127));
        imagefilledrectangle($logo, 110, 110, 189, 189, imagecolorallocate($logo, 25, 25, 240));
        imagepng($logo, $source);

        $renderer = new OgImageRenderer;
        $path = $renderer->render($source, $renderer->version($source));
        $this->assertNotNull($path);
        $image = imagecreatefromjpeg($path);
        $this->assertColor('blue', $image, 600, 315);
        $corner = imagecolorsforindex($image, imagecolorat($image, 10, 10));
        foreach (['red', 'green', 'blue'] as $channel) {
            $this->assertGreaterThan(220, $corner[$channel]);
        }
    }

    public function test_it_reuses_a_derivative_and_requires_the_current_source_version(): void
    {
        $source = $this->workspace.'/source.png';
        imagepng($this->photo(320, 640), $source);
        $renderer = new OgImageRenderer;
        $version = $renderer->version($source);
        $path = $renderer->render($source, $version);
        $this->assertNotNull($path);

        $marker = time() - 120;
        touch($path, $marker);
        $this->assertSame($path, $renderer->render($source, $version));
        $this->assertSame($marker, filemtime($path));

        $old = time() - 2 * 86400;
        touch($path, $old);
        $this->assertSame($path, $renderer->render($source, $version));
        clearstatcache(true, $path);
        $this->assertGreaterThan($old, filemtime($path));

        file_put_contents($path, 'invalid cached file');
        $this->assertSame($path, $renderer->render($source, $version));
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], array_slice(getimagesize($path), 0, 3));

        // Replacing an immutable upload must invalidate its version even if its
        // bytes and modification time match the previous file.
        $next = $this->workspace.'/replacement.png';
        copy($source, $next);
        touch($next, filemtime($source));
        rename($next, $source);
        $replacement = $renderer->version($source);
        $this->assertNotNull($replacement);
        $this->assertNotSame($version, $replacement);
        $this->assertNull($renderer->render($source, $version));
        $replacementPath = $renderer->render($source, $replacement);
        $this->assertNotNull($replacementPath);
        $this->assertNotSame($path, $replacementPath);

        unlink($source);
        $this->assertNull($renderer->version($source));
        $this->assertNull($renderer->render($source, $replacement));
    }

    public function test_it_rejects_invalid_oversize_and_non_regular_sources(): void
    {
        $source = $this->workspace.'/source.png';
        file_put_contents($source, 'not an image');
        $renderer = new OgImageRenderer;

        $this->assertNull($renderer->version($source));
        $this->assertNull($renderer->version($this->workspace));
        $this->assertNull($renderer->version('https://example.test/source.png'));

        imagepng($this->photo(300, 300), $source);
        symlink($source, $this->workspace.'/linked.png');
        $this->assertNull($renderer->version($this->workspace.'/linked.png'));
        $version = $renderer->version($source);
        $this->assertNotNull($version);

        $handle = fopen($source, 'r+b');
        ftruncate($handle, 8 * 1024 * 1024 + 1);
        fclose($handle);
        $this->assertNull($renderer->version($source));
        $this->assertNull($renderer->render($source, $version));
    }

    public function test_pruning_removes_only_stale_regular_cache_files_in_the_current_shard(): void
    {
        $this->freezeTime();
        $shard = storage_path('app/og-image-cache/'.sprintf('%02x', intdiv(now()->timestamp, 3600) % 256));
        mkdir($shard, 0700, true);
        $stale = $shard.'/'.str_repeat('a', 64).'.jpg';
        $fresh = $shard.'/'.str_repeat('b', 64).'.jpg';
        $link = $shard.'/'.str_repeat('c', 64).'.jpg';
        $source = $this->workspace.'/original.png';
        $unrelated = $shard.'/unrelated.jpg';
        imagepng($this->photo(300, 300), $source);
        foreach ([$stale, $fresh, $unrelated] as $path) {
            copy($source, $path);
        }
        touch($stale, time() - 31 * 86400);
        touch($unrelated, time() - 31 * 86400);
        touch($source, time() - 31 * 86400);
        symlink($source, $link);

        $renderer = new OgImageRenderer;
        $this->assertSame(0, $renderer->prune(0));
        $this->assertFileExists($stale);
        $this->assertSame(1, $renderer->prune());
        $this->assertFileDoesNotExist($stale);
        foreach ([$fresh, $link, $source, $unrelated] as $path) {
            $this->assertFileExists($path);
        }
    }

    private function photo(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        $red = imagecolorallocate($image, 240, 25, 25);
        $blue = imagecolorallocate($image, 25, 25, 240);
        $green = imagecolorallocate($image, 25, 240, 25);
        imagefill($image, 0, 0, $red);

        if ($width / $height > 2) {
            imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, $blue);
            imagefilledrectangle($image, 0, 0, intdiv($width, 12), $height - 1, $green);
            imagefilledrectangle($image, $width - intdiv($width, 12), 0, $width - 1, $height - 1, $green);
        } else {
            imagefilledrectangle($image, 0, intdiv($height, 2), $width - 1, $height - 1, $blue);
            imagefilledrectangle($image, 0, 0, $width - 1, intdiv($height, 12), $green);
            imagefilledrectangle($image, 0, $height - intdiv($height, 12), $width - 1, $height - 1, $green);
        }

        return $image;
    }

    private function assertColor(string $channel, GdImage $image, int $x, int $y): void
    {
        $rgb = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        $this->assertGreaterThan(180, $rgb[$channel]);
        foreach (array_diff(['red', 'green', 'blue'], [$channel]) as $other) {
            $this->assertLessThan(80, $rgb[$other]);
        }
    }
}
