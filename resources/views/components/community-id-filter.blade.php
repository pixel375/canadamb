@props(['places', 'selected' => null, 'field' => 'location', 'label' => 'Community', 'emptyLabel' => 'All communities'])
@php
    $custom = request()->attributes->get('site')?->isNetwork() && \App\Support\CommunitySuggestions::enabled();
    $current = $custom && is_numeric($selected) ? \App\Models\Location::usable()->find((int) $selected) : null;
    $hidden = $current && !$current->selectable;
    $retryCustom = $custom && $errors->has('custom_community') && old($field) === 'other-rural';
    $customSelected = $hidden || $retryCustom;
    $customText = $retryCustom ? old('custom_community', '') : ($hidden ? $current->name : '');
    $choices = $custom ? \App\Models\Location::selectable()->whereIn('id', $places->pluck('id'))->orderBy('name')->get(['id', 'name']) : $places;
@endphp
<div @if($custom) data-other-rural-form @endif>
    <label>{{ $label }}<select name="{{ $field }}">
        <option value="">{{ $emptyLabel }}</option>
        @foreach($choices as $place)<option value="{{ $place->id }}" @selected(!$customSelected && (int) $selected === $place->id)>{{ $place->name }}</option>@endforeach
        @if($custom)<option value="other-rural" @selected($customSelected)>Other / Custom</option>@endif
    </select></label>
    @if($custom)<div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ $customText }}" autocomplete="off"></label>@if($retryCustom)
        <p class="field-note" role="alert">{{ $errors->first('custom_community') }}</p>
    @endif</div>@endif
</div>
