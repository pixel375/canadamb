@php
    $value = fn ($field, $format) => $item->{$field} === null ? null : $format($item->{$field});
    $details = array_intersect_key([
        'bedrooms' => ['Bedrooms', $item->bedrooms],
        'bathrooms' => ['Bathrooms', $value('bathrooms', fn ($number) => (float) $number)],
        'floor_area' => ['Floor area', $value('floor_area', fn ($number) => number_format($number).' sq ft')],
        'acreage' => ['Lot size', $value('acreage', fn ($number) => (float) $number.' acres')],
        'year_built' => ['Year built', $item->year_built],
        'available_on' => ['Available', $item->available_on?->format('M j, Y')],
        'pets_allowed' => ['Pets', $value('pets_allowed', fn ($allowed) => $allowed ? 'Allowed' : 'Restricted')],
    ], array_flip(\App\Models\PropertyListing::detailFields($item->property_type, $item->transaction)));
    $site = request()->attributes->get('site');
@endphp
<x-layouts.site :seo-title-override="$item->title.($item->transaction === 'rent' ? ' for rent in ' : ' for sale in ').$item->location->name.' MB | CanadaMB Real Estate'" :title="$item->title" :description="\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($item->description), 155)" :canonical="$canonical" :structured-data="$structuredData" share-kind="real-estate" :share-id="$item->id" :share-alt="$item->title">
    <div class="container page-shell property-private-detail">
        <x-browse-return :url="$browseReturn"/>
        @if(!$browseReturn)
            <a class="text-link mb-4" href="{{ \App\Support\LocationScope::browseUrl($site, '/real-estate', \App\Support\LocationScope::currentBrowsing($site)) }}">Real Estate listings</a>
        @endif
        <article class="panel property-detail">
            @if($item->photos->isNotEmpty())
                <x-property-gallery :photos="$item->photos" :title="$item->title" :base="'/real-estate/'.$item->id.'/photo'"/>
            @endif
            <header class="property-detail-header">
                <p class="section-label">{{ $item->transaction === 'rent' ? 'For rent' : 'For sale' }} · {{ $item->location->name }}, Manitoba</p>
                <h1>{{ $item->title }}</h1>
                <p class="property-result-price">{{ $item->displayPrice() }}</p>
            </header>
            <p class="prose-text">{{ $item->description }}</p>

            <section class="property-details" aria-labelledby="property-details-heading">
                <h2 id="property-details-heading">Details</h2>
                <dl class="job-detail-facts">
                    <div><dt>Property type</dt><dd>{{ \App\Models\PropertyListing::TYPES[$item->property_type] }}</dd></div>
                    @foreach($details as [$label, $detail])
                        @if($detail !== null)<div><dt>{{ $label }}</dt><dd>{{ $detail }}</dd></div>@endif
                    @endforeach
                </dl>
            </section>

            <div class="property-advertiser">
                <h2>Listed by</h2>
                @if($agentCard)
                    <p><strong>{{ $agentCard['name'] }}</strong> · {{ $agentCard['designation'] }} · {{ $agentCard['brokerage'] }}</p>
                    @if(\App\Support\MemberProfiles::enabled())<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/users/'.$item->agent_member_id) }}">View agent profile</a>@endif
                @else
                    <p>{{ $item->brokerage_name ?: \App\Models\PropertyListing::SELLERS[$item->seller_type] }}</p>
                @endif
            </div>
            <div class="inline-actions property-detail-actions">
                @if($canInquire)
                    <a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id.'/message') }}">Message advertiser</a>
                @endif
                @if($canSave)
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/properties/'.$item->id, $browseContext) }}">@csrf @if($saved) @method('DELETE') @endif
                        <input type="hidden" name="return_to" value="property">
                        <button class="button button-outline" type="submit" aria-pressed="{{ $saved ? 'true' : 'false' }}">{{ $saved ? 'Remove saved property' : 'Save property' }}</button>
                    </form>
                @endif
                @if($canManage)
                    <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/properties/'.$item->id) }}">Manage property</a>
                @endif
                <x-content-share :url="$canonical"/>
            </div>
            <section id="property-safety" class="property-safety" aria-label="Property safety">
                <p>Verify the property and the advertiser’s authority before sending money or documents.</p>
                @if($canReport)
                    <a class="text-link" href="/account/report/property/{{ $item->id }}">Report a property concern</a>
                @else
                    <a class="text-link" href="/contact?topic=safety">Contact support</a>
                @endif
            </section>
        </article>
        @if($related->isNotEmpty())
            <section class="mt-4" aria-labelledby="property-related">
                <h2 id="property-related">Similar properties nearby</h2>
                <div class="property-result-grid">@foreach($related as $suggestion)<x-property-card :item="$suggestion" :browse-context="$browseContext"/>@endforeach</div>
            </section>
        @endif
    </div>
</x-layouts.site>
