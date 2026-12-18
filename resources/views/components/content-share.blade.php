@props(['url'])
<div class="content-share" data-content-share data-share-url="{{ $url }}" hidden>
    <button type="button" class="button button-outline" data-share-action>Share</button>
    <p class="field-note" role="status" data-share-feedback hidden></p>
    <label data-share-fallback hidden>Copy link<input type="url" readonly data-share-link value="{{ $url }}"></label>
</div>
