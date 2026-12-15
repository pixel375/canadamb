@props(['filters' => [], 'defaultSort' => null, 'defaults' => []])
@php
    $activeCount = collect($filters)->filter(fn ($value, $key) => filled($value) && ($key !== 'sort' || $value !== $defaultSort) && (!array_key_exists($key, $defaults) || $value !== $defaults[$key]))->count();
@endphp
<details class="search-disclosure compact-search-disclosure saved-search-disclosure" @if($activeCount || $errors->any()) open @endif>
    <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($activeCount)<small>({{ $activeCount }} active {{ \Illuminate\Support\Str::plural('filter', $activeCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
    {{ $slot }}
</details>
