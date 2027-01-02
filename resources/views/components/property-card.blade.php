@props(['item', 'distanceOrigin' => null, 'browseContext' => []])
@php
    $distance = \App\Support\CommunityRadius::label($distanceOrigin, $item->location);
    $url = \App\Support\LocationScope::detailUrl('/real-estate/'.$item->id, $browseContext);
    $fields = \App\Models\PropertyListing::detailFields($item->property_type, $item->transaction);
@endphp
<article class="property-result-card">
    <a href="{{ $url }}" aria-label="View {{ $item->title }}" class="property-result-image">
        @if($photo = $item->photos->first())
            <img src="/real-estate/{{ $item->id }}/photo/{{ $photo->id }}" alt="" loading="lazy" decoding="async">
        @else
            <x-icon name="house" size="34"/>
        @endif
    </a>
    <div class="property-result-body">
        <h3><a href="{{ $url }}">{{ $item->title }}</a></h3>
        <strong class="property-result-price">{{ $item->displayPrice() }}</strong>
        <p class="property-result-location">{{ $item->location->name }}@if($distance) · {{ $distance }}@endif</p>
        <p class="property-result-meta">
            {{ \App\Models\PropertyListing::TYPES[$item->property_type] }}
            @if(in_array('bedrooms', $fields, true) && $item->bedrooms !== null) · {{ $item->bedrooms }} bed @endif
            @if(in_array('bathrooms', $fields, true) && $item->bathrooms !== null) · {{ (float) $item->bathrooms }} bath @endif
            @if(in_array('floor_area', $fields, true) && $item->floor_area !== null) · {{ number_format($item->floor_area) }} sq ft @endif
            @if(in_array('acreage', $fields, true) && $item->acreage !== null) · {{ (float) $item->acreage }} acres @endif
        </p>
    </div>
</article>
