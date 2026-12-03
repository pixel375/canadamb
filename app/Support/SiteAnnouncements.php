<?php

namespace App\Support;

use App\Models\Site;

final class SiteAnnouncements
{
    public const MAX_ACTIVE = 5;

    public static function visible(array $settings, Site $site): array
    {
        if ($site->status !== 'active') {
            return [];
        }

        return array_values(array_filter($settings['site_announcements'] ?? [], fn (array $item) => $item['all_sites'] || in_array($site->id, $item['site_ids'], true)));
    }
}
