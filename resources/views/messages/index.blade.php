<x-layouts.site title="Messages">
    <div class="container page-shell message-workspace">
        @php($hasMessageSettings = auth()->user()->hasVerifiedEmail() && $direct)
        <div class="notification-top @if($hasMessageSettings) has-settings @endif">
            <div class="page-intro message-inbox-heading activity-heading"><h1>Messages</h1>
                <div class="activity-heading-actions"><x-member-push-button/></div>
            </div>
            @if($hasMessageSettings)
                <details class="notification-settings" id="message-settings" @if(session('message_preferences_saved') || $errors->getBag('messagePreferences')->any()) open @endif>
                    <summary class="compact-icon" aria-label="Messaging preferences" title="Messaging preferences"><x-icon name="settings" size="24"/></summary>
                    @include('account.partials.direct-messaging-preferences', ['inboxSettings' => true, 'settingsFilters' => array_filter($filters + ($threads->currentPage() > 1 ? ['page' => $threads->currentPage()] : []), fn ($value) => $value !== null && $value !== '')])
                </details>
            @endif
        </div>
        <p class="field-note activity-push-status" role="status" data-member-push-status></p>
        <?php
            $unreadOnly = ($filters['view'] ?? null) === 'unread';
            $archived = ($filters['view'] ?? null) === 'archived';
            $keyword = $filters['q'] ?? '';
            $kind = $filters['kind'] ?? '';
            $params = array_filter(array_diff_key($filters, ['view' => true]), fn ($value) => $value !== null && $value !== '');
            $urlFor = fn (array $changes = []) => \App\Support\LocationScope::detailUrl('/account/messages', array_filter(array_replace($params, $changes), fn ($value) => $value !== null && $value !== ''));
            $allUrl = $urlFor();
            $unreadUrl = $urlFor(['view' => 'unread']);
            $currentView = $filters['view'] ?? '';
            $inboxFilterCount = count(array_filter($params, fn ($value, $field) => $field !== 'sort' || $value !== 'recent', ARRAY_FILTER_USE_BOTH));
            $clearSearchUrl = \App\Support\LocationScope::detailUrl('/account/messages', $currentView ? ['view' => $currentView] : []);
            $kindLabels = ['marketplace' => 'Marketplace', 'business' => 'Business inquiries', 'job' => 'Job inquiries'] + ($direct ? ['property' => 'Property inquiries', 'member' => 'Direct member', 'official' => 'Official administrator'] : []);
            $filterLabels = array_filter([
                'q' => $keyword !== '' ? 'Search: '.$keyword : null,
                'kind' => $kindLabels[$kind] ?? null,
                'role' => match ($filters['role'] ?? null) {
                    'sent' => 'I contacted someone',
                    'received' => 'Received inquiries',
                    default => null,
                },
                'sort' => ($filters['sort'] ?? null) === 'oldest' ? 'Oldest first' : null,
            ]);
            $returnFilters = $filters + ($threads->currentPage() > 1 ? ['page' => $threads->currentPage()] : []);
        ?>
        <div class="panel message-inbox">
            <details class="search-disclosure inbox-search" @if($errors->getBag('default')->any()) open @endif><summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($inboxFilterCount)<small>({{ $inboxFilterCount }} active {{ \Illuminate\Support\Str::plural('filter', $inboxFilterCount) }})</small>@endif</span> <x-icon name="chevron-down" class="disclosure-arrow" size="16"/></summary>
            <form class="message-search" method="get" action="/account/messages" role="search">
                @foreach(\App\Support\LocationScope::detailParams() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                @if($unreadOnly || $archived)<input type="hidden" name="view" value="{{ $archived ? 'archived' : 'unread' }}">@endif
                <input type="search" name="q" maxlength="100" value="{{ $keyword }}" placeholder="Search messages" aria-label="Search conversations">
                @if($extended)<label class="message-kind-filter"><span>Conversation type</span><select name="kind"><option value="">All types</option>@foreach($kindLabels as $key => $label)<option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>@endforeach</select></label>@endif
                <label class="message-kind-filter"><span>My role</span><select name="role"><option value="">Any conversation</option><option value="sent" @selected(($filters['role'] ?? '') === 'sent')>I contacted someone</option><option value="received" @selected(($filters['role'] ?? '') === 'received')>Received inquiries</option></select></label>
                <label class="message-kind-filter"><span>Sort</span><select name="sort"><option value="recent" @selected(($filters['sort'] ?? 'recent') === 'recent')>Recent activity</option><option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Oldest activity</option></select></label>
                <button class="button button-primary" type="submit"><x-icon name="search" size="18"/> Search</button>
            </form></details>
            <nav class="message-filter-tabs" aria-label="Message filters">
                <a href="{{ $allUrl }}" @if(!$unreadOnly && !$archived) aria-current="page" @endif>All messages</a>
                <a href="{{ $unreadUrl }}" @if($unreadOnly) aria-current="page" @endif>Unread</a>
                @if($extended)<a href="{{ $urlFor(['view' => 'archived']) }}" @if($archived) aria-current="page" @endif>Archived</a>@endif
                @if($inboxFilterCount)<a href="{{ $clearSearchUrl }}">Clear search</a>@endif
            </nav>
            @if($filterLabels)
                <nav class="inbox-filter-chips" aria-label="Applied message filters">
                    @foreach($filterLabels as $field => $label)
                        <a class="discussion-filter-chip" href="{{ $urlFor(['view' => $currentView, $field => null]) }}" aria-label="Remove {{ $label }} filter">{{ $label }} <span aria-hidden="true">×</span></a>
                    @endforeach
                </nav>
            @endif
            <div class="message-thread-list">
                @forelse($threads as $thread)
                    <?php $other = $thread->buyer_id === $member ? $thread->seller : $thread->buyer; ?>
                    <div class="inbox-row">
                    <a class="message-thread @if($thread->unread) is-unread @endif" href="{{ \App\Support\LocationScope::detailUrl('/account/messages/'.$thread->id, array_filter($returnFilters, fn ($value) => $value !== null && $value !== '')) }}">
                        <x-member-avatar :member="$other" class="message-avatar"/>
                        <span class="message-thread-copy">
                            <span class="message-thread-name">{{ $other->name }} @if($thread->blocked_by_me)<small class="field-note"> · Blocked</small>@endif</span>
                            <strong>{{ $thread->title() }}</strong>
                            @if($extended)<span class="message-thread-kind @if($thread->currentOfficialInitiator()) official-message-label @endif">{{ $thread->kindLabel() }}</span>@endif
                            @if($thread->latestMessage)
                                @php($preview = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($thread->latestMessage->body ?? ''), 100))
                                @php($attachmentLabel = $thread->latestMessage->attachment_exists ? 'Photo attachment' : ($thread->latestMessage->document_exists ? 'Document attachment' : ''))
                                <span class="message-thread-preview">{{ $thread->latestMessage->sender_id === $member ? 'You: ' : '' }}{{ $preview !== '' ? $preview : ($attachmentLabel ?: 'No message text') }}
                                    @if($preview !== '' && $attachmentLabel)
                                        <span role="img" aria-label="{{ $attachmentLabel }}" title="{{ $attachmentLabel }}"><x-icon :name="$thread->latestMessage->attachment_exists ? 'photo' : 'paperclip'" size="15"/></span>
                                    @endif
                                </span>
                            @endif
                        </span>
                        <span class="message-thread-meta">
                            <time datetime="{{ $thread->updated_at->toIso8601String() }}">{{ $thread->updated_at->diffForHumans() }}</time>
                            @if($thread->unread)<span class="message-unread-count">{{ $thread->unread }} unread</span>@endif
                        </span>
                    </a>
                    @if($extended)
                        <form class="inbox-archive" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/messages/'.$thread->id.'/archive', array_filter($filters, fn ($value) => $value !== null && $value !== '')) }}" data-confirm-action="{{ $archived ? 'Restore conversation?' : 'Archive conversation?' }}">@csrf
                            @if($archived)@method('DELETE')@endif
                            <input type="hidden" name="version" value="{{ $thread->archiveVersion($member, (int) $thread->latestMessage?->id) }}">
                            <button class="compact-icon" type="submit" title="{{ $archived ? 'Restore conversation' : 'Archive conversation' }}" aria-label="{{ $archived ? 'Restore conversation' : 'Archive conversation' }}"><x-icon :name="$archived ? 'restore' : 'archive'" size="22"/></button>
                        </form>
                    @endif
                    </div>
                @empty
                    <div class="market-results-empty">
                        <span class="empty-icon"><x-icon name="messages" size="24"/></span>
                        <h3>{{ $inboxFilterCount ? 'No conversations match your search.' : ($archived ? 'You have no archived conversations.' : ($unreadOnly ? 'You have no unread messages.' : 'You have no conversations yet.')) }}</h3>
                        @if($inboxFilterCount)<p>Try another keyword.</p>@endif
                        @if($inboxFilterCount)<a class="button button-outline" href="{{ $clearSearchUrl }}">Reset search filters</a>@elseif($unreadOnly || $archived)<a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/messages') }}">All conversations</a>@else<a class="button button-primary" href="{{ \App\Support\LocationScope::browseUrl(request()->attributes->get('site'), '/marketplace', \App\Support\LocationScope::currentBrowsing(request()->attributes->get('site'))) }}">Browse Marketplace</a>@endif
                    </div>
                @endforelse
            </div>
            {{ $threads->links() }}
        </div>
        @unless($hasMessageSettings)<p class="field-note mt-2"><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/blocked-members') }}">Blocked members</a></p>@endunless
    </div>
</x-layouts.site>
