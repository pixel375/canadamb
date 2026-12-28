@props(['photos', 'base', 'viewer' => true])

@if($photos->isNotEmpty())
    <div class="discussion-photo-thumbnails" role="group" aria-label="Discussion photos" @if($viewer) data-listing-gallery @endif>
        @foreach($photos as $photo)
            <a href="{{ $base.'/'.$photo->id.'/full' }}" aria-label="View photo {{ $loop->iteration }} of {{ $loop->count }}"
                @if($viewer) data-gallery-item data-gallery-thumbnail="{{ $base.'/'.$photo->id.'/thumbnail' }}" @endif>
                <img src="{{ $base.'/'.$photo->id.'/thumbnail' }}" alt="Discussion photo {{ $loop->iteration }}" loading="lazy" decoding="async">
            </a>
        @endforeach
        @if($viewer)
            <x-photo-lightbox label="Discussion photo viewer"/>
        @endif
    </div>
@endif
