<?php

namespace App\Support;

use App\Models\Location;
use App\Models\Site;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LocationScope
{
    public const PREFERENCE_COOKIE = 'canadamb_community';

    private const INDEXES = ['/', 'marketplace', 'real-estate', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news'];

    // Browsing scope is an explicit, shareable GET parameter, never a
    // publication permission or an override for a dedicated city portal.
    public static function forBrowsing(Site $site, mixed $value, bool $byName = false): ?Location
    {
        if (! $site->isNetwork()) {
            return $site->location;
        }

        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 150) {
            return null;
        }

        return self::rememberBrowsing('location:'.($byName ? 'name:' : 'slug:').$value, function () use ($value, $byName) {
            if ($byName && str_starts_with($value, 'place:')) {
                return Location::usable()->where('slug', substr($value, 6))->first();
            }
            $matches = Location::usable()->where($byName ? 'name' : 'slug', $value)->limit(2)->get();

            return $matches->count() === 1 ? $matches->first() : null;
        });
    }

    // Request-local only: no shared cache or stale location permissions on writes.
    // A null result is also memoized, since unknown names can occur in old cookies.
    private static function rememberBrowsing(string $key, Closure $resolve): mixed
    {
        $request = request();
        if (! $request->isMethodSafe() || ! $request->attributes->has('site')) {
            return $resolve();
        }
        $memo = $request->attributes->get('browsing_location_memo', []);
        if (! array_key_exists($key, $memo)) {
            $memo[$key] = $resolve();
            $request->attributes->set('browsing_location_memo', $memo);
        }

        return $memo[$key];
    }

    public static function filterRule(string $column = 'slug')
    {
        return Rule::exists('locations', $column)->where(fn ($query) => $query->where('province', 'MB')->where(fn ($places) => $places->where('selectable', true)
            ->orWhere(fn ($custom) => $custom->where('type', Location::CUSTOM_TYPE)->where('source_key', 'like', 'custom-community-%'))));
    }

    // Preserve existing name-based job URLs for unique names, but identify
    // same-named communities by canonical slug rather than an arbitrary row.
    public static function jobValue(?Location $place): string
    {
        if (! $place) {
            return '';
        }

        return ! $place->selectable || self::rememberBrowsing('job-name:'.$place->id.':'.$place->name, fn () => Location::usable()->where('name', $place->name)->whereKeyNot($place->id)->exists())
            ? 'place:'.$place->slug : $place->name;
    }

    public static function preferred(Site $site, mixed $value): ?Location
    {
        return $site->isNetwork() ? self::forBrowsing($site, $value) : null;
    }

    /** Content location must never become the visitor's browsing preference. */
    public static function currentBrowsing(Site $site): ?Location
    {
        $request = request();
        if (! $site->isNetwork()) {
            return $site->location;
        }
        if (($request->is(...self::INDEXES) || $request->is('community/new', 'events/new', 'marketplace/new', 'account/properties/new', 'account/businesses/new')) && $request->query->has('location')) {
            return self::forBrowsing($site, $request->query('location'), $request->is('jobs'));
        }

        if (self::detailRequest() && $request->query->has('browse')) {
            return self::forBrowsing($site, $request->query('browse'));
        }

        return self::preferred($site, $request->cookie(self::PREFERENCE_COOKIE));
    }

    private static function detailRequest(): bool
    {
        return (bool) preg_match('~^(?:marketplace|real-estate|businesses|jobs|community|events|news)/[^/]+(?:/(?:follow|save|report|message|replies(?:/[1-9][0-9]*)?))?$|^account/(?:replies|discussions)(?:/[1-9][0-9]*(?:/(?:edit|withdraw))?)?$|^account/events(?:/(?:cancel-selected|revise-selected|shift-selected|[1-9][0-9]*(?:/(?:edit|cancel))?))?$|^businesses/[^/]+/(?:claim|claim-locations|dispute)$|^users/[1-9][0-9]*$|^communities$|^account/(?:profile|data-export)$|^account/settings(?:/(?:email-preferences|public-profile|avatar(?:/remove)?|weather-location(?:/search)?|signup-community|password))?$|^account/agent-profile(?:/withdraw)?$|^account/privacy-requests(?:/[1-9][0-9]*/withdraw)?$|^account/businesses(?:/(?:new|[1-9][0-9]*(?:/(?:inquiry-settings|locations/[1-9][0-9]*|access-requests|verification(?:/withdraw)?|advertising(?:/(?:export|[1-9][0-9]*(?:/(?:edit|withdraw))?))?|team(?:/(?:leave|[1-9][0-9]*))?|media(?:/[1-9][0-9]*(?:/withdraw)?)?|changes(?:/[1-9][0-9]*/withdraw)?|updates(?:/(?:withdraw-selected|[1-9][0-9]*(?:/withdraw)?))?|jobs(?:/(?:withdraw-selected|extend-selected|[1-9][0-9]*(?:/(?:edit|duplicate|withdraw))?))?))?))?$|^account/business-access(?:/[1-9][0-9]*/(?:respond|cancel))?$|^account/properties(?:/(?:history|new|submit-selected|withdraw-selected|[1-9][0-9]*(?:/(?:edit|duplicate|submit|withdraw-review|publish|renew|reopen|withdraw-publication|complete|sold|sold-visibility))?))?$|^account/business-claims/[1-9][0-9]*/withdraw$|^account/business-disputes(?:/[1-9][0-9]*/withdraw)?$|^account/(?:content-reports|listing-reports)$|^account/blocked-members(?:/[1-9][0-9]*)?$|^account/listings(?:/(?:batch-status|[1-9][0-9]*(?:/(?:edit|history|duplicate|status))?))?$|^account/report/[a-z-]+/[1-9][0-9]*$|^account/(?:saved|saved-jobs)(?:/clear-unavailable)?$|^account/saved-properties(?:/(?:properties/[1-9][0-9]*|searches(?:/[1-9][0-9]*)?))?$|^account/(?:marketplace-searches|job-searches)(?:/(?:read-selected|[1-9][0-9]*(?:/(?:edit|rename|alerts|checked|preferences|read))?))?$|^account/(?:notifications|community-notifications|followed-discussions)(?:/(?:clear-unavailable|read-all|selected|preferences|announcement-consent|[1-9][0-9]*/(?:open|read)|announcements/[1-9][0-9]*(?:/read)?|updates/[1-9][0-9]*/(?:open|read)))?$|^account/messages(?:/(?:[1-9][0-9]*(?:/(?:block|archive))?|member/[1-9][0-9]*/(?:member|official)|read-all|archive-selected|preferences))?$~D', request()->path());
    }

    public static function explicitAll(Site $site): bool
    {
        if (! $site->isNetwork()) {
            return false;
        }

        return self::preferred($site, request()->cookie(self::PREFERENCE_COOKIE)) !== null
            && self::currentBrowsing($site) === null;
    }

    public static function browseUrl(Site $site, string $path, ?Location $place, array $params = []): string
    {
        if ($site->isNetwork() && ($place || self::explicitAll($site))) {
            $params['location'] = $path === '/jobs' ? self::jobValue($place) : ($place?->slug ?? '');
        }

        return $path.($params ? '?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '');
    }

    // Carry temporary GET scope only if it differs from the remembered
    // preference. Never use this query parameter to authorize content.
    public static function detailParams(): array
    {
        $site = request()->attributes->get('site');
        if (! $site?->isNetwork()) {
            return [];
        }
        $place = self::currentBrowsing($site);
        $preferred = self::preferred($site, request()->cookie(self::PREFERENCE_COOKIE));

        return $place?->id === $preferred?->id ? [] : ['browse' => $place?->slug ?? ''];
    }

    public static function detailUrl(string $path, array $params = [], string $fragment = ''): string
    {
        $params += self::detailParams();

        return $path.($params ? '?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986) : '').$fragment;
    }

    public static function preserveAll(array $params): array
    {
        $site = request()->attributes->get('site');
        if ($site && self::explicitAll($site)) {
            $params['location'] = '';
        }

        return $params;
    }

    public static function forPublication(Site $site, ?int $requested): int
    {
        if ($site->location_id !== null && $requested === null) {
            return $site->location_id;
        }

        if ($site->location_id !== null && $requested !== $site->location_id) {
            throw ValidationException::withMessages(['location_id' => 'Use CanadaMB to post outside this community.']);
        }

        if (! Location::usable()->whereKey($requested)->exists()) {
            throw ValidationException::withMessages(['location_id' => 'Choose a supported Manitoba location.']);
        }

        return $requested;
    }
}
