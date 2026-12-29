<x-layouts.site title="Saved jobs">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>Saved jobs</h1><p>Open positions you have bookmarked.</p></div><a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/jobs', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Browse jobs</a></div>
        <x-saved-navigation current="jobs" :total="$total"/>
        <x-saved-search-disclosure :filters="array_diff_key($filters, ['sort' => true])">
        <form class="panel saved-search" method="get" action="/account/saved-jobs">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label>Search saved jobs<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Title or description"></label>
            @if(request()->attributes->get('site')->isNetwork())
                <label>Community<input name="location" maxlength="150" value="{{ $filters['location'] ?? '' }}" placeholder="Community name"></label>
            @endif
            <label>Employment<select name="type"><option value="">All types</option>@foreach(\App\Support\JobBoard::TYPES as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Workplace<select name="workplace"><option value="">All workplaces</option>@foreach(\App\Support\JobBoard::WORKPLACES as $key => $label)<option value="{{ $key }}" @selected(($filters['workplace'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            @if($filters['sort'] ?? null)<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
            <button class="button button-primary">Search</button>@if(collect($filters)->contains(fn ($value, $key) => filled($value) && ($key !== 'sort' || $value !== 'recent')))<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/saved-jobs') }}">Reset</a>@endif
        </form>
        </x-saved-search-disclosure>
        @if($unavailable->total())<p class="saved-unavailable-shortcut"><a class="text-link" href="#unavailable-saved">Unavailable bookmarks ({{ $unavailable->total() }})</a></p>@endif
        <div class="browse-results-tools">
            <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('job', $items->total()) }} found</p>
            <x-browse-results-sort path="/account/saved-jobs" :filters="$filters + \App\Support\LocationScope::detailParams()" :options="['recent' => 'Recently published', 'closing' => 'Closing soonest']"/>
        </div>
        <div class="panel">
            @forelse($items as $item)<x-job-result :item="$item" :removable="true" :show-description="true" :return-filters="$filters"/>@empty<div class="market-results-empty"><h3>{{ $total ? 'No saved jobs match your search.' : 'No active saved jobs on this portal.' }}</h3><a class="button button-outline" href="{{ $total ? \App\Support\LocationScope::detailUrl('/account/saved-jobs') : \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/jobs', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">{{ $total ? 'View all saved jobs' : 'Browse jobs' }}</a></div>@endforelse
        </div>
        {{ $items->links() }}
        @if($unavailable->total())
            <section class="panel form-stack mt-4" id="unavailable-saved" tabindex="-1" data-section-link-target><h2>Unavailable saved jobs ({{ $unavailable->total() }})</h2>
                <p class="field-note">Closed or unpublished positions. Private titles and details are not shown.</p>
                <details><summary>Remove all unavailable saved jobs</summary>
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/saved-jobs/clear-unavailable') }}" class="form-stack mt-2">@csrf
                        @foreach($filters as $key => $value)
                            @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                        @endforeach
                        <p class="field-note">Removes only your currently unavailable job bookmarks on this portal, including those on other pages.</p>
                        <label class="checkbox-line"><input type="checkbox" name="confirm_remove" value="1" required> Confirm removal</label><button class="button button-outline">Remove unavailable bookmarks</button>
                    </form>
                </details>
                @foreach($unavailable as $record)
                    <div class="item-row"><span>Job #{{ $record->job_posting_id }} · Unavailable</span><form method="post" action="{{ \App\Support\LocationScope::detailUrl('/jobs/'.$record->job_posting_id.'/save') }}">@csrf @method('DELETE')@foreach($filters as $key => $value)@if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach<button class="button button-outline">Remove unavailable job</button></form></div>
                @endforeach
                {{ $unavailable->links() }}
            </section>
        @endif
    </div>
</x-layouts.site>
