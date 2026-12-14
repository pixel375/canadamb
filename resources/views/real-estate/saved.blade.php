@php($searchesEnabled = (bool) config("network.property_searches"))
<x-layouts.site :title="$searchesEnabled ? 'Saved properties and searches' : 'Saved properties'">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>{{ $searchesEnabled ? 'Saved properties and searches' : 'Saved properties' }}</h1></div>@if($browsingAvailable)<a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/real-estate', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Browse properties</a>@endif</div>
        <x-saved-navigation current="properties" :total="$bookmarks->count()"/>
        @unless($browsingAvailable)<p class="notice">Property browsing is unavailable. You can still remove saved items.</p>@endunless
        <section class="form-stack mt-4" aria-labelledby="saved-properties-heading"><h2 id="saved-properties-heading">Saved properties ({{ $bookmarks->count() }})</h2>
            <div class="property-result-grid">
                @forelse($bookmarks as $bookmark)
                    <div class="panel form-stack">
                        @if($property = $properties->get($bookmark->property_listing_id))<x-property-card :item="$property"/>@else<p>Property no longer available.</p>@endif
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/properties/'.$bookmark->property_listing_id) }}">@csrf @method('DELETE')<button class="button button-outline">Remove saved property</button></form>
                    </div>
                @empty<div class="panel market-results-empty"><h3>No saved properties on this portal.</h3>@if($browsingAvailable)<a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/real-estate', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Explore properties</a>@endif</div>@endforelse
            </div>
        </section>
        @if($searchesEnabled || $searches->isNotEmpty())
        <details class="panel form-stack mt-4"><summary>{{ $searchesEnabled ? 'Saved searches' : 'Previous saved searches' }} ({{ $searches->count() }})</summary>
            <div class="seller-listing-grid">
                @forelse($searches as $search)
                    @php($filters = json_decode($search->filters, true) ?? [])
                    <article class="panel form-stack" aria-labelledby="saved-property-search-{{ $search->id }}"><h3 id="saved-property-search-{{ $search->id }}">{{ $search->name }}</h3><x-saved-filter-summary :filters="$filters" kind="properties" :places="$places"/>@if($browsingAvailable && $searchesEnabled)<a class="button button-primary" href="/real-estate?{{ http_build_query($filters + (request()->attributes->get('site')->isNetwork() ? ['location' => ''] : [])) }}">Run search</a>@endif
                        <details><summary>Remove search</summary><form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/searches/'.$search->id) }}" class="mt-2">@csrf @method('DELETE')<button class="button button-outline">Confirm removal</button></form></details>
                    </article>
                @empty<p class="field-note">No saved searches on this portal.</p>@endforelse
            </div>
            @unless($searchesEnabled)<p class="field-note">Saved searches are retired. You can remove previous searches.</p>@endunless
        </details>
        @endif
    </div>
</x-layouts.site>
