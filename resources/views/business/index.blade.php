<x-layouts.site title="Business directory">
    <div class="container page-shell browse-page">
        <div class="page-intro"><div><h1>Business directory</h1><p>@if(isset($filters['radius'])) Find businesses within {{ $filters['radius'] }} km of {{ $selectedPlace?->name }} (straight-line distance). Communities without known coordinates are excluded. @else Find businesses and services in {{ request()->attributes->get('site')->location?->name ?? $selectedPlace?->name ?? 'Manitoba' }}. @endif</p></div><a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/account/businesses/new', $places->firstWhere('slug', $filters['location'] ?? null)) }}"><x-icon name="plus" size="16"/> Add your business</a></div>
        <div class="browse-workspace">
        @php
            $activeFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
            $scope = \App\Support\LocationScope::preserveAll($selectedPlace ? ['location' => $selectedPlace->slug] : []);
            $clearUrl = '/businesses'.($scope ? '?'.http_build_query($scope) : '');
            $wideFilters = array_diff_key($activeFilters, ['location' => true, 'radius' => true]) + ['location' => ''];
            if (($wideFilters['sort'] ?? null) === 'nearest') {
                unset($wideFilters['sort']);
            }
            $wideUrl = '/businesses'.($wideFilters ? '?'.http_build_query($wideFilters) : '');
        @endphp
        @php
            $resettableFilterCount = collect($filters)->filter(fn ($value, $field) => filled($value) && !in_array($field, ['location', 'page'], true) && ($field !== 'sort' || $value !== 'name'))->count();
            $visibleFilterCount = $resettableFilterCount + (request()->filled('location') && filled($filters['location'] ?? null) ? 1 : 0);
        @endphp
        <details class="search-disclosure browse-sidebar" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Find businesses @if($visibleFilterCount)<small>({{ $visibleFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form action="/businesses" method="get" class="panel filter-bar">
            <label>Business or service<input type="search" name="q" placeholder="Search names and services" value="{{ $filters['q'] ?? '' }}" maxlength="100"></label>
            <label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $key => $category)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $category }}</option>@endforeach</select></label>
            @if($places->isNotEmpty())
                <x-community-filter :places="$places" :selected="$filters['location'] ?? null"/>
                <x-marketplace-radius :selected="$filters['radius'] ?? null"/>
            @elseif(\App\Support\CommunityRadius::point(request()->attributes->get('site')->location) !== null)
                <a class="text-link radius-network-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/businesses?'.http_build_query(['location' => request()->attributes->get('site')->location->slug, 'radius' => 50])) }}">Browse within 50 km on CanadaMB</a>
            @endif
            <x-more-filters :expand-active="true" :filters="$filters" :fields="['contact']" :force-open="($filters['sort'] ?? 'name') !== 'name' || $errors->has('sort')">
<label>Contact method<select name="contact"><option value="">Any contact method</option>@foreach(['website' => 'Website available', 'phone' => 'Phone available', 'email' => 'Public email available'] as $key => $label)<option value="{{ $key }}" @selected(($filters['contact'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
                        <label>Sort by<select name="sort">@foreach(['name' => 'Name A–Z', 'name-desc' => 'Name Z–A', 'newest' => 'Recently added'] + (isset($filters['radius']) ? ['nearest' => 'Nearest community'] : []) as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'name') === $key)>{{ $label }}</option>@endforeach</select></label>
                        </x-more-filters>
            <div class="inline-actions">
                <button class="button button-primary"><x-icon name="search" size="16"/> Find businesses</button>
                @if($resettableFilterCount)<a class="text-link" href="{{ $clearUrl }}">Reset filters</a>@endif
            </div>
        </form>
        </details>
        <div class="browse-results-column">
                <x-browse-filter-chips path="/businesses" :filters="$filters"/>
            @php
                $categoryIcons = ['retail' => 'shopping-bag', 'food' => 'building', 'services' => 'briefcase', 'trades' => 'settings', 'health' => 'shield', 'agriculture' => 'tractor', 'arts' => 'calendar', 'other' => 'layers'];
                $categoryParams = \App\Support\LocationScope::preserveAll(array_diff_key($activeFilters, ['category' => true]));
            @endphp
        @if(empty($filters['category']))
        <section class="panel business-category-discovery" aria-labelledby="business-category-heading">
            <div class="section-heading"><h2 id="business-category-heading">Browse by category</h2><a class="text-link" href="{{ $clearUrl }}">View all businesses</a></div>

            <nav class="business-category-grid" aria-label="Business categories">
                @foreach($categories as $key => $category)
                    <a class="business-category-tile" href="/businesses?{{ http_build_query($categoryParams + ['category' => $key]) }}" @if(($activeFilters['category'] ?? null) === $key) aria-current="page" @endif>
                        <span class="business-category-icon"><x-icon :name="$categoryIcons[$key] ?? 'building'" size="23"/></span>
                        <span><strong>{{ $category }}</strong><small>{{ $categoryCounts[$key] ?? 0 }} {{ \Illuminate\Support\Str::plural('business', $categoryCounts[$key] ?? 0) }}</small></span>
                    </a>
                @endforeach
            </nav>
        </section>
        @else
            <a class="text-link mb-3" href="{{ $clearUrl }}">All business categories</a>
        @endif
        <section class="market-results" aria-labelledby="business-results-title">
            <div class="market-results-heading">
                <div>
                    <h2 id="business-results-title">{{ $categories[$activeFilters['category'] ?? ''] ?? 'Businesses' }} @if(isset($filters['radius'])) within {{ $filters['radius'] }} km of {{ $selectedPlace?->name }} @else in {{ $selectedPlace?->name ?? request()->attributes->get('site')->location?->name ?? 'Manitoba' }} @endif</h2>
                    @if(isset($filters['radius']))<a class="text-link radius-network-link" href="{{ $wideUrl }}">Search all Manitoba</a>@endif
                    @if($businesses->total() > 1)<x-distance-sort path="/businesses" :filters="$activeFilters" default-label="Name A–Z"/>@endif
                </div>
                <span class="discussion-count">{{ $businesses->total() }} {{ \Illuminate\Support\Str::plural('result', $businesses->total()) }}</span>
            </div>
            @if($businesses->isEmpty())
                <div class="market-results-empty">
                    <span class="empty-icon" aria-hidden="true"><x-icon name="building" size="23"/></span>
                    <h3>{{ $businesses->total() ? 'No businesses on this page' : ($resettableFilterCount ? 'No matching businesses.' : 'Discover local businesses') }}</h3>
                    <p>{{ $businesses->total() ? 'Return to the first page of matching businesses.' : ($resettableFilterCount ? 'Try a different business name, category, or a wider location.' : 'There are no published businesses here yet. Help neighbours discover your business.') }}</p>
                    <div class="market-empty-actions">
                        @if($businesses->total())
                            <a class="button button-outline" href="{{ $businesses->url(1) }}">First page of businesses</a>
                        @endif
                        @if($resettableFilterCount)
                            <a class="button button-outline" href="{{ $clearUrl }}">Clear search filters</a>
                        @endif
                        @if($selectedPlace)
                            <a class="button button-outline" href="{{ $wideUrl }}">Search all Manitoba</a>
                        @endif
                        <a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/account/businesses/new', $places->firstWhere('slug', $filters['location'] ?? null)) }}"><x-icon name="plus" size="16"/> Add your business</a>
                    </div>
                </div>
            @else
                <div class="place-grid">
                    @foreach($businesses as $business)
                        <article class="panel business-result-card">
                            <a class="location-icon business-card-logo mb-2" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug, $searchContext ? ['from_businesses' => $searchContext] : []) }}" aria-label="View {{ $business->name }}">@if($businessLogos->has($business->id))
                                <img src="/businesses/{{ $business->slug }}/media/{{ $businessLogos->get($business->id)->id }}" alt="" loading="lazy" decoding="async">
                            @else
                                <x-icon :name="$categoryIcons[$business->category] ?? 'building'"/>
                            @endif</a>
                            <h3><a class="discovery-title-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug, $searchContext ? ['from_businesses' => $searchContext] : []) }}">{{ $business->name }}</a></h3>
                            @if(isset($filters['radius']))
                                @php
                                    $closest = $business->openLocations->sortBy(fn ($branch) => $radiusDistances[$branch->location_id] ?? INF)->first();
                                    $distance = \App\Support\CommunityRadius::label($selectedPlace, $closest?->location);
                                    $otherBranches = max(0, $business->openLocations->count() - 1);
                                @endphp
                                <p>{{ $categories[$business->category] }} · {{ $closest?->location?->name }}@if($distance) · {{ $distance }}@endif</p>
                                @if($otherBranches)<p class="field-note">+{{ $otherBranches }} other {{ \Illuminate\Support\Str::plural('branch', $otherBranches) }} nearby</p>@endif
                            @else
                                <p>{{ $categories[$business->category] }} · {{ $selectedPlace?->name ?? request()->attributes->get('site')->location?->name ?? $business->openLocations->pluck('location.name')->unique()->join(', ') }}</p>
                            @endif
                            @if(filled($business->description))
                                <div class="business-result-excerpt">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($business->description)), 140) }}</div>
                            @endif
                            @if($business->phone || $business->website || $business->public_email)<p class="business-contact-summary"><x-icon name="check" size="14"/> Contact details available</p>@endif
                        </article>
                    @endforeach
                </div>
                {{ $businesses->links() }}
            @endif
        </section>
        </div>
        </div>
    </div>
</x-layouts.site>
