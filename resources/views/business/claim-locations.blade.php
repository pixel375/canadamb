<x-layouts.site title="Claim business locations">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><h1>Claim locations</h1><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug) }}">{{ $business->name }}</a></div></div>
        @if($review)
            <section class="panel form-stack">
                <h2>Locations you own</h2>
                <ul>
                    @foreach($selected as $branch)
                        <li>{{ $branch->business->name }} · {{ $branch->address }} · {{ $branch->location->name }}</li>
                    @endforeach
                </ul>
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug.'/claim-locations', ['q' => $search, 'branch_ids' => $selected->modelKeys()]) }}">Change locations</a>
                <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$business->slug.'/claim') }}">
                    @csrf
                    @foreach($selected as $branch)<input type="hidden" name="branch_ids[]" value="{{ $branch->id }}">@endforeach
                    @include('business.claim-fields')
                    <div><button class="button button-primary">Submit claim</button></div>
                </form>
            </section>
        @else
            <form class="panel form-stack" id="claim-location-search" method="get" data-keep-search-open>
                <label>Find another profile<input type="search" name="q" maxlength="100" value="{{ $search }}"></label>
                <div><button class="button button-outline">Search</button></div>
                <fieldset class="form-stack">
                    <legend>Locations you own</legend>
                    @foreach($branches as $branch)
                        <label class="checkbox-line"><input type="checkbox" name="branch_ids[]" value="{{ $branch->id }}" @checked($selected->contains('id', $branch->id))>
                            {{ $branch->business->name }} · {{ $branch->address }} · {{ $branch->location->name }}</label>
                    @endforeach
                </fieldset>
                @if(request()->boolean('review'))<p class="field-note">Include a location from {{ $business->name }}.</p>@endif
                <div><button class="button button-primary" name="review" value="1">Continue</button></div>
            </form>
        @endif
    </div>
</x-layouts.site>
