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
            <div data-other-rural-field class="form-stack"><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ is_string(old('custom_community')) ? old('custom_community') : '' }}" autocomplete="off"></label><small class="field-note">Unlisted? We will request review instead of saving this post. Photos will need to be selected again.</small></div>
            <noscript><small class="field-note">Enter a name only when choosing Other / Rural.</small></noscript>
        @endif
    </div>
@else
    <p>Location · {{ $site->location->name }}</p>
@endif
