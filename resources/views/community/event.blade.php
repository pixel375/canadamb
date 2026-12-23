@php
    $eventData = [
        '@context' => 'https://schema.org', '@type' => 'Event', 'name' => $item->title,
        'startDate' => $item->startDateValue(), 'endDate' => $item->endDateValue(),
        'description' => $item->body, 'url' => $canonical, 'eventStatus' => 'https://schema.org/'.($item->status === 'cancelled' ? 'EventCancelled' : 'EventScheduled'),
        'location' => ['@type' => 'Place', 'name' => $item->venue, 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $item->location->name, 'addressRegion' => 'MB', 'addressCountry' => 'CA']],
        'organizer' => ['@type' => 'Organization', 'name' => $item->organizer],
    ];
@endphp
<x-layouts.site :seo-title-override="$item->title.' in '.$item->location->name.' MB | CanadaMB Events'" :title="$item->title.' | Events in '.$item->location->name" :description="\Illuminate\Support\Str::limit($item->body, 155)" :canonical="$canonical" :structured-data="array_filter($eventData)">
    <div class="container page-shell">
        <?php $site = request()->attributes->get('site'); ?>
        <nav class="discussion-breadcrumb" aria-label="Event navigation">
            @if(app(\App\Support\Community::class)->enabled($site, 'community'))
                <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl($site, '/community', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Discussions</a>
                <x-icon name="chevron" size="14"/>
            @endif
            <a class="button button-outline event-return-link" href="{{ $browseReturn ?? \App\Support\LocationScope::browseUrl($site, '/events', \App\Support\LocationScope::currentBrowsing($site)) }}" data-event-return>{{ $browseReturn ? 'Back to results' : 'Events calendar' }}</a>
        </nav>
        <header class="panel public-business-hero">
            <div class="event-date-tile event-hero-date"><strong>{{ $item->localStart()->format('j') }}</strong><span>{{ $item->localStart()->format('M Y') }}</span></div>
            <div class="public-business-heading"><p class="section-label">{{ \App\Support\Community::EVENTS[$item->category] }} · {{ $item->location->name }}</p><h1>{{ $item->title }}</h1><p>{{ $item->localStart()->format($item->isDateOnly() ? 'l, F j, Y' : 'l, F j, Y · g:i a T') }}</p>
                @if($item->isDateOnly())
                    <p class="event-date-only">Date only · Time not specified</p>
                @endif
                <p>{{ $item->venue }} · {{ $item->location->name }}</p>
                <div class="detail-quick-actions inline-actions"><a class="button button-outline" href="#event-details">Event details</a><x-content-share :url="$canonical"/></div>
            </div>
        </header>
        @if($item->status === 'cancelled')<p class="notice notice-error"><strong>Cancelled</strong> · This event is no longer scheduled.</p>@endif
        @if($discussion)<div class="inline-actions mb-4"><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$discussion->id) }}">Join event discussion</a></div>@endif
        <div class="public-profile-layout">
            <div class="public-profile-main"><section class="panel"><h2>About this event</h2><p class="prose-text">{{ $item->body }}</p></section>
                @if($related->isNotEmpty())
                    <section class="panel"><h2>More upcoming events in {{ $item->location->name }}</h2>
                        @foreach($related as $event)<article class="item-row"><div><h3><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/events/'.$event->id) }}">{{ $event->title }}</a></h3><p>{{ $event->startLabel('M j · g:i a T') }} · {{ $event->venue }}</p></div></article>@endforeach
                    </section>
                @endif
            </div>
            <aside class="public-profile-aside"><section class="panel form-stack">
                <h2 id="event-details" tabindex="-1" data-section-link-target>Event details</h2><x-content-report-link type="event" :target="$item->id"/>
                <div class="business-contact-row"><x-icon name="calendar" size="20"/><div><h3>When</h3><p><time datetime="{{ $item->startDateValue() }}">{{ $item->startLabel('l, F j, Y · g:i a T') }}</time>@if($item->endLabel()) to <time datetime="{{ $item->endDateValue() }}">{{ $item->endLabel('M j · g:i a T') }}</time>@endif</p></div></div>
                <div class="business-contact-row"><x-icon name="pin" size="20"/><div><h3>Venue</h3><p>{{ $item->venue }} · {{ $item->location->name }}</p></div></div>
                <div class="business-contact-row"><x-icon name="person" size="20"/><div><h3>Organizer</h3><p>{{ $item->organizer }}</p></div></div>
                @if($item->status === 'approved')
                    <a class="button button-outline" href="/events/{{ $item->id }}/calendar">Add to my calendar (.ics)</a>
                    <p class="field-note">Import this snapshot into your calendar app. Future changes and cancellations are not synchronized.</p>
                    @if(!$item->isDateOnly() && $item->localStart()->utc()->subHour()->isFuture())
                        <details><summary>Include a calendar reminder</summary>
                            <div class="form-stack mt-2">
                                <a class="text-link" href="/events/{{ $item->id }}/calendar?reminder=60">1 hour before</a>
                                @if($item->localStart()->utc()->subDay()->isFuture())<a class="text-link" href="/events/{{ $item->id }}/calendar?reminder=1440">24 hours before</a>@endif
                                <p class="field-note">Your calendar app controls reminders.</p>
                            </div>
                        </details>
                    @endif
                @endif
                @if($seriesAvailable)<a class="button button-outline" href="/events/{{ $item->id }}/series-calendar">Download upcoming published series (.ics)</a><p class="field-note">Calendar snapshot; future changes are not synchronized.</p>@endif
                @if($item->event_url && $item->status === 'approved')<a class="button button-primary" rel="nofollow ugc" href="{{ $item->event_url }}">Event or ticket information</a>@endif
                @if(auth()->id() === $item->author_id)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/events', $ownerSeries ? ['series' => $ownerSeries->series_key, 'sort' => 'upcoming'] : []) }}">{{ $ownerSeries ? 'Manage this series' : 'Manage my events' }}</a>@endif
                <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl($site, '/events', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Find more local events</a>
            </section></aside>
        </div>
    </div>
</x-layouts.site>
