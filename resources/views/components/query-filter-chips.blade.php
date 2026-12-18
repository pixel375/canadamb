@props(['path', 'filters', 'labels', 'carry' => [], 'removeTogether' => [], 'scoped' => true, 'fragment' => ''])
@php
    $active = array_filter($filters, fn ($value, $key) => filled($value) && isset($labels[$key]), ARRAY_FILTER_USE_BOTH);
@endphp
@if($active)
    <nav class="review-filter-chips" aria-label="Applied filters">
        @foreach($active as $key => $value)
            @php
                $params = array_filter(array_diff_key($filters + $carry, array_fill_keys(array_merge([$key], $removeTogether[$key] ?? []), true)), fn ($value) => filled($value));
                $href = $scoped ? \App\Support\LocationScope::detailUrl($path, $params, $fragment) : $path.($params ? '?'.http_build_query($params) : '').$fragment;
            @endphp
            <a class="discussion-filter-chip" href="{{ $href }}" aria-label="Remove {{ $labels[$key] }} filter">{{ $labels[$key] }} <span aria-hidden="true">×</span></a>
        @endforeach
    </nav>
@endif
