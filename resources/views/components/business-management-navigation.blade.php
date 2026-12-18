@props(['business', 'current'])
@php
    $site = request()->attributes->get('site');
    $root = '/account/businesses/'.$business->id;
    $canJobs = $business->status === 'active' && app(\App\Support\JobBoard::class)->enabled($site)
        && $business->members()->whereKey(auth()->id())->wherePivotIn('role', ['owner', 'manager'])->exists();
@endphp
<nav class="section-links business-management-navigation" aria-label="Manage business">
    <a href="{{ \App\Support\LocationScope::detailUrl($root) }}" @if($current === 'profile') aria-current="page" @endif>Profile</a>
    <a href="{{ \App\Support\LocationScope::detailUrl($root.'/updates') }}" @if($current === 'updates') aria-current="page" @endif>Updates</a>
    @if($canJobs)<a href="{{ \App\Support\LocationScope::detailUrl($root.'/jobs') }}" @if($current === 'jobs') aria-current="page" @endif>Jobs</a>@endif
    <a href="{{ \App\Support\LocationScope::detailUrl($root.'/team') }}" @if($current === 'team') aria-current="page" @endif>Team</a>
</nav>
