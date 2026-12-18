<?php

namespace App\Support;

use App\Models\BusinessLocation;
use App\Models\JobPosting;
use App\Models\Location;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JobBoard
{
    public const TYPES = ['full-time' => 'Full-time', 'part-time' => 'Part-time', 'contract' => 'Contract',
        'seasonal' => 'Seasonal', 'temporary' => 'Temporary', 'internship' => 'Internship'];

    public const WORKPLACES = ['on-site' => 'On-site', 'hybrid' => 'Hybrid', 'remote' => 'Remote'];

    public function enabled(Site $site): bool
    {
        return app(NetworkSettings::class)->forSite($site)['modules']['jobs'] ?? false;
    }

    public function closingToday(): string
    {
        return today('America/Winnipeg')->toDateString();
    }

    public function scope(?int $location): Builder
    {
        return JobPosting::with(['branch.location', 'branch.business'])->when($location,
            fn (Builder $jobs, int $id) => $jobs->whereHas('branch', fn (Builder $branch) => $branch->where('location_id', $id)));
    }

    public function visible(?int $location): Builder
    {
        return $this->scope($location)->where('status', 'approved')->whereNotNull('published_at')->where('published_at', '<=', now())->where('closing_on', '>=', $this->closingToday())
            ->whereHas('branch', fn (Builder $branch) => $branch->open()->whereHas('business', fn (Builder $business) => $business->where('status', 'active')));
    }

    public static function searchRules(?Site $site = null): array
    {
        $rules = [
            'q' => 'nullable|string|max:100', 'type' => ['nullable', Rule::in(array_keys(self::TYPES))],
            'workplace' => ['nullable', Rule::in(array_keys(self::WORKPLACES))], 'location' => 'nullable|string|max:150',
            'employer' => 'nullable|string|max:140', 'pay_unit' => 'required_with:minimum_pay|nullable|in:hour,year', 'minimum_pay' => 'nullable|numeric|decimal:0,2|min:0|max:10000000',
        ];
        if ($site && ! $site->isNetwork()) {
            unset($rules['location']);
        } else {
            $rules['radius'] = ['nullable', 'integer', Rule::in(CommunityRadius::OPTIONS)];
        }

        return $rules;
    }

    public static function normalizeRadius(Site $site, array $filters): array
    {
        if (isset($filters['radius'])) {
            $origin = LocationScope::forBrowsing($site, $filters['location'] ?? null, byName: true);
            if (CommunityRadius::point($origin) === null) {
                throw ValidationException::withMessages(['radius' => 'Choose a community with known coordinates to search by distance, or select this community only.']);
            }
            $filters['radius'] = (int) $filters['radius'];
        }

        if (($filters['sort'] ?? null) === 'nearest' && ! isset($filters['radius'])) {
            unset($filters['sort']);
        }

        return $filters;
    }

    public function filter(Builder $query, Site $site, array $filters): Builder
    {
        return $query
            ->when(isset($filters['q']), fn ($query) => KeywordSearch::apply($query, $filters['q'], ['title', 'description']))
            ->when(filled($filters['employer'] ?? null), fn ($query) => $query->whereHas('branch.business', fn ($business) => KeywordSearch::apply($business, $filters['employer'], ['name'])))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('employment_type', $type))
            ->when($filters['workplace'] ?? null, fn ($query, $workplace) => $query->where('workplace', $workplace))
            ->when($filters['pay_unit'] ?? null, fn ($query, $unit) => $query->where('pay_unit', $unit))
            ->when(isset($filters['minimum_pay']), fn ($query) => $query->where('pay_max', '>=', (int) round($filters['minimum_pay'] * 100)))
            ->when($site->isNetwork() && isset($filters['radius']), function ($query) use ($filters, $site) {
                $origin = LocationScope::forBrowsing($site, $filters['location'] ?? null, byName: true);
                $distances = CommunityRadius::distances($origin, (int) $filters['radius']);
                $query->whereHas('branch', fn ($branch) => $branch->whereIntegerInRaw('location_id', array_keys($distances)));
                if (($filters['sort'] ?? null) === 'nearest' && ($order = CommunityRadius::nearestOrder($distances, 'business_locations.location_id')) !== null) {
                    $query->orderBy(BusinessLocation::query()->selectRaw($order)
                        ->whereColumn('business_locations.id', 'job_postings.business_location_id'));
                }
            })
            ->when($site->isNetwork() && ! isset($filters['radius']) && filled($filters['location'] ?? null), function ($query) use ($filters, $site) {
                $place = LocationScope::forBrowsing($site, $filters['location'], byName: true);
                if ($place) {
                    $query->whereHas('branch', fn ($branch) => $branch->where('location_id', $place->id));
                } elseif (str_starts_with($filters['location'], 'place:')) {
                    $query->whereRaw('1 = 0');
                } else {
                    // Legacy name/text URLs remain compatible; an ambiguous exact
                    // name matches all selectable records with that name.
                    $exact = Location::usable()->where('name', $filters['location'])->exists();
                    $query->whereHas('branch.location', fn ($location) => $exact
                        ? $location->usable()->where('name', $filters['location'])
                        : KeywordSearch::apply($location->usable(), $filters['location'], ['name']));
                }
            });
    }

    public function canonicalSite(JobPosting $job): Site
    {
        $job->loadMissing('branch.location.site.domain');
        $local = $job->branch->location->site;

        return $local?->status === 'active' && $this->enabled($local) ? $local : NetworkUrl::main();
    }
}
