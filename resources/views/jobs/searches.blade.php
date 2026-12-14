<x-layouts.site title="Saved job searches">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/saved-jobs') }}">Saved jobs</a><h1>Job searches and alerts</h1><p>Manage saved searches for this portal. Alerts show newly published, still-open matches in your account; no emails are sent.</p></div><a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/jobs', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Browse jobs</a></div>
        <x-saved-navigation current="job-searches" :total="$items->count()"/>
        @if($items->contains(fn ($item) => $item->alerts && $counts[$item->id] > 0))
            <details class="panel form-stack mb-4"><summary>Mark selected searches checked</summary>
                <form id="job-search-batch" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/job-searches/read-selected') }}" class="form-stack mt-2">@csrf
                    <input type="hidden" name="cutoff" value="{{ $cutoff }}">
                    <p class="field-note">Choose searches with new matches below. Postings from the page-load second or later stay new. Paused searches are not changed.</p>
                    <label class="checkbox-line"><input type="checkbox" name="confirm_read" value="1" required> Confirm marking selected searches checked</label>
                    <button class="button button-outline">Mark selected checked</button>
                </form>
            </details>
        @endif
        <section class="seller-listing-grid">
            @forelse($items as $item)
                <article class="panel seller-listing-card form-stack" aria-labelledby="saved-search-{{ $item->id }}">
                    <div><h2 id="saved-search-{{ $item->id }}">{{ $item->name }}</h2><p>{{ $item->alerts ? $counts[$item->id].' new '.\Illuminate\Support\Str::plural('match', $counts[$item->id]) : 'Alerts paused' }}</p></div>
                    @if($item->alerts && $counts[$item->id] > 0)
                        <label class="checkbox-line"><input form="job-search-batch" type="checkbox" name="searches[]" value="{{ $item->id }}"> Select to mark checked</label>
                        <input form="job-search-batch" type="hidden" name="versions[{{ $item->id }}]" value="{{ $item->editVersion() }}">
                    @endif
                    <x-saved-filter-summary :filters="$item->filters" kind="jobs"/>
                    <div class="inline-actions"><a class="button button-primary" href="{{ \App\Support\LocationScope::detailUrl('/account/job-searches/'.$item->id) }}">View matches</a><a class="text-link" href="/jobs?{{ http_build_query($item->filters + (request()->attributes->get('site')->isNetwork() ? ['location' => ''] : [])) }}">Open original search</a><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/job-searches/'.$item->id.'/edit') }}">Edit filters</a></div>
                    <details><summary>Search and alert preferences</summary><form class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/job-searches/'.$item->id.'/preferences') }}">@csrf<input type="hidden" name="version" value="{{ $item->editVersion() }}">
                        <label>Name<input name="name" required maxlength="80" value="{{ $item->name }}"></label>
                        <label>New job alerts<select name="alerts"><option value="1" @selected($item->alerts)>On</option><option value="0" @selected(!$item->alerts)>Paused</option></select></label>
                        <p class="field-note">Resuming alerts starts a fresh matching window.</p><button class="button button-outline">Save preferences</button>
                    </form></details>
                    <details><summary>Remove saved search</summary><form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/job-searches/'.$item->id) }}">@csrf<input type="hidden" name="version" value="{{ $item->editVersion() }}"> @method('DELETE')<button class="button button-outline">Confirm removal</button></form></details>
                </article>
            @empty<div class="panel"><h2>No saved searches on this portal.</h2><p>Filter the job board and select Save this job search.</p><a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/jobs', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Find jobs to save</a></div>@endforelse
        </section>
        <p class="field-note">Up to ten searches across the network. To manage a search saved on another portal, return to that portal.</p>
    </div>
</x-layouts.site>
