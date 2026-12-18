<x-layouts.site :title="$item->title.' | Real Estate in '.$item->location->name" :description="\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($item->description), 155)" :canonical="$canonical">
    <div class="container page-shell property-private-detail">
        <x-browse-return :url="$browseReturn"/>
        <a class="text-link mb-4" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/real-estate', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Real Estate listings</a>
        <x-section-links label="Property listing sections" :links="array_filter(['property-overview' => 'Overview', 'property-photos' => ($item->photos->isNotEmpty() ? 'View photos' : null), 'property-description' => 'Property details', 'property-safety' => 'Safety tips', 'property-related' => ($related->isNotEmpty() ? 'Nearby properties' : null)])"/>
        <article class="panel">
            <p class="section-label">{{ $item->transaction === 'rent' ? 'For rent' : 'For sale' }} · {{ $item->location->name }}, Manitoba</p>
            <h1 id="property-overview" tabindex="-1" data-section-link-target>{{ $item->title }}</h1>
            <p class="property-result-price">${{ number_format($item->price_cents / 100, $item->price_cents % 100 === 0 ? 0 : 2) }}{{ $item->transaction === 'rent' ? ' / month' : '' }}</p>
            <div class="property-detail-meta">
                <span>{{ \App\Models\PropertyListing::TYPES[$item->property_type] }}</span>
                @if($item->bedrooms !== null)<span>{{ $item->bedrooms }} bedrooms</span>@endif
                @if($item->bathrooms !== null)<span>{{ $item->bathrooms }} bathrooms</span>@endif
                @if($item->floor_area !== null)<span>{{ number_format($item->floor_area) }} sq ft</span>@endif
                @if($item->acreage !== null)<span>{{ $item->acreage }} acres</span>@endif
            </div>
            <div class="detail-quick-actions inline-actions">
                @if($agentCard || $item->brokerage_name || $soldVersion || (auth()->check() && ($canInquire || $canSave)))<a class="button button-primary" href="#property-advertiser">Advertiser and contact</a>@endif
                <x-content-share :url="$canonical"/>
            </div>
            @if($item->photos->isNotEmpty())<div id="property-photos" tabindex="-1" data-section-link-target><x-property-gallery :photos="$item->photos" :title="$item->title" :base="'/real-estate/'.$item->id.'/photo'"/></div>@else<div class="listing-detail-no-photo"><x-icon name="photo" size="32"/><span>No photos provided</span></div>@endif
            <h2 id="property-description" tabindex="-1" data-section-link-target>About this property</h2>
            <p class="prose-text">{{ $item->description }}</p>
            @if($item->pets_allowed !== null && $item->transaction === 'rent')<p>Pets: {{ $item->pets_allowed ? 'Allowed' : 'Restricted' }}.</p>@endif
            @if($item->year_built)<p>Built in {{ $item->year_built }}.</p>@endif
            @if($item->available_on)<p>Available from {{ $item->available_on->format('M j, Y') }}.</p>@endif
            @if($agentCard || $item->brokerage_name || $soldVersion || (auth()->check() && ($canInquire || $canSave)))<div class="form-stack mt-4" id="property-advertiser" tabindex="-1" data-section-link-target>
            @if($agentCard)
                <section class="panel form-stack" aria-label="Verified real estate agent">
                    <h2>Listed by</h2>
                    <strong>{{ $agentCard['name'] }} <x-icon name="check" size="18"/></strong>
                    <p>{{ $agentCard['designation'] }} · {{ $agentCard['brokerage'] }}</p>
                    @if(\App\Support\MemberProfiles::enabled())<a class="text-link" href="/users/{{ $item->agent_member_id }}">View agent profile</a>@endif
                </section>
            @elseif($item->brokerage_name)<p><strong>Brokerage:</strong> {{ $item->brokerage_name }}</p>@endif
            @if($soldVersion)
                <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/properties/'.$item->id.'/sold') }}">@csrf
                    <input type="hidden" name="version" value="{{ $soldVersion }}">
                    <label class="checkbox-line"><input type="checkbox" name="confirm_sold" value="1" required> I confirm this property has sold.</label>
                    <label class="checkbox-line"><input type="checkbox" name="show_sold" value="1"> I have authority to show the property type, community and reported sold date on my profile.</label>
                    <button class="button button-outline">Mark sold</button>
                </form>
            @endif
            @auth
                @if($canInquire)
                    <a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id.'/message') }}">Message advertiser</a>
                @endif
                @if($canSave)
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/properties/'.$item->id, $browseContext) }}">@csrf @if($saved) @method('DELETE') @endif
                        <input type="hidden" name="return_to" value="property">
                        <button class="button button-outline" type="submit" aria-pressed="{{ $saved ? 'true' : 'false' }}">{{ $saved ? 'Remove saved property' : 'Save property' }}</button>
                    </form>
                    @if($saved)<p class="field-note">Saved to your account. <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties') }}">View saved properties</a></p>@endif
                @endif
            @endauth
            </div>@endif
            <p class="field-note">Location: {{ $item->location->name }}, Manitoba. Exact addresses and legal descriptions are not displayed.</p>
        </article>
        <section class="panel mt-4 form-stack"><h2 id="property-safety" tabindex="-1" data-section-link-target>Stay safe</h2><p>Confirm the advertiser's authority independently. Do not send deposits or personal documents before verifying the property and the recipient.</p>@if($canReport)
                <a class="text-link" href="/account/report/property/{{ $item->id }}">Report a property concern</a>
            @else
                <a class="text-link" href="/contact?topic=safety">Contact support about a property</a>
            @endif</section>
        @if($related->isNotEmpty())<section class="mt-4"><h2 id="property-related" tabindex="-1" data-section-link-target>Similar properties nearby</h2><div class="property-result-grid">@foreach($related as $suggestion)<x-property-card :item="$suggestion" :browse-context="$browseContext"/>@endforeach</div></section>@endif
    </div>
</x-layouts.site>
