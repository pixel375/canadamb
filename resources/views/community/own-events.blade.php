<x-layouts.site title="My events">
    <?php
        $returnFilters = array_filter(\Illuminate\Support\Arr::except($filters, ['series']), fn ($value) => $value !== null && $value !== '');
        $editParams = array_filter(['series' => $filters['series'] ?? null, 'return_filters' => $returnFilters]);
        $composerSite = request()->attributes->get('site');
        $composerCommunity = app(\App\Support\Community::class)->enabled($composerSite, 'community');
        $browsePlace = \App\Support\LocationScope::currentBrowsing($composerSite);
        $composerUrl = fn (array $params = []) => \App\Support\LocationScope::browseUrl($composerSite, $composerCommunity ? '/community/new' : '/events/new', $browsePlace, ($composerCommunity ? ['type' => 'event'] : []) + $params);
    ?>
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>My events</h1><p>Review your event submissions and publication status.</p></div><a class="button button-primary" href="{{ $composerUrl() }}"><x-icon name="plus" size="17"/> Submit an event</a></div>
        
        <x-community-workspace-navigation current="events"/>
        <?php $activeFilterCount = collect($filters)->filter(fn ($value, $key) => filled($value) && ! in_array($key, ['sort', 'status'], true))->count(); ?>
        @php($hasFilters = $activeFilterCount || ($filters['status'] ?? null) || in_array($filters['sort'] ?? null, ['upcoming', 'past'], true))
        <nav class="seller-status-grid owner-status-navigation" aria-label="Event status">
            @foreach(array_merge(['all'], $statuses) as $status)
                <?php $params = array_filter(array_replace($filters, ['status' => $status === 'all' ? null : $status]), fn ($value) => $value !== null && $value !== ''); ?>
                <a class="seller-status-tile" href="{{ \App\Support\LocationScope::detailUrl('/account/events', $params) }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif><strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ ucfirst($status) }}</span></a>
            @endforeach
        </nav>
        <details class="search-disclosure owner-search-disclosure" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($activeFilterCount)<small>({{ $activeFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $activeFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form class="panel saved-search" method="get" action="/account/events">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if($filters['series'] ?? null)<input type="hidden" name="series" value="{{ $filters['series'] }}">@endif
            @if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <label for="owned-event-search">Search your events<input type="search" id="owned-event-search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search your events"></label>
            @if(request()->attributes->get('site')->isNetwork())
                <x-community-id-filter :places="$places" :selected="$filters['location'] ?? null" field="location" label="Community" empty-label="All communities"/>
            @endif
            <label>Category<select name="category"><option value="">All categories</option>@foreach(\App\Support\Community::EVENTS as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            @if($filters['sort'] ?? null)<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
            <button class="button button-primary">Search</button>
        </form>
        </details>
        @if($hasFilters)
            <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/events') }}">Reset event filters</a>
        @endif
        @if($filters['series'] ?? null)<p class="notice">Showing one recurring series. <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/events', ['series' => $filters['series'], 'sort' => 'upcoming']) }}">Upcoming occurrences</a> · <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/events', ['series' => $filters['series'], 'sort' => 'recent']) }}">All series dates and history</a> · <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/events') }}">Return to all events</a></p>@endif
        <div class="browse-results-tools">
            <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('event', $items->total()) }} found</p>
            <x-browse-results-sort path="/account/events" :filters="$filters + \App\Support\LocationScope::detailParams()" :options="['recent' => 'All dates, latest first', 'upcoming' => 'Upcoming and ongoing', 'past' => 'Past events']"/>
        </div>
        @if($items->contains(fn ($item) => $item->canCancel()))
        <details class="panel form-stack mb-4"><summary>Cancel selected events</summary><form method="post" id="event-batch-cancel" action="{{ \App\Support\LocationScope::detailUrl('/account/events/cancel-selected') }}" class="form-stack mt-2">@csrf
                    @if($filters['series'] ?? null)<input type="hidden" name="series" value="{{ $filters['series'] }}">@endif
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
            <p class="field-note">Choose up to eight eligible events using the checkboxes below. Pending submissions can be withdrawn; upcoming or ongoing approved events can be cancelled. Existing discussions remain intact.</p>
            <label>Private cancellation note<input name="cancellation_note" maxlength="300"></label>
            <label class="checkbox-line"><input type="checkbox" name="confirm_cancel" value="1" required> Confirm cancellation of the selected events</label><button class="button button-outline">Cancel selected events</button>
        </form></details>
        @endif
        @if(config('network.recurring_events') && $items->contains(fn ($item) => in_array($item->status, ['pending', 'approved', 'rejected'], true) && !$item->scheduleStarted() && (!$item->isDateOnly() || \App\Support\EventSchedule::available())))
            <details class="panel form-stack mb-4"><summary>Update shared event details</summary>
                <form id="event-batch-edit" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/events/revise-selected') }}" class="form-stack mt-3">@csrf
                    @if($filters['series'] ?? null)<input type="hidden" name="series" value="{{ $filters['series'] }}">@endif
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                    <p class="field-note">Choose up to eight upcoming occurrences below. Update one shared field at a time. Dates and descriptions stay unchanged; title changes also update linked discussions. Changed events require independent review.</p>
                    <label>Field<select name="field"><option value="venue">Venue</option><option value="title">Title</option><option value="organizer">Organizer</option><option value="event_url">Event website</option></select></label>
                    <label>New value<input name="value" maxlength="1024" data-event-batch-value><small class="field-note">Leave blank only to remove an event website.</small></label>
                    <label class="checkbox-line"><input type="checkbox" name="confirm_update" value="1" required> Confirm changes to selected events</label>
                    <button class="button button-outline">Update selected events</button>
                </form>
            </details>
        @endif
        @if(config('network.recurring_events') && $items->contains(fn ($item) => in_array($item->status, ['pending', 'approved', 'rejected'], true) && !$item->scheduleStarted() && (!$item->isDateOnly() || \App\Support\EventSchedule::available())))
            <details class="panel form-stack mb-4"><summary>Reschedule selected events</summary>
                <form id="event-batch-shift" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/events/shift-selected') }}" class="form-stack mt-3">@csrf
                    @if($filters['series'] ?? null)<input type="hidden" name="series" value="{{ $filters['series'] }}">@endif
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                    <p class="field-note">Move up to eight upcoming occurrences by the same number of calendar days. Local start and end times stay the same; changed dates require independent review.</p>
                    <label>Days to move<input type="number" name="days" min="-30" max="30" required><small class="field-note">Use a negative number to move earlier or a positive number to move later.</small></label>
                    <label class="checkbox-line"><input type="checkbox" name="confirm_shift" value="1" required> Confirm rescheduling</label>
                    <button class="button button-outline">Reschedule selected events</button>
                </form>
            </details>
        @endif
        <section class="seller-listing-grid">
            @forelse($items as $item)
                <article class="panel seller-listing-card">
                    <div class="event-discovery-card"><div class="event-date-tile"><strong>{{ $item->localStart()->format('j') }}</strong><span>{{ $item->localStart()->format('M') }}</span></div><div><span class="member-listing-status" data-status="{{ $item->status }}">{{ ucfirst($item->status) }}</span><h2>{{ $item->title }}</h2><p>{{ $item->startLabel('M j, Y · g:i a') }} · {{ $item->location->name }}</p><p>{{ $item->venue }}</p><p class="field-note">{{ \App\Support\Community::EVENTS[$item->category] }} · Reference #{{ $item->id }}</p></div></div>
                    @if(isset($series[$item->id]))
                        <p class="field-note">Series occurrence {{ $series[$item->id]->position }} of {{ $series[$item->id]->original_count }} · {{ ucfirst($series[$item->id]->frequency) }} at submission</p>
                        @if(\App\Support\EventSeriesIdentity::enabled())<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/events', ['series' => $series[$item->id]->series_key, 'sort' => 'upcoming']) }}">Manage this series</a>@endif
                    @endif
                    <p class="seller-lifecycle-note">{{ match($item->status) { 'pending' => 'Waiting for moderator approval.', 'approved' => 'Approved for the community calendar.', 'rejected' => 'Not approved for publication.', 'cancelled' => 'Public event marked cancelled.', 'withdrawn' => 'Submission withdrawn before publication.', default => ucfirst($item->status) } }}</p>
                    @if($item->cancellation_note)<p class="field-note">Private cancellation note · {{ $item->cancellation_note }}</p>@endif
                    @if(in_array($item->status, ['approved','cancelled'], true))<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/events/'.$item->id) }}">View event</a>@endif
                    @if(in_array($item->status, ['pending', 'approved', 'rejected'], true) && !$item->scheduleStarted() && (!$item->isDateOnly() || \App\Support\EventSchedule::available()))
                        @if(!array_key_exists($item->id, $linked) || ($linked[$item->id] && \App\Support\EventDiscussions::editable($item, $linked[$item->id])))
                            <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/events/'.$item->id.'/edit', $editParams) }}">Edit event</a>
                        @else
                            <p class="field-note">The linked discussion cannot currently be edited. You can cancel and reuse the event.</p>
                        @endif
                    @endif
                    @if(config('network.recurring_events') && in_array($item->status, ['pending', 'approved', 'rejected'], true) && !$item->scheduleStarted() && (!$item->isDateOnly() || \App\Support\EventSchedule::available()))
                        <label class="checkbox-line"><input form="event-batch-edit" type="checkbox" name="events[]" value="{{ $item->id }}"> Select for shared detail update</label>
                        <input form="event-batch-edit" type="hidden" name="versions[{{ $item->id }}]" value="{{ $item->contentVersion() }}">
                        @if($linked[$item->id] ?? null)<input form="event-batch-edit" type="hidden" name="thread_versions[{{ $item->id }}]" value="{{ $linked[$item->id]->contentVersion() }}">@endif
                        <label class="checkbox-line"><input form="event-batch-shift" type="checkbox" name="events[]" value="{{ $item->id }}"> Select for rescheduling</label>
                        <input form="event-batch-shift" type="hidden" name="versions[{{ $item->id }}]" value="{{ $item->contentVersion() }}">
                    @endif
                    <a class="text-link" href="{{ $composerUrl(['reuse' => $item->id]) }}">Reuse event details</a>
                    @if($item->canCancel())
                        <label class="checkbox-line"><input form="event-batch-cancel" type="checkbox" name="events[]" value="{{ $item->id }}"> Select for batch cancellation</label><input form="event-batch-cancel" type="hidden" name="versions[{{ $item->id }}]" value="{{ $item->contentVersion() }}">
                        <details class="seller-remove-listing"><summary>{{ $item->status === 'pending' ? 'Withdraw submission' : 'Cancel event' }}</summary>
                            <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/events/'.$item->id.'/cancel') }}" class="form-stack mt-3">@csrf<input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                                @if($filters['series'] ?? null)<input type="hidden" name="series" value="{{ $filters['series'] }}">@endif
                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                                <label>Private cancellation note<input name="cancellation_note" maxlength="300"></label><button class="button button-outline">{{ $item->status === 'pending' ? 'Confirm withdrawal' : 'Confirm cancellation' }}</button>
                            </form>
                        </details>
                    @endif
                </article>
            @empty<div class="panel market-results-empty"><h2>{{ $hasFilters ? 'No events match these filters.' : 'No events submitted yet.' }}</h2>@if($hasFilters)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/events') }}">View all my events</a>@else<a class="button button-primary" href="{{ $composerUrl() }}">Submit your first event</a>@endif</div>@endforelse
        </section>
        {{ $items->links() }}
    </div>
</x-layouts.site>
