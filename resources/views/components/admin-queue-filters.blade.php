@props(['path', 'filters', 'counts', 'statuses', 'searchLabel' => 'Search', 'places' => null, 'carry' => [], 'referenceLabel' => null, 'referenceTypes' => [], 'lockedFilters' => []])
@php
    $activeCount = collect(\Illuminate\Support\Arr::only($filters, ['status', 'q', 'location', 'reference', 'kind']))->filter(fn ($value, $key) => filled($value) && ($key !== 'status' || $value !== 'all'))->count();
@endphp
<nav class="admin-queue-tabs" aria-label="Review status">
        @foreach(array_merge(['all'], $statuses) as $status)
            @php($params = array_filter(array_replace($carry, $filters, ['status' => $status === 'all' ? null : $status]), fn ($value) => filled($value)))
            <a class="seller-status-tile" href="{{ $path }}{{ $params ? '?'.http_build_query($params) : '' }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif><strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ ucfirst($status) }}</span></a>
        @endforeach
</nav>
<x-query-filter-chips :path="$path" :filters="array_intersect_key($filters, array_flip(['status','q','location','kind','reference']))" :carry="$carry" :scoped="false" :remove-together="['kind' => ['reference']]" :labels="array_filter(['status' => filled($filters['status'] ?? null) ? ucfirst($filters['status']) : null, 'q' => 'Search: '.($filters['q'] ?? ''), 'location' => in_array('location', $lockedFilters, true) ? null : $places?->firstWhere('id', $filters['location'] ?? null)?->name, 'kind' => $referenceTypes[$filters['kind'] ?? ''] ?? null, 'reference' => $referenceLabel !== null ? 'Reference #'.($filters['reference'] ?? '') : null])"/>
<details class="admin-queue-filters search-disclosure" @if($errors->any() || $activeCount) open @endif>
    <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($activeCount)<small>({{ $activeCount }} active {{ \Illuminate\Support\Str::plural('filter', $activeCount) }})</small>@endif</span> <x-icon name="chevron-down" class="disclosure-arrow" size="17"/></summary>
    <form class="panel seller-listing-search" method="get" action="{{ $path }}">
        @foreach($carry as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
        @if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
        <label class="sr-only" for="queue-search">{{ $searchLabel }}</label><input id="queue-search" type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="{{ $searchLabel }}">@if($places !== null)<x-community-id-filter :places="$places" :selected="$filters['location'] ?? null" field="location" label="Community" empty-label="All communities"/>@endif @if($referenceTypes)<label>Content type<select name="kind"><option value="">All types</option>@foreach($referenceTypes as $key => $label)<option value="{{ $key }}" @selected(($filters['kind'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>@endif @if($referenceLabel !== null)<label>{{ $referenceLabel }}<input type="number" min="1" name="reference" value="{{ $filters['reference'] ?? '' }}">@if($referenceTypes)<small class="field-note">Choose a content type for an exact reference.</small>@endif</label>@endif<button class="button button-primary">Search</button><a class="text-link" href="{{ $path }}{{ $carry ? '?'.http_build_query($carry) : '' }}">Reset</a>
    </form>
</details>
