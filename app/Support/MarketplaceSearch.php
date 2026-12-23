<?php

namespace App\Support;

use App\Models\ListingCategory;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MarketplaceSearch
{
    public const SORT_OPTIONS = [
        'newest' => 'Newest',
        'price_asc' => 'Price: low to high',
        'price_desc' => 'Price: high to low',
        'nearest' => 'Nearest community',
    ];

    public static function filters(Request $request, Site $site, array $categoryGroups): array
    {
        $priceRules = ['bail', 'nullable', 'numeric', 'decimal:0,2', 'between:0,9999999.99'];
        $rules = [
            'q' => 'nullable|string|max:100',
            'category' => 'bail|nullable|string|max:64|exists:listing_categories,slug',
            'group' => ['nullable', 'string', Rule::in(array_keys($categoryGroups))],
            'view' => 'nullable|in:all',
            'condition' => ['nullable', 'string', Rule::in(array_keys(Marketplace::CONDITIONS))],
            'negotiable' => 'nullable|in:yes',
            'min_price' => $priceRules,
            'max_price' => [...$priceRules, Rule::when($request->filled('min_price'), 'gte:min_price')],
            'sort' => ['nullable', 'string', Rule::in(array_keys(self::SORT_OPTIONS))],
        ];
        if ($site->isNetwork()) {
            $rules['location'] = ['bail', 'nullable', 'string', 'max:100', LocationScope::filterRule()];
            $rules['radius'] = ['nullable', 'integer', Rule::in(CommunityRadius::OPTIONS)];
        }
        $filters = MarketplaceDetailFilters::normalize(array_filter($request->validate($rules + MarketplaceDetailFilters::rules()), fn ($value) => $value !== null && $value !== ''));
        if (isset($filters['radius'])) {
            $origin = LocationScope::forBrowsing($site, $filters['location'] ?? null);
            if (CommunityRadius::point($origin) === null) {
                throw ValidationException::withMessages(['radius' => 'Choose a community with known coordinates to search by distance, or select this community only.']);
            }
            $filters['radius'] = (int) $filters['radius'];
        }
        if (($filters['sort'] ?? null) === 'newest' || (($filters['sort'] ?? null) === 'nearest' && ! isset($filters['radius']))) {
            unset($filters['sort']);
        }
        // A direct leaf-category link always defines its own navigation group.
        // Stale URL/form parameters must not mislabel results with another parent.
        if (isset($filters['category'])) {
            unset($filters['group']);
        }

        if (($filters['category'] ?? null) === 'food' || ($filters['group'] ?? null) === 'food') {
            unset($filters['condition']);
        }

        return $filters;
    }

    public static function removableFilters(array $filters, array $categories, array $groups): array
    {
        $labels = [
            'q' => 'Keywords', 'category' => 'Category', 'group' => 'Category group',
            'condition' => 'Condition', 'negotiable' => 'Negotiable price',
            'min_price' => 'Minimum price', 'max_price' => 'Maximum price', 'sort' => 'Sort', 'radius' => 'Distance',
        ] + array_map(fn ($field) => $field['label'], MarketplaceDetailFilters::FIELDS);
        $result = [];
        foreach (array_intersect_key($filters, $labels) as $key => $value) {
            $display = match ($key) {
                'category' => $categories[$value] ?? $value,
                'group' => $groups[$value]['name'] ?? $value,
                'condition' => Marketplace::CONDITIONS[$value] ?? $value,
                'negotiable' => 'Yes',
                'min_price', 'max_price' => '$'.number_format((float) $value, 2),
                'sort' => self::SORT_OPTIONS[$value] ?? $value,
                'radius' => $value.' km',
                default => $value,
            };
            $remaining = array_diff_key($filters, [$key => true]);
            if ($key === 'radius' && ($remaining['sort'] ?? null) === 'nearest') {
                unset($remaining['sort']);
            }
            if ($key === 'category') {
                // Removing a leaf also removes filters that require that leaf.
                $remaining = array_diff_key($remaining, MarketplaceDetailFilters::FIELDS);
            }
            $result[] = ['label' => $labels[$key].': '.$display, 'params' => $remaining + ['view' => 'all']];
        }

        return $result;
    }

    public static function matching(Site $site, array $filters, ?array $categories = null): Builder
    {
        $categories ??= ListingCategory::pluck('name', 'slug')->all();
        $selectedGroup = $filters['group'] ?? null;
        $query = app(Marketplace::class)->visible($site)
            ->when($selectedGroup !== null && ! isset($filters['category']),
                fn ($query) => $query->whereIn('category', MarketplaceCategories::childSlugs($selectedGroup, $categories)))
            ->when(isset($filters['q']), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']))
            ->when($filters['category'] ?? null, fn ($query, $value) => $query->where('category', $value))
            ->when($filters['condition'] ?? null, fn ($query, $value) => $query->where('condition', $value))
            ->when(($filters['negotiable'] ?? null) === 'yes', fn ($query) => $query->where('negotiable', true))
            ->when(isset($filters['min_price']), fn ($query) => $query->where('price_cents', '>=', (int) round((float) $filters['min_price'] * 100)))
            ->when(isset($filters['max_price']), fn ($query) => $query->where('price_cents', '<=', (int) round((float) $filters['max_price'] * 100)))
            ->when(isset($filters['location']) && ! isset($filters['radius']), fn ($query) => $query->whereHas('location', fn ($location) => $location->usable()->where('slug', $filters['location'])));
        if ($site->isNetwork() && isset($filters['radius'])) {
            $origin = LocationScope::forBrowsing($site, $filters['location'] ?? null);
            $distances = CommunityRadius::distances($origin, (int) $filters['radius']);
            $query->whereIntegerInRaw('location_id', array_keys($distances));
            if (($filters['sort'] ?? null) === 'nearest' && ($order = CommunityRadius::nearestOrder($distances)) !== null) {
                $query->orderByRaw($order);
            }
        }
        MarketplaceDetailFilters::apply($query, $filters);
        if (in_array($filters['sort'] ?? null, ['price_asc', 'price_desc'], true)) {
            $query->orderBy('price_cents', $filters['sort'] === 'price_asc' ? 'asc' : 'desc');
        }

        return $query;
    }
}
