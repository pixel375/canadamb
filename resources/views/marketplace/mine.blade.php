<x-layouts.site title="My listings">
    @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== ''))
    @php($returnParams = $returnFilters ? ['return_filters' => $returnFilters] : [])
    @php($canSell = $items->contains(fn ($item) => $item->allowsSellerStatus('sold')))
    @php($canRenew = $items->contains(fn ($item) => $item->allowsSellerStatus('pending')))
    <div class="container page-shell">
        <div class="page-intro">
            <div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>My listings</h1></div>
            <div class="inline-actions"><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/saved') }}">Saved listings</a><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/marketplace/new', $returnParams) }}"><x-icon name="plus" size="18"/> Post a listing</a></div>
        </div>
        
        <?php $ownerFilterCount = collect($returnFilters)->filter(fn ($value, $field) => $field !== 'status' && ($field !== 'sort' || $value !== 'newest'))->count(); ?>
        <nav class="seller-status-grid owner-status-navigation" aria-label="Filter listings by status">
            @foreach(array_merge(['all'], $statuses) as $status)
                <?php $selected = ($filters['status'] ?? 'all') === $status; ?>
                <a class="seller-status-tile" href="{{ \App\Support\LocationScope::detailUrl('/account/listings', array_filter(array_replace($filters, ['status' => $status === 'all' ? null : $status]), fn ($value) => $value !== null && $value !== '')) }}" @if($selected) aria-current="page" @endif>
                    <strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong>
                    <span>{{ $status === 'all' ? 'All listings' : ucfirst($status) }}</span>
                </a>
            @endforeach
        </nav>
        @if($soonCount || ($filters['expiry'] ?? null) === 'soon')
            <div class="inline-actions owner-expiry-shortcut mb-3">
                <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/listings', array_filter(array_replace($filters, ['expiry' => 'soon', 'status' => null]), fn ($value) => $value !== null && $value !== '')) }}" @if(($filters['expiry'] ?? null) === 'soon' && empty($filters['status'])) aria-current="page" @endif>Expiring within 7 days ({{ $soonCount }})</a>
                @if(($filters['expiry'] ?? null) === 'soon')<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/listings', array_diff_key($returnFilters, ['expiry' => true])) }}">Clear expiry filter</a>@endif
            </div>
        @endif
        <details class="search-disclosure owner-search-disclosure" @if($errors->any() || $ownerFilterCount) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($ownerFilterCount)<small>({{ $ownerFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $ownerFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form method="get" action="/account/listings" class="panel form-stack">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <div class="form-grid">
                <label>Search my listings<input id="seller-listing-q" type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search your listings"></label>
                @if($places->isNotEmpty())<x-community-id-filter :places="$places" :selected="$filters['location'] ?? null" field="location" label="Community" empty-label="All my communities"/>@endif
                <label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $key => $name)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $name }}</option>@endforeach</select></label>
                <label>Sort by<select name="sort">@foreach(['newest' => 'Newest first', 'oldest' => 'Oldest first', 'price-low' => 'Lowest price', 'price-high' => 'Highest price', 'expiry' => 'Earliest expiry'] as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>@endforeach</select></label>
                <x-more-filters :expand-active="true" :filters="$filters" :fields="['expiry', 'reference']">
                    <label>Publication period<select name="expiry"><option value="">Any publication period</option><option value="soon" @selected(($filters['expiry'] ?? '') === 'soon')>Expires within 7 days</option><option value="ended" @selected(($filters['expiry'] ?? '') === 'ended')>Publication ended</option></select></label>
                <label>Listing reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
                </x-more-filters>
            </div>
            <div class="inline-actions"><button class="button button-primary"><x-icon name="search" size="16"/> Search</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/listings') }}">Clear filters</a></div>
        </form>
        </details>
        <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('listing', $items->total()) }} found</p>
        @if($canSell || $canRenew)
            <details class="panel form-stack mb-4"><summary>Manage selected listings</summary>
                <form method="post" id="listing-batch-status" data-review-selection data-selection-limit="10" data-listing-batch action="{{ \App\Support\LocationScope::detailUrl('/account/listings/batch-status') }}" class="form-stack mt-3">@csrf
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                    <p class="field-note">Select up to ten listings below. All must be eligible for the same action; renewal returns them to moderation for another 7 days.</p>
                    <label>Action<select name="status">@if($canSell)<option value="sold">Mark active listings sold</option>@endif @if($canRenew)<option value="pending">Renew expired listings for 7 days</option>@endif</select></label>
                    <x-review-selection-status/>
                    <label class="checkbox-line"><input type="checkbox" name="confirm_batch" value="1" required> Confirm changes to selected listings</label>
                    <button class="button button-outline" data-listing-batch-submit>Apply to selected listings</button>
                </form>
            </details>
        @endif
        <div class="member-listing-manager seller-listing-grid">
            @forelse($items as $item)
                @php($sellerStatus = $item->sellerStatus($asOf))
                <article class="panel seller-listing-card" aria-labelledby="listing-title-{{ $item->id }}">
                    <div class="seller-listing-top">
                        <div class="seller-listing-thumbnail">
                            @if($photo = $item->media->first())
                                <img src="/marketplace/{{ $item->id }}/thumbnail/{{ $photo->id }}" alt="" loading="lazy">
                            @else
                                <x-icon name="photo" size="25"/>
                            @endif
                        </div>
                        <div class="member-listing-info">
                            <span class="member-listing-status" data-status="{{ $sellerStatus }}">{{ ucfirst($sellerStatus) }}</span>
                            <h2 id="listing-title-{{ $item->id }}">{{ $item->title }}</h2>
                            <p>{{ $item->location->name }} · {{ $item->priceLabel() }}<br><small>{{ $item->categoryRecord?->name }} · #{{ $item->id }}</small></p>
                        </div>
                    </div>
                    <p class="seller-lifecycle-note" id="listing-status-{{ $item->id }}">
                        @switch($sellerStatus)
                            @case('active')
                                @if($item->expires_at?->isFuture()) Visible to buyers · Expires {{ $item->expires_at->format('M j, Y') }}
                                @else Publication period ended. Renew for 7 days after review. @endif
                                @break
                            @case('pending') Awaiting moderator approval. Your listing is not public yet. @break
                            @case('expired') @if($item->expires_at === null) Publication deadline missing. @endif No longer public. Renew after review. @break
                            @case('rejected') Not approved. Edit the listing before submitting it again. @break
                            @case('sold') Marked sold. No longer visible in Marketplace. @break
                        @endswitch
                    </p>
                    <div class="inline-actions seller-listing-actions">
                        <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id.'/history', $returnParams) }}">Status history</a>
                        @if(in_array($sellerStatus, ['sold','expired','rejected'], true))<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id.'/duplicate', $returnParams) }}">Create similar listing</a>@endif
                        @if($item->status === 'active' && $item->expires_at?->isFuture())
                            <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/marketplace/'.$item->id) }}">View listing</a>
                        @endif
                        @if(in_array($item->status, ['pending','active','expired','rejected'], true))
                            <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id.'/edit', $returnParams) }}">Edit</a>
                        @endif
                        @if($item->allowsSellerStatus('sold') || $item->allowsSellerStatus('pending'))
                            <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id.'/status') }}">@csrf @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach<input type="hidden" name="version" value="{{ $item->reviewVersion() }}">
                                @if($item->allowsSellerStatus('sold'))<button class="button button-outline" name="status" value="sold">Mark sold</button>@else<button class="button button-primary" name="status" value="pending">Renew for 7 days</button>@endif
                            </form>
                        @endif
                    </div>
                    @if($item->allowsSellerStatus('sold') || $item->allowsSellerStatus('pending'))
                        <label class="checkbox-line"><input form="listing-batch-status" type="checkbox" name="listings[]" data-listing-batch-action="{{ $item->allowsSellerStatus('sold') ? 'sold' : 'pending' }}" value="{{ $item->id }}" aria-describedby="listing-title-{{ $item->id }} listing-status-{{ $item->id }}"> {{ $item->allowsSellerStatus('sold') ? 'Select to mark sold' : 'Select for renewal' }}</label>
                        <input form="listing-batch-status" type="hidden" name="versions[{{ $item->id }}]" value="{{ $item->reviewVersion() }}">
                    @endif
                    <details class="seller-remove-listing">
                        <summary>Remove listing</summary>
                        <p class="field-note">This removes the listing from your dashboard and Marketplace. It cannot be restored here. Moderation records may be retained.</p>
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/listings/'.$item->id.'/status') }}">@csrf @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach<input type="hidden" name="version" value="{{ $item->reviewVersion() }}"><button class="button button-outline" name="status" value="removed" aria-describedby="listing-title-{{ $item->id }}">Confirm removal</button></form>
                    </details>
                </article>
            @empty
                <div class="panel market-results-empty"><span class="empty-icon"><x-icon name="marketplace" size="24"/></span>
                    @if(array_filter($filters, fn ($value) => $value !== null && $value !== ''))
                        <h3>No listings match these filters.</h3><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/listings') }}">View all my listings</a>
                    @else
                        <h3>You have no listings on this portal.</h3><p>Post your first item to reach local buyers.</p><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/marketplace/new', $returnParams) }}">Post a listing</a>
                    @endif
                </div>
            @endforelse
        </div>
        {{ $items->links() }}
    </div>
</x-layouts.site>
