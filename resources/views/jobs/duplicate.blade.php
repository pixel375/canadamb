<x-layouts.site title="Reuse job posting">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ $returnUrl }}">Manage jobs</a><h1>Reuse job posting</h1></div></div>
        @if($branches->isEmpty())<p class="notice">No open branches on this portal.</p>@else
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs') }}" class="panel form-stack">@csrf
            @foreach($returnFilters as $key => $value)
                <input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">
            @endforeach
            <label>Branch<select name="business_location_id" required>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int) old('business_location_id', $item->business_location_id) === $branch->id)>{{ $branch->location->name }} · {{ $branch->address }}</option>@endforeach</select></label>
            <x-job-fields :employer="$employer" :item="$item"/>
            <x-posting-terms/>
            <x-turnstile action="job-create" />
            <div class="inline-actions" id="job-submit" tabindex="-1" data-section-link-target><button class="button button-primary">Submit new posting</button><a class="text-link" href="{{ $returnUrl }}">Back to manage jobs</a></div>
        </form>@endif
    </div>
</x-layouts.site>
