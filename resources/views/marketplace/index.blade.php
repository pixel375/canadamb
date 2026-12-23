<x-layouts.site title="Marketplace">
    @php
        // Carry only a validated provincial location filter through category
        // browsing, never arbitrary query parameters.
        $marketLink = static function (array $params = []) use ($filters): string {
            if (isset($filters['location'])) {
                $params['location'] = $filters['location'];
            }
            $query = http_build_query(\App\Support\LocationScope::preserveAll($params), '', '&', PHP_QUERY_RFC3986);

            return '/marketplace'.($query === '' ? '' : '?'.$query);
        };
        $browseCommunity = isset($filters['location']) ? \App\Support\LocationScope::forBrowsing(request()->attributes->get('site'), $filters['location']) : null;
        $marketPlace = $browseCommunity?->name;
        $distanceOrigin = isset($filters['radius']) ? $browseCommunity : null;
        $postParams = \App\Support\LocationScope::preserveAll(array_intersect_key($filters, ['category' => true, 'location' => true]));
        $removableFilters = array_values(array_filter($removableFilters, fn ($filter) => !str_starts_with($filter['label'], 'Category:') && !str_starts_with($filter['label'], 'Category group:')));
        $visibleFilterCount = count($removableFilters) + (request()->filled('location') && filled($filters['location'] ?? null) ? 1 : 0);
        if ($selectedGroup && count($categoryGroups[$selectedGroup]['available']) === 1) {
            $postParams['category'] = array_key_first($categoryGroups[$selectedGroup]['available']);
        }
        $postUrl = '/marketplace/new'.($postParams ? '?'.http_build_query($postParams) : '');
    @endphp
    <div class="container page-shell browse-page">
        <div class="page-intro">
            <div><h1>Marketplace</h1><p>@if(isset($filters['radius'])) Browse listings within {{ $filters['radius'] }} km of {{ $marketPlace }} (straight-line distance). @else Browse listings in {{ $marketPlace ?? request()->attributes->get('site')->location?->name ?? 'Manitoba' }}. @endif</p></div>
            <div class="inline-actions">
                @auth<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/saved') }}">Saved listings</a>@endauth
                <a class="button button-primary" href="{{ $postUrl }}"><x-icon name="plus" size="16"/> Post a listing</a>
            </div>
        </div>
        @if($marketPlace)
            <p class="field-note">@if(isset($filters['radius'])) Within <strong>{{ $filters['radius'] }} km of {{ $marketPlace }}</strong>. Communities without known coordinates are excluded. @else Browsing <strong>{{ $marketPlace }}</strong> listings. @endif <a class="text-link" href="/marketplace?location=">See all Manitoba categories</a></p>
        @endif
        @if($isDiscovery)
            <section class="market-discovery" aria-labelledby="market-discovery-heading">
                <div class="market-discovery-head">
                    <div>
                        <h2 id="market-discovery-heading">{{ $selectedGroup ? $categoryGroups[$selectedGroup]['name'] : 'What are you looking for?' }}</h2>
                    </div>
                    <div class="inline-actions">
                        @if($selectedGroup)
                            <a class="button button-outline" href="{{ $marketLink() }}">All main categories</a>
                        @else
                            <a class="button button-primary" href="{{ $marketLink(['view' => 'all']) }}">View all listings</a>
                        @endif
                    </div>
                </div>
                @unless($selectedGroup)
                    <form class="market-quick-search" action="/marketplace" method="get" role="search">
                        @if($marketPlace || \App\Support\LocationScope::explicitAll(request()->attributes->get('site')))<input type="hidden" name="location" value="{{ $filters['location'] ?? '' }}">@endif
                        <x-icon name="search" size="19"/>
                        <label class="sr-only" for="marketplace-quick-query">Search all classifieds</label>
                        <input type="hidden" name="view" value="all">
                        <input id="marketplace-quick-query" type="search" name="q" placeholder="Search listings" maxlength="100">
                        <button type="submit" class="button button-primary">Search listings</button>
                    </form>
                @endunless
                @if($selectedGroup)
                    <div class="market-category-grid market-subcategory-grid">
                        @foreach($categoryGroups[$selectedGroup]['available'] as $slug => $name)
                            <a class="market-category-card market-subcategory-card" href="{{ $marketLink(['category' => $slug]) }}">
                                <span class="market-category-name">{{ $name }}</span>
                                
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="market-category-grid">
                        @foreach($categoryGroups as $slug => $group)
                            @if(count($group['available']) === 1)
                                <a class="market-category-card market-compact-category" href="{{ $marketLink(['category' => array_key_first($group['available'])]) }}">
                                    <span class="market-category-icon" aria-hidden="true"><x-icon :name="$group['icon']" size="25"/></span>
                                    <span class="market-category-name">{{ $slug === 'miscellaneous' ? 'Other' : $group['name'] }}</span>
                                </a>
                                @continue
                            @endif
                            <article class="market-category-card market-category-parent" aria-labelledby="market-group-{{ $slug }}">
                                <div class="market-parent-header">
                                    <span class="market-category-icon" aria-hidden="true"><x-icon :name="$group['icon']" size="25"/></span>
                                    <div class="market-parent-copy">
                                        <h3 id="market-group-{{ $slug }}" class="market-category-name">
                                            <a href="{{ $marketLink(['group' => $slug]) }}">{{ $group['name'] }}</a>
                                        </h3>
                                        <p class="market-category-description">{{ $group['subtitle'] }}</p>
                                    </div>
                                </div>
                                <nav class="market-category-children" aria-label="{{ $group['name'] }} subcategories">
                                    @foreach($group['available'] as $childSlug => $childName)
                                        <a href="{{ $marketLink(['category' => $childSlug]) }}">{{ $childName }}</a>
                                    @endforeach
                                </nav>
                                <a class="market-category-link market-parent-more" href="{{ $marketLink(['group' => $slug]) }}">
                                    Browse {{ $group['name'] }}
                                </a>
                            </article>
                        @endforeach
                        @php($propertyBrowseEnabled = \App\Support\PublicProperties::enabled(request()->attributes->get('site')))
                        <a class="market-category-card market-compact-category{{ $propertyBrowseEnabled ? '' : ' market-category-upcoming' }}" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/real-estate', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}" aria-label="{{ $propertyBrowseEnabled ? 'Browse Real Estate listings' : 'Browse Real Estate categories, listings coming later' }}">
                            <span class="market-category-icon" aria-hidden="true"><x-icon name="house" size="25"/></span>
                            <span class="market-category-name">Real Estate</span>
                            @unless($propertyBrowseEnabled)<span class="market-category-coming">Coming later</span>@endunless
                        </a>
                    </div>
                @endif
            </section>
        @else
            <div class="market-browse-context">
                <div class="inline-actions">
                    <a class="text-link" href="{{ $marketLink() }}">All categories</a>
                    @if(isset($filters['category']))
                        @foreach($categoryGroups as $slug => $group)
                            @if(isset($group['available'][$filters['category']]))
                                <span aria-hidden="true">/</span>
                                <a class="text-link" href="{{ $marketLink(['group' => $slug]) }}">{{ $group['name'] }}</a>
                                @break
                            @endif
                        @endforeach
                    @endif
                </div>
                @if(!isset($filters['category']) && !$selectedGroup && !isset($filters['q']))
                    <p class="field-note">Showing all current listings. <a class="text-link" href="{{ $marketLink() }}">Browse categories instead</a></p>
                @endif
            </div>
        @endif
        @if($selectedGroup && count($categoryGroups[$selectedGroup]['available']) > 1)
            <nav class="market-category-grid market-subcategory-grid mb-4" aria-label="Subcategories">
                @foreach($categoryGroups[$selectedGroup]['available'] as $slug => $name)
                    <a class="market-category-card market-subcategory-card" href="{{ $marketLink(['category' => $slug]) }}"><span class="market-category-name">{{ $name }}</span></a>
                @endforeach
            </nav>
        @endif
        <div @class(['browse-workspace' => !$isDiscovery])>
        <details @class(['search-disclosure', 'browse-sidebar' => !$isDiscovery]) @if($errors->any()) open @endif>
            <summary>
                <x-icon name="search" size="18"/>
                <span>Search Marketplace @if($visibleFilterCount) <small>({{ $visibleFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleFilterCount) }})</small> @endif</span>
                <x-icon class="disclosure-arrow" name="chevron-down" size="17"/>
            </summary>
            <form class="panel filter-bar" method="get" action="/marketplace" x-data="{ detailCategory: @js($filters['category'] ?? '') }">
                <input type="hidden" name="view" value="all">
                @if($selectedGroup)<input type="hidden" name="group" value="{{ $selectedGroup }}">@endif
                <label>Search<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search listings"></label>
                <label>Category<select name="category" x-model="detailCategory"><option value="">{{ $selectedGroup ? 'All in '.$categoryGroups[$selectedGroup]['name'] : 'All categories' }}</option>
                    @foreach($categoryGroups as $group)
                        <optgroup label="{{ $group['name'] }}">
                            @foreach($group['available'] as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select></label>
                @if($selectedGroup)
                    <a class="text-link" href="{{ $marketLink(array_diff_key($filters, ['group' => true]) + ['view' => 'all']) }}">Search across all categories</a>
                @endif
                @if($locations->isNotEmpty())
                    <x-community-filter :places="$locations" :selected="$filters['location'] ?? null"/>
                    <x-marketplace-radius :selected="$filters['radius'] ?? null"/>
                @elseif(request()->attributes->get('site')->location)
                    <a class="text-link radius-network-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/marketplace?'.http_build_query(['view' => 'all', 'location' => request()->attributes->get('site')->location->slug, 'radius' => 50])) }}">Browse within 50 km on CanadaMB</a>
                @endif
                <x-marketplace-detail-filters :filters="$filters"/>
                <label>Min price (CAD)<input type="number" name="min_price" value="{{ $filters['min_price'] ?? '' }}" min="0" max="9999999.99" step="0.01" placeholder="No minimum"></label>
                <label>Max price (CAD)<input type="number" name="max_price" value="{{ $filters['max_price'] ?? '' }}" min="0" max="9999999.99" step="0.01" placeholder="No maximum"></label>
                <x-more-filters :expand-active="true" :filters="$filters" :fields="['condition', 'negotiable', 'sort']">
                <label x-show="detailCategory !== 'food'" style="{{ ($filters['category'] ?? null) === 'food' || $selectedGroup === 'food' ? 'display:none' : '' }}">Condition<select name="condition" x-bind:disabled="detailCategory === 'food'"><option value="">Any condition</option>@foreach(\App\Support\Marketplace::CONDITIONS as $key => $label)<option value="{{ $key }}" @selected(($filters['condition'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="checkbox-line"><input type="checkbox" name="negotiable" value="yes" @checked(($filters['negotiable'] ?? null) === 'yes')> Negotiable price only</label>
                <label>Sort by
                    <select name="sort">
                        @foreach($sortOptions as $key => $label)
                            @if($key !== 'nearest' || isset($filters['radius']))<option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>@endif
                        @endforeach
                    </select>
                </label>
                </x-more-filters>
                <div class="inline-actions">
                    <button class="button button-primary" type="submit"><x-icon name="search" size="16"/> Search</button>
                    @if(array_diff_key($filters, ['view' => true, 'location' => true]))<a class="text-link" href="{{ $marketLink(['view' => 'all']) }}">Clear filters</a>@endif
                </div>
            </form>
        </details>
        <div class="browse-results-column">
        @unless($isDiscovery)
            @auth
                @if(auth()->user()->hasVerifiedEmail() && \App\Support\MarketplaceSearches::enabled(request()->attributes->get('site')))
                    <details class="panel mb-4"><summary>Save this Marketplace search</summary>
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/marketplace-searches') }}" class="form-stack mt-2">@csrf
                            @foreach($filters as $field => $value)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endforeach
                            <label>Search name<input name="name" required maxlength="80" placeholder="My Marketplace search"></label>
                            <button class="button button-primary">Save search</button>
                        </form>
                        <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/marketplace-searches') }}">Manage saved searches</a>
                    </details>
                @endif
            @endauth
            <section class="market-results" aria-labelledby="market-results-title">
                <div class="market-results-heading">
                    <div>
                        <h2 id="market-results-title">
                            {{ isset($filters['category']) ? $categories[$filters['category']] : ($selectedGroup ? $categoryGroups[$selectedGroup]['name'] : 'All current listings') }}
                        </h2>
                        @if($items->total() > 1)<x-distance-sort path="/marketplace" :filters="$filters"/>@endif
                    </div>
                    <span class="discussion-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('result', $items->total()) }}</span>
                </div>
                @if($removableFilters)
                    <nav class="inline-actions mb-3" aria-label="Remove search filters">
                        @foreach($removableFilters as $filter)
                            <a class="button button-outline" href="{{ $marketLink($filter['params']) }}" aria-label="Remove {{ $filter['label'] }}">{{ $filter['label'] }} <span aria-hidden="true">×</span></a>
                        @endforeach
                    </nav>
                @endif
                @if($items->isEmpty())
                    <div class="market-results-empty">
                        <span class="empty-icon" aria-hidden="true"><x-icon name="search" size="23"/></span>
                        <h3>{{ $items->total() ? 'No listings on this page' : ($activeFilterCount ? 'No listings match your search' : 'No listings posted yet') }}</h3>
                        <p>{{ $items->total() ? 'Return to the first page of matching listings.' : ($activeFilterCount ? 'Try fewer filters or a broader search.' : 'Nothing listed here yet. Be the first to post something.') }}</p>
                        <div class="market-empty-actions">
                            @if($items->total())
                                <a class="button button-outline" href="{{ $items->url(1) }}">First page of listings</a>
                            @endif
                            @if(array_diff_key($filters, ['location' => true, 'view' => true, 'group' => true, 'category' => true]))
                                <a class="button button-outline" href="{{ $marketLink(array_intersect_key($filters, ['group' => true, 'category' => true]) + ['view' => 'all']) }}">Clear search filters</a>
                            @endif
                            @if($marketPlace)
                                <a class="button button-outline" href="{{ '/marketplace?'.http_build_query(array_diff_key($filters, ['location' => true, 'radius' => true] + (($filters['sort'] ?? null) === 'nearest' ? ['sort' => true] : [])) + ['view' => 'all', 'location' => '']) }}">Search all Manitoba</a>
                            @endif
                            <a class="button button-outline" href="{{ $marketLink() }}">Browse categories</a>
                            <a class="button button-primary" href="{{ $postUrl }}"><x-icon name="plus" size="16"/> Post a listing</a>
                        </div>
                    </div>
                @else
                    <div class="listing-grid">
                        @foreach($items as $item)
                            <x-listing-card :item="$item" :distance-origin="$distanceOrigin" :browse-context="$browseContext"/>
                        @endforeach
                    </div>
                    {{ $items->links() }}
                @endif
            </section>
        @endunless
        </div>
        </div>
    </div>
</x-layouts.site>
