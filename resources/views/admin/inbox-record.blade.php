@php
    $item = $row['item'];
    $kind = $row['kind'];
    $report = in_array($kind, ['content-reports', 'open-listing-reports'], true);
    $recordKey = $kind.'-'.$row['id'];
@endphp
<div class="admin-inbox-content">
    @if($report)
        @if($kind === 'content-reports')<p class="prose-text">{{ $item->explanation }}</p>@endif
        @if($row['live'])<a class="text-link" href="{{ $row['live'] }}" target="_blank" rel="noopener noreferrer">View live content</a>@else<p class="field-note">Content is not currently public.</p>@endif
        @if($row['target'] && $kind === 'content-reports')<p class="prose-text">{{ \App\Support\ContentReports::summary($row['target']) }}</p>@endif
        @if($row['related'])<a class="text-link" href="{{ $row['related'] }}">Full moderation record</a>@endif
        @php
            $target = $row['target'];
            $type = $kind === 'open-listing-reports' ? 'listing' : $item->target_type;
            $removeEndpoint = $target && $row['live'] ? match($type) {
                'listing' => '/admin/moderation/'.$target->id,
                'discussion' => '/admin/community/threads/'.$target->id,
                'reply' => '/admin/community/replies/'.$target->id,
                'event' => '/admin/community/events/'.$target->id,
                'job' => '/admin/jobs/'.$target->id,
                default => null,
            } : null;
        @endphp
        @if($removeEndpoint)
            <details class="admin-inbox-secondary"><summary>Remove reported content</summary>
                <form method="post" action="{{ $removeEndpoint }}" class="form-stack">
                    @csrf
                    <input type="hidden" name="return_to_inbox" value="1">
                    <input type="hidden" name="inbox_record" value="{{ $recordKey }}">
                    <input type="hidden" name="version" value="{{ in_array($type, ['listing','job'], true) ? $target->reviewVersion() : $target->contentVersion() }}">
                    <label>Removal reason<input name="reason" required maxlength="{{ $type === 'listing' ? 240 : 300 }}"></label>
                    <div><button class="button button-outline" name="{{ $type === 'listing' ? 'status' : 'action' }}" value="{{ $type === 'listing' ? 'removed' : 'reject' }}">Remove from public view</button></div>
                </form>
            </details>
        @endif
        <form method="post" action="{{ $kind === 'content-reports' ? '/admin/content-reports/'.$item->id : '/admin/moderation/reports/'.$item->id }}" class="form-stack">
            @csrf
            <input type="hidden" name="return_to_inbox" value="1">
            <input type="hidden" name="inbox_record" value="{{ $recordKey }}">
            <label>Resolution note<textarea name="note" rows="2" required maxlength="{{ $kind === 'content-reports' ? 1000 : 240 }}" @if($kind === 'content-reports') minlength="8" @endif>{{ old('inbox_record') === $recordKey ? old('note') : '' }}</textarea></label>
            <p class="field-note">Resolving does not remove content.</p>
            <div><button class="button button-primary">Resolve report</button></div>
        </form>
    @elseif($item->status !== 'pending')
        <p class="field-note">This record has changed. Reload before reviewing.</p>
    @else
        @if($kind === 'marketplace-listings')
            <p class="field-note">{{ $item->seller?->name ?? 'Former member' }} · {{ $item->location?->name }} · {{ $item->categoryRecord?->name }} · {{ $item->priceLabel() }}</p>
            @if($item->media->isNotEmpty())<div class="listing-photo-preview">@foreach($item->media as $photo)<figure><a href="/marketplace/{{ $item->id }}/photo/{{ $photo->id }}" aria-label="Open listing photo"><img src="/marketplace/{{ $item->id }}/thumbnail/{{ $photo->id }}" alt="Listing photo" loading="lazy"></a></figure>@endforeach</div>@endif
        @elseif($kind === 'job-postings')
            <p class="field-note">{{ $item->branch?->business?->name }} · {{ $item->branch?->location?->name }} · {{ $item->closing_on?->format('M j, Y') }}</p>
            <p>{{ \App\Support\JobBoard::TYPES[$item->employment_type] ?? '' }} · {{ \App\Support\JobBoard::WORKPLACES[$item->workplace] ?? '' }} @if($item->payLabel()) · {{ $item->payLabel() }} CAD @endif</p>
            @if($item->apply_url)<p class="prose-text">{{ $item->apply_url }}</p>@endif
        @elseif($kind === 'business-profiles')
            @foreach($item->locations as $branch)<p>{{ $branch->location?->name }} · {{ $branch->address }}</p>@endforeach
        @elseif($kind === 'business-updates')
            <p class="field-note">{{ $item->branch?->business?->name }} · {{ $item->branch?->location?->name }} · {{ ucfirst($item->type) }}</p>
        @elseif($kind === 'events')
            <p class="field-note">{{ $item->location?->name }} · {{ $item->venue }} · {{ $item->organizer }} · {{ $item->startLabel('M j, Y · g:i a T') }}</p>
            @if($item->endLabel())<p>Ends {{ $item->endLabel('M j, Y · g:i a T') }}</p>@endif
            @if($item->event_url)<p class="prose-text">{{ $item->event_url }}</p>@endif
        @else
            <p class="field-note">{{ $item->author?->name ?? 'Former member' }} @if($kind === 'discussions') · {{ $item->location?->name ?? 'Manitoba' }} @endif</p>
            @if($kind === 'replies' && $item->thread?->status === 'approved')<a class="text-link" href="/community/{{ $item->thread_id }}" target="_blank" rel="noopener noreferrer">View discussion</a>@endif
        @endif
        <p class="prose-text">{{ $item->body ?? $item->description ?? '' }}</p>
        @if($kind === 'business-profiles')
            @php
                $ownPreview = \App\Support\ModerationAccess::previewOwner(auth()->user()) && $item->members()->whereKey(auth()->id())->exists();
                $verification = $ownPreview ? null : \App\Support\BusinessVerification::application($item->id, null);
            @endphp
            @if($ownPreview)<p class="field-note">Approving your own test profile does not verify ownership.</p>@endif
            <x-review-decision :action="'/admin/business-review/'.$item->id" :version="$item->profileVersion()" :inbox-record="$recordKey" :business-verification="$verification" :requires-verification="! $ownPreview && (\App\Support\BusinessVerification::enabled() || $verification !== null)"/>
        @elseif($kind === 'business-updates')
            <x-review-decision :action="'/admin/business-updates/'.$item->id" :version="$item->reviewVersion()" :inbox-record="$recordKey"/>
        @else
            @php
                $endpoint = match($kind) {
                    'marketplace-listings' => '/admin/moderation/', 'job-postings' => '/admin/jobs/',
                    'discussions' => '/admin/community/threads/', 'replies' => '/admin/community/replies/',
                    'events' => '/admin/community/events/',
                };
                $market = $kind === 'marketplace-listings';
                $version = $market || $kind === 'job-postings' ? $item->reviewVersion() : $item->contentVersion();
            @endphp
            <form method="post" action="{{ $endpoint.$item->id }}" class="form-stack">
                @csrf
                <input type="hidden" name="version" value="{{ $version }}">
                <input type="hidden" name="return_to_inbox" value="1">
                <input type="hidden" name="inbox_record" value="{{ $recordKey }}">
                <label>Reason (required if rejecting)<input name="reason" maxlength="{{ $market ? 240 : 300 }}" value="{{ old('inbox_record') === $recordKey ? old('reason') : '' }}"></label>
                <div class="inline-actions">
                    <button class="button button-primary" name="{{ $market ? 'status' : 'action' }}" value="{{ $market ? 'active' : 'approve' }}">Approve</button>
                    <button class="button button-outline" name="{{ $market ? 'status' : 'action' }}" value="{{ $market ? 'rejected' : 'reject' }}">Reject</button>
                </div>
            </form>
        @endif
        <a class="text-link" href="{{ $row['url'] }}">Full review record</a>
    @endif
</div>
