<?php
    $eventSite = request()->attributes->get('site');
    $eventDetailUrl = fn ($id) => \App\Support\LocationScope::detailUrl('/events/'.$id, $returnFilters ? ['from_events' => $returnFilters] : []);
    $activeCount = collect($filters)->filter(fn ($value, $key) => filled($value) && !in_array($key, ['location', 'page'], true) && ($key !== 'sort' || $value !== 'upcoming'))->count();
    $visibleCount = $activeCount + (request()->filled('location') && $eventSite->isNetwork() ? 1 : 0);
    $clearUrl = \App\Support\LocationScope::browseUrl($eventSite, '/events', $place);
    $wideFilters = array_diff_key($returnFilters, ['radius' => true, 'location' => true, 'page' => true]);
    if (($wideFilters['sort'] ?? null) === 'nearest') {
        unset($wideFilters['sort']);
    }
    $wideUrl = '/events?'.http_build_query($wideFilters + ['location' => '']);
    $createEventUrl = app(\App\Support\Community::class)->enabled($eventSite, 'community') ? '/community/new?type=event' : '/events/new';
    if ($eventSite->isNetwork() && ($place || \App\Support\LocationScope::explicitAll($eventSite))) {
        $createEventUrl .= (str_contains($createEventUrl, '?') ? '&' : '?').'location='.rawurlencode($place?->slug ?? '');
    }
?>
<x-layouts.site title="Events in Discussions" :location="$place">
    <div class="container page-shell browse-page">
        <div class="page-intro"><div><h1>Community events</h1><p>@if(isset($filters['radius'])) Find upcoming events within {{ $filters['radius'] }} km of {{ $place?->name }} (straight-line distance). Communities without known coordinates are excluded. @else Find upcoming events in {{ $place?->name ?? 'Manitoba' }}. @endif</p></div><a class="button button-primary" href="{{ $createEventUrl }}">Submit an event</a></div>
        <div class="inline-actions mb-4">
            @if(app(\App\Support\Community::class)->enabled($eventSite, 'community'))<a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/community', $place) }}"><x-icon name="discussions" size="17"/> Discussions</a>@endif
            @auth<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/events') }}">My events</a>@endauth
        </div>
        <form class="browse-compact-selector mb-4" method="get" action="/events">
            @foreach(array_diff_key($returnFilters, array_flip(['category', 'period', 'page'])) as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label class="sr-only" for="event-period">Period</label><select id="event-period" name="period" data-quick-filter>
                @foreach(['' => 'All upcoming', 'weekend' => 'This weekend', 'week' => 'Next 7 days', 'today' => 'Today', 'month' => 'Next 30 days'] as $key => $label)<option value="{{ $key }}" @selected(($filters['period'] ?? '') === $key)>{{ $label }}</option>@endforeach
            </select>
            <label class="sr-only" for="event-category">Category</label><select id="event-category" name="category" data-quick-filter><option value="">All categories</option>
                @foreach(\App\Support\Community::EVENTS as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>@endforeach
            </select>
            <noscript><button type="submit" class="button button-outline">Apply</button></noscript>
        </form>
        <div class="browse-workspace">
        <details class="search-disclosure browse-sidebar" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Event filters @if($visibleCount)<small>({{ $visibleCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form method="get" action="/events" class="panel filter-bar">
            <label>Search events<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
            @foreach(array_intersect_key($returnFilters, array_flip(['category', 'period', 'month', 'day'])) as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            @if($places->isNotEmpty())
                <x-community-filter :places="$places" :selected="$filters['location'] ?? null"/>
                <x-marketplace-radius :selected="$filters['radius'] ?? null"/>
            @elseif(\App\Support\CommunityRadius::point($eventSite->location) !== null)
                <a class="text-link radius-network-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/events?'.http_build_query(['location' => $eventSite->location->slug, 'radius' => 50])) }}">Browse within 50 km on CanadaMB</a>
            @endif
            @if(($filters['sort'] ?? null) === 'nearest')<input type="hidden" name="sort" value="nearest">@endif
            <button class="button button-primary">Filter events</button>
            @if($activeCount)<a class="text-link" href="{{ $clearUrl }}">Clear filters</a>@endif
        </form>
        </details>
        <div class="browse-results-column">
                <x-browse-filter-chips path="/events" :filters="$filters"/>
        @if(isset($filters['radius']))<p class="field-note mb-4"><a class="text-link" href="{{ $wideUrl }}">Search all Manitoba</a></p>@endif
        @if($month)
            @php
                $calendarFilters = array_intersect_key($returnFilters, array_flip(['q', 'category', 'location', 'period', 'radius', 'sort']));
                $currentMonth = $month->format('Y-m');
                $calendarUrl = fn (array $values) => '/events?'.http_build_query(\App\Support\LocationScope::preserveAll($calendarFilters + $values));
            @endphp
            <section class="panel mb-4" aria-label="Monthly event calendar">
                <h2 class="sr-only">{{ $month->format('F Y') }}</h2>
                <div class="event-calendar-navigation">
                    <a class="text-link" href="{{ $calendarUrl(['month' => $month->subMonth()->format('Y-m')]) }}" aria-label="Previous month">Previous</a>
                    <form method="get" action="/events">
                        @foreach($calendarFilters as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                        <label class="sr-only" for="event-calendar-month">Calendar month</label>
                        <input type="month" id="event-calendar-month" name="month" value="{{ $currentMonth }}" pattern="[0-9]{4}-[0-9]{2}" required data-quick-filter>
                        <noscript><button class="button button-outline" type="submit">Go</button></noscript>
                    </form>
                    <a class="text-link" href="{{ $calendarUrl(['month' => $month->addMonth()->format('Y-m')]) }}" aria-label="Next month">Next</a>
                </div>
                <div class="calendar-grid">
                    @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<span class="calendar-label">{{ $weekday }}</span>@endforeach
                    @for($i = 1; $i < $month->dayOfWeekIso; $i++)<span aria-hidden="true"></span>@endfor
                    @for($number = 1; $number <= $month->daysInMonth; $number++)
                        @php($date = $month->setDay($number)->toDateString())
                        @if(isset($calendar[$date]))
                            <a class="calendar-day calendar-active" href="{{ $calendarUrl(['month' => $currentMonth, 'day' => $date]) }}" aria-label="{{ $month->setDay($number)->format('F j') }} · {{ $calendar[$date] }} {{ \Illuminate\Support\Str::plural('event', $calendar[$date]) }}" @if(($filters['day'] ?? null) === $date) aria-current="date" @endif>{{ $number }} <span aria-hidden="true">· {{ $calendar[$date] }}</span></a>
                        @else<span class="calendar-day">{{ $number }}</span>@endif
                    @endfor
                </div>
                @if(isset($filters['day']))<a class="text-link mt-3" href="{{ $calendarUrl(['month' => $currentMonth]) }}">Show the whole month</a>@endif
                <div class="form-stack mt-4" aria-label="Events by day">
                    <h3>Day-by-day agenda</h3>
                    @foreach(collect($agenda)->sortKeys() as $date => $entries)
                        @if(isset($filters['day']) && $filters['day'] !== $date) @continue @endif
                        <details @if(($filters['day'] ?? null) === $date) open @endif>
                            <summary>{{ \Carbon\CarbonImmutable::parse($date, 'America/Winnipeg')->format('l, M j') }} · {{ $calendar[$date] }} {{ \Illuminate\Support\Str::plural('event', $calendar[$date]) }}</summary>
                            <div class="form-stack mt-2">@foreach($entries as $entry)
                                <div><a class="text-link" href="{{ $eventDetailUrl($entry->id) }}">{{ $entry->title }}</a><p class="field-note">{{ $entry->venue }}</p></div>
                            @endforeach
                            @if(!isset($filters['day']) && $calendar[$date] > count($entries))<a class="text-link" href="{{ $calendarUrl(['month' => $currentMonth, 'day' => $date]) }}">View all events this day</a>@endif</div>
                        </details>
                    @endforeach
                    @if(!$agenda || (isset($filters['day']) && !isset($agenda[$filters['day']])))<p class="field-note">No upcoming events in this selection.</p>@endif
                </div>
            </section>
        @else<a class="button button-outline mb-4" href="/events?{{ http_build_query(\App\Support\LocationScope::preserveAll(array_filter($filters, fn ($value) => $value !== null && $value !== '') + ['month' => isset($filters['day']) ? substr($filters['day'], 0, 7) : now('America/Winnipeg')->format('Y-m')])) }}">{{ isset($filters['day']) ? 'Open selected month’s calendar' : 'Open this month’s calendar' }}</a>@endif
        @if($items->total())
            <div class="inline-actions mb-4"><a class="button button-outline" href="/events/calendar?{{ http_build_query(\App\Support\LocationScope::preserveAll(array_filter($filters, fn ($value) => $value !== null && $value !== ''))) }}">Download matching events (.ics)</a><span class="field-note">{{ min($items->total(), 50) }} of {{ $items->total() }} events, earliest first. Downloaded events won’t update automatically.</span></div>
        @endif
        <div class="section-heading browse-results-heading">
            <h2>{{ $items->total() }} matching {{ \Illuminate\Support\Str::plural('event', $items->total()) }}</h2>
            <x-browse-results-sort path="/events" :filters="$returnFilters" :options="['upcoming' => 'Upcoming first', 'nearest' => 'Nearest first']"/>
        </div>
        <div class="browse-feed">
            @forelse($items as $item)
                <article class="panel event-discovery-card"><div class="event-date-tile"><strong>{{ $item->localStart()->format('j') }}</strong><span>{{ $item->localStart()->format('M') }}</span></div><div>
                    <p class="section-label event-town"><x-icon name="pin" size="15"/> {{ $item->location->name }}@if($distance = \App\Support\CommunityRadius::label(isset($filters['radius']) ? $place : null, $item->location)) · {{ $distance }}@endif</p>
                    <p class="event-when"><time datetime="{{ $item->startDateValue() }}">{{ $item->localStart()->format($item->isDateOnly() ? 'D, M j, Y' : 'D, M j, Y · g:i a T') }}</time>
                        @if($item->isDateOnly())
                            <span class="event-date-only">Date only · Time not specified</span>
                        @endif</p>
                    <h2><a href="{{ $eventDetailUrl($item->id) }}">{{ $item->title }}</a></h2>
                    <p>{{ $item->venue }} · {{ \App\Support\Community::EVENTS[$item->category] }}</p>
                    @if(!$item->isDateOnly() && $item->localStart()->isPast() && $item->localEnd()?->isFuture())<p class="field-note">In progress</p>@endif
                    @if($item->endLabel())<p class="field-note">{{ $item->isDateOnly() ? 'Through' : 'Ends' }} {{ $item->endLabel('M j · g:i a T') }}</p>@endif<p class="field-note">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($item->body), 160) }}</p><a class="text-link" href="{{ $eventDetailUrl($item->id) }}">Event details</a>
                    @if(isset($discussionIds[$item->id]))<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$discussionIds[$item->id]) }}">Discussion <x-icon name="messages" size="16"/></a>@endif
                </div></article>
            @empty
                <div class="panel market-results-empty">
                    <h3>{{ $items->total() ? 'No events on this page' : ($activeCount ? 'No upcoming events match these filters.' : 'No upcoming events yet') }}</h3>
                    <div class="inline-actions">
                        @if($items->total())
                            <a class="button button-primary" href="{{ $items->url(1) }}">First page of events</a>
                        @endif
                        @if($activeCount)
                            <a class="button button-outline" href="{{ $clearUrl }}">Clear filters</a>
                        @endif
                        @if($eventSite->isNetwork() && $place)
                            <a class="button button-outline" href="{{ $wideUrl }}">Search all Manitoba</a>
                        @endif
                        <a class="text-link" href="{{ $createEventUrl }}">Submit an event</a>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $items->links() }}
        </div>
        </div>
    </div>
</x-layouts.site>
