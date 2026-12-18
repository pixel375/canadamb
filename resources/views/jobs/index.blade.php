<x-layouts.site title="Manitoba jobs">
    <div class="container page-shell browse-page">
        <div class="page-intro"><div><h1>Jobs</h1></div>
            @auth <a href="{{ \App\Support\LocationScope::detailUrl('/account/saved-jobs') }}" class="button button-outline">Saved jobs</a> @endauth
        </div>
        <div class="browse-workspace">
        @php
            $activeFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
            $localSite = request()->attributes->get('site')->location;
            $scope = \App\Support\LocationScope::preserveAll(!$localSite && filled($activeFilters['location'] ?? null) ? ['location' => $activeFilters['location']] : []);
            $clearUrl = '/jobs'.($scope ? '?'.http_build_query($scope) : '');
            $wideFilters = array_diff_key($activeFilters, ['location' => true, 'radius' => true, 'page' => true]) + ['location' => ''];
            if (($wideFilters['sort'] ?? null) === 'nearest') {
                unset($wideFilters['sort']);
            }
            $distanceOrigin = isset($filters['radius']) ? \App\Support\LocationScope::forBrowsing(request()->attributes->get('site'), $filters['location'] ?? null, byName: true) : null;
            $wideUrl = '/jobs'.($wideFilters ? '?'.http_build_query($wideFilters) : '');
        @endphp
        @php
            $resettableFilterCount = collect($filters)->filter(fn ($value, $field) => filled($value) && !in_array($field, ['location', 'page'], true) && ($field !== 'sort' || $value !== 'newest'))->count();
            $visibleFilterCount = $resettableFilterCount + (request()->filled('location') && filled($filters['location'] ?? null) ? 1 : 0);
        @endphp
        <details class="search-disclosure browse-sidebar" @if($errors->any() || $visibleFilterCount) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search jobs @if($visibleFilterCount)<small>({{ $visibleFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form method="get" action="/jobs" class="panel filter-bar">
            <label>Search jobs<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
            @if(request()->attributes->get('site')->isNetwork())
                <x-community-filter :places="$places" :selected="$filters['location'] ?? null" :jobs="true" :radius-eligible="$radiusEligible"/>
                <x-marketplace-radius :selected="$filters['radius'] ?? null"/>
            @elseif(\App\Support\CommunityRadius::point(request()->attributes->get('site')->location) !== null)
                <a class="text-link radius-network-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/jobs?'.http_build_query(['location' => \App\Support\LocationScope::jobValue(request()->attributes->get('site')->location), 'radius' => 50])) }}">Browse within 50 km on CanadaMB</a>
            @endif
            <label>Employment type<select name="type"><option value="">All types</option>@foreach(\App\Support\JobBoard::TYPES as $id => $label)<option value="{{ $id }}" @selected(($filters['type'] ?? null) === $id)>{{ $label }}</option>@endforeach</select></label>
            <x-more-filters :expand-active="true" :filters="$filters" :fields="['employer', 'workplace', 'pay_unit', 'minimum_pay']" :force-open="($filters['sort'] ?? 'newest') !== 'newest' || $errors->has('pay_unit') || $errors->has('sort')">
            <label>Employer<input type="search" name="employer" maxlength="140" value="{{ $filters['employer'] ?? '' }}" placeholder="Business name"></label>
            <label>Workplace<select name="workplace"><option value="">Any workplace</option>@foreach(\App\Support\JobBoard::WORKPLACES as $id => $label)<option value="{{ $id }}" @selected(($filters['workplace'] ?? null) === $id)>{{ $label }}</option>@endforeach</select></label>
            <label>Pay period<select name="pay_unit"><option value="">Any pay period</option><option value="hour" @selected(($filters['pay_unit'] ?? null) === 'hour')>Hourly</option><option value="year" @selected(($filters['pay_unit'] ?? null) === 'year')>Annual</option></select></label>
            <label>Minimum pay (CAD)<input name="minimum_pay" type="number" min="0" step="0.01" value="{{ $filters['minimum_pay'] ?? '' }}"></label>
            <label>Sort<select name="sort" aria-describedby="job-pay-sort-help">@foreach(['newest' => 'Newest postings', 'deadline' => 'Closing soonest', 'pay-high' => 'Highest advertised pay'] + (isset($filters['radius']) ? ['nearest' => 'Nearest community'] : []) as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>@endforeach</select></label>
            <small id="job-pay-sort-help" class="field-note">Select a pay period before sorting by compensation.</small>
            </x-more-filters>
            <div class="inline-actions">
                <button type="submit" class="button button-primary">Filter jobs</button>
                @if($resettableFilterCount)<a class="text-link" href="{{ $clearUrl }}">Reset filters</a>@endif
            </div>
        </form>
        </details>
        <div class="browse-results-column">
                <x-browse-filter-chips path="/jobs" :filters="$filters"/>
        @auth
            @if(auth()->user()->hasVerifiedEmail() && \App\Support\JobSearches::enabled(request()->attributes->get('site')))
                <details class="panel mb-4"><summary>Save this job search</summary>
                    <form class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/job-searches') }}">@csrf
                        @foreach($activeFilters as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
                        <label>Search name<input name="name" required maxlength="80" placeholder="My job search"></label>
                        <label class="checkbox"><input type="checkbox" name="alerts" value="1" checked> Show new matching jobs in my account</label>
                        <button class="button button-primary">Save search</button>
                    </form>
                    <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/job-searches') }}">Manage saved searches</a>
                </details>
            @endif
        @endauth
        <section class="market-results" aria-labelledby="jobs-results-title">
            <div class="market-results-heading">
                <div>
                    <h2 id="jobs-results-title">@if(isset($filters['radius'])) Jobs within {{ $filters['radius'] }} km of {{ \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))?->name }} @else Jobs in {{ $localSite?->name ?? (\App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))?->name ?? (($scope['location'] ?? '') ?: 'Manitoba')) }} @endif</h2>
                    @if(isset($filters['radius']))<p class="field-note">Straight-line distance; communities without known coordinates are excluded. <a class="text-link" href="{{ $wideUrl }}">Search all Manitoba</a></p>@endif
                    @if($items->total() > 1)<x-distance-sort path="/jobs" :filters="$activeFilters"/>@endif
                </div>
                <span class="discussion-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('result', $items->total()) }}</span>
            </div>
            @if($items->isEmpty())
                <div class="market-results-empty">
                    <span class="empty-icon" aria-hidden="true"><x-icon name="search" size="23"/></span>
                    <h3>{{ $items->total() ? 'No jobs on this page' : ($resettableFilterCount ? 'No active jobs match these filters.' : 'No active jobs posted yet') }}</h3>
                    <p>{{ $items->total() ? 'Return to the first page of matching jobs.' : ($resettableFilterCount ? 'Try another keyword or fewer filters to find more opportunities.' : 'Check back for new opportunities from Manitoba employers.') }}</p>
                    <div class="market-empty-actions">
                        @if($items->total())
                            <a class="button button-primary" href="{{ $items->url(1) }}">First page of jobs</a>
                        @endif
                        @if($resettableFilterCount)
                            <a class="button button-outline" href="{{ $clearUrl }}">Clear search filters</a>
                        @endif
                        @if(filled($scope['location'] ?? null))
                            <a class="button button-outline" href="{{ $wideUrl }}">Search all Manitoba</a>
                        @endif
                        @if(app(\App\Support\BusinessDirectory::class)->enabled(request()->attributes->get('site')))
                            <a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/businesses', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Explore local businesses</a>
                        @endif
                    </div>
                </div>
            @else
                <div class="browse-feed">
                    @foreach($items as $item)
                        <div class="panel"><x-job-result :item="$item" :show-description="true" :distance-origin="$distanceOrigin" :browse-context="$browseContext"/></div>
                    @endforeach
                </div>
                {{ $items->links() }}
            @endif
        </section>
        </div>
        </div>
    </div>
</x-layouts.site>
