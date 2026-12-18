@props(['item', 'preview' => false, 'distanceOrigin' => null, 'browseContext' => []])
@php($distance = \App\Support\CommunityRadius::label($distanceOrigin, $item->location))
<article class="listing-card">
    @if($preview)
        <div class="listing-image">
            <x-icon name="tag" size="30"/>
        </div>
    @else
        <a class="listing-image" href="{{ \App\Support\LocationScope::detailUrl('/marketplace/'.$item->id, $browseContext) }}" aria-label="View {{ $item->title }}">
            @if($image = $item->media->first())
                <img src="/marketplace/{{ $item->id }}/thumbnail/{{ $image->id }}" alt="" loading="lazy" decoding="async">
            @else
                <x-icon name="tag" size="30"/>
            @endif
        </a>
    @endif
    <div class="listing-content">
        <p class="listing-price">{{ $item->priceLabel() }} @if($item->negotiable)<small class="field-note">Negotiable</small>@endif</p>
        <h3>@if($preview){{ $item->title }}@else<a href="{{ \App\Support\LocationScope::detailUrl('/marketplace/'.$item->id, $browseContext) }}">{{ $item->title }}</a>@endif</h3>
        @php($details = \App\Support\Marketplace::cardDetails($item))
        @if($details)<p class="listing-meta listing-card-details">{{ implode(' · ', $details) }}</p>@endif
        <p class="listing-meta"><x-icon name="pin" size="14"/> {{ $item->location->name }} @if($distance)<span>· {{ $distance }}</span>@endif @if($item->published_at)<span aria-hidden="true">·</span> {{ $item->published_at->diffForHumans() }}@endif</p>
    </div>
</article>
