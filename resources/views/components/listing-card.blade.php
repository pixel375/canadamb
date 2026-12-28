@props(['item', 'preview' => false, 'browseContext' => []])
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
        <h3>
            @if($preview)
                <span class="listing-card-title">{{ $item->title }}</span>
            @else
                <a href="{{ \App\Support\LocationScope::detailUrl('/marketplace/'.$item->id, $browseContext) }}"><span class="listing-card-title">{{ $item->title }}</span></a>
            @endif
        </h3>
        <p class="listing-price">{{ $item->priceLabel(compact: true) }}</p>
        <p class="listing-meta">
            <span class="listing-card-location" title="{{ $item->location->name }}">{{ $item->location->name }}</span>
            @if($item->published_at)
                <span aria-hidden="true">·</span>
                <span>{{ $item->published_at->diffForHumans() }}</span>
            @endif
        </p>
    </div>
</article>
