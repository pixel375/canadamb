<?php
    $forumSite = request()->attributes->get('site');
    $forumPlace = \App\Support\LocationScope::forBrowsing($forumSite, $filters['location'] ?? null);
    $postParams = \App\Support\LocationScope::preserveAll(array_filter(['location' => $forumSite->isNetwork() ? $forumPlace?->slug : null, 'category' => $filters['category'] ?? null]));
    $postUrl = '/community/new'.($postParams ? '?'.http_build_query($postParams) : '');
    $categoryParams = \App\Support\LocationScope::preserveAll(array_filter(array_diff_key($filters, ['category' => true]), fn ($value) => $value !== null && $value !== ''));
    $activeCount = collect($filters)->filter(fn ($value, $key) => filled($value) && !in_array($key, ['location', 'page'], true) && ($key !== 'sort' || $value !== 'recent'))->count();
    $visibleCount = $activeCount + (request()->filled('location') && $forumSite->isNetwork() ? 1 : 0);
    $clearUrl = \App\Support\LocationScope::browseUrl($forumSite, '/community', $forumPlace);
    $eventUrl = '/community/new?'.http_build_query(['type' => 'event'] + array_intersect_key($postParams, ['location' => true]));
?>
<x-layouts.site title="Discussions" :location="$forumPlace">
    <div class="container page-shell">
        <div class="page-intro discussion-intro">
            <div>
                <h1>Discussions</h1>
                <p>Ask questions, share recommendations, and see what's happening nearby.</p>
            </div>
            <div class="discussion-intro-actions compact-forum-actions">
                @auth
                    @if(auth()->user()->hasVerifiedEmail())
                        <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/discussions') }}">My discussions</a>
                        <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/followed-discussions') }}"><x-icon name="bell" size="17"/> Following</a>
                    @endif
                @endauth
                <a class="button button-primary" href="{{ $postUrl }}"><x-icon name="plus" size="17"/> Start a discussion</a>
                @if($eventsEnabled)
                    <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl($forumSite, '/events', $forumPlace) }}">Events</a>
                @endif
            </div>
        </div>

        <div class="discussion-hub">
            <section class="discussion-feed" aria-labelledby="discussion-feed-title">
                <div class="discussion-section-heading browse-results-heading">
                    <h2 id="discussion-feed-title">Browse discussions</h2>
                    <div class="browse-results-tools">
                        <span class="discussion-count">{{ $threads->total() }} {{ \Illuminate\Support\Str::plural('topic', $threads->total()) }}</span>
                        <x-browse-results-sort path="/community" :filters="$filters" :options="['recent' => 'Recent activity', 'newest' => 'Newest topics', 'replies' => 'Most replies', 'trending' => 'Trending this week']"/>
                    </div>
                </div>
                <form class="browse-compact-selector" method="get" action="/community">
                    @foreach($categoryParams as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                    <label class="sr-only" for="forum-topic">Topic</label>
                    <select id="forum-topic" name="category" data-quick-filter><option value="">All topics</option>
                        @foreach(\App\Support\Community::FORUMS as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="button button-outline">Apply</button></noscript>
                </form>
                <details class="search-disclosure" @if($errors->any()) open @endif>
                    <summary><x-icon name="search" size="18"/> <span>Search discussions @if($visibleCount)<small>({{ $visibleCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
                    <form method="get" action="/community" class="panel filter-bar">
                        @if(isset($filters['sort']))<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
                        <label>Search discussions<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search conversations"></label>
                        <label>Category<select name="category"><option value="">All categories</option>@foreach(\App\Support\Community::FORUMS as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? null) === $key)>{{ $label }}</option>@endforeach</select></label>
                        @if(request()->attributes->get('site')->isNetwork())
                            <x-community-filter :places="$places" :selected="$filters['location'] ?? null"/>
                        @endif
                        <x-more-filters :filters="$filters" :fields="['topics', 'activity']">
                        <label>Topic status<select name="topics"><option value="">All public topics</option><option value="open" @selected(($filters['topics'] ?? '') === 'open')>Open for replies</option><option value="unanswered" @selected(($filters['topics'] ?? '') === 'unanswered')>Unanswered and open</option>@if(auth()->user()?->hasVerifiedEmail())<option value="following" @selected(($filters['topics'] ?? '') === 'following')>Topics I follow</option>@endif</select></label>
                        <label>Recent activity<select name="activity"><option value="">Any time</option><option value="7" @selected(($filters['activity'] ?? '') === '7')>Past 7 days</option><option value="30" @selected(($filters['activity'] ?? '') === '30')>Past 30 days</option></select></label>
                        </x-more-filters>
                        <button class="button button-primary" type="submit">Search</button>
                        @if($activeCount && $threads->isNotEmpty())
                            <a class="text-link" href="{{ $clearUrl }}">Clear search filters</a>
                        @endif
                    </form>
                </details>
                <x-browse-filter-chips path="/community" :filters="$filters"/>
                <div class="panel discussion-topics">
                    @if($threads->isEmpty())
                        @php
                            $activeFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '');
                            $wideFilters = array_diff_key($activeFilters, ['location' => true, 'page' => true]);
                        @endphp
                        <div class="discussion-empty">
                            <span class="discussion-empty-icon"><x-icon name="discussions" size="28"/></span>
                            <h3>{{ $threads->total() ? 'No discussions on this page' : ($activeCount ? 'No discussions match these filters' : 'Start the conversation') }}</h3>
                            <p>{{ $threads->total() ? 'Return to the first page of matching discussions.' : ($activeCount ? 'Try another category, or clear your filters to see more conversations.' : 'Have a question, a local tip, or something to share? Start the first discussion in your community.') }}</p>
                            <div class="discussion-empty-actions">
                                @if($threads->total())
                                    <a class="button button-primary" href="{{ $threads->url(1) }}">First page of discussions</a>
                                @endif
                                @if($activeCount)
                                    <a class="button button-outline" href="{{ $clearUrl }}">Clear search filters</a>
                                @endif
                                @if($forumSite->isNetwork() && $forumPlace)
                                    <a class="button button-outline" href="{{ '/community?'.http_build_query($wideFilters + ['location' => '']) }}">Search all Manitoba</a>
                                @endif
                                <a class="button button-primary" href="{{ $postUrl }}"><x-icon name="plus" size="16"/> Start a discussion</a>
                            </div>
                        </div>
                    @else
                        @foreach($threads as $thread)
                            <article class="discussion-topic">
                                <div class="discussion-topic-meta">
                                    <span>{{ \App\Support\Community::FORUMS[$thread->category] }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $thread->location?->name ?? 'Manitoba' }}</span>
                                    @if($thread->pinned)
                                        <span class="discussion-topic-pill">Pinned</span>
                                    @endif
                                </div>
                                <h3><a href="{{ \App\Support\LocationScope::detailUrl('/community/'.$thread->id, $browseContext) }}">{{ $thread->title }}</a></h3>
                                <p class="discussion-topic-excerpt">{{ \Illuminate\Support\Str::limit($thread->body, 150) }}</p>
                                <div class="discussion-topic-footer">
                                    <span class="discussion-topic-author">
                                        <x-member-avatar :member="$thread->author" class="discussion-mini-avatar"/>
                                        @if($thread->author)
                                            <a href="{{ \App\Support\LocationScope::detailUrl('/users/'.$thread->author->id) }}">{{ $thread->author->name }}</a>
                                        @else
                                            Former member
                                        @endif
                                    </span>
                                    <span><x-icon name="messages" size="15"/> {{ $thread->replies_count }} {{ \Illuminate\Support\Str::plural('reply', $thread->replies_count) }}</span>
                                    @if(($filters['sort'] ?? '') === 'trending')<span>{{ $thread->recent_replies_count }} {{ \Illuminate\Support\Str::plural('reply', $thread->recent_replies_count) }} in the past 7 days</span>@endif
                                    <span><x-icon name="clock" size="15"/> Active {{ $thread->last_activity_at?->diffForHumans() ?? 'recently' }}</span>
                                    @if($thread->locked)<span class="discussion-topic-locked">Locked</span>@endif
                                </div>
                            </article>
                        @endforeach
                    @endif
                </div>
                {{ $threads->links() }}
            </section>

            @if($eventsEnabled)
                <aside class="discussion-events" aria-labelledby="discussion-events-title">
                    <div class="discussion-events-heading">
                        <div>
                            <p class="section-label"><x-icon name="calendar" size="16"/> Local calendar</p>
                            <h2 id="discussion-events-title">Upcoming events</h2>
                            <p>Events over the next 60 days.</p>
                        </div>
                        
                    </div>
                    <div class="discussion-timeline">
                        @if($eventDays->isEmpty())
                            <div class="discussion-events-empty">
                                <x-icon name="calendar" size="27"/>
                                <p>No upcoming events posted yet.</p>
                                <a class="text-link" href="{{ $eventUrl }}">Submit an event</a>
                            </div>
                        @else
                            @foreach($eventDays as $date => $dayEvents)
                                @php($day = \Carbon\CarbonImmutable::parse($date, 'America/Winnipeg'))
                                <details class="discussion-day" {{ $loop->first ? 'open' : '' }}>
                                    <summary>
                                        <span class="discussion-day-date"><strong>{{ $day->format('j') }}</strong><small>{{ $day->format('M') }}</small></span>
                                        <span class="discussion-day-copy"><strong>{{ $day->format('l') }}</strong><small>{{ $dayEvents->count() }} {{ \Illuminate\Support\Str::plural('event', $dayEvents->count()) }}</small></span>
                                        <x-icon name="chevron-down" size="18"/>
                                    </summary>
                                    <div class="discussion-day-events">
                                        @foreach($dayEvents as $event)
                                            <article class="discussion-event">
                                                <time datetime="{{ $event->startDateValue() }}">{{ $event->localStart()->toDateString() < $date ? 'Ongoing' : $event->timeLabel() }}</time>
                                                <h3><a href="{{ \App\Support\LocationScope::detailUrl('/events/'.$event->id) }}">{{ $event->title }}</a></h3>
                                                <p>{{ $event->venue }} · {{ $event->location->name }}</p>
                                                @if(isset($eventDiscussionIds[$event->id]))<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$eventDiscussionIds[$event->id]) }}">Discussion</a>@endif
                                            </article>
                                        @endforeach
                                    </div>
                                </details>
                            @endforeach
                        @endif
                    </div>
                    <div class="discussion-events-footer">
                        <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/events', \App\Support\LocationScope::forBrowsing(request()->attributes->get('site'), $filters['location'] ?? null)) }}">Full events calendar</a>
                        <a class="text-link" href="{{ $eventUrl }}">Suggest an event</a>
                    </div>
                </aside>
            @endif
        </div>
    </div>
</x-layouts.site>
