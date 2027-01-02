<x-layouts.site title="Real Estate in Manitoba">
    @php
        $site = request()->attributes->get('site');
        $browseLink = static function (array $params = []) use ($filters, $site): string {
            if ($site->isNetwork() && isset($filters['location'])) {
                $params['location'] = $filters['location'];
            }
            $query = http_build_query(\App\Support\LocationScope::preserveAll($params), '', '&', PHP_QUERY_RFC3986);
            return '/real-estate'.($query === '' ? '' : '?'.$query);
        };
        $activeFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $transactionParams = array_diff_key($activeFilters, ['transaction' => true]);
        $draftParams = \App\Support\LocationScope::preserveAll(array_intersect_key($activeFilters, ['transaction' => true, 'location' => true, 'property_type' => true]));
        $resettableFilterCount = collect($filters)->filter(fn ($value, $field) => filled($value) && $field !== 'location' && ($field !== 'sort' || $value !== 'newest'))->count();
        $wideFilters = array_diff_key($activeFilters, ['location' => true, 'radius' => true]);
        if (($wideFilters['sort'] ?? null) === 'nearest') {
            unset($wideFilters['sort']);
        }
        $wideUrl = '/real-estate?'.http_build_query($wideFilters + ['location' => ''], '', '&', PHP_QUERY_RFC3986);
    @endphp
    <div class="container page-shell browse-page">
        <header class="page-intro property-page-intro">
            <div>
                <p class="section-label">{{ $selectedLocation?->name ?? $site->location?->name ?? 'Manitoba' }}</p>
                <h1 id="property-heading">Real Estate</h1>
            </div>
            @if(config('network.property_drafts'))
                <div class="inline-actions">
                    <a class="button button-primary" href="/account/properties/new{{ $draftParams ? '?'.http_build_query($draftParams) : '' }}">Add property</a>
                    @auth<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/properties') }}">My properties</a>@endauth
                </div>
            @endif
        </header>

        <nav class="property-tabs" aria-label="Real Estate transaction type">
            <a href="{{ $browseLink($transactionParams) }}" aria-current="{{ isset($filters['transaction']) ? 'false' : 'page' }}">All properties</a>
            <a href="{{ $browseLink(['transaction' => 'sale'] + $transactionParams) }}" aria-current="{{ ($filters['transaction'] ?? '') === 'sale' ? 'page' : 'false' }}">For sale</a>
            <a href="{{ $browseLink(['transaction' => 'rent'] + $transactionParams) }}" aria-current="{{ ($filters['transaction'] ?? '') === 'rent' ? 'page' : 'false' }}">For rent</a>
        </nav>

        <form action="/real-estate" method="get" class="property-quick-search" role="search" aria-label="Search properties" data-keep-search-open>
            @foreach(\App\Support\LocationScope::preserveAll(array_diff_key($activeFilters, ['q' => true, 'property_type' => true])) as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <label>Keywords<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search properties"></label>
            <label>Browse by property type
                <select name="property_type">
                    <option value="">All types</option>
                    @foreach(\App\Models\PropertyListing::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['property_type'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <button class="button button-primary">Search</button>
        </form>

        <div class="browse-workspace">
        @php
            $visibleFilterCount = $resettableFilterCount + (request()->filled('location') && filled($filters['location'] ?? null) ? 1 : 0);
        @endphp
        <details class="property-search-panel browse-sidebar" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Advanced filters @if($visibleFilterCount)<small>({{ $visibleFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleFilterCount) }})</small>@endif</span> <x-icon name="chevron-down" size="17"/></summary>
            <form action="/real-estate" method="get" class="panel filter-bar" role="search">
                @foreach(array_intersect_key($activeFilters, ['sort' => true, 'q' => true, 'transaction' => true, 'property_type' => true]) as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                @if($site->isNetwork())
                    <x-community-filter :places="$locations" :selected="$filters['location'] ?? null" label="Community"/>
                    <x-marketplace-radius :selected="$filters['radius'] ?? null"/>
                @elseif(\App\Support\CommunityRadius::point($site->location) !== null)
                    <a class="text-link radius-network-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/real-estate?'.http_build_query(['location' => $site->location->slug, 'radius' => 50])) }}">Browse within 50 km on CanadaMB</a>
                @endif
                <label>Minimum price<input type="number" name="min_price" min="0" max="1000000000" step=".01" value="{{ $filters['min_price'] ?? '' }}" placeholder="No minimum"></label>
                <label>Maximum price<input type="number" name="max_price" min="0" max="1000000000" step=".01" value="{{ $filters['max_price'] ?? '' }}" placeholder="No maximum"></label>
                <x-more-filters :filters="$filters" :fields="['bedrooms', 'bathrooms', 'min_floor_area', 'min_acreage', 'year_min', 'available_by', 'pets']">
                <label>Minimum bedrooms<input type="number" name="bedrooms" min="0" max="100" value="{{ $filters['bedrooms'] ?? '' }}" placeholder="Any"></label>
                <label>Minimum bathrooms<input type="number" name="bathrooms" min="0" max="100" step="0.5" value="{{ $filters['bathrooms'] ?? '' }}"></label>
                <label>Minimum floor area (sq ft)<input type="number" name="min_floor_area" min="0" max="10000000" value="{{ $filters['min_floor_area'] ?? '' }}"></label>
                <label>Minimum acreage<input type="number" name="min_acreage" min="0" max="10000000" step="0.0001" value="{{ $filters['min_acreage'] ?? '' }}"></label>
                <label>Built in or after<input type="number" name="year_min" min="1600" max="{{ now()->year + 5 }}" value="{{ $filters['year_min'] ?? '' }}"></label>
                <label>Available by<input type="date" name="available_by" value="{{ $filters['available_by'] ?? '' }}"></label>
                <label>Rental pet policy<select name="pets"><option value="">Any / unspecified</option><option value="allowed" @selected(($filters['pets'] ?? '') === 'allowed')>Pet-friendly rentals only</option></select></label>
                </x-more-filters>
                <div class="inline-actions">
                    <button type="submit" class="button button-primary"><x-icon name="search" size="17"/> Apply filters</button>
                    <a class="text-link" href="{{ $browseLink() }}">Clear filters</a>
                    @if(isset($filters['radius']))<a class="text-link" href="{{ $wideUrl }}">Search all Manitoba</a>@endif
                </div>
            </form>
        </details>
        <div class="browse-results-column">
                <x-browse-filter-chips path="/real-estate" :filters="$filters"/>

        @auth
            @if(auth()->user()->hasVerifiedEmail() && \App\Support\PropertySaves::enabled($site))
                @if(\App\Support\PropertySaves::searchesEnabled($site))
                <details class="panel mb-4" @if($errors->has('name')) open @endif><summary>Save this property search</summary>
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/searches') }}" class="form-stack mt-2">@csrf
                        @foreach($filters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                        <label>Search name<input name="name" required maxlength="80" placeholder="My property search" value="{{ old('name') }}"></label>
                        <button class="button button-primary">Save search</button>
                    </form>
                    <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties') }}">Saved properties and searches</a>
                </details>
                @else
                    <p><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties') }}">Saved properties</a></p>
                @endif
            @endif
        @endauth
        <section aria-labelledby="property-results-heading">
            <div class="property-section-heading browse-results-heading">
                <h2 id="property-results-heading">Properties</h2>
                @if($publicEnabled)
                    <div class="browse-results-tools">
                        <span class="discussion-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('result', $items->total()) }}</span>
                        <x-browse-results-sort path="/real-estate" :filters="$filters" :options="['newest' => 'Newest first', 'price_asc' => 'Lowest price', 'price_desc' => 'Highest price', 'largest' => 'Largest floor area', 'nearest' => 'Nearest first']"/>
                    </div>
                @endif
            </div>
            @if(! $publicEnabled)
                <div class="property-empty">
                    <span aria-hidden="true"><x-icon name="house" size="24"/></span>
                    <div>
                        <h3>Property listings are being prepared</h3>
                        <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl($site, '/marketplace', $selectedLocation) }}">Browse other Marketplace listings</a>
                    </div>
                </div>
            @elseif($items->isEmpty())
                <div class="property-empty">
                    <span aria-hidden="true"><x-icon name="search" size="24"/></span>
                    <div>
                        <h3>{{ $items->total() ? 'No properties on this page' : ($resettableFilterCount ? 'No properties match these filters' : 'No properties listed yet') }}</h3>
                        <div class="inline-actions">
                            @if($items->total())
                                <a class="button button-outline" href="{{ $items->url(1) }}">First page of properties</a>
                            @endif
                            @if($resettableFilterCount)
                                <a class="text-link" href="{{ $browseLink() }}">Clear all filters</a>
                            @endif
                            @if($selectedLocation)
                                <a class="text-link" href="{{ $wideUrl }}">Search all Manitoba</a>
                            @endif
                        </div>
                    </div>
                </div>
            @else
                <div class="property-result-grid">
                    @foreach($items as $item)
                        <x-property-card :item="$item" :distance-origin="isset($filters['radius']) ? $selectedLocation : null" :browse-context="$browseContext"/>
                    @endforeach
                </div>
                {{ $items->links() }}
            @endif
        </section>
        </div>
        </div>
    </div>
</x-layouts.site>
