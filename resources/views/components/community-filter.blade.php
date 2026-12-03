@props(['places', 'selected' => null, 'jobs' => false, 'label' => 'Location'])
@php
    $site = request()->attributes->get('site');
    $custom = $site->isNetwork() && \App\Support\CommunitySuggestions::enabled();
    $current = \App\Support\LocationScope::forBrowsing($site, $selected, $jobs);
    $hidden = $custom && $current && !$current->selectable;
@endphp
<div @if($custom) data-other-rural-form @endif>
    <label>{{ $label }}<select name="location">
        <option value="">All Manitoba</option>
        @if($jobs)
            @if(filled($selected) && !$places->has($selected) && !$hidden)<option value="{{ $selected }}" selected>{{ $selected }} (text search)</option>@endif
            @foreach($places as $value => $name)<option value="{{ $value }}" @selected(!$hidden && (string) $selected === (string) $value)>{{ $name }}</option>@endforeach
        @else
            @foreach($places as $place)<option value="{{ $place->slug }}" @selected(!$hidden && $selected === $place->slug)>{{ $place->name }}</option>@endforeach
        @endif
        @if($custom)<option value="other-rural" @selected($hidden)>Other / Custom</option>@endif
    </select></label>
    @if($custom)<div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ $hidden ? $current->name : '' }}" autocomplete="off"></label></div>@endif
</div>
