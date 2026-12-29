<x-layouts.site title="My discussions">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>My discussions</h1><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/replies', ['status' => 'pending']) }}">Pending comments</a></div><a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/community/new', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Start a discussion</a></div>
        
        <x-community-workspace-navigation current="discussions"/>
        @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== ''))
        <?php $activeFilterCount = collect($filters)->filter(fn ($value, $key) => filled($value) && ! in_array($key, ['sort', 'status'], true))->count(); ?>
        <nav class="seller-status-grid owner-status-navigation discussion-owner-status" aria-label="Discussion status">
            @foreach(array_merge(['all'], $statuses) as $status)
                <?php $params = array_filter(array_replace($filters, ['status' => $status === 'all' ? null : $status]), fn ($value) => $value !== null && $value !== ''); ?>
                <a class="seller-status-tile" href="{{ \App\Support\LocationScope::detailUrl('/account/discussions', $params) }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif><strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ ucfirst($status) }}</span></a>
            @endforeach
        </nav>
        <details class="search-disclosure owner-search-disclosure" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($activeFilterCount)<small>({{ $activeFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $activeFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form method="get" action="/account/discussions" class="panel saved-search">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <label for="own-discussion-q" >Search my discussions<input id="own-discussion-q" type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search your discussions"></label>
            <label>Category<select name="category"><option value="">All categories</option>@foreach(\App\Support\Community::FORUMS as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Discussion reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            @if($filters['sort'] ?? null)<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
            <button class="button button-primary">Search</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/discussions') }}">Reset</a>
        </form>
        </details>
        <div class="browse-results-tools">
            <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('discussion', $items->total()) }} found</p>
            <x-browse-results-sort path="/account/discussions" :filters="$filters + \App\Support\LocationScope::detailParams()" :options="['newest' => 'Newest', 'oldest' => 'Oldest', 'replies' => 'Most replies']"/>
        </div>
        <section class="seller-listing-grid">
            @forelse($items as $item)
                <article class="panel seller-listing-card" aria-labelledby="owned-discussion-{{ $item->id }}"><div><span class="member-listing-status" data-status="{{ $item->status }}">{{ ucfirst($item->status) }}</span><h2 id="owned-discussion-{{ $item->id }}">{{ $item->title }}</h2><p class="field-note">{{ $item->location?->name ?? 'Manitoba' }} · {{ \App\Support\Community::FORUMS[$item->category] }} · Reference #{{ $item->id }}</p></div><p class="prose-text">{{ \Illuminate\Support\Str::limit($item->body, 220) }}</p><p class="seller-lifecycle-note">{{ $item->status === 'pending' ? 'Awaiting review; not public.' : ($item->status === 'withdrawn' ? 'Withdrawn from public view.' : ($item->status === 'rejected' ? 'Not approved for publication.' : 'Published · '.$item->replies_count.' approved replies')) }}</p>
                    <div class="inline-actions">@if($item->status === 'approved')<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->id) }}">Open discussion</a>@endif
                    @if(isset($linkedEvents[$item->id]))
                        <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/events', ['reference' => $linkedEvents[$item->id]]) }}">Manage linked event</a>
                    @elseif(!$item->locked && $item->status !== 'withdrawn')
                        <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/discussions/'.$item->id.'/edit', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Edit discussion</a>
                    @endif</div>
                    @if((!isset($linkedEvents[$item->id]) || in_array($item->id, $terminalEventThreads, true)) && !$item->locked && $item->status !== 'withdrawn')<details><summary>Withdraw discussion</summary><form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/discussions/'.$item->id.'/withdraw') }}">@csrf @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach<input type="hidden" name="version" value="{{ $item->contentVersion() }}"><p class="field-note">This hides the discussion and its replies from public view.</p><button class="button button-outline">Confirm withdrawal</button></form></details>@endif
                </article>
            @empty<div class="panel market-results-empty"><h2>{{ ($activeFilterCount || ($filters['status'] ?? null)) ? 'No discussions match these filters.' : 'You have not started any discussions here yet.' }}</h2>@if(($activeFilterCount || ($filters['status'] ?? null)))<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/discussions') }}">View all my discussions</a>@else<a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/community/new', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Start your first discussion</a>@endif</div>@endforelse
        </section>
        {{ $items->links() }}
    </div>
</x-layouts.site>
