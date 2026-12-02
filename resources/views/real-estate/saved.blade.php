<x-layouts.site title="Saved properties and searches">
    <div class="container page-shell">
        <div class="page-intro"><div><h1>Saved properties and searches</h1></div>@if($browsingAvailable)<a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/real-estate', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Browse properties</a>@endif</div>
        <x-saved-navigation current="properties" :total="$bookmarks->count()"/>
        @unless($browsingAvailable)<p class="notice">Property browsing is unavailable. You can still remove saved items.</p>@endunless
        <section class="form-stack mt-4"><h2>Saved properties</h2>
            <div class="property-result-grid">
                @forelse($bookmarks as $bookmark)
                    <div class="panel form-stack">
                        @if($property = $properties->get($bookmark->property_listing_id))<x-property-card :item="$property"/>@else<p>Property no longer available.</p>@endif
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/properties/'.$bookmark->property_listing_id) }}">@csrf @method('DELETE')<button class="button button-outline">Remove saved property</button></form>
                    </div>
                @empty<p class="field-note">No saved properties on this portal.</p>@endforelse
            </div>
        </section>
        <section class="form-stack mt-4"><h2>Saved searches</h2>
            <div class="seller-listing-grid">
                @forelse($searches as $search)
                    @php($filters = json_decode($search->filters, true) ?? [])
                    <article class="panel form-stack"><h3>{{ $search->name }}</h3><x-saved-filter-summary :filters="$filters" kind="properties" :places="$places"/>@if($browsingAvailable)<a class="button button-primary" href="/real-estate?{{ http_build_query($filters + (request()->attributes->get('site')->isNetwork() ? ['location' => ''] : [])) }}">Run search</a>@endif
                        <details><summary>Remove search</summary><form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/searches/'.$search->id) }}" class="mt-2">@csrf @method('DELETE')<button class="button button-outline">Confirm removal</button></form></details>
                    </article>
                @empty<p class="field-note">No saved searches on this portal.</p>@endforelse
            </div>
            <p class="field-note">Saved searches reuse filters. They do not send email or push alerts.</p>
        </section>
    </div>
</x-layouts.site>
