<?php

namespace App\Support;

use App\Models\MarketplaceSearch as SavedSearch;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

final class MarketplaceSearches
{
    public static function alertsAvailable(Site $site): bool
    {
        return self::enabled($site) && (bool) config('network.marketplace_search_alerts')
            && Schema::hasColumns('marketplace_searches', ['alerts', 'checked_at']);
    }

    public static function newMatches(SavedSearch $search, Site $site, ?array $categories = null): Builder
    {
        abort_unless((int) $search->site_id === $site->id, 404);

        return MarketplaceSearch::matching($site, $search->filters, $categories)
            ->where('published_at', '>=', $search->checked_at)
            ->where('user_id', '!=', $search->user_id);
    }

    public static function alertingSearchCount(int $member, Site $site): int
    {
        if (! self::alertsAvailable($site)) {
            return 0;
        }

        return SavedSearch::where('user_id', $member)->where('site_id', $site->id)->where('alerts', true)
            ->whereNotNull('checked_at')->limit(15)->get()->filter(fn (SavedSearch $search) => self::newMatches($search, $site)->exists())->count();
    }

    public static function enabled(Site $site): bool
    {
        return (bool) config('network.marketplace_searches') && app(Marketplace::class)->enabled($site) && Schema::hasTable('marketplace_searches');
    }
}
