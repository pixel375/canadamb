<?php

namespace App\Support;

use App\Models\User;

final class HomepagePreferences
{
    public const SECTIONS = [
        'marketplace' => 'Marketplace',
        'community' => 'Discussions',
        'events' => 'Events',
        'jobs' => 'Jobs',
        'businesses' => 'Business directory',
        'business-updates' => 'Business updates',
        'real-estate' => 'Real Estate',
        'news' => 'News',
    ];

    public static function shows(?User $member, string $section): bool
    {
        return ! in_array($section, $member?->homepage_hidden_sections ?? [], true);
    }
}
