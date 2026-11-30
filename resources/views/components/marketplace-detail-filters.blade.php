@props(['filters'])
@php
    $detailFields = \App\Support\MarketplaceDetailFilters::FIELDS;
    $detailCategories = collect($detailFields)->pluck('categories')->flatten()->unique()->values()->all();
    $initialCategory = old('category', $filters['category'] ?? '');
@endphp
<fieldset class="form-stack market-detail-fields" x-show="@js($detailCategories).includes(detailCategory)" @if(!in_array($initialCategory, $detailCategories, true)) style="display:none" @endif>
    <legend class="font-bold">Category-specific filters</legend>
    <p class="field-note">Match seller-provided details. Listings without the selected details are excluded.</p>
    @foreach($detailFields as $key => $field)
        <label x-show="@js($field['categories']).includes(detailCategory)" @if(!in_array($initialCategory, $field['categories'], true)) style="display:none" @endif>
            {{ $field['label'] }}
            <input name="{{ $key }}" value="{{ old($key, $filters[$key] ?? '') }}" type="{{ $field['type'] === 'text' ? 'text' : 'number' }}"
                x-bind:disabled="!@js($field['categories']).includes(detailCategory)" @disabled(!in_array($initialCategory, $field['categories'], true))
                @if($field['type'] === 'text') maxlength="80" @else min="{{ $field['min'] }}" max="{{ $field['max'] }}" step="{{ $field['type'] === 'integer' ? '1' : 'any' }}" @endif>
        </label>
    @endforeach
</fieldset>
