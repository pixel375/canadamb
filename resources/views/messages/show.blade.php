<x-layouts.site :title="$thread->title().' | Messages'" main-class="chat-main" :chat="true">
    @php($messageReports = auth()->user()->hasVerifiedEmail() && \App\Support\ContentReports::enabled())
    <div class="container message-workspace chat-workspace">
        <div class="panel chat-panel" @if($latestPage) data-chat-sync="/account/messages/{{ $thread->id }}/sync" data-chat-cursor="{{ $messages->first()?->id ?? 0 }}" data-chat-token="{{ csrf_token() }}" data-chat-reportable="{{ $messageReports ? '1' : '0' }}" data-chat-report-query="{{ http_build_query(\App\Support\LocationScope::detailParams(), '', '&', PHP_QUERY_RFC3986) }}" data-chat-conversation="{{ $thread->id }}" @endif>
            <header class="chat-heading">
                <a class="chat-back" href="{{ \App\Support\LocationScope::detailUrl('/account/messages', $returnFilters) }}" aria-label="Back to messages"><x-icon name="arrow-left" size="23"/></a>
                <a class="chat-member" href="{{ \App\Support\LocationScope::detailUrl('/users/'.$thread->other(auth()->id())) }}">
                    <span class="message-avatar" aria-hidden="true"><x-icon name="person" size="24"/></span>
                    <span class="chat-heading-copy"><strong>{{ $thread->buyer_id === auth()->id() ? $thread->seller->name : $thread->buyer->name }}</strong><small @if($thread->currentOfficialInitiator()) class="official-message-label" @endif>{{ $thread->direct_kind ? $thread->kindLabel() : $thread->title() }}</small></span>
                </a>
                <details class="chat-actions">
                    <summary aria-label="Conversation options"><x-icon name="more-vertical" size="22"/></summary>
                    <div class="chat-actions-menu">
                    @if(\App\Support\MessagingExtensions::enabled() && $latestPage)
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/messages/'.$thread->id.'/archive', $returnFilters) }}" data-chat-archive data-archived="{{ $thread->{$thread->archiveMarker(auth()->id())} ? '1' : '0' }}">@csrf
                            <input type="hidden" name="version" value="{{ $thread->archiveVersion(auth()->id(), (int) ($messages->first()?->id ?? 0)) }}">
                            @if($thread->{$thread->archiveMarker(auth()->id())})@method('DELETE')@endif
                            <button class="button button-outline">{{ $thread->{$thread->archiveMarker(auth()->id())} ? 'Restore conversation' : 'Archive and mark read' }}</button>
                            <small data-chat-archive-note class="field-note" role="status"></small>
                        </form>
                    @endif
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/messages/'.$thread->id.'/block', $returnFilters) }}">
                        @csrf @if($myBlock)@method('DELETE')@endif
                        <button class="button button-outline">{{ $myBlock ? 'Unblock member' : 'Block member' }}</button>
                    </form>
                    @if($reportMessage)<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/report/message/'.$reportMessage) }}">Report chat</a>
                    @endif
                    <a class="text-link" href="/safety">Safety guidance</a>
                    </div>
                </details>
            </header>
            @error('version')<p class="notice" role="alert">{{ $message }}</p>@enderror
            @if($thread->currentOfficialInitiator())<p class="official-chat-note">Started by a CanadaMB administrator. Staff will never ask for your password or payment credentials.</p>
            @elseif($thread->direct_kind === 'official')<p class="notice">Historical official conversation. The initiating account is no longer a verified administrator. Replies are unavailable; do not treat this history as current staff guidance.</p>@endif
            <div class="chat-history" aria-label="Messages in chronological order" data-chat-history tabindex="0">
                <nav class="chat-history-nav" aria-label="Conversation history">
                    @if($messages->nextPageUrl())<a class="text-link" data-chat-older href="{{ $messages->nextPageUrl() }}">Older messages</a>@if($latestPage)<small class="field-note chat-older-status" data-chat-older-status role="status"></small>@endif @endif
                    @if(!$latestPage)@if($messages->previousPageUrl())<a class="text-link" href="{{ $messages->previousPageUrl() }}">Newer messages</a>@endif<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/messages/'.$thread->id, $returnFilters) }}">Latest messages</a>@endif
                </nav>
                @if($context)<a class="chat-context-card" href="{{ $context['url'] }}">
                    @if($context['thumbnail'])<img src="{{ $context['thumbnail'] }}" alt="">@endif
                    <span><small>{{ $thread->kindLabel() }}</small><strong>{{ $context['title'] }}</strong></span><x-icon name="arrow" size="18"/>
                </a>@endif
                @forelse($messages->reverse() as $message)
                    <article data-message-id="{{ $message->id }}" class="chat-message {{ $message->sender_id === auth()->id() ? 'is-own' : 'is-other' }}">
                        <div class="chat-message-meta">
                            <strong>{{ $message->sender_id === auth()->id() ? 'You' : $message->sender->name }}</strong>
                            <time datetime="{{ $message->created_at->toIso8601String() }}" title="{{ $message->created_at->timezone('America/Winnipeg')->format('M j, Y · g:i a') }}">{{ $message->created_at->diffForHumans() }}</time>
                        </div>
                        @if($message->body !== '')<p class="chat-bubble">{{ $message->body }}</p>@endif
                        @if($message->document_exists)<a class="chat-document" href="/account/messages/{{ $thread->id }}/documents/{{ $message->id }}" aria-label="Download text attachment"><x-icon name="paperclip" size="19"/> Text attachment (.txt)</a>@endif
                        @if($message->attachment_exists)<a class="chat-photo" href="/account/messages/{{ $thread->id }}/attachments/{{ $message->id }}?inline=1" aria-label="View photo attachment"><img src="/account/messages/{{ $thread->id }}/attachments/{{ $message->id }}?preview=1" alt="Photo attachment" loading="lazy" decoding="async"></a>@endif
                        @if($messageReports && $message->sender_id !== auth()->id())<a class="text-link field-note" href="{{ \App\Support\LocationScope::detailUrl('/account/report/message/'.$message->id) }}">Report message</a>@if($message->attachment_exists)<a class="text-link field-note" href="{{ \App\Support\LocationScope::detailUrl('/account/report/message-photo/'.$message->id) }}">Report photo</a>@endif @if($message->document_exists)<a class="text-link field-note" href="{{ \App\Support\LocationScope::detailUrl('/account/report/message-document/'.$message->id) }}">Report text attachment</a>@endif
                        @endif
                    </article>
                @empty<p class="field-note">No messages yet.</p>@endforelse
            </div>
            @if($latestPage)<div class="chat-update-bar"><p class="chat-sync-status field-note" data-chat-status role="status" aria-live="polite"></p></div>@endif
            @if(!$blocked)
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/messages/'.$thread->id, $returnFilters) }}" class="chat-composer form-stack" enctype="multipart/form-data">@csrf
                    <input type="hidden" name="submission" value="{{ \App\Support\MessageSubmission::issue(auth()->id(), $thread->id) }}">
                    <div class="chat-composer-fields">
                        <label><span class="sr-only" id="chat-reply-label">Message</span><textarea data-character-count name="body" maxlength="2000" rows="2" @if(!\App\Support\MessageAttachments::enabled() && !\App\Support\MessageDocuments::enabled()) required @endif aria-labelledby="chat-reply-label" placeholder="Write a message…">{{ old('body') }}</textarea><small id="chat-reply-count" class="sr-only" data-character-feedback></small></label>
                        <div class="chat-selected-file" data-chat-selected-file hidden><span data-chat-file-name></span><button type="button" class="compact-icon" data-chat-clear-file aria-label="Remove attachment" title="Remove attachment"><x-icon name="close" size="18"/></button></div>
                    </div>
                    <div class="chat-composer-footer">
                        <div class="chat-attachment-actions">
                        @if(\App\Support\MessageAttachments::enabled())
                            <label class="compact-icon chat-file-icon" title="Attach a photo" aria-label="Attach a photo"><x-icon name="photo" size="23"/><input class="sr-only" type="file" name="photo" aria-label="Attach a photo" accept="image/jpeg,image/png,image/webp"></label>
                            @error('photo')<span class="field-note" role="alert">{{ $message }}</span>@enderror
                        @endif
                        @if(\App\Support\MessageDocuments::enabled())
                            <label class="compact-icon chat-file-icon" title="Attach a text document" aria-label="Attach a text document"><x-icon name="paperclip" size="23"/><input class="sr-only" type="file" name="document" aria-label="Attach a text document" accept=".txt,text/plain"></label>
                            @error('document')<span class="field-note" role="alert">{{ $message }}</span>@enderror
                        @endif
                        </div>
                        <button class="button button-primary" data-chat-send>Reply</button>
                    </div>
                </form>
            @else
                <p class="notice">New messages are blocked for this conversation.</p>
            @endif
        </div>
    </div>
    <dialog class="chat-photo-lightbox" data-chat-photo-dialog aria-label="Photo attachment"><button type="button" class="compact-icon" data-chat-photo-close aria-label="Close photo"><x-icon name="close" size="24"/></button><img data-chat-photo-preview alt="Photo attachment"><a class="text-link" data-chat-photo-download download>Download photo</a></dialog>
</x-layouts.site>
