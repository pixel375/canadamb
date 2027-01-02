@php
    $site = request()->attributes->get('site');
    $homeModules = app(\App\Support\NetworkSettings::class)->forSite($site)['modules'];
    $enabled = app(\App\Support\Marketplace::class)->enabled($site);
    $propertiesEnabled = \App\Support\PublicProperties::enabled($site);
    $distanceSearch = $site->isNetwork() && \App\Support\CommunityRadius::point($location) !== null;
    $place = $location->name ?? 'Manitoba';
    $scope = $site->isNetwork() && ($location || \App\Support\LocationScope::explicitAll($site)) ? '?location='.rawurlencode($location?->slug ?? '') : '';
    $homeBrowseLink = fn (string $path) => \App\Support\LocationScope::browseUrl($site, $path, $location);
    $eventsEnabled = $homeModules['events'] ?? false;
    $eventPostUrl = ($homeModules['community'] ?? false) ? '/community/new?type=event' : '/events/new';
    if ($site->isNetwork() && $location) {
        $eventPostUrl .= (str_contains($eventPostUrl, '?') ? '&' : '?').'location='.rawurlencode($location->slug);
    }
    $hero = match ($site->code) { 'network' => 'manitoba', 'brandon' => 'brandon', default => null };
@endphp
<x-layouts.site :preview="$preview ?? false" :location="$location" main-class="home-main">
    <div class="container">
        @php
            $searchMarket = $enabled && $homeShows('marketplace');
            $searchBusinesses = app(\App\Support\BusinessDirectory::class)->enabled($site) && $homeShows('businesses');
            $searchCommunity = ($homeModules['community'] ?? false) && $homeShows('community');
            $searchJobs = ($homeModules['jobs'] ?? false) && $homeShows('jobs');
            $searchNews = $newsEnabled && ! $newsComingSoon && $homeShows('news');
            $searchEvents = $eventsEnabled && $homeShows('events');
            $searchProperties = $propertiesEnabled && $homeShows('real-estate');
            $searchDefault = collect(['marketplace' => $searchMarket, 'businesses' => $searchBusinesses, 'community' => $searchCommunity,
                'jobs' => $searchJobs, 'news' => $searchNews, 'events' => $searchEvents, 'real-estate' => $searchProperties])->filter()->keys()->first();
        @endphp
        @if($searchDefault)
            <details class="search-disclosure home-search-disclosure">
                <summary><x-icon name="search" size="18"/> Search {{ $place }} <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <section class="home-unified-search" aria-label="Search your community">
                <div class="home-search-tools">
                    <fieldset class="home-search-modes">
                        <legend class="sr-only">Choose what to search</legend>
                        @if($searchMarket)<label class="home-search-mode"><input type="radio" name="home-search-mode" value="marketplace" @checked($searchDefault === 'marketplace')><span>Marketplace</span></label>@endif
                        @if($searchBusinesses)<label class="home-search-mode"><input type="radio" name="home-search-mode" value="businesses" @checked($searchDefault === 'businesses')><span>Businesses</span></label>@endif
                        @if($searchCommunity)<label class="home-search-mode"><input type="radio" name="home-search-mode" value="community" @checked($searchDefault === 'community')><span>Discussions</span></label>@endif
                        @if($searchJobs)<label class="home-search-mode"><input type="radio" name="home-search-mode" value="jobs" @checked($searchDefault === 'jobs')><span>Jobs</span></label>@endif
                        @if($searchNews)<label class="home-search-mode"><input type="radio" name="home-search-mode" value="news" @checked($searchDefault === 'news')><span>News</span></label>@endif
                        @if($searchEvents)<label class="home-search-mode"><input type="radio" name="home-search-mode" value="events" @checked($searchDefault === 'events')><span>Events</span></label>@endif
                        @if($searchProperties)<label class="home-search-mode"><input type="radio" name="home-search-mode" value="real-estate" @checked($searchDefault === 'real-estate')><span>Real Estate</span></label>@endif
                    </fieldset>
                    <div class="home-search-forms">
                        @if($searchMarket)
                            <form class="home-search-form" data-home-search-section="marketplace" action="/marketplace" method="get" role="search">
                                <x-icon name="search" size="19"/>
                                <label class="sr-only" for="home-search-marketplace">Search Marketplace listings</label>
                                <input id="home-search-marketplace" type="search" name="q" maxlength="100" placeholder="Search listings, vehicles, furniture...">
                                @if($site->isNetwork() && ($location || \App\Support\LocationScope::explicitAll($site)))<input type="hidden" name="location" value="{{ $location?->slug ?? '' }}">@endif
                                <button class="button button-primary" type="submit">Search listings</button>
                                @if($distanceSearch)<x-home-search-radius :location="$location"/>@endif
                            </form>
                        @endif
                        @if($searchBusinesses)
                            <form class="home-search-form" data-home-search-section="businesses" action="/businesses" method="get" role="search">
                                <x-icon name="search" size="19"/>
                                <label class="sr-only" for="home-search-businesses">Search local businesses</label>
                                <input id="home-search-businesses" type="search" name="q" maxlength="100" placeholder="Search shops, services, and businesses...">
                                @if($site->isNetwork() && ($location || \App\Support\LocationScope::explicitAll($site)))<input type="hidden" name="location" value="{{ $location?->slug ?? '' }}">@endif
                                <button class="button button-primary" type="submit">Find businesses</button>
                                @if($distanceSearch)<x-home-search-radius :location="$location"/>@endif
                            </form>
                        @endif
                        @if($searchCommunity)
                            <form class="home-search-form" data-home-search-section="community" action="/community" method="get" role="search">
                                <x-icon name="search" size="19"/>
                                <label class="sr-only" for="home-search-community">Search discussion topics</label>
                                <input id="home-search-community" type="search" name="q" maxlength="100" placeholder="Search questions and conversations...">
                                @if($site->isNetwork() && ($location || \App\Support\LocationScope::explicitAll($site)))<input type="hidden" name="location" value="{{ $location?->slug ?? '' }}">@endif
                                <button class="button button-primary" type="submit">Find discussions</button>
                            </form>
                        @endif
                        @if($searchJobs)
                            <form class="home-search-form" data-home-search-section="jobs" action="/jobs" method="get" role="search">
                                <x-icon name="search" size="19"/>
                                <label class="sr-only" for="home-search-jobs">Search jobs</label>
                                <input id="home-search-jobs" type="search" name="q" maxlength="100" placeholder="Search local jobs and opportunities...">
                                @if($site->isNetwork() && ($location || \App\Support\LocationScope::explicitAll($site)))<input type="hidden" name="location" value="{{ \App\Support\LocationScope::jobValue($location) }}">@endif
                                <button class="button button-primary" type="submit">Find jobs</button>
                                @if($distanceSearch)<x-home-search-radius :location="$location"/>@endif
                            </form>
                        @endif
                        @foreach(['news' => [$searchNews, 'Search headlines and notices...', 'Find news'], 'events' => [$searchEvents, 'Search events and venues...', 'Find events'], 'real-estate' => [$searchProperties, 'Search homes, rentals and land...', 'Find properties']] as $mode => [$available, $placeholder, $button])
                            @if($available)
                                <form class="home-search-form" data-home-search-section="{{ $mode }}" action="/{{ $mode }}" method="get" role="search">
                                    <x-icon name="search" size="19"/><label class="sr-only" for="home-search-{{ $mode }}">{{ $button }}</label>
                                    <input id="home-search-{{ $mode }}" type="search" name="q" maxlength="100" placeholder="{{ $placeholder }}">
                                    @if($site->isNetwork() && ($location || \App\Support\LocationScope::explicitAll($site)))<input type="hidden" name="location" value="{{ $location?->slug ?? '' }}">@endif
                                    <button class="button button-primary" type="submit">{{ $button }}</button>
                                    @if($distanceSearch && $mode !== 'news')<x-home-search-radius :location="$location"/>@endif
                                </form>
                            @endif
                        @endforeach
                    </div>
                </div>
            </section>
            </details>
        @endif
        <div class="home-lead-grid">
        <section class="hero{{ $hero ? ' hero-photo' : '' }}" aria-labelledby="hero-title">
            @if($hero)<img class="hero-image hero-{{ $hero }}" src="/images/{{ $hero }}.webp" alt="" fetchpriority="high">@endif
            <div class="hero-content">
                <p class="hero-location"><x-icon name="pin" size="16"/> {{ $location ? $location->name.', Manitoba' : 'Manitoba, Canada' }}</p>
                <h1 id="hero-title">{{ $site->tagline }}</h1>
                <p class="hero-description">{{ $site->description }}</p>
            </div>
            @if($hero)<a class="hero-credit" href="/photo-credits">{{ $hero === 'brandon' ? 'Brandon from North Hill' : 'Canola fields in Manitoba' }}</a>@endif
        </section>
        <aside class="home-explore-panel" aria-labelledby="home-explore-title">
            <div class="home-explore-heading">
                
                <h2 id="home-explore-title">Explore {{ $place }}</h2>
                
            </div>
            <div class="home-explore-links">
                @if($enabled)
                    <a href="/marketplace{{ $scope }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="marketplace" size="23"/></span>
                        <span><strong>Marketplace</strong><small>Browse local classifieds</small></span>

                    </a>
                @endif
                @if(\App\Support\PublicProperties::moduleEnabled($site))
                    <a href="/real-estate{{ $scope }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="house" size="23"/></span>
                        <span><strong>Real Estate</strong><small>{{ \App\Support\PublicProperties::enabled($site) ? 'Homes, rentals and land' : 'Homes, rentals and land · Listings coming soon' }}</small></span>

                    </a>
                @endif
                @if($homeModules['community'] ?? false)
                    <a href="{{ $homeBrowseLink('/community') }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="discussions" size="23"/></span>
                        <span><strong>Discussions</strong><small>Connect with your neighbours</small></span>

                    </a>
                @endif
                @if($homeModules['events'] ?? false)
                    <a href="{{ $homeBrowseLink('/events') }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="calendar" size="23"/></span>
                        <span><strong>Events</strong><small>See what's happening locally</small></span>

                    </a>
                @endif
                @if(app(\App\Support\BusinessDirectory::class)->enabled($site))
                    <a href="{{ $homeBrowseLink('/businesses') }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="building" size="23"/></span>
                        <span><strong>Businesses</strong><small>Shops and services nearby</small></span>

                    </a>
                @endif
                @if($homeModules['jobs'] ?? false)
                    <a href="{{ $homeBrowseLink('/jobs') }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="briefcase" size="23"/></span>
                        <span><strong>Jobs</strong><small>Find opportunities in your area</small></span>

                    </a>
                @endif
                @if($newsEnabled)
                    <a href="{{ $homeBrowseLink('/news') }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="news" size="23"/></span>
                        <span><strong>News</strong><small>Local headlines and notices</small></span>
                    </a>
                @endif
                    <a href="{{ \App\Support\LocationScope::detailUrl('/communities') }}" class="home-explore-link">
                        <span class="home-explore-icon"><x-icon name="map" size="23"/></span>
                        <span><strong>Communities</strong><small>Explore cities and towns</small></span>

                    </a>
            </div>
        </aside>
        </div>

        @if(($latestProperties ?? collect())->isNotEmpty())
            <section class="homepage-section" aria-labelledby="home-property-title">
                <div class="section-heading">
                    <h2 id="home-property-title">Real Estate</h2>
                    <a class="text-link" href="{{ $homeBrowseLink('/real-estate') }}">All properties</a>
                </div>
                <div class="property-result-grid property-discovery-grid">
                    @foreach($latestProperties as $property)<x-property-card :item="$property"/>@endforeach
                </div>
            </section>
        @endif

        @if($newsEnabled && $homeShows('news'))
            <section class="homepage-section" aria-labelledby="news-title">
                <div class="section-heading">
                    <h2 id="news-title">Latest news</h2>
                    @unless($preview ?? false)
                        <a class="text-link" href="{{ $homeBrowseLink('/news') }}">All news</a>
                    @endunless
                </div>
                <div class="home-news-grid">
                    @forelse($articles as $article)
                        <article class="panel home-news-card">
                            <p class="section-label">{{ $article->coverageLabel() }}</p>
                            <h3>
                                @if($preview ?? false)
                                    {{ $article->title }}
                                @else
                                    <a class="discovery-title-link" href="{{ \App\Support\LocationScope::detailUrl('/news/'.$article->id) }}">{{ $article->title }}</a>
                                @endif
                            </h3>
                            <p class="field-note">{{ $article->source->name }} · <time datetime="{{ $article->source_date->toDateString() }}">{{ $article->source_date->format('M j, Y') }}</time></p>
                        </article>
                    @empty
                        <div class="panel home-news-empty">
                            @unless($newsComingSoon)<x-icon name="news" size="20"/>@endunless
                            <p>{{ $newsComingSoon ? 'News feature coming soon.' : 'No published news here yet' }}</p>
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        <div class="home-content-grid">
        @if($enabled && $homeShows('marketplace'))
        <section class="homepage-section" aria-labelledby="market-title">
            <div class="section-heading">
                <div><p class="section-label"><x-icon name="marketplace" size="15"/> Marketplace</p><h2 id="market-title">Latest in {{ $place }}</h2></div>
                @unless($preview ?? false)<a class="text-link" href="/marketplace?{{ http_build_query(\App\Support\LocationScope::preserveAll(['view' => 'all'] + ($site->isNetwork() && $location ? ['location' => $location->slug] : []))) }}">View all listings</a>@endunless
            </div>
            @if($latest->isEmpty())
                <div class="empty-state">
                    <span class="empty-icon"><x-icon name="tag" size="25"/></span>
                    <div><h3>No active listings yet</h3>@unless($preview ?? false)<div class="home-empty-actions"><a class="text-link home-empty-link" href="/marketplace{{ $scope }}">Browse categories</a>@if($site->isNetwork() && $location)<a class="text-link home-empty-link" href="/marketplace?view=all&amp;location=">All Manitoba listings</a>@endif</div>@endunless</div>
                    @unless($preview ?? false)<a class="button button-outline" href="{{ $homeBrowseLink('/marketplace/new') }}"><x-icon name="plus" size="16"/> Post a listing</a>@endunless
                </div>
            @else
                <div class="listing-grid">@foreach($latest as $item)<x-listing-card :item="$item" :preview="$preview ?? false"/>@endforeach</div>
            @endif
        </section>
        @endif

        @if(app(\App\Support\BusinessDirectory::class)->enabled($site) && $homeShows('business-updates'))
            <section class="homepage-section" aria-labelledby="business-title">
                <div class="section-heading">
                    <h2 id="business-title">Business updates</h2>
                    @unless($preview ?? false)<a class="text-link" href="{{ $homeBrowseLink('/business-updates') }}">View all updates</a>@endunless
                </div>
                <div class="panel">
                    @forelse($businessUpdates as $update)
                        <article class="item-row">
                            <div><h3>@if($preview ?? false){{ $update->title }}@else<a href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$update->branch->business->slug) }}">{{ $update->title }}</a>@endif</h3><p>{{ $update->branch->business->name }} · {{ $update->branch->location->name }}</p></div>
                            <time datetime="{{ $update->published_at->toDateString() }}">{{ $update->published_at->format('M j, Y') }}</time>
                        </article>
                    @empty
                        <div class="home-business-empty">
                            <span class="home-business-empty-icon" aria-hidden="true"><x-icon name="building" size="23"/></span>
                            <div>
                                <h3>Discover local businesses</h3>
                                <p>Find shops and services near you.</p>
                                @unless($preview ?? false)<div class="home-empty-actions"><a class="text-link home-empty-link" href="{{ $homeBrowseLink('/businesses') }}">Browse the directory</a>@if($site->isNetwork() && $location)<a class="text-link home-empty-link" href="/businesses?location=">All Manitoba businesses</a>@endif</div>@endunless
                            </div>
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        </div>

        @if((($homeModules['community'] ?? false) && $homeShows('community')) || (($homeModules['events'] ?? false) && $homeShows('events')) || (($homeModules['jobs'] ?? false) && $homeShows('jobs')))
            <section class="home-community-section" aria-labelledby="home-community-title">
                <div class="home-community-heading">
                    <div>
                        
                        <h2 id="home-community-title">Around {{ $place }}</h2>
                        
                    </div>
                    @unless($preview ?? false)
                        @if(($homeModules['community'] ?? false) && $homeShows('community'))<a class="text-link" href="{{ $homeBrowseLink('/community') }}">Explore discussions</a>@endif
                    @endunless
                </div>
                <div class="community-activity home-community-grid">
                    @if(($homeModules['community'] ?? false) && $homeShows('community'))
                        <section class="home-community-card" aria-labelledby="home-discussions-title">
                            <header class="home-community-card-heading">
                                <span class="home-community-card-icon" aria-hidden="true"><x-icon name="discussions" size="22"/></span>
                                <div><h3 id="home-discussions-title">Discussions</h3></div>
                            </header>
                            <div class="home-community-card-content">
                                @forelse($recentDiscussions as $thread)
                                    <article class="home-community-item">
                                        <p class="home-community-item-eyebrow">{{ \App\Support\Community::FORUMS[$thread->category] ?? 'Discussion' }} · {{ $thread->location?->name ?? 'Manitoba' }}</p>
                                        <h4>@if($preview ?? false){{ $thread->title }}@else<a href="{{ \App\Support\LocationScope::detailUrl('/community/'.$thread->id) }}">{{ $thread->title }}</a>@endif</h4>
                                        <p>{{ $thread->replies_count }} {{ \Illuminate\Support\Str::plural('reply', $thread->replies_count) }}@if($thread->last_activity_at) · <time datetime="{{ $thread->last_activity_at->toIso8601String() }}">{{ $thread->last_activity_at->diffForHumans() }}</time>@endif</p><p>{{ \Illuminate\Support\Str::limit($thread->body, 88) }}</p>
                                    </article>
                                @empty
                                    <div class="home-community-empty">
                                        <h4>Start a local conversation</h4>
                                        @if(!($preview ?? false) && $site->isNetwork() && $location)
                                            <a class="text-link" href="/community?location=">All Manitoba discussions</a>
                                        @endif
                                    </div>
                                @endforelse
                            </div>
                            @unless($preview ?? false)
                                <footer class="home-community-card-footer"><a href="{{ $recentDiscussions->isEmpty() ? $homeBrowseLink('/community/new') : $homeBrowseLink('/community') }}">{{ $recentDiscussions->isEmpty() ? 'Start a discussion' : 'Browse all discussions' }}</a></footer>
                            @endunless
                        </section>
                    @endif
                    @if(($homeModules['events'] ?? false) && $homeShows('events'))
                        <section class="home-community-card" aria-labelledby="home-events-title">
                            <header class="home-community-card-heading">
                                <span class="home-community-card-icon" aria-hidden="true"><x-icon name="calendar" size="22"/></span>
                                <div><h3 id="home-events-title">Upcoming events</h3></div>
                            </header>
                            <div class="home-community-card-content">
                                @forelse($upcomingEvents as $event)
                                    <article class="home-community-item home-community-event">
                                        <time class="home-community-date" datetime="{{ $event->localStart()->toDateString() }}">
                                            <strong>{{ $event->localStart()->format('j') }}</strong><small>{{ $event->localStart()->format('M') }}</small>
                                        </time>
                                        <div>
                                            <h4>@if($preview ?? false){{ $event->title }}@else<a href="{{ \App\Support\LocationScope::detailUrl('/events/'.$event->id) }}">{{ $event->title }}</a>@endif</h4>
                                            <p>{{ $event->timeLabel() }} · {{ $event->location->name }}</p><p>{{ $event->venue }}</p>
                                        </div>
                                    </article>
                                @empty
                                    <div class="home-community-empty">
                                        <h4>Have an event to share?</h4>
                                        @if(!($preview ?? false) && $site->isNetwork() && $location)
                                            <a class="text-link" href="/events?location=">All Manitoba events</a>
                                        @endif
                                    </div>
                                @endforelse
                            </div>
                            @unless($preview ?? false)
                                <footer class="home-community-card-footer"><a href="{{ $upcomingEvents->isEmpty() ? $eventPostUrl : $homeBrowseLink('/events') }}">{{ $upcomingEvents->isEmpty() ? 'Submit an event' : 'View events calendar' }}</a></footer>
                            @endunless
                        </section>
                    @endif
                    @if(($homeModules['jobs'] ?? false) && $homeShows('jobs'))
                        <section class="home-community-card" aria-labelledby="home-jobs-title">
                            <header class="home-community-card-heading">
                                <span class="home-community-card-icon" aria-hidden="true"><x-icon name="briefcase" size="22"/></span>
                                <div><h3 id="home-jobs-title">Jobs</h3></div>
                            </header>
                            <div class="home-community-card-content">
                                @forelse($latestJobs as $job)
                                    <article class="home-community-item">
                                        <p class="home-community-item-eyebrow">{{ $job->branch->location->name }}</p>
                                        <h4>@if($preview ?? false){{ $job->title }}@else<a href="{{ \App\Support\LocationScope::detailUrl('/jobs/'.$job->id) }}">{{ $job->title }}</a>@endif</h4>
                                        <p>{{ $job->branch->business->name }}@if($job->payLabel()) · {{ $job->payLabel() }}@endif</p>@if($job->closing_on)<p>Apply by <time datetime="{{ $job->closing_on->toDateString() }}">{{ $job->closing_on->format('M j') }}</time></p>@endif
                                    </article>
                                @empty
                                    <div class="home-community-empty">
                                        <h4>Find work nearby</h4>
                                        @if(!($preview ?? false) && $site->isNetwork() && $location)
                                            <a class="text-link" href="/jobs?location=">All Manitoba jobs</a>
                                        @endif
                                        
                                    </div>
                                @endforelse
                            </div>
                            @unless($preview ?? false)
                                <footer class="home-community-card-footer"><a href="{{ $homeBrowseLink('/jobs') }}">Browse local jobs</a></footer>
                            @endunless
                        </section>
                    @endif
                </div>
            </section>
        @endif

        @unless($preview ?? false)
        <section class="network-strip" aria-label="Manitoba community network">
            <span class="location-icon"><x-icon name="building"/></span>
            @if($site->isNetwork())
                <div><h2>Explore Manitoba Communities</h2><p>Discover towns and cities across Manitoba and find local listings, news and events.</p></div>
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/communities') }}">All communities</a>
            @else
                <div><h2>Explore Manitoba Communities</h2><p>Discover towns and cities across Manitoba.</p></div>
                <a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/communities') }}">View communities</a>
            @endif
        </section>
        @if($site->isNetwork() && $activePortals->isNotEmpty())
            <section class="home-portal-directory" aria-label="Dedicated community websites">
                @foreach($activePortals as $portal)
                    <a class="panel home-portal-link" href="{{ \App\Support\NetworkUrl::to($portal) }}">
                        <span class="home-portal-accent" style="background:{{ $portal->accentCss() }}"></span>
                        <span><strong>{{ $portal->name }}</strong><small>{{ $portal->location->name }}, Manitoba</small></span>

                    </a>
                @endforeach
            </section>
        @endif
        @endunless
    </div>
</x-layouts.site>
