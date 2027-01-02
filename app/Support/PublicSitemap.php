<?php

namespace App\Support;

use App\Models\BusinessLocation;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class PublicSitemap
{
    private const SEGMENT_SIZE = 7000;

    public const MODULES = ['marketplace', 'real-estate', 'businesses', 'news', 'community', 'events', 'jobs'];

    private ?array $localModules = null;

    public static function available(): bool
    {
        return ! config('network.prelaunch') && ! config('network.staging') && config('network.public_indexing_enabled');
    }

    /** @return array{urls: list<string>, index: bool} */
    public function inventory(Site $site): array
    {
        $urls = self::fixedPages($site);
        $queries = [];
        $sizes = [];
        foreach (self::MODULES as $module) {
            if (! $visible = $this->visible($site, $module)) {
                continue;
            }
            $canonical = $this->canonical(clone $visible, $site, $module);
            $size = $canonical->toBase()->getCountForPagination();
            if ($size || $visible->exists()) {
                $urls[] = NetworkUrl::to($site, '/'.$module);
            }
            $queries[$module] = $canonical;
            $sizes[$module] = $size;
        }

        if (max([0, ...array_values($sizes)]) > self::SEGMENT_SIZE) {
            $segments = [NetworkUrl::to($site, '/sitemap-pages-1.xml')];
            foreach ($sizes as $module => $size) {
                for ($page = 1; $page <= (int) ceil($size / self::SEGMENT_SIZE); $page++) {
                    $segments[] = NetworkUrl::to($site, '/sitemap-'.$module.'-'.$page.'.xml');
                }
            }

            return ['urls' => $segments, 'index' => true];
        }

        foreach ($queries as $module => $query) {
            if ($sizes[$module]) {
                array_push($urls, ...$this->records($query, $site, $module, 1));
            }
        }

        return ['urls' => $urls, 'index' => false];
    }

    /** @return list<string> */
    public function segment(Site $site, string $section, int $page): array
    {
        if ($section === 'pages') {
            if ($page !== 1) {
                return [];
            }
            $urls = self::fixedPages($site);
            foreach (self::MODULES as $module) {
                if ($this->visible($site, $module)?->exists()) {
                    $urls[] = NetworkUrl::to($site, '/'.$module);
                }
            }

            return $urls;
        }

        $visible = $this->visible($site, $section);

        return $visible ? $this->records($this->canonical($visible, $site, $section), $site, $section, $page) : [];
    }

    private static function fixedPages(Site $site): array
    {
        $paths = ['/', '/communities', '/faq', '/about', '/contact', '/safety', '/privacy-overview', '/photo-credits'];
        // The shared guides use the network canonical on both portals.
        if ($site->isNetwork()) {
            $paths = array_merge($paths, array_column(config('newcomer_guide'), 'path'));
        }

        return array_map(fn (string $path) => NetworkUrl::to($site, $path), $paths);
    }

    private function visible(Site $site, string $module): ?Builder
    {
        if (! (app(NetworkSettings::class)->forSite($site)['modules'][$module] ?? false)) {
            return null;
        }

        return match ($module) {
            'marketplace' => app(Marketplace::class)->visible($site)->where('published_at', '<=', now()),
            'real-estate' => config('network.real_estate_public_listings') && PublicProperties::moduleEnabled($site) ? PublicProperties::visible($site) : null,
            'businesses' => app(BusinessDirectory::class)->visible($site),
            'news' => app(News::class)->visible($site->location_id)
                ->when(! $site->isNetwork(), fn ($query) => $query->where('location_id', $site->location_id)),
            'community' => app(Community::class)->threads($site->location_id),
            'events' => app(Community::class)->upcoming(app(Community::class)->events($site->location_id)),
            'jobs' => app(JobBoard::class)->visible($site->location_id),
            default => null,
        };
    }

    private function canonical(Builder $query, Site $site, string $module): Builder
    {
        // Public scopes already restrict local results. Businesses with
        // open branches in multiple communities use the network canonical.
        $query->withoutEagerLoads()->reorder('id')->select($module === 'businesses' ? ['id', 'slug'] : ['id']);
        $locations = $site->isNetwork() ? $this->localPlaces($module) : [$site->location_id];
        if ($locations === []) {
            return $query;
        }

        if ($module === 'businesses') {
            $openBranches = BusinessLocation::query()->open()->select('business_id')
                ->selectRaw('MIN(location_id) AS location_id, COUNT(DISTINCT location_id) AS place_count')->groupBy('business_id');
            $localBusinesses = DB::query()->fromSub($openBranches, 'open_branches')->where('place_count', 1)
                ->whereIntegerInRaw('location_id', $locations)->select('business_id');

            return $site->isNetwork() ? $query->whereNotIn('id', $localBusinesses) : $query->whereIn('id', $localBusinesses);
        }

        if (! $site->isNetwork()) {
            return $query;
        }

        if ($module === 'jobs') {
            return $query->whereDoesntHave('branch', fn ($branch) => $branch->whereIntegerInRaw('location_id', $locations));
        }

        return $query->where(fn ($record) => $record->whereNull('location_id')->orWhereNotIn('location_id', $locations));
    }

    private function localPlaces(string $module): array
    {
        $this->localModules ??= Site::where('status', 'active')->whereNotNull('location_id')->whereHas('domain')->get()
            ->mapWithKeys(fn (Site $site) => [$site->location_id => app(NetworkSettings::class)->forSite($site)['modules']])->all();

        return array_keys(array_filter($this->localModules, fn (array $modules) => ($modules[$module] ?? false)
            && ($module !== 'real-estate' || ($modules['marketplace'] ?? false))));
    }

    private function records(Builder $query, Site $site, string $module, int $page): array
    {
        return $query->forPage($page, self::SEGMENT_SIZE)->pluck($module === 'businesses' ? 'slug' : 'id')
            ->map(fn ($key) => NetworkUrl::to($site, '/'.$module.'/'.$key))->all();
    }
}
