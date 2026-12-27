<?php

namespace App\Support;

final class NewcomerGuide
{
    public static function page(string $section, array $settings): array
    {
        $page = config('newcomer_guide.'.$section);
        abort_unless(is_array($page), 404);

        $overrides = $settings['newcomer_pages'][$section] ?? [];
        $page['intro'] = $overrides['intro'] ?? $page['intro'];
        foreach ($page['sections'] as $key => $topic) {
            $page['sections'][$key]['text'] = $overrides['sections'][$key] ?? $topic['text'];
        }

        return $page;
    }
}
