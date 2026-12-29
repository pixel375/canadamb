<x-layouts.site title="My replies">
    <div class="container page-shell">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/discussions') }}">My discussions</a><h1>My replies</h1></div><a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/community', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Browse discussions</a></div>
        
        <x-community-workspace-navigation current="replies"/>
        @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== ''))
        <?php $activeFilterCount = collect($filters)->filter(fn ($value, $key) => filled($value) && ! in_array($key, ['sort', 'status'], true))->count(); ?>
        <nav class="seller-status-grid owner-status-navigation discussion-owner-status" aria-label="Reply status">
            @foreach(array_merge(['all'], $statuses) as $status)
                @php($params = array_filter(array_replace($filters, ['status' => $status === 'all' ? null : $status]), fn ($value) => $value !== null && $value !== ''))
                <a class="seller-status-tile" href="{{ \App\Support\LocationScope::detailUrl('/account/replies', $params) }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif><strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ ucfirst($status) }}</span></a>
            @endforeach
        </nav>
        <details class="search-disclosure owner-search-disclosure" @if($errors->any()) open @endif>
            <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($activeFilterCount)<small>({{ $activeFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $activeFilterCount) }})</small>@endif</span> <x-icon class="disclosure-arrow" name="chevron-down" size="17"/></summary>
            <form method="get" action="/account/replies" class="panel saved-search">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            @if($filters['status'] ?? null)<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <label for="own-reply-q" >Search my replies<input id="own-reply-q" type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Search your replies"></label>
            <label>Discussion reference<input name="thread" type="number" min="1" value="{{ $filters['thread'] ?? '' }}" placeholder="Any discussion"></label>
            <label>Reply reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            @if($filters['sort'] ?? null)<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
            <button class="button button-primary">Search</button><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/replies') }}">Reset</a>
        </form>
        </details>
        <div class="browse-results-tools">
            <p class="field-note seller-results-count">{{ $items->total() }} {{ \Illuminate\Support\Str::plural('reply', $items->total()) }} found</p>
            <x-browse-results-sort path="/account/replies" :filters="$filters + \App\Support\LocationScope::detailParams()" :options="['newest' => 'Newest', 'oldest' => 'Oldest']"/>
        </div>
        <section class="seller-listing-grid">
            @forelse($items as $item)
                <article class="panel seller-listing-card" aria-labelledby="owned-reply-{{ $item->id }}">
                    <div><span class="member-listing-status" data-status="{{ $item->status }}">{{ ucfirst($item->status) }}</span><h2 id="owned-reply-{{ $item->id }}">{{ $item->thread->status === 'approved' ? $item->thread->title : 'Discussion unavailable' }}</h2><p class="field-note">{{ $item->created_at->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }} · Reference #{{ $item->id }}</p></div>
                    @if(in_array($item->status, \App\Models\CommunityReply::BODY_HIDDEN_STATUSES, true))
                        <p class="field-note"><em>{{ $item->status === \App\Models\CommunityReply::STATUS_REMOVED ? 'Comment removed.' : 'Reply withdrawn.' }}</em></p>
                    @else
                        <p class="prose-text">{{ \Illuminate\Support\Str::limit($item->body, 300) }}</p>
                    @endif
                    @if($item->thread->status === 'approved')
                        
                        @if(in_array($item->status, \App\Models\CommunityReply::DISCUSSION_STATUSES, true))
                            <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->thread_id.'/replies/'.$item->id) }}">{{ $item->status === 'approved' ? 'View published reply' : 'View in discussion' }}</a>
                        @endif
                        @if(!$item->thread->locked && in_array($item->status, ['pending','approved','rejected'], true))
                            <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/replies/'.$item->id.'/edit', $returnFilters ? ['return_filters' => $returnFilters] : []) }}">Edit reply</a>
                            <details>
                                <summary>{{ $item->status === 'approved' ? 'Remove reply' : 'Withdraw reply' }}</summary>
                                <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/replies/'.$item->id.'/withdraw') }}">
                                    @csrf
                                    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                                    <input type="hidden" name="version" value="{{ $item->contentVersion() }}">
                                    @if($item->status === 'approved')<p class="field-note">The discussion will show “Comment removed.” in place of your reply.</p>@endif
                                    <button class="button button-outline">{{ $item->status === 'approved' ? 'Confirm removal' : 'Confirm withdrawal' }}</button>
                                </form>
                            </details>
                        @endif
                    @endif
                </article>
            @empty<div class="panel"><h2>{{ ($activeFilterCount || ($filters['status'] ?? null)) ? 'No replies match these filters.' : 'You have not posted any replies here yet.' }}</h2>@if(($activeFilterCount || ($filters['status'] ?? null)))<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/replies') }}">View all my replies</a>@else<a class="button button-outline" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/community', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Explore discussions</a>@endif</div>@endforelse
        </section>
        {{ $items->links() }}
    </div>
</x-layouts.site>
