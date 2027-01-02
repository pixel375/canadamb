<x-layouts.site :title="$site->isNetwork() ? 'Manitoba communities' : $site->location->name.' communities'">
    <div class="container page-shell">
        <div class="page-intro"><div><h1>{{ $site->isNetwork() ? 'Manitoba communities' : $site->location->name.' communities' }}</h1></div></div>
        @if($site->isNetwork())
            <section class="panel form-stack community-selector">
                <h2>Browse CanadaMB by location</h2>
                @if($selectedCommunity?->id !== $preferredCommunity?->id)<p class="field-note">Saved location: {{ $preferredCommunity?->name ?? 'All Manitoba' }}</p>@endif
                <form method="post" action="/communities/preference" class="form-stack" @if($otherRural) data-other-rural-form @endif>@csrf
                    <label for="community-location">Location</label>
                    <select id="community-location" name="location">
                        <option value="" @selected(blank(old('location', $selectedCommunity?->slug)))>All Manitoba</option>
                        @foreach($choices as $choice)
                            <option value="{{ $choice->slug }}" @selected(old('location', $selectedCommunity?->slug) === $choice->slug)>{{ $choice->name }}</option>
                        @endforeach
                        @if($otherRural)<option value="other-rural" @selected(old('location', $selectedCommunity && !$selectedCommunity->selectable ? 'other-rural' : null) === 'other-rural')>Other / Custom</option>@endif
                    </select>
                    @if($otherRural)
                        <div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ is_string(old('custom_community')) ? old('custom_community') : ($selectedCommunity && !$selectedCommunity->selectable ? $selectedCommunity->name : '') }}" autocomplete="off"></label></div>
                        <noscript><small class="field-note">Enter a community name only when selecting Other / Custom.</small></noscript>
                    @endif
                    <button class="button button-primary">Set location</button>
                </form>
            </section>
        @else
            <section class="panel form-stack community-selector">
                <h2>You are browsing {{ $site->name }}</h2>
                <p>Explore all of Manitoba with the same account on CanadaMB.</p>
                <a class="button button-primary" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/communities') }}">Explore Manitoba</a>
            </section>
        @endif
        <section class="form-stack">
            <h2>{{ $site->isNetwork() ? 'Dedicated community websites' : 'Other community websites' }}</h2>
            <div class="place-grid">
                @forelse($portals as $portal)
                    <a class="panel home-portal-link" href="{{ \App\Support\NetworkUrl::to($portal) }}">
                        <span class="home-portal-accent" style="background:{{ $portal->accentCss() }}"></span>
                        <span><strong>Visit {{ $portal->name }}</strong><small>{{ $portal->location->name }}, Manitoba</small></span>

                    </a>
                @empty
                    <p>No other dedicated community websites are available yet.</p>
                @endforelse
            </div>
            <p>For all other Manitoba communities, use <a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/communities') }}">CanadaMB.ca</a>. <a class="text-link" href="/faq">How the network works</a></p>
        </section>
    </div>
    @if(($properties ?? collect())->isNotEmpty())
        <section class="container page-shell property-community-results" aria-labelledby="community-property-title">
            <div class="section-heading">
                <h2 id="community-property-title">Real Estate in {{ ($site->location ?? $selectedCommunity)->name }}</h2>
                <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl($site, '/real-estate', $selectedCommunity) }}">All properties</a>
            </div>
            <div class="property-result-grid property-discovery-grid">
                @foreach($properties as $property)<x-property-card :item="$property"/>@endforeach
            </div>
        </section>
    @endif
</x-layouts.site>
