<x-layouts.site title="Following discussions">
    <div class="container page-shell discussion-followed-shell">
        <nav class="discussion-breadcrumb" aria-label="Following navigation">
            <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/community', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Discussions</a>
            <x-icon name="chevron" size="14"/>
            <span>Following</span>
        </nav>
        <div class="page-intro discussion-followed-intro">
            <div>
                <p class="section-label">Your community</p>
                <h1>Following discussions</h1>
                <p>Keep track of conversations you've chosen to follow in this community.</p>
            </div>
            <div class="inline-actions">
                <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/notifications', ['view' => 'unread', 'source' => 'reply']) }}"><x-icon name="bell" size="17"/> Unread replies</a>
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/community-notifications') }}">Reply notifications</a>
            </div>
        </div>
        <x-saved-navigation current="following"/>
        <x-saved-search-disclosure :filters="$filters">
        <form method="get" action="/account/followed-discussions" class="panel form-stack mb-4">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <div class="form-grid">
                <label>Search followed discussions<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
                <label>Category<select name="category"><option value="">All categories</option>@foreach(\App\Support\Community::FORUMS as $key => $label)<option value="{{ $key }}" @selected(($filters['category'] ?? null) === $key)>{{ $label }}</option>@endforeach</select></label>
            </div>
            <div class="inline-actions"><button class="button button-primary">Search followed discussions</button><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/followed-discussions') }}">Clear filters</a></div>
        </form>
        </x-saved-search-disclosure>
        @if($hidden > 0)
            <details class="panel form-stack mb-4"><summary>{{ $hidden }} unavailable {{ \Illuminate\Support\Str::plural('discussion', $hidden) }} followed</summary>
                <p class="field-note">Some discussions are no longer public or are awaiting moderation. Their contents are hidden. You can keep following them or remove those follows on this portal.</p>
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/followed-discussions/clear-unavailable') }}" class="form-stack">@csrf
                    @foreach($filters as $key => $value)
                        @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                    @endforeach
                    <label class="checkbox-line"><input type="checkbox" required name="confirm_remove" value="1"> Remove unavailable follows</label>
                    <button class="button button-outline">Confirm removal</button>
                </form>
            </details>
        @endif
        <div class="discussion-followed-heading">
            <h2>My conversations</h2>
            <span class="discussion-count">{{ $threads->total() }} {{ \Illuminate\Support\Str::plural('discussion', $threads->total()) }}</span>
        </div>
        <section class="panel discussion-followed-list" aria-label="Followed discussion list">
            @forelse($threads as $thread)
                <article class="discussion-topic">
                    <div class="discussion-topic-meta">
                        <span>{{ \App\Support\Community::FORUMS[$thread->category] }}</span>
                        <span aria-hidden="true">·</span>
                        <span>{{ $thread->location?->name ?? 'Manitoba' }}</span>
                        @if($thread->locked)<span class="discussion-topic-pill">Locked</span>@endif
                    </div>
                    <h3><a href="{{ \App\Support\LocationScope::detailUrl('/community/'.$thread->id) }}">{{ $thread->title }}</a></h3>
                    <p class="discussion-topic-excerpt">{{ \Illuminate\Support\Str::limit($thread->body, 170) }}</p>
                    <div class="discussion-topic-footer">
                        <span><x-icon name="messages" size="15"/> {{ $thread->replies_count }} {{ \Illuminate\Support\Str::plural('reply', $thread->replies_count) }}</span>
                        <span><x-icon name="clock" size="15"/> Active {{ $thread->last_activity_at?->diffForHumans() ?? 'recently' }}</span>
                    </div>
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/community/'.$thread->id.'/follow') }}">@csrf @method('DELETE')
                        <input type="hidden" name="return_to" value="following">
                        @foreach($filters as $key => $value)
                            @if(filled($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                        @endforeach
                        <button class="button button-outline">Stop following</button>
                    </form>
                </article>
            @empty
                <div class="discussion-notifications-empty">
                    <x-icon name="discussions" size="28"/>
                    @if(filled($filters['q'] ?? null) || filled($filters['category'] ?? null))
                        <h2>No followed discussions match these filters</h2><p>Try a different keyword or category.</p><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/followed-discussions') }}">View all followed discussions</a>
                    @else
                        <h2>You're not following any discussions here</h2>
                    @endif
                    <p>Open a discussion and choose Follow discussion to get notified about new approved replies.</p>
                    <a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/community', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Explore discussions</a>
                </div>
            @endforelse
        </section>
        {{ $threads->links() }}
    </div>
</x-layouts.site>
