@props(['current'])
<nav class="message-filter-tabs report-history-navigation" aria-label="My reports">
    <a href="{{ \App\Support\LocationScope::detailUrl('/account/listing-reports') }}" @if($current === 'listing') aria-current="page" @endif>Marketplace reports</a>
    @if(\App\Support\ContentReports::enabled())
        <a href="{{ \App\Support\LocationScope::detailUrl('/account/content-reports') }}" @if($current === 'content') aria-current="page" @endif>Other content reports</a>
    @endif
</nav>
