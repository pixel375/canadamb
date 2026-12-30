@props(['title' => null, 'description' => null, 'canonical' => null, 'preview' => false, 'location' => null, 'mainClass' => null, 'structuredData' => null, 'chat' => false, 'seoTitleOverride' => null, 'shareKind' => null, 'shareId' => null, 'shareAlt' => null])
<!doctype html>
<html lang="en-CA">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $seoPlace = $site->location?->name ?? 'Manitoba';
        $brand = $site->name.' '.$seoPlace.' Community';
        $seoTitle = $seoTitleOverride ?? ($title ? $title.' | '.$brand : ($site->seo_title ?? $brand));
        $seoDescription = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish(strip_tags($description ?? $site->overrides['seo_description'] ?? $site->description ?? '')), 160);
        $seoLanding = request()->is('/', 'marketplace', 'businesses', 'business-updates', 'community', 'jobs', 'events', 'news', 'real-estate', 'communities', 'faq', 'about', 'contact', 'safety', 'privacy-overview', 'photo-credits');
        // Filter combinations and pagination are useful to visitors, but
        // should not create an unlimited set of indexable discovery pages.
        $seoFiltered = $seoLanding && (request()->query->count() > 0 || request()->attributes->get('ignored_public_location_filter', false));
        $seoCanonical = $canonical ?? (request()->is('/') ? \App\Support\NetworkUrl::to($site) : ($seoLanding && !$seoFiltered ? \App\Support\NetworkUrl::to($site, '/'.request()->path()) : null));
        $seoNoindex = $preview || config('network.prelaunch') || config('network.staging') || ! config('network.public_indexing_enabled') || auth()->check() || request()->is('policies', 'move-to-manitoba/discussions') || $seoFiltered || request()->filled('q') || request()->is('users/*', 'account*', 'admin*', 'auth*', 'login', 'register', 'forgot-password', 'reset-password*', 'email/*');
        $socialImage = $preview ? null : app(\App\Support\OgImages::class)->metadata(
            $site, $networkSettings, request()->path(), $shareKind, $shareId, $shareAlt ?? $title ?? $site->name
        );
    @endphp
    @php($iconVersion = \App\Support\NetworkBranding::iconVersion($networkSettings))
    @if(!$preview && $iconVersion !== '2')
        <link rel="icon" type="image/png" sizes="32x32" href="/branding/favicon.png?v={{ $iconVersion }}">
    @endif
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    @if($seoNoindex)
        <meta name="robots" content="noindex, nofollow">
    @endif
    @if(!$preview && $seoCanonical)
        <link rel="canonical" href="{{ $seoCanonical }}">
        <meta property="og:url" content="{{ $seoCanonical }}">
    @endif
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:site_name" content="{{ $site->name }}">
    @if($socialImage)
        <meta property="og:image" content="{{ $socialImage['url'] }}">
        @if(str_starts_with($socialImage['url'], 'https://'))
            <meta property="og:image:secure_url" content="{{ $socialImage['url'] }}">
        @endif
        <meta property="og:image:type" content="{{ $socialImage['type'] }}">
        <meta property="og:image:width" content="{{ $socialImage['width'] }}">
        <meta property="og:image:height" content="{{ $socialImage['height'] }}">
        <meta property="og:image:alt" content="{{ $socialImage['alt'] }}">
        <meta name="twitter:image" content="{{ $socialImage['url'] }}">
        <meta name="twitter:image:alt" content="{{ $socialImage['alt'] }}">
    @endif
    <meta property="og:locale" content="en_CA">
    <meta property="og:type" content="website">
    <meta name="twitter:card" content="{{ $socialImage['card'] ?? 'summary' }}">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    @if($structuredData && ! $preview)
        <script type="application/ld+json">{!! json_encode($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script>
    @endif
    @if(! config('network.staging') && ! ($preview ?? false) && ($networkSettings['pwa_install_enabled'] ?? true))
        <link rel="manifest" href="/app.webmanifest">
        <link rel="apple-touch-icon" href="/pwa/icon/180.png?v={{ $iconVersion }}">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="{{ $site->name }}">
        <meta name="theme-color"
              content="{{ $networkSettings['palette']['dark']['header'] ?? '#121C2A' }}"
              data-light-color="{{ $networkSettings['palette']['light']['header'] ?? '#FFFFFF' }}"
              data-dark-color="{{ $networkSettings['palette']['dark']['header'] ?? '#121C2A' }}">
    @endif
    <meta name="color-scheme" content="light dark">
    @unless(app()->runningUnitTests())
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endunless
    <style>
        :root {
            @foreach($networkSettings['palette'] as $mode => $tokens)
                @foreach($tokens as $key => $value)
                    --{{ $mode }}-{{ str_replace('_', '-', $key) }}: {{ $value }};
                @endforeach
            @endforeach
            --site-accent: {!! $site->accentCss() !!};
            --accent-size: {{ $site->accent['thickness'] }}px;
            --accent-radius: {{ $site->accent['radius'] ?? 0 }}px;
            --accent-shadow: {{ ($site->accent['shadow'] ?? false) ? '0 1px 4px rgb(0 0 0 / 0.18)' : 'none' }};
        }
        .search-results-context { padding-top: 16px; }
        .search-results-navigation { display: grid; gap: 8px; }
        .search-results-query { overflow-wrap: anywhere; }
        .search-results-navigation .inline-actions { gap: 8px; }
    </style>
</head>
<body @if($chat) class="chat-page" @endif @if(!$preview && auth()->user()?->hasVerifiedEmail()) data-activity-counts="/account/activity-counts" @endif>
<a class="skip-link" href="#main">Skip to content</a>
<?php $isPreview = $preview ?? false; ?>
<?php $marketEnabled = $networkSettings['modules']['marketplace'] ?? false; ?>
<?php $localLabel = $site->location?->name ?? 'Manitoba'; ?>
<?php
    $browsePlace = $isPreview ? $location : \App\Support\LocationScope::currentBrowsing($site);
    $browseLink = fn (string $path) => \App\Support\LocationScope::browseUrl($site, $path, $browsePlace);
    $searchSections = array_filter([
        'marketplace' => $marketEnabled ? 'Marketplace' : null,
        'businesses' => ($networkSettings['modules']['businesses'] ?? false) ? 'Businesses' : null,
        'business-updates' => ($networkSettings['modules']['businesses'] ?? false) ? 'Business updates' : null,
        'community' => ($networkSettings['modules']['community'] ?? false) ? 'Discussions' : null,
        'jobs' => ($networkSettings['modules']['jobs'] ?? false) ? 'Jobs' : null,
        'real-estate' => $marketEnabled && \App\Support\PublicProperties::enabled($site) ? 'Real Estate' : null,
        'news' => ($networkSettings['modules']['news'] ?? false) ? 'News' : null,
        'events' => ($networkSettings['modules']['events'] ?? false) ? 'Events' : null,
    ]);
    $quickSection = array_key_exists(request()->segment(1) ?? '', $searchSections) ? request()->segment(1) : array_key_first($searchSections);
    $quickLabel = $quickSection ? $searchSections[$quickSection] : null;
    $quickLocation = $site->isNetwork() && ($browsePlace || \App\Support\LocationScope::explicitAll($site)) ? ($quickSection === 'jobs' ? \App\Support\LocationScope::jobValue($browsePlace) : ($browsePlace?->slug ?? '')) : null;
    $quickTerm = request()->query('q');
    $quickTerm = request()->path() === $quickSection && is_string($quickTerm) ? \Illuminate\Support\Str::limit($quickTerm, 100, '') : '';
?>
<?php
    // These links appear in both the desktop and mobile menus. Evaluate the
    // display permissions once; route gates and write checks remain independent.
    $navigationUser = $isPreview ? null : auth()->user();
    $localContextPlace = $browsePlace;
    if (!$isPreview && $site->isNetwork() && $navigationUser === null && \App\Support\LocalWeather::configured($networkSettings)) {
        $localContextPlace = \App\Models\Location::selectable()->where('slug', 'winnipeg')->first();
    }
    $showNetworkAdmin = $navigationUser && $navigationUser->can('manage-network');
    $showLocalModeration = $navigationUser && !$showNetworkAdmin && $navigationUser->can('moderate-community');
    $registerLink = !$isPreview && !$navigationUser && app(\App\Support\NetworkSettings::class)->registrationAllowed() ? ($site->isNetwork() || \App\Support\SignupLocations::enabled() ? '/register' : \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/register?community='.$site->id)) : null;
?>
@if($isPreview)<aside class="preview-notice">Preview of {{ $site->name }} <a href="/admin/communities/{{ $site->id }}">Return to community settings</a></aside>@endif
<header class="site-header">
    @unless($isPreview)
        <div class="local-context-bar"><div class="container"><x-local-context :place="$localContextPlace" :settings="$networkSettings" :account-weather="$site->isNetwork() && $navigationUser !== null"/></div></div>
    @endunless
    <div class="container masthead">
        @unless($isPreview)
            <button id="site-menu-open" class="site-menu-trigger" type="button" aria-label="Open all sections menu" aria-controls="site-drawer" aria-haspopup="dialog" aria-expanded="false">
                <x-icon name="menu" size="23"/>
            </button>
        @endunless
        <a class="brand" href="{{ $isPreview ? url()->current() : $browseLink('/') }}" aria-label="{{ $site->name }} home">
            @php($headerLogo = $site->isNetwork() ? (\App\Support\NetworkBranding::headerUrl($networkSettings) ?? $site->logo_url) : ($site->logo_url ?? \App\Support\NetworkBranding::headerUrl($networkSettings)))
            @if($headerLogo)
                <img src="{{ $headerLogo }}" width="42" height="42" alt="">
            @else
                <span class="brand-mark" aria-hidden="true"><i></i></span>
            @endif
            <span><strong>{{ $site->name }}</strong><small>{{ $site->subtitle }}</small></span>
        </a>
        @if(!$isPreview && $quickSection)
            <form class="header-search" action="/{{ $quickSection }}" method="get" role="search" aria-label="{{ $quickLabel }} quick search">
                <x-icon name="search" size="19"/>
                <input type="search" name="q" maxlength="100" aria-label="Search {{ $quickLabel }}" placeholder="Search {{ $quickLabel }}" value="{{ $quickTerm }}">
                @if($quickLocation !== null)<input type="hidden" name="location" value="{{ $quickLocation }}">@endif
                <button class="header-search-submit" type="submit" aria-label="Submit {{ $quickLabel }} search"><x-icon name="search" size="18"/></button>
            </form>
        @endif
        <div class="header-actions">
            @unless($isPreview)
                <label class="theme-control" title="Appearance">
                    <x-icon name="moon" size="18"/>
                    <select id="theme-choice" aria-label="Appearance">
                        <option value="system">System</option><option value="light">Light</option><option value="dark">Dark</option>
                    </select>
                </label>
                @auth
                    <a class="sign-in header-inbox" href="{{ \App\Support\LocationScope::detailUrl('/account/messages') }}" title="Messages" @if(request()->is('account/messages*')) aria-current="page" @endif><x-icon name="messages" size="18"/> <span class="header-action-label">Messages</span><x-nav-count :count="$navCounts['messages']" label="messages"/></a>
                    <a class="sign-in header-inbox" href="{{ \App\Support\LocationScope::detailUrl('/account/notifications') }}" title="Notifications" @if(request()->is('account/notifications*', 'account/community-notifications*')) aria-current="page" @endif><x-icon name="bell" size="18"/> <span class="header-action-label">Notifications</span><x-nav-count :count="$navCounts['notifications']" label="notifications"/></a>
                    <details class="header-account-menu">
                        <summary aria-label="Account menu">
                            <span class="header-account-avatar" aria-hidden="true"><x-icon name="person" size="19"/></span>
                            <span class="header-account-title">Account</span>
                            <x-icon class="header-account-chevron" name="chevron-down" size="15"/>
                        </summary>
                        <div class="header-account-dropdown" role="group" aria-label="Account actions">
                            <div class="header-account-intro">
                                <strong>{{ auth()->user()->name }}</strong>
                                <small>Your CanadaMB account</small>
                            </div>
                            <a href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}" aria-label="My profile"><x-icon name="person" size="17"/> My profile</a>
                            <a href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}"><x-icon name="settings" size="17"/> Settings</a>
                            @if($marketEnabled)
                                <a href="{{ \App\Support\LocationScope::detailUrl('/account/listings') }}"><x-icon name="marketplace" size="17"/> My listings</a>
                                <a href="{{ \App\Support\LocationScope::detailUrl('/account/saved') }}"><x-icon name="tag" size="17"/> Saved listings</a>
                            @endif
                            @if($showNetworkAdmin)
                                <a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/admin') }}"><x-icon name="shield" size="17"/> Administration</a>
                            @elseif($showLocalModeration)
                                <a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/admin/community') }}"><x-icon name="shield" size="17"/> Local moderation</a>
                            @endif
                            <form method="post" action="/account/logout">
                                @csrf
                                <button type="submit"><x-icon name="close" size="17"/> Sign out</button>
                            </form>
                        </div>
                    </details>
                    <a class="sign-in header-profile-mobile" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}" aria-label="My profile"><x-icon name="person" size="19"/></a>
                @else
                    <a class="sign-in" href="{{ \App\Support\AccountReturn::signIn(request()) }}" aria-label="Sign in"><x-icon name="person" size="18"/> <span>Sign in</span></a>
                    @if($registerLink)<a class="text-link header-register" href="{{ $registerLink }}">Create account</a>@endif
                @endauth
                @if($marketEnabled)<a class="button button-primary header-post" href="{{ $browseLink('/marketplace/new') }}" title="Post a listing"><x-icon name="plus" size="16"/> <span>Post a listing</span></a>@endif
            @endunless
        </div>
    </div>
    <div class="navigation-wrap">
        <div class="container navigation">
            <nav aria-label="Primary navigation">
                <a @if(request()->is('/')) aria-current="page" @endif href="{{ $browseLink('/') }}"><x-icon name="home" size="17"/> <span>Home</span></a>
                @if($marketEnabled)
                    <a @if(request()->is('marketplace*')) aria-current="page" @endif href="{{ $browseLink('/marketplace') }}"><x-icon name="marketplace" size="17"/> <span>Marketplace</span></a>
                    <a class="desktop-real-estate" @if(request()->is('real-estate*')) aria-current="page" @endif href="{{ $browseLink('/real-estate') }}"><x-icon name="house" size="17"/> <span>Real Estate</span></a>
                @endif
                @if($networkSettings['modules']['news'] ?? false)<a @if(request()->is('news*')) aria-current="page" @endif href="{{ $browseLink('/news') }}"><x-icon name="news" size="17"/> <span>News</span></a>@endif
                @if(($networkSettings['modules']['businesses'] ?? false) || ($networkSettings['modules']['jobs'] ?? false))
                    <details class="desktop-nav-group">
                        <summary @if(request()->is('businesses*', 'business-updates', 'jobs*')) aria-current="page" @endif><x-icon name="building" size="17"/> <span>Businesses</span> <x-icon class="nav-group-chevron" name="chevron-down" size="15"/></summary>
                        <div class="desktop-nav-submenu">
                            @if($networkSettings['modules']['businesses'] ?? false)
                                <a href="{{ $browseLink('/businesses') }}"><x-icon name="building" size="18"/> Directory</a>
                                <a href="{{ $browseLink('/business-updates') }}"><x-icon name="news" size="18"/> Business updates</a>
                            @endif
                            @if($networkSettings['modules']['jobs'] ?? false)<a href="{{ $browseLink('/jobs') }}"><x-icon name="briefcase" size="18"/> Jobs</a>@endif
                        </div>
                    </details>
                @endif
                @if($networkSettings['modules']['community'] ?? false)
                    <details class="desktop-nav-group">
                        <summary @if(request()->is('community*', 'events*')) aria-current="page" @endif><x-icon name="discussions" size="17"/> <span>Discussions</span> <x-icon class="nav-group-chevron" name="chevron-down" size="15"/></summary>
                        <div class="desktop-nav-submenu">
                            <a href="{{ $browseLink('/community') }}"><x-icon name="discussions" size="18"/> All discussions</a>
                            @if($networkSettings['modules']['events'] ?? false)<a href="{{ $browseLink('/events') }}"><x-icon name="calendar" size="18"/> Events calendar</a>@endif
                        </div>
                    </details>
                @endif
                @if(!($networkSettings['modules']['community'] ?? false) && ($networkSettings['modules']['events'] ?? false))<a href="{{ $browseLink('/events') }}"><x-icon name="calendar" size="17"/> Events</a>@endif
                <a href="{{ \App\Support\LocationScope::detailUrl('/communities') }}" @if(request()->is('communities')) aria-current="page" @endif><x-icon name="map" size="17"/> <span>Communities</span></a>
                <a href="/move-to-manitoba" @if(request()->is('move-to-manitoba', 'move-to-manitoba/*')) aria-current="page" @endif><span>Move to Manitoba</span></a>
            </nav>
            @unless($isPreview)
                <a class="scope-link" href="{{ \App\Support\LocationScope::detailUrl('/communities') }}"><x-icon name="pin" size="17"/> <span>{{ $site->location?->name ?? $browsePlace?->name ?? 'All Manitoba' }}</span></a>
            @endunless
        </div>
    </div>
    <div class="site-accent" aria-hidden="true"></div>
</header>
@if(!$isPreview && request()->is('/'))
    @php($siteAnnouncements = \App\Support\SiteAnnouncements::visible($networkSettings, $site))
    @if($siteAnnouncements !== [])
        <div class="container site-announcements" aria-label="Site announcements">
            @foreach($siteAnnouncements as $announcement)
                <aside class="site-announcement" data-site-announcement>
                    <span class="site-announcement-label">{{ $announcement['label'] }}</span>
                    @if(filled($announcement['title']))<strong>{{ $announcement['title'] }}</strong>@endif
                    <p>{{ $announcement['body'] }}</p>
                </aside>
            @endforeach
        </div>
    @endif
@endif
@unless($isPreview)
<dialog id="site-drawer" class="site-drawer" aria-label="All sections">
    <div class="site-drawer-head">
        <strong>Explore {{ $site->name }}</strong>
        <button id="site-menu-close" class="site-drawer-close" type="button" aria-label="Close menu"><x-icon name="close" size="22"/></button>
    </div>
    <div class="drawer-local-context"><x-local-context :place="$localContextPlace" :settings="$networkSettings" :account-weather="$site->isNetwork() && $navigationUser !== null"/></div>
    @if($quickSection)
        <div class="site-drawer-quick">
            <form class="site-drawer-search" action="/{{ $quickSection }}" method="get" role="search">
                <x-icon name="search" size="19"/>
                <label class="sr-only" for="site-drawer-query">Search {{ $quickLabel }}</label>
                <input id="site-drawer-query" type="search" name="q" placeholder="Search {{ $quickLabel }}" maxlength="100" value="{{ $quickTerm }}">
                @if($quickLocation !== null)<input type="hidden" name="location" value="{{ $quickLocation }}">@endif
                <button type="submit" aria-label="Submit {{ $quickLabel }} search"><x-icon name="search" size="18"/></button>
            </form>
            @if($marketEnabled)<a class="button button-primary site-drawer-post" href="{{ $browseLink('/marketplace/new') }}"><x-icon name="plus" size="18"/> Post a listing</a>@endif
        </div>
    @endif
    <nav class="site-drawer-nav" aria-label="All site sections">
        <a href="{{ \App\Support\LocationScope::detailUrl('/communities') }}"><x-icon name="pin" size="20"/> {{ $site->location?->name ?? $browsePlace?->name ?? 'All Manitoba' }}</a>
        <a href="{{ $browseLink('/') }}" aria-current="{{ request()->is('/') ? 'page' : 'false' }}"><x-icon name="home" size="20"/> Home</a>
        <a href="{{ \App\Support\LocationScope::detailUrl('/account/messages') }}" aria-current="{{ request()->is('account/messages*') ? 'page' : 'false' }}"><x-icon name="messages" size="20"/> Messages <x-nav-count :count="$navCounts['messages']" label="messages"/></a>
        <a href="{{ \App\Support\LocationScope::detailUrl('/account/notifications') }}" aria-current="{{ request()->is('account/notifications*', 'account/community-notifications*') ? 'page' : 'false' }}"><x-icon name="bell" size="20"/> Notifications <x-nav-count :count="$navCounts['notifications']" label="notifications"/></a>
        @if($networkSettings['modules']['news'] ?? false)<a href="{{ $browseLink('/news') }}"><x-icon name="news" size="20"/> News</a>@endif
        @if($marketEnabled)
            <a href="{{ $browseLink('/marketplace') }}" aria-current="{{ request()->is('marketplace*') ? 'page' : 'false' }}"><x-icon name="marketplace" size="20"/> Marketplace</a>
            <a href="{{ $browseLink('/real-estate') }}" aria-current="{{ request()->is('real-estate*') ? 'page' : 'false' }}"><x-icon name="house" size="20"/> Real Estate</a>
        @endif
        @if(($networkSettings['modules']['businesses'] ?? false) || ($networkSettings['modules']['jobs'] ?? false))
        <details class="drawer-submenu" @if(request()->is('businesses*', 'business-updates', 'jobs*')) open @endif>
            <summary><x-icon name="building" size="20"/> Businesses <x-icon class="drawer-chevron" name="chevron-down" size="17"/></summary>
            <div>
                @if($networkSettings['modules']['businesses'] ?? false)<a href="{{ $browseLink('/businesses') }}">Directory</a><a href="{{ $browseLink('/business-updates') }}">Business updates</a>@endif
                @if($networkSettings['modules']['jobs'] ?? false)<a href="{{ $browseLink('/jobs') }}">Jobs</a>@endif
            </div>
        </details>
        @endif
        @if($networkSettings['modules']['community'] ?? false)
        <details class="drawer-submenu" @if(request()->is('community*', 'events*')) open @endif>
            <summary><x-icon name="discussions" size="20"/> Discussions <x-icon class="drawer-chevron" name="chevron-down" size="17"/></summary>
            <div>
                <a href="{{ $browseLink('/community') }}">All discussions</a>
                @if($networkSettings['modules']['events'] ?? false)<a href="{{ $browseLink('/events') }}">Events calendar</a>@endif
            </div>
        </details>
        @endif
        @if(!($networkSettings['modules']['community'] ?? false) && ($networkSettings['modules']['events'] ?? false))<a href="{{ $browseLink('/events') }}"><x-icon name="calendar" size="20"/> Events</a>@endif
        <hr>
        <a href="{{ \App\Support\LocationScope::detailUrl('/communities') }}"><x-icon name="map" size="20"/> Communities</a>
        <a href="/move-to-manitoba" aria-current="{{ request()->is('move-to-manitoba', 'move-to-manitoba/*') ? 'page' : 'false' }}"><x-icon name="map" size="20"/> Move to Manitoba</a>

        @auth
            <a href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}"><x-icon name="person" size="20"/> My Profile</a>
            <a href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}"><x-icon name="settings" size="20"/> Settings</a>
            @if($showNetworkAdmin)<a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/admin') }}"><x-icon name="shield" size="20"/> Administration</a>@elseif($showLocalModeration)<a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/admin/community') }}"><x-icon name="shield" size="20"/> Local moderation</a>@endif
        @else
            <a href="{{ \App\Support\AccountReturn::signIn(request()) }}"><x-icon name="person" size="20"/> Sign in</a>
            @if($registerLink)<a href="{{ $registerLink }}"><x-icon name="plus" size="20"/> Create account</a>@endif
        @endauth
        <hr>
        <a href="/about">About us</a>
        <a href="/faq">FAQ</a>
        <a href="/contact">Contact us</a>
        <a href="/safety">Safety and help</a>
        <a href="/privacy-overview">Privacy overview</a>
            <a href="/policies">Community policies</a>
        <label class="drawer-theme-control">
            <x-icon name="moon" size="19"/> Appearance
            <select id="theme-choice-mobile" aria-label="Mobile appearance">
                <option value="system">System</option>
                <option value="light">Light</option>
                <option value="dark">Dark</option>
            </select>
        </label>
    </nav>
</dialog>
<nav class="mobile-tab-bar" aria-label="Quick navigation">
    <a href="{{ $browseLink('/') }}" @if(request()->is('/')) aria-current="page" @endif><x-icon name="home" size="22"/><span>Home</span></a>
    @if($marketEnabled)<a href="{{ $browseLink('/marketplace') }}" @if(request()->is('marketplace*', 'real-estate*')) aria-current="page" @endif><x-icon name="marketplace" size="22"/><span>Marketplace</span></a>@else<a href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}" @if(request()->is('account/profile')) aria-current="page" @endif><x-icon name="person" size="22"/><span>Account</span></a>@endif
    <a href="{{ \App\Support\LocationScope::detailUrl('/account/messages') }}" @if(request()->is('account/messages*')) aria-current="page" @endif><x-icon name="messages" size="22"/><span>Messages</span><x-nav-count :count="$navCounts['messages']" label="messages"/></a>
    <a href="{{ \App\Support\LocationScope::detailUrl('/account/notifications') }}" @if(request()->is('account/notifications*', 'account/community-notifications*')) aria-current="page" @endif><x-icon name="bell" size="22"/><span>Notifications</span><x-nav-count :count="$navCounts['notifications']" label="notifications"/></a>
</nav>
@endunless
<main id="main" tabindex="-1" @if($mainClass ?? null) class="{{ $mainClass }}" @endif>
    @unless($isPreview || $chat)
        @if(!$site->isNetwork())
            <nav class="container community-breadcrumb" aria-label="Community location"><a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/') }}">Manitoba</a><span aria-hidden="true">›</span><span>{{ $site->location->name }}</span></nav>
        @elseif($browsePlace)
            @php($dedicated = $browsePlace->site)
            @if($dedicated?->status === 'active' && $dedicated->domain)
                <div class="container community-switch-banner"><a href="{{ \App\Support\NetworkUrl::to($dedicated) }}">Visit {{ $dedicated->name }} — your CanadaMB account works there too.</a></div>
            @endif
        @endif
    @endunless
    @if(session('status'))<div class="container"><p role="status" class="notice">{{ __(session('status')) }}</p></div>@endif
    @if($errors->any())
        <div class="container"><div class="notice notice-error" role="alert"><strong>Check the following details.</strong><ul>
            @foreach($errors->getMessages() as $field => $messages)
                <li id="validation-error-{{ $loop->index }}" data-validation-field="{{ $field }}">{{ implode(' ', $messages) }}</li>
            @endforeach
        </ul></div></div>
    @endif
    @unless($isPreview)
        <?php
            $searchSection = request()->path();
            $searchTerm = request()->query('q');
        ?>
        @if(isset($searchSections[$searchSection]) && is_string($searchTerm) && trim($searchTerm) !== '' && count($searchSections) > 1)
            <?php
                $searchLocation = request()->query('location');
                $searchPlace = null;
                if ($site->isNetwork() && is_string($searchLocation) && trim($searchLocation) !== '') {
                    $searchPlace = \App\Support\LocationScope::forBrowsing($site, $searchLocation, $searchSection === 'jobs');
                }
                $searchScopeUnknown = $site->isNetwork() && is_string($searchLocation) && trim($searchLocation) !== '' && ! $searchPlace;
            ?>
            <div class="container search-results-context">
                <nav class="panel search-results-navigation" aria-label="Search other sections">
                    <p class="section-label">Search across sections</p>
                    <p class="search-results-query">Results for <strong>{{ $searchTerm }}</strong> · {{ $searchPlace?->name ?? $site->location?->name ?? 'Manitoba' }}</p>
                    <div class="inline-actions">
                        @foreach($searchSections as $section => $label)
                            @if($section === $searchSection)
                                <span class="button button-primary" aria-current="page">{{ $label }}</span>
                            @else
                                <?php
                                    $searchParams = ['q' => $searchTerm];
                                    if ($searchPlace) {
                                        $searchParams['location'] = $section === 'jobs' ? \App\Support\LocationScope::jobValue($searchPlace) : $searchPlace->slug;
                                    }
                                ?>
                                <a class="button button-outline" href="{{ '/'.$section.'?'.http_build_query(\App\Support\LocationScope::preserveAll($searchParams), '', '&', PHP_QUERY_RFC3986) }}">{{ $label }}</a>
                            @endif
                        @endforeach
                    </div>
                    @if($searchScopeUnknown)
                        <p class="field-note">Your location filter could not be matched to a community. Other sections will search all Manitoba.</p>
                    @endif
                </nav>
            </div>
        @endif
    @endunless
    @if(!$isPreview && !$chat && !request()->is('admin*', 'account/notifications/onesignal', 'auth*', 'oauth*') && \App\Support\OneSignalActivity::eligible($site, auth()->user()))
        <div class="container" data-member-push
            data-member-key="{{ hash_hmac('sha256', 'push-browser|'.$site->id.'|'.auth()->id().'|'.auth()->user()->session_version, config('app.key')) }}"
            data-prompt-key="{{ hash_hmac('sha256', 'push-prompt|'.session()->getId(), config('app.key')) }}">
            <form hidden data-member-push-token>@csrf</form>
            <section class="panel form-stack member-push-prompt" data-member-push-prompt hidden aria-label="Enable notifications">
                <h2>Stay up to date</h2><p>Get new message and activity alerts. <a href="/privacy-overview">Privacy details</a>.</p>
                <div class="inline-actions"><button type="button" class="button button-primary" data-member-push-toggle>Turn on Notifications</button><button type="button" class="button button-outline" data-member-push-dismiss>Not now</button></div>
                <p role="status" data-member-push-status></p>
            </section>
        </div>
    @endif
    {{ $slot }}
</main>
@unless($chat)
<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-identity">
            <strong>{{ $site->name }}</strong>
            <p>Independent Manitoba community network.</p>
            @php($supportEmail = $site->contact_email ?: \App\Support\NetworkUrl::main()->contact_email)
            @if(filter_var($supportEmail, FILTER_VALIDATE_EMAIL))
                <p>{{ $supportEmail }}</p>
            @endif
            @unless($isPreview)<small class="site-build-version" data-build-version="{{ config('release.version') }}">v{{ config('release.version') }}</small>@endunless
        @if(! config('network.staging') && ! ($preview ?? false) && ($networkSettings['pwa_install_enabled'] ?? true))
            <div class="pwa-install" id="pwa-install" hidden>
                <button class="button button-outline" type="button" id="pwa-install-button"
                    aria-controls="pwa-install-help">Install App</button>
                <p id="pwa-install-help" class="pwa-install-help" role="status" aria-live="polite" hidden></p>
                <noscript><p>App installation requires JavaScript and a supported browser.</p></noscript>
            </div>
        @endif
        </div>
        <nav aria-label="Footer">
            @if($site->isNetwork())<a href="{{ \App\Support\LocationScope::detailUrl('/communities') }}">Communities</a>
            @else<a href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/communities') }}">Communities</a>@endif
            <a href="/about">About us</a>
        <a href="/faq">FAQ</a>
        <a href="/move-to-manitoba">Move to Manitoba</a>
            <a href="/contact">Contact us</a>
            <a href="/safety">Safety</a>
            <a href="/privacy-overview">Privacy</a>
            <a href="/policies">Policies</a>
        </nav>
    </div>
</footer>
@endunless
</body>
</html>
