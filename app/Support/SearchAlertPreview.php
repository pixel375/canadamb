<?php

namespace App\Support;

use App\Models\JobSearch;
use App\Models\MarketplaceSearch;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

final class SearchAlertPreview
{
    public function inspect(int $limit): array
    {
        $limit = max(1, min(50, $limit));
        $report = ['delivery_enabled' => false, 'limit_per_module' => $limit];
        foreach (['jobs' => JobSearch::class, 'marketplace' => MarketplaceSearch::class] as $module => $model) {
            $counts = ['examined' => 0, 'eligible_searches' => 0, 'searches_with_matches' => 0, 'truncated' => false];
            $table = (new $model)->getTable();
            $configured = $module === 'jobs'
                ? config('network.job_searches')
                : config('network.marketplace_searches') && config('network.marketplace_search_alerts');
            if ($configured && Schema::hasColumns($table, ['alerts', 'checked_at'])) {
                $searches = $model::where('alerts', true)->whereNotNull('checked_at')->orderBy('id')->limit($limit + 1)->get();
                $counts['truncated'] = $searches->count() > $limit;
                foreach ($searches->take($limit) as $search) {
                    $counts['examined']++;
                    $user = User::find($search->user_id);
                    $site = Site::find($search->site_id);
                    if (! $user || ! $user->hasVerifiedEmail() || AccountRestrictions::blocked($user->id)
                        || ! $site || $site->status !== 'active') {
                        continue;
                    }
                    $eligible = $module === 'jobs'
                        ? JobSearches::enabled($site) && NotificationPreferences::forMember($user->id)['job_summary']
                        : MarketplaceSearches::alertsAvailable($site);
                    if (! $eligible) {
                        continue;
                    }
                    $counts['eligible_searches']++;
                    $matches = $module === 'jobs' ? JobSearches::newMatches($search, $site) : MarketplaceSearches::newMatches($search, $site);
                    if ($matches->exists()) {
                        $counts['searches_with_matches']++;
                    }
                }
            }
            $report[$module] = $counts;
        }

        return $report;
    }
}
