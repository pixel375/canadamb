<?php

namespace App\Support;

use App\Models\ListingCategory;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Shareable, validated GET-only navigation. Never used for authorization or writes. */
final class BrowseReturn
{
    private const PATHS = [
        'from_marketplace' => '/marketplace',
        'from_jobs' => '/jobs',
        'from_properties' => '/real-estate',
        'from_discussions' => '/community',
        'from_businesses' => '/businesses',
        'from_business_updates' => '/business-updates',
    ];

    public static function capture(Request $request, string $key, array $filters, int $page): array
    {
        $filters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $site = $request->attributes->get('site');
        if ($site->isNetwork() && $request->query->has('location')) {
            $filters['location'] ??= '';
        } elseif (! $site->isNetwork()) {
            unset($filters['location'], $filters['radius']);
        }
        if ($page > 1) {
            $filters['page'] = $page;
        }

        return $filters ? [$key => $filters] : [];
    }

    public static function read(Request $request, string $key): array
    {
        $input = $request->query->all()[$key] ?? null;
        if (! isset(self::PATHS[$key]) || ! is_array($input) || count($input) > 40) {
            return [];
        }
        foreach ($input as $value) {
            if ($value !== null && (! is_scalar($value) || mb_strlen((string) $value) > 200)) {
                return [];
            }
        }
        $site = $request->attributes->get('site');
        if (! $site->isNetwork()) {
            unset($input['location'], $input['radius']);
        }
        $validator = Validator::make($input, ['page' => 'nullable|integer|min:1|max:9999999']);
        if ($validator->fails()) {
            return [];
        }
        $page = $validator->validated()['page'] ?? null;
        // Validate against the same rules as the public index, not an arbitrary
        // redirect URL or untrusted form body. Never replace the live request.
        $selection = Request::create('/', 'GET', $input);
        $selection->attributes->set('site', $site);
        try {
            $filters = match ($key) {
                'from_marketplace' => MarketplaceSearch::filters($selection, $site, MarketplaceCategories::grouped(ListingCategory::pluck('name', 'slug')->all())) + ['view' => 'all'],
                'from_properties' => RealEstateSearch::filters($selection),
                'from_jobs' => JobBoard::normalizeRadius($site, $selection->validate(JobBoard::searchRules($site) + ['sort' => 'nullable|in:newest,deadline,pay-high,nearest'])),
                'from_discussions' => $selection->validate(self::discussionRules($site)),
                'from_businesses' => $selection->validate(self::businessRules($site)),
                'from_business_updates' => $selection->validate(self::updateRules($site)),
            };
            if ($key === 'from_jobs' && ($filters['sort'] ?? null) === 'pay-high' && ! isset($filters['pay_unit'])) {
                return [];
            }
            if ($key === 'from_discussions' && ($filters['topics'] ?? null) === 'following' && ! $request->user()?->hasVerifiedEmail()) {
                return [];
            }
            if ($key === 'from_businesses' && isset($filters['radius'])) {
                if (CommunityRadius::point(LocationScope::forBrowsing($site, $filters['location'] ?? null)) === null) {
                    return [];
                }
                $filters['radius'] = (int) $filters['radius'];
            }
            if (($filters['sort'] ?? null) === 'nearest' && ! isset($filters['radius'])) {
                unset($filters['sort']);
            }
        } catch (ValidationException) {
            return [];
        }

        return self::capture($selection, $key, $filters, (int) ($page ?? 1));
    }

    public static function url(array $context): ?string
    {
        foreach (self::PATHS as $key => $path) {
            if (isset($context[$key])) {
                return $path.'?'.http_build_query($context[$key], '', '&', PHP_QUERY_RFC3986);
            }
        }

        return null;
    }

    public static function discussionRules(Site $site): array
    {
        return [
            'q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(Community::FORUMS))], 'sort' => 'nullable|in:recent,newest,replies,trending',
            'topics' => 'nullable|in:open,unanswered,following', 'activity' => 'nullable|in:7,30',
        ] + self::locationRules($site);
    }

    public static function businessRules(Site $site): array
    {
        return [
            'q' => 'nullable|string|max:100', 'category' => ['nullable', Rule::in(array_keys(BusinessDirectory::CATEGORIES))],
            'contact' => 'nullable|in:website,phone,email', 'sort' => 'nullable|in:name,name-desc,newest,nearest',
        ] + self::locationRules($site) + ($site->isNetwork() ? ['radius' => ['nullable', 'integer', Rule::in(CommunityRadius::OPTIONS)]] : []);
    }

    public static function updateRules(Site $site): array
    {
        return [
            'q' => 'nullable|string|max:100', 'type' => 'nullable|in:announcement,promotion,update',
        ] + self::locationRules($site);
    }

    private static function locationRules(Site $site): array
    {
        return $site->isNetwork() ? ['location' => ['nullable', 'string', 'max:100', LocationScope::filterRule()]] : [];
    }
}
