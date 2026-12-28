@props(['label' => 'Photo viewer'])

<dialog class="listing-lightbox" data-gallery-dialog aria-label="{{ $label }}">
    <div class="listing-lightbox-inner">
        <div class="listing-lightbox-header">
            <span data-gallery-counter aria-live="polite"></span>
            <button type="button" class="button button-outline" data-gallery-close aria-label="Close photo viewer">Close</button>
        </div>
        <div class="listing-lightbox-stage">
            <button type="button" class="listing-gallery-arrow" data-gallery-prev aria-label="Previous photo">‹</button>
            <img data-gallery-preview alt="">
            <button type="button" class="listing-gallery-arrow" data-gallery-next aria-label="Next photo">›</button>
        </div>
    </div>
</dialog>
