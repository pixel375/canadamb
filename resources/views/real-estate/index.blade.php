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
        $types = [
            ['key' => 'house', 'name' => 'Houses', 'subtitle' => 'Detached homes', 'icon' => 'house'],
            ['key' => 'condo', 'name' => 'Condos', 'subtitle' => 'Condo living', 'icon' => 'building'],
            ['key' => 'apartment', 'name' => 'Apartments', 'subtitle' => 'Apartment homes', 'icon' => 'building'],
            ['key' => 'manufactured-home', 'name' => 'Mobile homes', 'subtitle' => 'Manufactured homes', 'icon' => 'home'],
            ['key' => 'acreage', 'name' => 'Acreages', 'subtitle' => 'Space to grow', 'icon' => 'map'],
            ['key' => 'vacant-land', 'name' => 'Land', 'subtitle' => 'Lots and land', 'icon' => 'map'],
            ['key' => 'farm', 'name' => 'Farms', 'subtitle' => 'Rural properties', 'icon' => 'tractor'],
            ['key' => 'commercial', 'name' => 'Commercial', 'subtitle' => 'Business property', 'icon' => 'building'],
            ['key' => 'townhouse', 'name' => 'Townhouses', 'subtitle' => 'Attached homes', 'icon' => 'house'],
            ['key' => 'duplex', 'name' => 'Duplexes', 'subtitle' => 'Two-unit homes', 'icon' => 'house'],
            ['key' => 'room', 'name' => 'Rooms', 'subtitle' => 'Shared accommodation', 'icon' => 'home'],
            ['key' => 'industrial', 'name' => 'Industrial', 'subtitle' => 'Industrial property', 'icon' => 'building'],
            ['key' => 'other', 'name' => 'Other property', 'subtitle' => 'Other property types', 'icon' => 'layers'],
        ];
        $activeFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
        $typeParams = array_diff_key($activeFilters, ['property_type' => true]);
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
        <a class="text-link mb-4" href="{{ \App\Support\LocationScope::browseUrl($site, '/marketplace', $selectedLocation) }}">Marketplace categories</a>
        <section class="property-hero" aria-labelledby="property-heading">
            <div>
                <p class="section-label"><x-icon name="pin" size="16"/> {{ $selectedLocation?->name ?? $site->location?->name ?? 'Manitoba' }} · Homes and rentals</p>
                <h1 id="property-heading">Real Estate</h1>
                <p>@if(isset($filters['radius'])) Browse properties within {{ $filters['radius'] }} km of {{ $selectedLocation?->name }} (straight-line distance). Communities without known coordinates are excluded. @else Find a place to call home. Explore houses, apartments, acreages, land and commercial properties across {{ $selectedLocation?->name ?? $site->location?->name ?? 'Manitoba' }}. @endif</p>
                @if(!$publicEnabled)<p class="field-note mt-3">Public property advertisements are not open yet.</p>@elseif(\App\Support\PublicProperties::privatePreviewEnabled() && !config('network.real_estate_public_listings'))<p class="field-note mt-3">Private preview — property browsing is available behind the site password. Public advertising is not open yet.</p>@endif
                @if(config('network.property_drafts'))<div class="inline-actions mt-3"><a class="button button-primary" href="/account/properties/new{{ $draftParams ? '?'.http_build_query($draftParams) : '' }}">Prepare a private property draft</a>@auth<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/properties') }}">My property drafts</a>@endauth</div>@endif
            </div>
            <div class="property-hero-art" aria-hidden="true"><x-icon name="house" size="110"/></div>
        </section>

        <nav class="property-tabs" aria-label="Real Estate transaction type">
            <a href="{{ $browseLink($transactionParams) }}" aria-current="{{ isset($filters['transaction']) ? 'false' : 'page' }}">All properties</a>
            <a href="{{ $browseLink(['transaction' => 'sale'] + $transactionParams) }}" aria-current="{{ ($filters['transaction'] ?? '') === 'sale' ? 'page' : 'false' }}">For sale</a>
            <a href="{{ $browseLink(['transaction' => 'rent'] + $transactionParams) }}" aria-current="{{ ($filters['transaction'] ?? '') === 'rent' ? 'page' : 'false' }}">For rent</a>
        </nav>

        <section class="property-discover-section" aria-labelledby="property-types-heading">
            <div class="section-heading"><h2 id="property-types-heading">Browse by property type</h2>@if(filled($filters['property_type'] ?? null))<a class="text-link" href="{{ $browseLink($typeParams) }}">All types</a>@endif</div>
            <div class="property-type-grid">
                @foreach($types as $type)
                    <a class="property-type-card" href="{{ $browseLink(['property_type' => $type['key']] + $typeParams) }}" aria-current="{{ ($filters['property_type'] ?? '') === $type['key'] ? 'page' : 'false' }}">
                        <span class="property-type-icon" aria-hidden="true"><x-icon :name="$type['icon']" size="23"/></span>
                        <strong>{{ $type['name'] }}</strong>
                        <small>{{ $type['subtitle'] }}</small>
                    </a>
                @endforeach
            </div>
        </section>

        <div class="browse-workspace">
        @php
            $visibleFilterCount = $resettableFilterCount + (request()->filled('location') && filled($filters['location'] ?? null) ? 1 : 0);
        @endphp
        <details class="property-search-panel browse-sidebar" @if($errors->any() || $visibleFilterCount) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search and filter Real Estate @if($visibleFilterCount)<small>({{ $visibleFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleFilterCount) }})</small>@endif</span> <x-icon name="chevron-down" size="17"/></summary>
            <form action="/real-estate" method="get" class="panel filter-bar" role="search">
                <label>Keywords<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search homes and land"></label>
                <label>Listing type<select name="transaction"><option value="">Sale or rent</option><option value="sale" @selected(($filters['transaction'] ?? '') === 'sale')>For sale</option><option value="rent" @selected(($filters['transaction'] ?? '') === 'rent')>For rent</option></select></label>
                <label>Property type
                    <select name="property_type">
                        <option value="">All types</option>
                        @foreach(\App\Models\PropertyListing::TYPES as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['property_type'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                @if($site->isNetwork())
                    <x-community-filter :places="$locations" :selected="$filters['location'] ?? null" label="Community"/>
                    <x-marketplace-radius :selected="$filters['radius'] ?? null"/>
                @elseif(\App\Support\CommunityRadius::point($site->location) !== null)
                    <a class="text-link radius-network-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/real-estate?'.http_build_query(['location' => $site->location->slug, 'radius' => 50])) }}">Browse within 50 km on CanadaMB</a>
                @endif
                <label>Minimum price (CAD)<input type="number" name="min_price" min="0" max="1000000000" step=".01" value="{{ $filters['min_price'] ?? '' }}" placeholder="No minimum"></label>
                <label>Maximum price (CAD)<input type="number" name="max_price" min="0" max="1000000000" step=".01" value="{{ $filters['max_price'] ?? '' }}" placeholder="No maximum"></label>
                <x-more-filters :expand-active="true" :filters="$filters" :fields="['bedrooms', 'bathrooms', 'min_floor_area', 'min_acreage', 'year_min', 'available_by', 'pets', 'sort']">
                <label>Minimum bedrooms<input type="number" name="bedrooms" min="0" max="100" value="{{ $filters['bedrooms'] ?? '' }}" placeholder="Any"></label>
                <label>Minimum bathrooms<input type="number" name="bathrooms" min="0" max="100" step="0.5" value="{{ $filters['bathrooms'] ?? '' }}"></label>
                <label>Minimum floor area (sq ft)<input type="number" name="min_floor_area" min="0" max="10000000" value="{{ $filters['min_floor_area'] ?? '' }}"></label>
                <label>Minimum acreage<input type="number" name="min_acreage" min="0" max="10000000" step="0.0001" value="{{ $filters['min_acreage'] ?? '' }}"></label>
                <label>Built in or after<input type="number" name="year_min" min="1600" max="{{ now()->year + 5 }}" value="{{ $filters['year_min'] ?? '' }}"></label>
                <label>Available by<input type="date" name="available_by" value="{{ $filters['available_by'] ?? '' }}"></label>
                <label>Rental pet policy<select name="pets"><option value="">Any / unspecified</option><option value="allowed" @selected(($filters['pets'] ?? '') === 'allowed')>Pet-friendly rentals only</option></select></label>
                <p class="field-note">Properties with unspecified features are excluded when a corresponding feature filter is selected.</p>
                <label>Sort by<select name="sort"><option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Newest</option><option value="price_asc" @selected(($filters['sort'] ?? '') === 'price_asc')>Lowest price</option><option value="price_desc" @selected(($filters['sort'] ?? '') === 'price_desc')>Highest price</option><option value="largest" @selected(($filters['sort'] ?? '') === 'largest')>Largest floor area</option>@if(isset($filters['radius']))<option value="nearest" @selected(($filters['sort'] ?? '') === 'nearest')>Nearest community</option>@endif</select></label>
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
            <div class="property-section-heading">
                <div><p class="section-label">Available property listings</p><h2 id="property-results-heading">Browse properties</h2>@if($publicEnabled && $items->total() > 1)<x-distance-sort path="/real-estate" :filters="$filters"/>@endif</div>
                @if($publicEnabled)
                    <span class="discussion-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('result', $items->total()) }}</span>
                @endif
            </div>
            @if(! $publicEnabled)
                <div class="property-empty">
                    <span aria-hidden="true"><x-icon name="house" size="24"/></span>
                    <div>
                        <h3>Property listings are being prepared</h3>
                        <p>Browse the available categories and filters while we prepare the advertising and verification process. No properties are being advertised here yet.</p>
                        <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl($site, '/marketplace', $selectedLocation) }}">Browse other Marketplace listings <x-icon name="arrow" size="16"/></a>
                    </div>
                </div>
            @elseif($items->isEmpty())
                <div class="property-empty">
                    <span aria-hidden="true"><x-icon name="search" size="24"/></span>
                    <div>
                        <h3>{{ $items->total() ? 'No properties on this page' : ($resettableFilterCount ? 'No properties match these filters' : 'No properties listed yet') }}</h3>
                        <p>{{ $items->total() ? 'Return to the first page of matching properties.' : ($resettableFilterCount ? 'Try a different property type, location, or price range.' : 'Check back for new property listings.') }}</p>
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
