@props(['places', 'allowNetwork' => false, 'suggestedLocation' => null, 'allowCustom' => false, 'selectedId' => null, 'formKind' => null, 'branchRef' => null, 'excludedId' => null])
@php
    $site = request()->attributes->get('site');
    $custom = $allowCustom && \App\Support\PublicationCommunity::available(request());
    $restore = !$formKind || (old('kind') === $formKind && (!$branchRef || (is_scalar(old('branch_id')) && (string) old('branch_id') === (string) $branchRef)));
    $selected = $restore ? old('location_id', $selectedId ?? $suggestedLocation?->id) : null;
    $hiddenPlace = is_numeric($selected) && !$places->contains('id', (int) $selected) ? \App\Models\Location::usable()->find((int) $selected) : null;
    if ($hiddenPlace && $custom) $selected = 'other-rural';
@endphp
@if($site->isNetwork())
    <div @if($custom) data-other-rural-form @endif @if($excludedId) data-excluded-location="{{ $excludedId }}" @endif>
        <label>Location<select name="location_id" @required(!$allowNetwork)><option value="">{{ $allowNetwork ? 'Province-wide discussion' : 'Choose a Manitoba community' }}</option>
            @if($hiddenPlace && !$custom)<option value="{{ $hiddenPlace->id }}" selected>{{ $hiddenPlace->name }}</option>@endif
            @foreach($places as $place)<option value="{{ $place->id }}" @selected(is_scalar($selected) && (string) $selected === (string) $place->id)>{{ $place->name }}</option>@endforeach
            @if($custom)<option value="other-rural" @selected($selected === 'other-rural')>Other / Custom</option>@endif
        </select></label>
        @if($custom)
            <div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ $restore && is_string(old('custom_community')) ? old('custom_community') : ($hiddenPlace?->name ?? '') }}" autocomplete="off"></label></div>
        @endif
    </div>
@else
    <p>Location · {{ $site->location->name }}</p>
@endif
