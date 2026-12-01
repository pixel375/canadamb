<x-layouts.site :title="$item->title.' | Real Estate in '.$item->location->name" :description="\Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($item->description), 155)" :canonical="$canonical">
    <div class="container page-shell property-private-detail">
        <a class="text-link mb-4" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/real-estate', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Real Estate listings</a>
        <article class="panel">
            <p class="section-label">{{ $item->transaction === 'rent' ? 'For rent' : 'For sale' }} · {{ $item->location->name }}, Manitoba</p>
            <h1>{{ $item->title }}</h1>
            <p class="property-result-price">${{ number_format($item->price_cents / 100, $item->price_cents % 100 === 0 ? 0 : 2) }}{{ $item->transaction === 'rent' ? ' / month' : '' }}</p>
            <div class="property-detail-meta">
                <span>{{ \App\Models\PropertyListing::TYPES[$item->property_type] }}</span>
                @if($item->bedrooms !== null)<span>{{ $item->bedrooms }} bedrooms</span>@endif
                @if($item->bathrooms !== null)<span>{{ $item->bathrooms }} bathrooms</span>@endif
                @if($item->floor_area !== null)<span>{{ number_format($item->floor_area) }} sq ft</span>@endif
                @if($item->acreage !== null)<span>{{ $item->acreage }} acres</span>@endif
            </div>
            <x-property-gallery :photos="$item->photos" :title="$item->title" :base="'/real-estate/'.$item->id.'/photo'"/>
            <h2>About this property</h2>
            <p class="prose-text">{{ $item->description }}</p>
            @if($item->pets_allowed !== null && $item->transaction === 'rent')<p>Pets: {{ $item->pets_allowed ? 'Allowed' : 'Restricted' }}.</p>@endif
            @if($item->year_built)<p>Built in {{ $item->year_built }}.</p>@endif
            @if($item->available_on)<p>Available from {{ $item->available_on->format('M j, Y') }}.</p>@endif
            @if($item->brokerage_name)<p><strong>Brokerage:</strong> {{ $item->brokerage_name }}</p>@endif
            @auth
                @if(auth()->user()->hasVerifiedEmail() && \App\Support\PropertySaves::enabled(request()->attributes->get('site')))
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-properties/properties/'.$item->id) }}">@csrf @if($saved) @method('DELETE') @endif
                        <input type="hidden" name="return_to" value="property">
                        <button class="button button-outline" type="submit">{{ $saved ? 'Remove saved property' : 'Save property' }}</button>
                    </form>
                @endif
            @endauth
            <p class="field-note">Location: {{ $item->location->name }}, Manitoba. Exact addresses and legal descriptions are not displayed.</p>
        </article>
        <section class="panel mt-4 form-stack"><h2>Stay safe</h2><p>Confirm the advertiser's authority independently. Do not send deposits or personal documents before verifying the property and the recipient.</p><a class="text-link" href="/contact?topic=safety">Report a property concern</a></section>
        @if($related->isNotEmpty())<section class="mt-4"><h2>Similar properties nearby</h2><div class="property-result-grid">@foreach($related as $suggestion)<x-property-card :item="$suggestion"/>@endforeach</div></section>@endif
    </div>
</x-layouts.site>
