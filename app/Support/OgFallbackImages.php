<?php

namespace App\Support;

use App\Models\Site;
use Illuminate\Support\Facades\Storage;

final class OgFallbackImages
{
    public const SECTIONS = [
        'main' => 'Main',
        'marketplace' => 'Marketplace',
        'real-estate' => 'Real Estate',
        'news' => 'News',
        'discussions' => 'Discussions',
        'businesses' => 'Businesses',
        'communities' => 'Communities',
        'events' => 'Events',
        'jobs' => 'Jobs',
        'move-to-manitoba' => 'Move to Manitoba',
        'information' => 'Site information',
    ];

    public const DIRECTORY = 'og-fallbacks';

    public const DISK = 'local';

    public const KEY = 'og_images';

    public static function storedPath(Site $site, string $section): ?string
    {
        $path = $site->overrides[self::KEY][$section] ?? null;

        return isset(self::SECTIONS[$section]) && is_string($path) ? $path : null;
    }

    public static function source(Site $site, string $section): ?string
    {
        $path = self::storedPath($site, $section);
        if ($path === null || ! ListingPhotos::readablePath(self::DISK, self::DIRECTORY, $path, false)) {
            return null;
        }

        $source = Storage::disk(self::DISK)->path($path);

        return is_readable($source) ? $source : null;
    }

    public static function slotVersion(Site $site, string $section): string
    {
        return hash('sha256', self::storedPath($site, $section) ?? '');
    }
}
