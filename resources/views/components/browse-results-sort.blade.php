@props(['path', 'filters', 'options'])
@php
    if (!isset($filters['radius'])) {
        unset($options['nearest']);
    }

    $params = array_filter(array_diff_key($filters, ['sort' => true, 'page' => true]), fn ($value) => $value !== null);
    if (request()->attributes->get('site')->isNetwork() && request()->query->has('location') && blank(request()->query('location'))) {
        $params['location'] ??= '';
    }

    $current = $filters['sort'] ?? array_key_first($options);
@endphp
@if(count($options) > 1)
    <form class="browse-compact-selector browse-results-sort" method="get" action="{{ $path }}">
        @foreach($params as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <label>Sort
            <select name="sort" data-quick-filter>
                @foreach($options as $key => $label)
                    <option value="{{ $key }}" @selected($current === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="button button-outline" aria-label="Sort results">Go</button></noscript>
    </form>
@endif
