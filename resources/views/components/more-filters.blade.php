@props(['fields' => []])
<details class="more-filters" @if(collect($fields)->contains(fn ($field) => $errors->has($field))) open @endif>
    <summary>More filters</summary>
    <div class="form-grid more-filters-fields">
        {{ $slot }}
    </div>
</details>
