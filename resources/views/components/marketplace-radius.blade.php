@props(['selected' => null])
<label>Search radius
    <select name="radius">
        <option value="">Selected community only (or all Manitoba)</option>
        @foreach(\App\Support\CommunityRadius::OPTIONS as $km)
            <option value="{{ $km }}" @selected((string) old('radius', $selected) === (string) $km)>Within {{ $km }} km</option>
        @endforeach
    </select>
</label>
<p class="field-note">Choose a community above for radius search. Distances are approximate straight-line distances between known community points, not driving distances.</p>
@error('radius')<p class="field-note" role="alert">{{ $message }}</p>@enderror
