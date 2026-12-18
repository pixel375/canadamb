@props(['photos', 'title', 'base', 'viewerLabel' => 'Property photo viewer'])
@if($photos->isNotEmpty())
    <div class="listing-gallery" data-listing-gallery aria-label="Photos of {{ $title }}">
        @foreach($photos as $photo)
            <a class="listing-gallery-link" data-gallery-item data-gallery-thumbnail="{{ $base }}/{{ $photo->id }}" href="{{ $base }}/{{ $photo->id }}?size=full" aria-label="View photo {{ $loop->iteration }} of {{ $photos->count() }} larger">
                <img src="{{ $base }}/{{ $photo->id }}{{ $loop->first ? '?size=full' : '' }}" alt="{{ $title }} — photo {{ $loop->iteration }}" @unless($loop->first) loading="lazy" decoding="async" @endunless>
            </a>
        @endforeach
        <dialog class="listing-lightbox" data-gallery-dialog aria-label="{{ $viewerLabel }}">
            <div class="listing-lightbox-inner">
                <div class="listing-lightbox-header"><span data-gallery-counter aria-live="polite"></span><button type="button" class="button button-outline" data-gallery-close aria-label="Close photo viewer">Close</button></div>
                <div class="listing-lightbox-stage">
                    <button type="button" class="listing-gallery-arrow" data-gallery-prev aria-label="Previous photo">‹</button><img data-gallery-preview alt=""><button type="button" class="listing-gallery-arrow" data-gallery-next aria-label="Next photo">›</button>
                </div>
            </div>
        </dialog>
    </div>
@endif
