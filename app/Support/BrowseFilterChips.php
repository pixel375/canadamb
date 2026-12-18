<?php

namespace App\Support;

use App\Models\PropertyListing;
use App\Models\Site;

final class BrowseFilterChips
{
    public static function chips(string $path, array $filters, Site $site): array
    {
        $sections = match ($path) {
            '/jobs' => [
                'type' => ['Employment', JobBoard::TYPES], 'workplace' => ['Workplace', JobBoard::WORKPLACES],
                'employer' => ['Employer'], 'pay_unit' => ['Pay period', ['hour' => 'Hourly', 'year' => 'Annual']],
                'minimum_pay' => ['Minimum pay'], 'sort' => ['Sort', ['deadline' => 'Closing soonest', 'pay-high' => 'Highest pay', 'nearest' => 'Nearest community']],
            ],
            '/real-estate' => [
                'transaction' => ['Listing type', ['sale' => 'For sale', 'rent' => 'For rent']],
                'property_type' => ['Property type', PropertyListing::TYPES],
                'min_price' => ['Minimum price'], 'max_price' => ['Maximum price'],
                'bedrooms' => ['Minimum bedrooms'], 'bathrooms' => ['Minimum bathrooms'],
                'min_floor_area' => ['Minimum floor area'], 'min_acreage' => ['Minimum acreage'],
                'year_min' => ['Built since'], 'available_by' => ['Available by'], 'pets' => ['Pets', ['allowed' => 'Pet-friendly']],
                'sort' => ['Sort', ['price_asc' => 'Lowest price', 'price_desc' => 'Highest price', 'largest' => 'Largest floor area', 'nearest' => 'Nearest community']],
            ],
            '/businesses' => [
                'category' => ['Category', BusinessDirectory::CATEGORIES],
                'contact' => ['Contact', ['website' => 'Website', 'phone' => 'Phone', 'email' => 'Public email']],
                'sort' => ['Sort', ['name-desc' => 'Name Z–A', 'newest' => 'Recently added', 'nearest' => 'Nearest community']],
            ],
            '/events' => [
                'category' => ['Category', Community::EVENTS],
                'period' => ['Period', ['today' => 'Today', 'week' => 'Next 7 days', 'weekend' => 'This weekend', 'month' => 'Next 30 days']],
                'month' => ['Calendar month'], 'day' => ['Date'],
                'sort' => ['Sort', ['nearest' => 'Nearest community']],
            ],
            '/community' => [
                'category' => ['Category', Community::FORUMS],
                'topics' => ['Topics', ['open' => 'Open for replies', 'unanswered' => 'Unanswered and open', 'following' => 'Following']],
                'activity' => ['Recent activity', ['7' => 'Past 7 days', '30' => 'Past 30 days']],
                'sort' => ['Sort', ['newest' => 'Newest topics', 'replies' => 'Most replies', 'trending' => 'Trending this week']],
            ],
            '/business-updates' => [
                'type' => ['Type', ['announcement' => 'Announcements', 'promotion' => 'Promotions', 'update' => 'General updates']],
            ],
            default => null,
        };

        if ($sections === null) {
            return [];
        }

        $fields = ['q' => ['Keywords'], 'location' => ['Community'], 'radius' => ['Distance']] + $sections;
        $active = LocationScope::preserveAll(array_intersect_key(array_filter($filters, fn ($value) => filled($value)), $fields));

        if (! $site->isNetwork()) {
            unset($active['location'], $active['radius']);
        } elseif (request()->query->has('location') && ! filled($filters['location'] ?? null)) {
            $active['location'] = '';
        }

        $chips = [];
        foreach ($fields as $key => $definition) {
            $label = $definition[0];
            $choices = $definition[1] ?? [];
            if (! filled($active[$key] ?? null)) {
                continue;
            }

            $value = (string) $active[$key];
            if ($key === 'sort' && ! isset($choices[$value])) {
                continue;
            }

            $display = match ($key) {
                'location' => LocationScope::forBrowsing($site, $value, byName: $path === '/jobs')?->name ?? $value,
                'radius' => $value.' km',
                'min_price', 'max_price', 'minimum_pay' => '$'.$value,
                'min_floor_area' => $value.' sq ft',
                'min_acreage' => $value.' acres',
                default => $choices[$value] ?? $value,
            };

            $remaining = $active;
            unset($remaining[$key]);

            if ($key === 'location') {
                $remaining['location'] = '';
                unset($remaining['radius']);
            }

            if (in_array($key, ['location', 'radius'], true) && ($remaining['sort'] ?? null) === 'nearest') {
                unset($remaining['sort']);
            }

            if ($key === 'pay_unit') {
                unset($remaining['minimum_pay']);
                if (($remaining['sort'] ?? null) === 'pay-high') {
                    unset($remaining['sort']);
                }
            }

            $query = http_build_query($remaining, '', '&', PHP_QUERY_RFC3986);
            $chips[] = ['label' => $label.': '.$display, 'url' => $path.($query !== '' ? '?'.$query : '')];
        }

        return $chips;
    }
}
