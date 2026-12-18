@props(['url' => null])
@if($url)
    <div class="mb-4"><a class="button button-outline" href="{{ $url }}">Back to results</a></div>
@endif
