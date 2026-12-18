<x-layouts.site :title="$member->name.' | Member profile'">
    <div class="container page-shell">
        <div class="page-intro member-profile-heading">
            <div class="member-profile-identity"><span class="member-profile-avatar">@if($hasAvatar)<img src="/users/{{ $member->id }}/avatar" alt="" width="68" height="68" decoding="async">@else<x-icon name="person" size="30"/>@endif</span><div><p class="section-label">CanadaMB member</p><h1>{{ $member->name }}</h1>
                <p>Member since <time datetime="{{ $member->created_at->toDateString() }}">{{ $member->created_at->format('F Y') }}</time></p>
                @if($signupLocation)<p><x-icon name="pin" size="16"/> {{ $signupLocation }}, Manitoba <small class="field-note">Signup community</small></p>@endif
                @if($biography)<p class="prose-text">{{ $biography }}</p>@endif
            </div></div>
            @if(!$isOwn && auth()->user()?->hasVerifiedEmail() && \App\Support\DirectMessaging::enabled())
            <div class="inline-actions mb-3">
                @if(\App\Support\DirectMessaging::allows(auth()->user(), $member, 'member'))<a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/messages/member/'.$member->id.'/member') }}">Message member</a>@endif
                @if(\App\Support\DirectMessaging::allows(auth()->user(), $member, 'official'))<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/messages/member/'.$member->id.'/official') }}">Start official conversation</a>@endif
            </div>
        @endif
        @if($isOwn)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Edit my profile</a>@else<x-content-report-link type="profile" :target="$member->id"/>@endif
        </div>
        @if($isOwn)
            @unless($member->hasVerifiedEmail())
                <section class="panel account-verification-notice"><x-icon name="shield" size="24"/><div><h2>Verify your email to get started</h2><p>{{ config('network.prelaunch') ? 'During prelaunch, your testing administrator verifies your account.' : 'Complete email verification to post listings, join discussions and send messages.' }}</p><a class="button button-primary" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/email/verify') }}">Check verification</a></div></section>
            @endunless
            <x-account-shortcuts/>
            <details class="panel account-private-details">
                <summary>Private account details</summary>
                <p class="mt-2">{{ $member->email }} (private)</p>
                <a class="text-link mt-2" href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Manage account settings</a>
            </details>
        @endif
        @php($profileSections = array_filter([
            'member-agent-heading' => $agentCard ? 'Agent credentials' : null,
            'member-properties-heading' => $activeProperties && $activeProperties->isNotEmpty() ? 'Browse properties' : null,
            'member-sold-heading' => $soldProperties && $soldProperties->isNotEmpty() ? 'Sold portfolio' : null,
            'member-businesses-heading' => $businesses && $businesses->isNotEmpty() ? 'Business profiles' : null,
            'member-listings-heading' => $marketEnabled ? 'Browse listings' : null,
            'member-discussions-heading' => $discussions && $discussions->isNotEmpty() ? 'Browse discussions' : null,
        ]))
        @if(count($profileSections) > 1)<x-section-links label="Visible profile sections" :links="$profileSections"/>@endif
        @if($agentCard)
            <section class="panel form-stack" aria-label="Verified real estate agent">
                <h2 id="member-agent-heading" tabindex="-1" data-section-link-target><x-icon name="check" size="18"/> Verified real estate agent</h2>
                <strong>{{ $agentCard['name'] }}</strong>
                <p>{{ $agentCard['designation'] }} · {{ $agentCard['brokerage'] }}</p>
                @if($isOwn)<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/agent-profile') }}">Manage agent profile</a>@endif
            </section>
        @endif
        @if($activeProperties && $activeProperties->isNotEmpty())
            <section class="homepage-section" aria-labelledby="member-properties-heading">
                <div class="section-heading"><h2 id="member-properties-heading" tabindex="-1" data-section-link-target>Available properties</h2></div>
                <div class="property-result-grid">@foreach($activeProperties as $item)<x-property-card :item="$item"/>@endforeach</div>
                {{ $activeProperties->fragment('member-properties-heading')->links() }}
            </section>
        @endif
        @if($soldProperties && $soldProperties->isNotEmpty())
            <section class="homepage-section" aria-labelledby="member-sold-heading">
                <div class="section-heading"><h2 id="member-sold-heading" tabindex="-1" data-section-link-target>Sold properties</h2></div>
                <div class="panel">
                    @foreach($soldProperties as $sold)<article class="item-row"><div><h3>{{ \App\Models\PropertyListing::TYPES[$sold->property_type] }} · {{ $sold->community }}</h3><p>Agent-reported sold · {{ \Illuminate\Support\Carbon::parse($sold->sold_at)->format('M j, Y') }}</p></div></article>@endforeach
                    {{ $soldProperties->fragment('member-sold-heading')->links() }}
                </div>
            </section>
        @endif
        @if($businesses && $businesses->isNotEmpty())
            <section class="homepage-section" aria-labelledby="member-businesses-heading">
                <div class="section-heading"><h2 id="member-businesses-heading" tabindex="-1" data-section-link-target>Verified business profiles</h2></div>
                <div class="panel">
                    @foreach($businesses as $business)<article class="item-row"><div><h3><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug) }}">{{ $business->name }}</a></h3><p>Verified owner</p></div></article>@endforeach
                    {{ $businesses->fragment('member-businesses-heading')->links() }}
                </div>
            </section>
        @endif
        @if($marketEnabled)
        <section class="homepage-section" id="member-listings" aria-labelledby="member-listings-heading">
            <div class="section-heading"><h2 id="member-listings-heading" tabindex="-1" data-section-link-target>Public Marketplace listings</h2><span class="field-note">{{ $listingCount }} active {{ \Illuminate\Support\Str::plural('listing', $listingCount) }} {{ $networkInventory ? 'across Manitoba' : 'in this community' }}</span></div>
            @if($listingCount || array_filter($filters, fn ($value) => $value !== null && $value !== ''))
                <x-saved-search-disclosure :filters="$filters" default-sort="recent">
                <form method="get" action="{{ $isOwn ? '/account/profile' : '/users/'.$member->id }}#member-listings" class="panel filter-bar mb-3">
                    @foreach(\App\Support\LocationScope::detailParams() as $key => $value)
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endforeach
                    <label>Search listings<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
                    <label>Category<select name="category"><option value="">All categories</option>@foreach($categories as $slug => $label)<option value="{{ $slug }}" @selected(($filters['category'] ?? '') === $slug)>{{ $label }}</option>@endforeach
                        @if(isset($filters['category']) && !$categories->has($filters['category']))<option value="{{ $filters['category'] }}" selected>Selected category (no active listings)</option>@endif
                    </select></label>
                    @if($networkInventory)
                        <label>Listing community<select name="inventory_location"><option value="">All Manitoba communities</option>@foreach($inventoryLocations as $slug => $label)<option value="{{ $slug }}" @selected(($filters['inventory_location'] ?? '') === $slug)>{{ $label }}</option>@endforeach
                            @if(isset($filters['inventory_location']) && !$inventoryLocations->has($filters['inventory_location']))<option value="{{ $filters['inventory_location'] }}" selected>Selected community (no active listings)</option>@endif
                        </select></label>
                    @endif
                    <label>Sort<select name="sort"><option value="recent" @selected(($filters['sort'] ?? 'recent') === 'recent')>Newest</option><option value="price-low" @selected(($filters['sort'] ?? '') === 'price-low')>Price: low to high</option><option value="price-high" @selected(($filters['sort'] ?? '') === 'price-high')>Price: high to low</option></select></label>
                <x-more-filters :filters="$filters" :fields="['condition', 'min_price', 'max_price']" :expand-active="true">
                    <label>Condition<select name="condition"><option value="">Any condition</option>@foreach(\App\Support\Marketplace::CONDITIONS as $key => $label)<option value="{{ $key }}" @selected(($filters['condition'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
                    <label>Minimum price (CAD)<input type="number" name="min_price" min="0" max="9999999.99" step="0.01" value="{{ $filters['min_price'] ?? '' }}"></label>
                    <label>Maximum price (CAD)<input type="number" name="max_price" min="0" max="9999999.99" step="0.01" value="{{ $filters['max_price'] ?? '' }}"></label>
                </x-more-filters>
                    <div class="inline-actions"><button class="button button-primary">Filter listings</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl($isOwn ? '/account/profile' : '/users/'.$member->id, [], '#member-listings') }}">Reset</a></div>
                </form>
                </x-saved-search-disclosure>
                @php
                    $filterLabels = [
                        'q' => isset($filters['q']) ? 'Search: '.$filters['q'] : null,
                        'category' => isset($filters['category']) ? 'Category: '.($categories->get($filters['category']) ?? 'Selected category') : null,
                        'inventory_location' => $networkInventory && isset($filters['inventory_location']) ? 'Community: '.($inventoryLocations->get($filters['inventory_location']) ?? 'Selected community') : null,
                        'condition' => isset($filters['condition']) ? 'Condition: '.\App\Support\Marketplace::CONDITIONS[$filters['condition']] : null,
                        'min_price' => isset($filters['min_price']) ? 'Minimum price: $'.$filters['min_price'] : null,
                        'max_price' => isset($filters['max_price']) ? 'Maximum price: $'.$filters['max_price'] : null,
                        'sort' => match($filters['sort'] ?? 'recent') { 'price-low' => 'Sort: Price low to high', 'price-high' => 'Sort: Price high to low', default => null },
                    ];
                @endphp
                <x-query-filter-chips :path="$isOwn ? '/account/profile' : '/users/'.$member->id" :filters="$filters" :labels="$filterLabels" fragment="#member-listings"/>
                <p class="field-note">{{ $listings->total() }} matching {{ \Illuminate\Support\Str::plural('listing', $listings->total()) }}</p>
            @endif
            @if($listings->isNotEmpty())
                <div class="listing-grid">
                    @foreach($listings as $item)<x-listing-card :item="$item"/>@endforeach
                </div>
            @else
                <div class="panel"><p>{{ $listingCount ? 'No public listings match these filters.' : 'No publicly visible listings from this member in this community.' }}</p></div>
            @endif
            {{ $listings->fragment('member-listings')->links() }}
        </section>
        @endif
        @if($discussions && $discussions->isNotEmpty())
            <section class="homepage-section" aria-labelledby="member-discussions-heading">
                <div class="section-heading"><h2 id="member-discussions-heading" tabindex="-1" data-section-link-target>Discussion posts</h2></div>
                <div class="panel">
                    @foreach($discussions as $thread)<article class="item-row"><div><h3><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$thread->id) }}">{{ $thread->title }}</a></h3><p>{{ $thread->location->name }} · {{ $thread->created_at->format('M j, Y') }}</p></div></article>@endforeach
                    {{ $discussions->fragment('member-discussions-heading')->links() }}
                </div>
            </section>
        @endif
    </div>
</x-layouts.site>
