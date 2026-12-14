@props(['current'])
@php
    $site = request()->attributes->get('site');
    $community = app(\App\Support\Community::class);
    $discussionEnabled = $community->enabled($site, 'community');
    $eventsEnabled = $community->enabled($site, 'events');
    $entries = [
        'discussions' => ['/account/discussions', 'My discussions', $discussionEnabled],
        'replies' => ['/account/replies', 'My replies', $discussionEnabled],
        'events' => ['/account/events', 'My events', $eventsEnabled],
        'following' => ['/account/followed-discussions', 'Following', $discussionEnabled],
        'notifications' => ['/account/community-notifications', 'Reply notifications', $discussionEnabled],
    ];
@endphp
<nav class="saved-navigation community-workspace-navigation" aria-label="Community workspace">
    @foreach($entries as $key => [$path, $label, $enabled])
        @if($enabled)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl($path) }}" @if($current === $key) aria-current="page" @endif>{{ $label }}</a>@endif
    @endforeach
</nav>
