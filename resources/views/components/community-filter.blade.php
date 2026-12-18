@props(['places', 'selected' => null, 'jobs' => false, 'radiusEligible' => null, 'label' => 'Location'])
@php
    $site = request()->attributes->get('site');
    $custom = $site->isNetwork() && \App\Support\CommunitySuggestions::enabled();
    $current = \App\Support\LocationScope::forBrowsing($site, $selected, $jobs);
    $hidden = $custom && $current && !$current->selectable;
    $retryCustom = $custom && $errors->has('custom_community') && old('location') === 'other-rural';
    $customSelected = $hidden || $retryCustom;
    $customText = $retryCustom ? old('custom_community', '') : ($hidden ? $current->name : '');
@endphp
<div @if($custom) data-other-rural-form @endif>
    <label>{{ $label }}<select name="location">
        <option value="">All Manitoba</option>
        @if($jobs)
            @if(filled($selected) && !$places->has($selected) && !$customSelected)<option value="{{ $selected }}" selected data-radius-eligible="false">{{ $selected }} (text search)</option>@endif
            @foreach($places as $value => $name)<option value="{{ $value }}" @selected(!$customSelected && (string) $selected === (string) $value) @if($radiusEligible !== null) data-radius-eligible="{{ in_array((string) $value, $radiusEligible, true) ? 'true' : 'false' }}" @endif>{{ $name }}</option>@endforeach
        @else
            @foreach($places as $place)<option value="{{ $place->slug }}" @selected(!$customSelected && $selected === $place->slug) data-radius-eligible="{{ \App\Support\CommunityRadius::point($place) !== null ? 'true' : 'false' }}">{{ $place->name }}</option>@endforeach
        @endif
        @if($custom)<option value="other-rural" @selected($customSelected)>Other / Custom</option>@endif
    </select></label>
    @if($custom)<div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ $customText }}" autocomplete="off"></label>@if($retryCustom)
        <p class="field-note" role="alert">{{ $errors->first('custom_community') }}</p>
    @endif</div>@endif
</div>
