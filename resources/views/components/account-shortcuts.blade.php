@props(['heading' => 'Your account'])
<?php
    $site = request()->attributes->get('site');
    $networkSettings = app(\App\Support\NetworkSettings::class)->forSite($site);
    $navCounts = auth()->user()->hasVerifiedEmail() ? app(\App\Support\AccountActivity::class)->counts(auth()->user(), $site) : ['messages' => 0, 'notifications' => 0];
    $entries = [
        ['path' => '/account/listings', 'icon' => 'marketplace', 'label' => 'My listings', 'enabled' => $networkSettings['modules']['marketplace'] ?? false],
        ['path' => '/account/saved', 'icon' => 'tag', 'label' => 'Saved listings', 'enabled' => $networkSettings['modules']['marketplace'] ?? false],
        ['path' => '/account/marketplace-searches', 'icon' => 'search', 'label' => 'Saved Marketplace searches', 'enabled' => \App\Support\MarketplaceSearches::enabled($site)],
        ['path' => '/account/messages', 'icon' => 'messages', 'label' => 'Messages', 'enabled' => true, 'count' => $navCounts['messages'] ?? 0],
        ['path' => '/account/notifications', 'icon' => 'bell', 'label' => 'Notifications', 'enabled' => true, 'count' => $navCounts['notifications'] ?? 0],
        ['path' => '/account/discussions', 'icon' => 'discussions', 'label' => 'My discussions', 'enabled' => $networkSettings['modules']['community'] ?? false],
        ['path' => '/account/replies', 'icon' => 'messages', 'label' => 'My replies', 'enabled' => $networkSettings['modules']['community'] ?? false],
        ['path' => '/account/followed-discussions', 'icon' => 'discussions', 'label' => 'Following discussions', 'enabled' => $networkSettings['modules']['community'] ?? false],
        ['path' => '/account/events', 'icon' => 'calendar', 'label' => 'My events', 'enabled' => $networkSettings['modules']['events'] ?? false],
        ['path' => '/account/saved-jobs', 'icon' => 'briefcase', 'label' => 'Saved jobs', 'enabled' => $networkSettings['modules']['jobs'] ?? false],
        ['path' => '/account/job-searches', 'icon' => 'briefcase', 'label' => 'Job searches and alerts', 'enabled' => \App\Support\JobSearches::enabled($site)],
        ['path' => '/account/businesses', 'icon' => 'building', 'label' => 'My businesses', 'enabled' => $networkSettings['modules']['businesses'] ?? false],
        ['path' => '/account/saved-properties', 'icon' => 'house', 'label' => 'Saved properties', 'enabled' => \App\Support\PropertySaves::manageable()],
        ['path' => '/account/properties', 'icon' => 'house', 'label' => 'Private property drafts', 'enabled' => config('network.property_drafts')],
        ['path' => '/account/settings', 'icon' => 'settings', 'label' => 'Settings', 'enabled' => true],
    ];
    $groups = [
        'Activity' => ['/account/messages', '/account/notifications'],
        'Marketplace' => ['/account/listings', '/account/saved', '/account/marketplace-searches'],
        'Work and business' => ['/account/businesses', '/account/saved-jobs', '/account/job-searches'],
        'Real estate' => ['/account/saved-properties', '/account/properties'],
        'Community' => ['/account/discussions', '/account/replies', '/account/followed-discussions', '/account/events'],
        'Preferences' => ['/account/settings'],
    ];
    $availableEntries = collect($entries)->filter(fn ($entry) => $entry['enabled'])->keyBy('path');
?>
<section class="account-shortcuts" aria-label="{{ $heading }}">
    <h2>{{ $heading }}</h2>
    @foreach($groups as $group => $paths)
        @php($groupEntries = $availableEntries->only($paths))
        @if($groupEntries->isNotEmpty())
            <section class="account-shortcut-group" aria-label="{{ $group }}">
                <h3>{{ $group }}</h3>
                <div class="account-shortcut-grid">
                    @foreach($groupEntries as $entry)
                <a class="account-shortcut" href="{{ in_array($entry['path'], ['/account/discussions', '/account/replies', '/account/events', '/account/listings', '/account/saved', '/account/saved-jobs', '/account/marketplace-searches', '/account/job-searches', '/account/messages', '/account/notifications', '/account/followed-discussions', '/account/businesses', '/account/saved-properties', '/account/properties', '/account/settings'], true) ? \App\Support\LocationScope::detailUrl($entry['path']) : $entry['path'] }}" @if(request()->is(ltrim($entry['path'], '/'))) aria-current="page" @endif>
                    <span class="account-shortcut-icon"><x-icon :name="$entry['icon']" size="22"/></span>
                    <span class="account-shortcut-copy"><strong>{{ $entry['label'] }}</strong></span>
                    @if(($entry['count'] ?? 0) > 0)<x-nav-count :count="$entry['count']" :label="$entry['label']"/>@else<x-icon name="chevron" size="16"/>@endif
                </a>
                    @endforeach
                </div>
            </section>
        @endif
    @endforeach
    @can('manage-network')
        <a class="text-link mt-3" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/admin') }}">Network administration <x-icon name="arrow" size="16"/></a>
    @endcan
    @can('manage-news')
        <a class="text-link mt-3" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/admin/news') }}">News editorial <x-icon name="arrow" size="16"/></a>
    @endcan
</section>
