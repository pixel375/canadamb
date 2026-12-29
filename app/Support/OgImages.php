<?php

namespace App\Support;

use App\Models\Site;

final class OgImages
{
    public const CONTENT_KINDS = ['marketplace', 'real-estate', 'news', 'discussions', 'businesses', 'communities', 'events'];

    public function __construct(
        private readonly OgContentImages $content,
        private readonly OgImageRenderer $renderer,
    ) {}

    public function metadata(Site $site, array $settings, string $path, ?string $kind, ?int $id, string $alt): array
    {
        if ($id !== null && in_array($kind, self::CONTENT_KINDS, true)) {
            $source = $this->content->source($site, $kind, $id);
            if ($source !== null && ($version = $this->renderer->version($source)) !== null) {
                return $this->image($site, "/share-images/content/$kind/$id/$version.jpg", $alt);
            }
        }

        foreach (array_unique([self::section($path), 'main']) as $section) {
            $source = OgFallbackImages::source($site, $section);
            if ($source !== null && ($version = $this->renderer->version($source)) !== null) {
                $label = $section === 'main' ? $site->name : $site->name.' '.OgFallbackImages::SECTIONS[$section];

                return $this->image($site, "/share-images/fallback/$section/$version.jpg", $label.' sharing image');
            }
        }

        $iconVersion = NetworkBranding::iconVersion($settings);
        $logo = ($settings['pwa_install_enabled'] ?? true) ? '/pwa/icon/512.png' : '/branding/share-logo.png';

        return [
            'url' => NetworkUrl::to($site, $logo.'?v='.$iconVersion),
            'alt' => $site->name.' community logo',
            'width' => 512, 'height' => 512, 'type' => 'image/png', 'card' => 'summary',
        ];
    }

    private static function section(string $path): string
    {
        $section = explode('/', trim($path, '/'), 2)[0];

        return match ($section) {
            'community' => 'discussions',
            'business-updates' => 'businesses',
            'about', 'faq', 'contact', 'safety', 'privacy-overview', 'policies', 'terms', 'photo-credits' => 'information',
            'marketplace', 'real-estate', 'news', 'businesses', 'communities', 'events', 'jobs', 'move-to-manitoba' => $section,
            default => 'main',
        };
    }

    private function image(Site $site, string $path, string $alt): array
    {
        return [
            'url' => NetworkUrl::to($site, $path), 'alt' => $alt,
            'width' => OgImageRenderer::WIDTH, 'height' => OgImageRenderer::HEIGHT,
            'type' => 'image/jpeg', 'card' => 'summary_large_image',
        ];
    }
}
