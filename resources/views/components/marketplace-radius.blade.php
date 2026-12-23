@props(['selected' => null])
<label>Search radius
    <select name="radius" data-radius-select>
        <option value="">Selected community only</option>
        @foreach(\App\Support\CommunityRadius::OPTIONS as $km)
            <option value="{{ $km }}" @selected((string) old('radius', $selected) === (string) $km)>Within {{ $km }} km</option>
        @endforeach
    </select>
</label>
@error('radius')<p class="field-note radius-help" role="alert">{{ $message }}</p>@enderror
