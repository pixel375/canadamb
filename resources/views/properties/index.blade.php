<x-layouts.site title="Private property drafts">
    @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== ''))
    @php($returnParams = $returnFilters ? ['return_filters' => $returnFilters] : [])
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>Private property drafts</h1><p>Prepare and manage your property information for internal review.</p></div><div class="inline-actions"><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/properties/history', $returnParams) }}">Archived history</a><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/properties/new', $returnParams) }}"><x-icon name="plus" size="17"/> New property draft</a></div></div>
        <div class="property-private-notice"><strong>Private workspace</strong><p>Drafts, submitted properties and reviewed properties are not public advertisements. Review does not authorize publication.</p></div>
        
        <?php $ownerFilterCount = collect($returnFilters)->filter(fn ($value, $field) => ! in_array($field, ['sort', 'status'], true))->count(); ?>
        <nav class="seller-status-grid owner-status-navigation property-owner-status" aria-label="Filter property drafts">
            @foreach(array_merge(['all'], $statuses) as $status)
                <?php $params = array_filter(array_diff_key($filters, ['status' => true]) + ['status' => $status === 'all' ? null : $status], fn ($value) => $value !== null && $value !== ''); ?>
                <a class="seller-status-tile" href="{{ \App\Support\LocationScope::detailUrl('/account/properties', $params) }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif><strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ ucfirst(str_replace('_', ' ', $status)) }}</span></a>
            @endforeach
        </nav>
        <details class="search-disclosure owner-search-disclosure" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($ownerFilterCount)<small>({{ $ownerFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $ownerFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form method="get" action="/account/properties" class="panel filter-bar">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <label>Search drafts<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Title or description"></label>
            <label>Transaction<select name="transaction"><option value="">All transactions</option><option value="sale" @selected(($filters['transaction'] ?? '') === 'sale')>For sale</option><option value="rent" @selected(($filters['transaction'] ?? '') === 'rent')>For rent</option></select></label>
            <label>Property type<select name="property_type"><option value="">All property types</option>@foreach(\App\Models\PropertyListing::TYPES as $id => $label)<option value="{{ $id }}" @selected(($filters['property_type'] ?? null) === $id)>{{ $label }}</option>@endforeach</select></label>
            @if(request()->attributes->get('site')->isNetwork())
                <x-community-id-filter :places="$places" :selected="$filters['location'] ?? null" field="location" label="Community" empty-label="All communities"/>
            @endif
            <label>Minimum price (CAD)<input name="min_price" type="number" min="0" max="1000000000" step="0.01" value="{{ $filters['min_price'] ?? '' }}"></label>
            <label>Maximum price (CAD)<input name="max_price" type="number" min="0" max="1000000000" step="0.01" value="{{ $filters['max_price'] ?? '' }}"></label>
            @if($filters['sort'] ?? null)<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
            <label>Property reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            <div class="inline-actions"><button class="button button-primary">Filter drafts</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/properties') }}">Reset</a></div>
        </form>
        </details>
        <div class="browse-results-tools">
            <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('draft', $items->total()) }} found</p>
            <x-browse-results-sort path="/account/properties" :filters="$filters + \App\Support\LocationScope::detailParams()" :options="['recent' => 'Recently updated', 'price-low' => 'Price low to high', 'price-high' => 'Price high to low']"/>
        </div>
        @if($items->contains(fn ($item) => in_array($item->status, ['submitted', 'reviewed'], true)))
            <details class="panel form-stack mb-4"><summary>Return selected properties to draft</summary>
                <form id="property-batch-withdraw" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/properties/withdraw-selected') }}" class="form-stack mt-3">@csrf
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                    <p class="field-note">Select up to ten submitted or reviewed properties. Their private review status is reset; photos and property details are preserved.</p>
                    <label class="checkbox-line"><input type="checkbox" name="confirm_withdraw" value="1" required> Confirm returning selected properties to draft</label>
                    <button class="button button-outline">Return selected properties</button>
                </form>
            </details>
        @endif
        @if($items->contains(fn ($item) => in_array($item->status, ['draft', 'changes_requested'], true)))
            <details class="panel form-stack mb-4" @if($errors->has('turnstile')) open @endif><summary>Submit selected properties for review</summary>
                <form id="property-batch-submit" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/properties/submit-selected') }}" class="form-stack mt-3">@csrf
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                    <p class="field-note">Choose up to ten prepared drafts below. Only select properties for which you have the same advertising authority. Review remains private and does not authorize publication.</p>
                    <label>Your capacity for every selected property<select name="authorization_capacity" required><option value="">Select your authority</option><option value="owner" @selected(old('authorization_capacity') === 'owner')>I own every selected property</option><option value="authorized-agent" @selected(old('authorization_capacity') === 'authorized-agent')>I have each owner's authorization</option></select></label>
                    <label class="checkbox-line"><input type="checkbox" name="advertising_consent" value="1" @checked(old('advertising_consent') === '1') required> I confirm I have authority to submit every selected property for private review, and understand that public advertising requires separate consent verification and approval.</label>
                    <x-turnstile action="property-submit" />
                    <button class="button button-primary">Submit selected for private review</button>
                </form>
            </details>
        @endif
        <section class="seller-listing-grid">
            @forelse($items as $item)
                <article class="panel seller-listing-card" aria-labelledby="property-title-{{ $item->id }}">
                    <div class="seller-listing-top"><div class="seller-listing-thumbnail">@if($photo = $item->photos->first())<img src="/account/properties/{{ $item->id }}/media/{{ $photo->id }}" alt="" loading="lazy">@else<x-icon name="house" size="28"/>@endif</div><div class="member-listing-info"><span class="member-listing-status" data-status="{{ $item->status }}">{{ ucfirst(str_replace('_', ' ', $item->status)) }}</span><h2 id="property-title-{{ $item->id }}">{{ $item->title }}</h2><p>{{ $item->location->name }} · {{ \App\Models\PropertyListing::TYPES[$item->property_type] }} · Reference #{{ $item->id }}</p><p>CAD {{ number_format($item->price_cents / 100, 2) }}{{ $item->transaction === 'rent' ? ' / month' : '' }}</p></div></div>
                    <p class="seller-lifecycle-note">{{ match($item->status) { 'draft' => 'Not submitted. Edit and complete the authority declaration when ready.', 'submitted' => 'Waiting for private review.', 'changes_requested' => 'The reviewer has requested changes.', 'reviewed' => 'Private review completed. Not authorized for publication.', 'published' => 'Publication record created. Expiry and current eligibility determine visibility.', 'withdrawn' => 'Advertisement withdrawn from public view.', 'sold' => 'Property reported sold.', default => 'Private property record.' } }}</p>
                    @if($item->status === 'published' && ($expiry = $publicationDates->get($item->id)))
                        <p class="field-note">{{ \Illuminate\Support\Carbon::parse($expiry)->isPast() ? 'Expired on' : 'Expires' }} {{ \Illuminate\Support\Carbon::parse($expiry)->format('M j, Y') }}</p>
                    @endif
                    @if(in_array($item->status, ['submitted', 'reviewed'], true))
                        <label class="checkbox-line"><input form="property-batch-withdraw" type="checkbox" name="properties[]" value="{{ $item->id }}" aria-describedby="property-title-{{ $item->id }}"> Select to return to draft</label>
                        <input form="property-batch-withdraw" type="hidden" name="versions[{{ $item->id }}]" value="{{ $item->contentVersion() }}">
                    @endif
                    @if(in_array($item->status, ['draft', 'changes_requested'], true))
                        <label class="checkbox-line"><input form="property-batch-submit" type="checkbox" name="properties[]" value="{{ $item->id }}" @checked(in_array((string) $item->id, (array) old('properties', []), true)) aria-describedby="property-title-{{ $item->id }}"> Select for private review</label>
                        <input form="property-batch-submit" type="hidden" name="versions[{{ $item->id }}]" value="{{ $item->contentVersion() }}">
                    @endif
                    <div class="inline-actions seller-listing-actions"><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/properties/'.$item->id, $returnParams) }}">Open draft</a><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/properties/'.$item->id.'/duplicate', $returnParams) }}">Create similar draft</a>@if(in_array($item->status, ['draft','changes_requested'], true))<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/properties/'.$item->id.'/edit', $returnParams) }}">Edit draft</a>@endif</div>
                </article>
            @empty<div class="panel market-results-empty"><x-icon name="house" size="30"/><h2>No draft property listings match these filters.</h2><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/properties') }}">View all drafts</a></div>@endforelse
        </section>
        {{ $items->links() }}
    </div>
</x-layouts.site>
