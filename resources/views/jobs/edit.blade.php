<x-layouts.site title="Edit job posting">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="{{ $returnUrl }}">Back to posting</a><h1>Edit job posting</h1><p>Changes go back to moderation before they appear publicly.</p></div></div>
        <x-section-links label="Job form sections" :links="['job-details-heading' => 'Job details', 'job-pay-heading' => 'Pay', 'job-application-heading' => 'Application and description', 'job-submit' => 'Submit']"/>
        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs/'.$item->id) }}" class="panel form-stack">@csrf @method('PUT')
            @foreach($returnFilters as $key => $value)
                <input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">
            @endforeach
            <input type="hidden" name="version" value="{{ old('version', $item->reviewVersion()) }}">
            <p>Branch · {{ $item->branch->location->name }}</p>
            <x-job-fields :item="$item"/>
            @if(old('version') && old('version') !== $item->reviewVersion())
                <p class="notice notice-error">This posting changed. <a href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs/'.$item->id.'/edit', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Reload the editor</a> before continuing.</p>
            @endif
            <x-posting-terms/>
            <div class="inline-actions" id="job-submit" tabindex="-1" data-section-link-target><button class="button button-primary">Submit changes</button><a class="button button-outline" href="{{ $returnUrl }}">Cancel</a></div>
        </form>
    </div>
</x-layouts.site>
