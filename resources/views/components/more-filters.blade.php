@props(['filters' => [], 'fields' => [], 'forceOpen' => false, 'expandActive' => false])
@php
    $hasAdvancedFilters = collect($fields)->contains(fn ($field) => filled($filters[$field] ?? null) || $errors->has($field));
@endphp
<details class="more-filters" data-expanded="{{ ($hasAdvancedFilters || $forceOpen) ? 'true' : 'false' }}" @if(($expandActive && ($hasAdvancedFilters || $forceOpen)) || ($errors->any() && ($forceOpen || collect($fields)->contains(fn ($field) => $errors->has($field))))) open @endif>
    <summary>More filters</summary>
    <div class="form-grid more-filters-fields">
        {{ $slot }}
    </div>
</details>
