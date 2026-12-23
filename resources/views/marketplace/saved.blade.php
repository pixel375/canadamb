<x-layouts.site title="Saved listings">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>Saved listings</h1><p>Find active items you saved on this portal.</p></div><a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/marketplace', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Browse Marketplace</a></div>
        <x-saved-navigation current="listings" :total="$total"/>
        <x-saved-search-disclosure :filters="$filters" default-sort="recent">
        <form class="panel saved-search" method="get" action="/account/saved">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label>Search saved listings<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Title or description"></label>
            <label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $slug => $label)<option value="{{ $slug }}" @selected(($filters['category'] ?? '') === $slug)>{{ $label }}</option>@endforeach</select></label>
            @if(request()->attributes->get('site')->isNetwork())
                <label>Community<select name="location"><option value="">All communities</option>@foreach($places as $id => $name)<option value="{{ $id }}" @selected((int) ($filters['location'] ?? 0) === $id)>{{ $name }}</option>@endforeach</select></label>
            @endif
            <label>Sort by<select name="sort">@foreach(['recent' => 'Recently published', 'price-low' => 'Lowest price', 'price-high' => 'Highest price'] as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'recent') === $key)>{{ $label }}</option>@endforeach</select></label>
            <button class="button button-primary">Search</button>@if(collect($filters)->contains(fn ($value, $key) => filled($value) && ($key !== 'sort' || $value !== 'recent')))<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/saved') }}">Reset</a>@endif
        </form>
        </x-saved-search-disclosure>
        <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('listing', $items->total()) }} found</p>
        <div class="listing-grid">
            @forelse($items as $item)<div class="saved-listing-card"><x-listing-card :item="$item"/><form method="post" action="{{ \App\Support\LocationScope::detailUrl('/marketplace/'.$item->id.'/save') }}" class="mt-2">@csrf @method('DELETE')@foreach($filters as $key => $value)@if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<button class="button button-outline">Unsave listing</button></form></div>
            @empty<div class="panel market-results-empty"><span class="empty-icon"><x-icon name="tag" size="24"/></span><h3>{{ $total ? 'No saved listings match your search.' : 'You have no active saved listings here.' }}</h3><a class="button button-primary" href="{{ $total ? \App\Support\LocationScope::detailUrl('/account/saved') : \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/marketplace', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">{{ $total ? 'View all saved listings' : 'Browse Marketplace' }}</a></div>@endforelse
        </div>
        {{ $items->links() }}
    </div>
</x-layouts.site>
