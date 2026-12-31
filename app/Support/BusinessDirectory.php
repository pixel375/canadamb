<?php

namespace App\Support;

use App\Models\Business;
use App\Models\BusinessLocation;
use App\Models\BusinessUpdate;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BusinessDirectory
{
    public const CATEGORIES = [
        'retail' => 'Retail', 'food' => 'Food & drink', 'services' => 'Professional & local services',
        'trades' => 'Trades & construction', 'health' => 'Health & wellness', 'agriculture' => 'Agriculture',
        'arts' => 'Arts & recreation', 'other' => 'Other',
    ];

    public static function centralAttribution(object $source): bool
    {
        return $source->name === 'Overture Maps Places' && $source->license === 'CDLA-Permissive-2.0';
    }

    public static function attributions(): Collection
    {
        return DB::table('business_sources')->whereIn('id', BusinessLocation::open()->select('source_id')
            ->whereHas('business', fn ($business) => $business->where('status', 'active')))
            ->orderBy('name')->get(['name', 'license', 'url']);
    }

    public function enabled(Site $site): bool
    {
        return app(NetworkSettings::class)->forSite($site)['modules']['businesses'] ?? false;
    }

    public function visible(Site $site): Builder
    {
        return Business::where('status', 'active')->whereHas('openLocations', fn ($branch) => $branch
            ->when($site->location_id, fn ($local, $id) => $local->where('location_id', $id)));
    }

    /** @param  list<int>|null  $locationIds */
    public function browse(Site $site, ?array $locationIds): Builder
    {
        // Use a set of branch owners for directory counts and page queries.
        // SQLite has no standalone business_id index on branches.
        $openBusinesses = BusinessLocation::open()->select('business_id')
            ->when($site->location_id, fn ($branch, $id) => $branch->where('location_id', $id))
            ->when($locationIds !== null, fn ($branch) => $branch->whereIntegerInRaw('location_id', $locationIds));

        return Business::where('status', 'active')->whereIn('id', $openBusinesses);
    }

    public function updates(?int $location): Builder
    {
        return BusinessUpdate::where('status', 'approved')->whereHas('branch', fn ($branch) => $branch->open()
            ->whereHas('business', fn ($business) => $business->where('status', 'active'))
            ->when($location, fn ($local, $id) => $local->where('location_id', $id)))
            ->with(['branch.business', 'branch.location'])->latest('published_at')->orderByDesc('id');
    }

    public function canonicalSite(Business $business): Site
    {
        $business->loadMissing('openLocations.location.site.domain');
        if ($business->openLocations->pluck('location_id')->unique()->count() > 1) {
            return NetworkUrl::main();
        }
        $primary = $business->openLocations->sortBy('id')->first();
        $site = $primary?->location?->site;

        return $site?->status === 'active' && $site->domain && $this->enabled($site) ? $site : NetworkUrl::main();
    }

    public static function addressKey(string $name, string $address): string
    {
        $normalize = static fn (string $value) => Str::of($value)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();

        return hash('sha256', $normalize($name).'|'.$normalize($address));
    }

    public static function branchAtAddress(string $name, string $address, int $location, ?int $except = null): ?BusinessLocation
    {
        $branches = BusinessLocation::where('location_id', $location)->when($except, fn ($query) => $query->whereKeyNot($except));
        $key = self::addressKey($name, $address);

        return (clone $branches)->where('address_key', $key)->first()
            ?? $branches->whereHas('business', fn ($business) => $business->whereRaw('LOWER(name) = ?', [mb_strtolower($name)]))
                ->get()->first(fn (BusinessLocation $branch) => self::addressKey($name, $branch->address) === $key);
    }

    public static function slug(string $name): string
    {
        return (Str::slug(Str::limit($name, 100, '')) ?: 'business').'-'.Str::lower(Str::random(8));
    }
}
