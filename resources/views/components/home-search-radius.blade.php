@props(['location'])
<label class="home-search-radius">
    <span>Distance from {{ $location->name }}</span>
    <select name="radius">
        <option value="">This community only</option>
        @foreach(\App\Support\CommunityRadius::OPTIONS as $radius)
            <option value="{{ $radius }}">Within {{ $radius }} km</option>
        @endforeach
    </select>
</label>
