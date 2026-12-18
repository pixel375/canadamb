@props(['item', 'distanceOrigin' => null, 'browseContext' => []])
@php($distance = \App\Support\CommunityRadius::label($distanceOrigin, $item->location))
<article class="property-result-card">
    <a href="{{ \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id, $browseContext) }}" aria-label="View {{ $item->title }}" class="property-result-image">
        @if($item->photos->isNotEmpty())
            <img src="/real-estate/{{ $item->id }}/photo/{{ $item->photos->first()->id }}" alt="" loading="lazy" decoding="async">
        @else
            <x-icon name="house" size="43"/>
        @endif
    </a>
    <div class="property-result-body">
        <p class="section-label">{{ $item->transaction === 'rent' ? 'For rent' : 'For sale' }} · {{ $item->location->name }}@if($distance) · {{ $distance }}@endif</p>
        <h3><a href="{{ \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id, $browseContext) }}">{{ $item->title }}</a></h3>
        <strong class="property-result-price">${{ number_format($item->price_cents / 100, $item->price_cents % 100 === 0 ? 0 : 2) }}{{ $item->transaction === 'rent' ? ' / month' : '' }}</strong>
        <p class="property-result-meta">
            {{ \App\Models\PropertyListing::TYPES[$item->property_type] }}
            {{ $item->bedrooms === null ? '' : ' · '.$item->bedrooms.' bed' }}
            {{ $item->bathrooms === null ? '' : ' · '.$item->bathrooms.' bath' }}
            @if($item->floor_area !== null) · {{ number_format($item->floor_area) }} sq ft @endif
            @if($item->acreage !== null) · {{ $item->acreage }} acres @endif
        </p>
        @if($item->brokerage_name)<p class="field-note">Brokerage: {{ $item->brokerage_name }}</p>@endif
    </div>
</article>
