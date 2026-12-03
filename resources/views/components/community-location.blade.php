@props(['places', 'allowNetwork' => false, 'suggestedLocation' => null, 'allowCustom' => false, 'selectedId' => null])
@php
    $site = request()->attributes->get('site');
    $custom = $allowCustom && \App\Support\PublicationCommunity::available(request());
    $selected = old('location_id', $selectedId ?? $suggestedLocation?->id);
@endphp
@if($site->isNetwork())
    <div @if($custom) data-other-rural-form @endif>
        <label>Location<select name="location_id" @required(!$allowNetwork)><option value="">{{ $allowNetwork ? 'Province-wide discussion' : 'Choose a Manitoba community' }}</option>
            @foreach($places as $place)<option value="{{ $place->id }}" @selected(is_scalar($selected) && (string) $selected === (string) $place->id)>{{ $place->name }}</option>@endforeach
            @if($custom)<option value="other-rural" @selected($selected === 'other-rural')>Other / Rural</option>@endif
        </select></label>
        @if($custom)
            <div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ is_string(old('custom_community')) ? old('custom_community') : '' }}" autocomplete="off"></label><div data-community-request-controls hidden><button type="button" class="button button-outline" data-community-request>Request community</button><p role="status" aria-live="polite" class="field-note" data-community-request-status></p></div></div>
            <noscript><small class="field-note">An unlisted name requests review instead of saving your submission. Files need to be selected again.</small></noscript>
        @endif
    </div>
@else
    <p>Location · {{ $site->location->name }}</p>
@endif
