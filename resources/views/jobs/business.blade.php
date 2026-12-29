<x-layouts.site :title="$employer->name.' jobs'">
    @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== ''))
    <div class="container page-shell">
        <div class="page-intro"><div><a href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id) }}" class="text-link">Business dashboard</a><h1>{{ $employer->name }} jobs</h1></div></div>
        <x-business-management-navigation :business="$employer" current="jobs"/>
        
        @if($openBranches->isNotEmpty())
            <details class="panel job-posting-editor" @if($errors->any()) open @endif><summary><x-icon name="plus" size="18"/> Post a job</summary>
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs') }}" class="form-stack mt-3">@csrf
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                    <label>Branch<select name="business_location_id" required>
                        @foreach($openBranches as $branch)<option value="{{ $branch->id }}" @selected((string) old('business_location_id') === (string) $branch->id)>{{ $branch->location->name }} · {{ $branch->address }}</option>@endforeach
                    </select></label>
                    <x-job-fields :employer="$employer"/>
                    <x-posting-terms/>
                    <x-turnstile action="job-create" />
                    <div><button class="button button-primary">Submit posting</button></div>
                </form>
            </details>
        @else <p class="notice">This business has no open branches in the current portal.</p> @endif
        <?php $ownerFilterCount = collect($returnFilters)->filter(fn ($value, $field) => ! in_array($field, ['sort', 'status'], true))->count(); ?>
        <nav class="seller-status-grid owner-status-navigation" aria-label="Filter jobs by status">
            @foreach(array_merge(['all'], $statuses) as $status)
                <?php $selected = ($filters['status'] ?? 'all') === $status; ?>
                <a class="seller-status-tile" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs', array_filter(array_replace($filters, ['status' => $status === 'all' ? null : $status]), fn ($value) => $value !== null && $value !== '')) }}" @if($selected) aria-current="page" @endif>
                    <strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ $status === 'all' ? 'All jobs' : ($status === 'withdrawn' ? 'Deleted' : ucfirst($status)) }}</span>
                </a>
            @endforeach
        </nav>
        <details class="search-disclosure owner-search-disclosure" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($ownerFilterCount)<small>({{ $ownerFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $ownerFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form class="panel saved-search" method="get" action="/account/businesses/{{ $employer->id }}/jobs">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <label for="job-owner-search">Search your jobs<input type="search" id="job-owner-search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search your job postings"></label>
            <label>Branch<select name="branch"><option value="">All branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int) ($filters['branch'] ?? 0) === $branch->id)>{{ $branch->location->name }} · {{ $branch->address }}</option>@endforeach</select></label>
            <label>Employment type<select name="type"><option value="">All types</option>@foreach(\App\Support\JobBoard::TYPES as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Workplace<select name="workplace"><option value="">All workplaces</option>@foreach(\App\Support\JobBoard::WORKPLACES as $key => $label)<option value="{{ $key }}" @selected(($filters['workplace'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Closing date<select name="closing"><option value="">All deadlines</option>@foreach(['week' => 'Next 7 days','month' => 'Next 30 days','past' => 'Past deadline'] as $key => $label)<option value="{{ $key }}" @selected(($filters['closing'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            @if($filters['sort'] ?? null)<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
            <label>Reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            <button class="button button-primary"><x-icon name="search" size="16"/> Search</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs') }}">Reset</a>
        </form>
        </details>
        <div class="browse-results-tools">
            <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('job', $items->total()) }} found</p>
            <x-browse-results-sort :path="'/account/businesses/'.$employer->id.'/jobs'" :filters="$filters + \App\Support\LocationScope::detailParams()" :options="['recent' => 'Newest posting', 'deadline' => 'Earliest closing date', 'oldest' => 'Oldest posting']"/>
        </div>
        <section class="seller-listing-grid" aria-label="Your job postings">
            @forelse($items as $item)
                <article class="panel seller-listing-card">
                    <div class="member-listing-info">
                        <span class="member-listing-status" data-status="{{ $item->status }}">{{ $item->status === 'withdrawn' ? 'Deleted' : ucfirst($item->status) }}</span>
                        <h2>{{ $item->title }}</h2><p>{{ $item->branch->location->name }} @if(!$item->branch->isOpen()) (closed branch) @endif · {{ \App\Support\JobBoard::TYPES[$item->employment_type] ?? $item->employment_type }} · {{ \App\Support\JobBoard::WORKPLACES[$item->workplace] ?? $item->workplace }}</p>
                        @if($item->payLabel())<p>{{ $item->payLabel() }}</p>@endif
                        <p>Closes {{ $item->closing_on->format('M j, Y') }}</p><p class="field-note">Reference #{{ $item->id }}</p>
                    </div>
                    @unless($item->status === 'withdrawn')
                    <p class="seller-lifecycle-note">
                        @switch($item->status)
                            @case('approved')
                                @if(!$item->branch->isOpen()) Hidden from the job board because this branch is closed.
                                @elseif($item->closing_on->toDateString() < today('America/Winnipeg')->toDateString()) Closing date passed. Awaiting automatic expiry.
                                @elseif(!$item->published_at || $item->published_at->isFuture()) Publication timestamp missing or not yet effective. Not public.
                                @else Published and accepting applications.
                                @endif
                                @break
                            @case('pending') Awaiting moderator approval. @break
                            @case('rejected') Not approved. Edit and submit again for review. @break
                            @case('expired') This posting has closed and is no longer public. @break
                        @endswitch
                    </p>
                    @endunless
                    <div class="inline-actions seller-listing-actions">
                        @if($item->branch->isOpen() && $item->status === 'approved' && $item->published_at && !$item->published_at->isFuture() && $item->closing_on->toDateString() >= today('America/Winnipeg')->toDateString())<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/jobs/'.$item->id) }}">View posting</a>@endif
                        @if($item->branch->isOpen() && in_array($item->status, ['pending', 'approved', 'rejected', 'expired'], true))<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs/'.$item->id.'/edit', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Edit</a>@endif
                        @if($openBranches->isNotEmpty())<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs/'.$item->id.'/duplicate', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Reuse posting</a>@endif
                        @if(in_array($item->status, ['pending', 'approved'], true))
                            <x-delete-confirmation :action="\App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs/'.$item->id)" :id="'delete-job-'.$item->id" item="job" label="Delete job" method="DELETE" :version="$item->reviewVersion()" :filters="$returnFilters"/>
                        @endif
                    </div>
                </article>
            @empty<div class="panel market-results-empty"><x-icon name="briefcase" size="30"/><h2>{{ array_filter($filters, fn ($value) => $value !== null && $value !== '') ? 'No jobs match these filters.' : 'No jobs have been posted for these branches.' }}</h2><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$employer->id.'/jobs') }}">View all jobs</a></div>@endforelse
        </section>
        {{ $items->links() }}
    </div>
</x-layouts.site>
