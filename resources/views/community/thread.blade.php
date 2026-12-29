@php($currentSite = request()->attributes->get('site'))
@php($canParticipate = auth()->check() && auth()->user()->hasVerifiedEmail())
@php($reportsEnabled = $canParticipate && \App\Support\ContentReports::enabled())
<x-layouts.site :seo-title-override="$item->title.' in '.($item->location ? $item->location->name.' MB' : 'Manitoba').' | CanadaMB Discussions'" :title="$item->title.' | Discussions in '.($item->location?->name ?? 'Manitoba')" :description="\Illuminate\Support\Str::limit($item->body, 155)" :canonical="$canonical" share-kind="discussions" :share-id="$item->id" :share-alt="$item->title">
    <div class="container page-shell discussion-thread-shell">
        <x-browse-return :url="$browseReturn"/>
        <nav class="discussion-breadcrumb" aria-label="Discussion navigation">
            <a class="text-link" href="{{ \App\Support\LocationScope::browseUrl($currentSite, '/community', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Discussions</a>
            <x-icon name="chevron" size="14"/>
            <a class="text-link" href="/community?{{ http_build_query(\App\Support\LocationScope::preserveAll(array_filter(['category' => $item->category, 'location' => $currentSite->isNetwork() ? \App\Support\LocationScope::currentBrowsing($currentSite)?->slug : null]))) }}">{{ \App\Support\Community::FORUMS[$item->category] }}</a>
        </nav>

        @if($item->category === \App\Support\Community::NEWCOMER_CATEGORY)
            @include('newcomers.discussion-safety')
            <p><a class="text-link" href="/move-to-manitoba/discussions">Back to newcomer discussions</a> · <a class="text-link" href="/move-to-manitoba">Official newcomer resources</a></p>
        @endif

        <div class="discussion-thread-layout">
            <article class="panel discussion-original" aria-labelledby="discussion-title">
                <div class="discussion-thread-labels">
                    @unless($ownsDiscussion)<span class="discussion-report"><x-content-report-link type="discussion" :target="$item->id" :reports-enabled="$reportsEnabled" compact/></span>@endunless
                    <span class="discussion-thread-category">{{ \App\Support\Community::FORUMS[$item->category] }}</span>
                    <span class="discussion-thread-location"><x-icon name="pin" size="14"/> {{ $item->location?->name ?? 'Manitoba' }}</span>
                    @if($item->pinned)
                        <span class="discussion-thread-status">Pinned</span>
                    @endif
                    @if($item->locked)
                        <span class="discussion-thread-status">Locked</span>
                    @endif
                </div>
                <h1 id="discussion-title">{{ $item->title }}</h1>
                <div class="discussion-author-line">
                    <x-member-avatar :member="$item->author" class="discussion-avatar"/>
                    <div class="discussion-author-copy">
                        <strong>
                            @if($item->author)
                                <a href="{{ \App\Support\LocationScope::detailUrl('/users/'.$item->author->id) }}">{{ $item->author->name }}</a>
                            @else
                                Former member
                            @endif
                        </strong>
                        <time datetime="{{ $item->created_at->toIso8601String() }}">{{ $item->created_at->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }}</time>
                    </div>
                </div>
                @if($event)
                    <section class="panel form-stack"><p class="section-label">Linked community event</p><h2>{{ $event->title }}</h2>
                        @if($event->status === 'cancelled')<p class="notice notice-error">This event has been cancelled.</p>@endif
                        <p>{{ $event->startLabel('l, F j, Y · g:i a T') }}@if($event->endLabel()) – {{ $event->endLabel('M j · g:i a T') }}@endif</p>
                        <p>{{ $event->venue }} · {{ $event->organizer }}</p><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/events/'.$event->id) }}">Go to event</a>
                    </section>
                @elseif($eventReviewPending)
                    <section class="panel form-stack"><p class="section-label">Linked community event</p>
                        <button class="button button-outline" type="button" disabled>Review pending</button>
                        <p class="field-note">The event calendar entry is awaiting review.</p>
                    </section>
                @endif
                <div class="discussion-original-copy prose-text">{{ $item->body }}</div>
                @if($item->author_id !== null)
                    <x-discussion-photo-thumbnails :photos="$item->photos" :base="'/community/'.$item->id.'/photos'"/>
                @endif
                <div class="discussion-original-footer">
                    <a class="discussion-reply-total" href="#discussion-replies">{{ $item->replies_count }} {{ \Illuminate\Support\Str::plural('reply', $item->replies_count) }}</a>
                    <div class="discussion-post-actions">
                    <x-content-share :url="$canonical"/>
                    @if($ownsDiscussion && !$item->locked)
                        @if($hasManagedEventLink)
                            @if($canManageEvents)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/events') }}">Manage linked event</a>@endif
                        @else<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/discussions/'.$item->id.'/edit') }}" aria-label="Edit my discussion" title="Edit"><x-icon name="edit" size="19"/></a>@endif
                    @endif
                    @if(! $item->locked && $canParticipate)
                        <a class="button button-primary" @if($replyLinksEnabled) data-reply-root href="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->id, ['page' => $replies->currentPage()] + $browseContext, '#reply-composer') }}" @else href="#reply-composer" @endif><x-icon name="messages" size="18"/> Reply</a>
                    @endif
                    @if($canParticipate && !$ownsDiscussion)
                        <form class="discussion-follow-form" method="post" action="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->id.'/follow', $browseContext) }}">@csrf
                            @if($following)@method('DELETE')@endif
                            <button type="submit" class="compact-icon discussion-follow-toggle" title="{{ $following ? 'Stop following' : 'Follow discussion' }}" aria-label="{{ $following ? 'Stop following' : 'Follow discussion' }}" aria-pressed="{{ $following ? 'true' : 'false' }}"><x-icon name="bell" size="21"/></button>
                        </form>
                    @endif
                    </div>
                </div>
            </article>

            <aside class="discussion-thread-aside" aria-label="Discussion actions and details">
                @if($related->isNotEmpty())
                    <section class="panel discussion-related"><h2>Related discussions</h2>@foreach($related as $topic)<div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$topic->id) }}">{{ $topic->title }}</a><p class="field-note">{{ $topic->replies_count }} {{ \Illuminate\Support\Str::plural('reply', $topic->replies_count) }}</p></div>@endforeach</section>
                @endif
                <a class="discussion-thread-all" href="{{ \App\Support\LocationScope::browseUrl($currentSite, '/community', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}"> Browse more discussions</a>
            </aside>

            <section id="discussion-replies" class="panel discussion-replies" aria-labelledby="discussion-replies-heading">
                <header class="discussion-replies-heading">
                    <div>
                        <h2 id="discussion-replies-heading">Replies ({{ $item->replies_count }})</h2>
                    </div>

                </header>
                @forelse($replies as $reply)
                    <article class="discussion-reply" id="reply-{{ $reply->id }}">
                        @if(! $reply->legacy_removed && ! in_array($reply->status, \App\Models\CommunityReply::DISCUSSION_STATUSES, true))
                            <p class="field-note"><em>Comment removed.</em></p>
                        @else
                        @if($reply->status === 'approved' && (int) $reply->author_id !== auth()->id())<span class="discussion-report"><x-content-report-link type="reply" :target="$reply->id" :reports-enabled="$reportsEnabled" compact/></span>@endif
                        <x-member-avatar :member="$reply->author" class="discussion-avatar discussion-reply-avatar"/>
                        <div class="discussion-reply-content">
                            <div class="discussion-reply-byline" data-reply-byline>
                                <strong>
                                    @if($reply->author)
                                        <a href="{{ \App\Support\LocationScope::detailUrl('/users/'.$reply->author->id) }}">{{ $reply->author->name }}</a>
                                    @else
                                        Former member
                                    @endif
                                </strong>
                                <time datetime="{{ $reply->created_at->toIso8601String() }}">{{ $reply->created_at->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }}</time>
                            </div>
                            @if($parent = $parents[$reply->id] ?? null)
                                @if(! in_array($parent->status, \App\Models\CommunityReply::DISCUSSION_STATUSES, true))
                                    <div class="discussion-parent-reference"><small>Replying to</small><em>{{ in_array($parent->status, ['withdrawn', 'rejected'], true) ? 'Comment removed.' : 'Comment unavailable' }}</em></div>
                                @else
                                <a class="discussion-parent-reference" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->id.'/replies/'.$parent->id, $browseContext) }}">
                                    <small>Replying to {{ $parent->author_name ?? 'Former member' }}</small>
                                    @if($parent->status === \App\Models\CommunityReply::STATUS_REMOVED)
                                        <em>Comment removed.</em>
                                    @else
                                        <span>{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($parent->body), 140) }}</span>
                                    @endif
                                </a>
                                @endif
                            @endif
                            @if($reply->status !== 'approved')
                                <p class="field-note"><em>Comment removed.</em></p>
                            @else
                                <p class="prose-text" data-reply-text>{{ $reply->body }}</p>
                                <div class="discussion-comment-actions">
                                @if($replyLinksEnabled && $canParticipate && !$item->locked)
                                    <a class="text-link discussion-comment-action" data-reply-to="{{ $reply->id }}" href="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->id, ['page' => $replies->currentPage(), 'reply_to' => $reply->id] + $browseContext, '#reply-composer') }}" aria-label="Reply to comment" title="Reply"><x-icon name="messages" size="19"/></a>
                                @endif
                                @if($canParticipate && !$item->locked && (int) $reply->author_id === auth()->id())<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/replies/'.$reply->id.'/edit', ['from' => 'discussion', 'page' => $replies->currentPage()]) }}" aria-label="Edit my reply" title="Edit"><x-icon name="edit" size="19"/></a>@endif
                                </div>
                            @endif
                        </div>
                        @endif
                    </article>
                @empty
                    <div class="discussion-no-replies">
                        <x-icon name="messages" size="25"/>
                        <strong>No published replies yet</strong>

                    </div>
                @endforelse
                {{ $replies->links() }}
            </section>

            @if($item->locked)
                <div class="panel discussion-reply-notice" role="status">
                    <x-icon name="shield" size="22"/>
                    <div><h2>Discussion closed</h2><p>This discussion is locked and is no longer accepting replies.</p></div>
                </div>
            @elseif($canParticipate)
                <form id="reply-composer" method="post" action="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->id.'/replies', $browseContext) }}" class="panel form-stack discussion-reply-composer">
                    @csrf
                    <input type="hidden" name="reply_page" value="{{ $replies->currentPage() }}">
                    <div>
                        <h2 data-reply-heading>{{ $replyTo ? 'Reply to comment' : 'Write a reply' }}</h2>
                        @if($replyLinksEnabled)
                            <input type="hidden" name="parent_reply_id" value="{{ $replyTo?->id ?? '' }}">
                            <div class="discussion-parent-reference" data-reply-selection aria-live="polite" @if(!$replyTo) hidden @endif>
                                <small data-reply-name>Replying to {{ $replyTo?->author?->name ?? 'Former member' }}</small>
                                <span data-reply-preview>{{ $replyTo ? \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($replyTo->body), 140) : '' }}</span>
                                <a class="text-link" data-reply-cancel href="{{ \App\Support\LocationScope::detailUrl('/community/'.$item->id, ['page' => $replies->currentPage()] + $browseContext, '#reply-composer') }}">Cancel comment reply</a>
                            </div>
                        @endif
                    </div>
                    <label for="discussion-reply-body"><span id="discussion-reply-label">Your reply</span>
                        <textarea id="discussion-reply-body" data-character-count name="body" required minlength="5" maxlength="3000" rows="5" aria-labelledby="discussion-reply-label" aria-describedby="discussion-reply-count" placeholder="Share your thoughts with the community...">{{ old('body') }}</textarea><small id="discussion-reply-count" class="field-note" data-character-feedback>Up to 3,000 characters</small>
                    </label>
                    <x-turnstile action="discussion-reply" />
                    <div class="discussion-reply-submit">
                        <x-posting-terms/>
                        <button class="button button-primary" type="submit">Post reply</button>
                    </div>
                </form>
            @elseif(auth()->check())
                <div class="panel discussion-reply-notice" role="status">
                    <x-icon name="shield" size="22"/>
                    <div><h2>Verify your email to reply</h2><p>Visit your account settings to complete verification before joining the discussion.</p><a class="text-link" href="/account/settings">Account settings</a></div>
                </div>
            @else
                <div class="panel discussion-reply-notice">
                    <x-icon name="messages" size="22"/>
                    <div><h2>Have something to add?</h2><p>Sign in to reply to this discussion or follow new replies.</p><a class="button button-primary" href="{{ \App\Support\AccountReturn::signIn(request()) }}">Sign in to participate</a></div>
                </div>
            @endif
        </div>
    </div>
    <div class="container mb-4"><a class="text-link" href="/contact?topic=community">Raise a concern about this discussion</a> · <a class="text-link" href="/safety">Community guidance</a></div>
</x-layouts.site>
