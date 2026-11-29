@php($site = request()->attributes->get('site'))
<x-layouts.site title="Newcomer discussions" description="Questions and community experiences about moving to Manitoba." :canonical="$canonical">
    <div class="container page-shell newcomer-shell">
        <div class="page-intro discussion-intro">
            <div><a class="text-link" href="/move-to-manitoba">Move to Manitoba</a><p class="section-label">Community experiences</p><h1>Newcomer discussions</h1><p>Ask questions about moving, share your experiences and connect with other newcomers.</p></div>
            <div class="discussion-intro-actions"><a class="button button-primary" href="{{ $postUrl }}"><x-icon name="plus" size="17"/> Start a discussion</a>@if(auth()->user()?->hasVerifiedEmail())<a class="button button-outline" href="/account/discussions?category=newcomers">My discussions</a><a class="button button-outline" href="/account/followed-discussions?category=newcomers">Following</a>@endif</div>
        </div>
        @include('newcomers.discussion-safety')
        @if(session('status'))<p class="notice" role="status">{{ session('status') }}</p>@endif
        <section class="panel form-stack">
            <h2>Browse newcomer conversations</h2>
            @if($site->isNetwork())
                <p>Browse all Manitoba, including province-wide questions from people who have not chosen a community.</p>
            @else
                <p>Showing newcomer discussions for {{ $site->location->name }}. Province-wide topics are available on CanadaMB through <a class="text-link" href="/communities">Communities</a>.</p>
            @endif
            <p class="field-note">Country and subject filters search words in approved discussion titles and posts. They are not member nationality, verified immigration status or assigned topic tags. Choose either a local location or province-wide only.</p>
            <form method="get" action="/move-to-manitoba/discussions" class="filter-bar">
                <label>Search discussions<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Country, question or topic"></label>
                @if($site->isNetwork())<label>Location<select name="location"><option value="">All Manitoba</option>@foreach($places as $place)<option value="{{ $place->slug }}" @selected(($filters['location'] ?? null) === $place->slug)>{{ $place->name }}</option>@endforeach</select></label>@endif
                @if($site->isNetwork())<label>Province-wide only<select name="scope"><option value="">Include local discussions</option><option value="province" @selected(($filters['scope'] ?? '') === 'province')>Province-wide discussions only</option></select></label>@endif
                <label>Country mentioned<select name="country"><option value="">Any country or territory</option>@foreach($countries as $code => $name)<option value="{{ $code }}" @selected(($filters['country'] ?? '') === $code)>{{ $name }}</option>@endforeach</select></label>
                <label>Subject keywords<select name="subject"><option value="">Any subject</option>@foreach($subjects as $key => $subject)<option value="{{ $key }}" @selected(($filters['subject'] ?? '') === $key)>{{ $subject['label'] }}</option>@endforeach</select></label>
                <label>Topic status<select name="topics"><option value="">All public topics</option><option value="open" @selected(($filters['topics'] ?? '') === 'open')>Open for replies</option><option value="unanswered" @selected(($filters['topics'] ?? '') === 'unanswered')>Unanswered and open</option>@if(auth()->user()?->hasVerifiedEmail())<option value="following" @selected(($filters['topics'] ?? '') === 'following')>Discussions I follow</option>@endif</select></label>
                <label>Recent activity<select name="activity"><option value="">Any time</option>@foreach(['7' => 'Last 7 days', '30' => 'Last 30 days'] as $key => $label)<option value="{{ $key }}" @selected((string) ($filters['activity'] ?? '') === (string) $key)>{{ $label }}</option>@endforeach</select></label>
                <label>Sort by<select name="sort">@foreach(['recent' => 'Recent activity', 'newest' => 'Newest topics', 'replies' => 'Most replies'] as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'recent') === $key)>{{ $label }}</option>@endforeach</select></label>
                <button class="button button-primary" type="submit">Search</button>
                <a class="text-link" href="/move-to-manitoba/discussions">Reset filters</a>
            </form>
        </section>
        <section class="panel discussion-topics" aria-label="Newcomer discussion topics">
            @forelse($threads as $thread)
                <article class="discussion-topic">
                    <div class="discussion-topic-meta"><span>{{ $thread->location?->name ?? 'Manitoba' }}</span>@if($thread->pinned)<span class="discussion-topic-pill">Pinned</span>@endif @if($thread->locked)<span class="discussion-topic-pill">Locked</span>@endif</div>
                    <h3><a href="/community/{{ $thread->id }}">{{ $thread->title }}</a></h3>
                    <p class="discussion-topic-excerpt">{{ \Illuminate\Support\Str::limit($thread->body, 150) }}</p>
                    <div class="discussion-topic-footer"><span>{{ $thread->author?->name ?? 'Former member' }}</span><span>{{ $thread->replies_count }} {{ \Illuminate\Support\Str::plural('reply', $thread->replies_count) }}</span></div>
                </article>
            @empty
                <div class="discussion-empty"><h3>No matching newcomer discussions yet</h3><p>Ask about immigration, your move, finding work or adjusting to life in Manitoba.</p><a class="button button-primary" href="{{ $postUrl }}">Start a discussion</a></div>
            @endforelse
        </section>
        {{ $threads->links() }}
    </div>
</x-layouts.site>
