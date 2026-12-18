@php
    $site = request()->attributes->get('site');
    $activeCount = collect($filters)->filter(fn ($value, $field) => filled($value) && $field !== 'location')->count();
    $visibleCount = $activeCount + ($site->isNetwork() && request()->filled('location') ? 1 : 0);
    $clearUrl = \App\Support\LocationScope::browseUrl($site, '/business-updates', $place);
    $types = ['announcement' => 'Announcements', 'promotion' => 'Promotions', 'update' => 'General updates'];
    $typeParams = \App\Support\LocationScope::preserveAll(array_filter(array_diff_key($filters, ['type' => true]), fn ($value) => $value !== null && $value !== ''));
    $typeUrl = fn (?string $type) => '/business-updates'.(($query = http_build_query($typeParams + ($type ? ['type' => $type] : []))) ? '?'.$query : '');
@endphp
<x-layouts.site title="Business updates" :location="$place">
    <div class="container page-shell browse-page">
        <div class="page-intro"><div><h1>Business updates</h1><p>Local announcements, promotions and news from businesses in {{ $place?->name ?? 'Manitoba' }}.</p></div><a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/businesses', $place) }}">Business directory</a></div>
        <nav class="discussion-category-nav mb-4" aria-label="Update types">
            @foreach(['' => 'All updates'] + $types as $type => $label)
                <a class="discussion-filter-chip" href="{{ $typeUrl($type ?: null) }}" @if(($filters['type'] ?? '') === $type) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="browse-workspace">
            <details class="search-disclosure browse-sidebar" @if($errors->any() || $visibleCount) open @endif>
                <summary><x-icon name="search" size="18"/> <span>Filter updates @if($visibleCount)<small>({{ $visibleCount }} active {{ \Illuminate\Support\Str::plural('filter', $visibleCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
                <form class="panel filter-bar" action="/business-updates" method="get">
                    <label>Search updates<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Offers, news and announcements"></label>
                    <label>Type<select name="type"><option value="">All updates</option>@foreach($types as $value => $label)<option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
                    @if($places->isNotEmpty())<x-community-filter :places="$places" :selected="$filters['location'] ?? null"/>@endif
                    <button class="button button-primary" type="submit">Filter updates</button>
                    @if($activeCount && $updates->isNotEmpty())<a class="text-link" href="{{ $clearUrl }}">Clear filters</a>@endif
                </form>
            </details>
            <div class="browse-results-column">
                <x-browse-filter-chips path="/business-updates" :filters="$filters"/>
                <div class="market-results-heading"><div><p class="section-label">Business activity</p><h2>Latest from {{ $place?->name ?? 'Manitoba' }}</h2></div><span class="discussion-count">{{ $updates->total() }} {{ \Illuminate\Support\Str::plural('update', $updates->total()) }}</span></div>
                <div class="browse-feed">
                    @forelse($updates as $update)
                        <article class="panel business-update-card">
                            <div class="business-update-heading"><span class="business-category-icon"><x-icon name="building" size="20"/></span><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/businesses/'.$update->branch->business->slug, $browseContext) }}">{{ $update->branch->business->name }}</a><p class="field-note">{{ $update->branch->location->name }} · {{ $update->published_at->format('M j, Y') }}</p></div><span class="member-listing-status">{{ ucfirst($update->type) }}</span></div>
                            <h3>{{ $update->title }}</h3><p class="prose-text">{{ $update->body }}</p>
                        </article>
                    @empty
                        <div class="panel market-results-empty">
                            <x-icon name="news" size="28"/>
                            <h3>{{ $updates->total() ? 'No updates on this page' : ($activeCount ? 'No matching business updates.' : 'No published business updates yet.') }}</h3>
                            <p>{{ $updates->total() ? 'Return to the first page of matching updates.' : 'Try another search or discover businesses in the directory.' }}</p>
                            <div class="inline-actions">
                                @if($updates->total())
                                    <a class="button button-outline" href="{{ $updates->url(1) }}">First page of updates</a>
                                @endif
                                @if($activeCount)
                                    <a class="button button-outline" href="{{ $clearUrl }}">Clear filters</a>
                                @endif
                                @if($site->isNetwork() && $place)
                                    <a class="button button-outline" href="/business-updates?{{ http_build_query(array_diff_key($filters, ['location' => true]) + ['location' => '']) }}">Search all Manitoba</a>
                                @endif
                                <a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/businesses', $place) }}">Browse businesses</a>
                            </div>
                        </div>
                    @endforelse
                </div>
                {{ $updates->links() }}
            </div>
        </div>
    </div>
</x-layouts.site>
