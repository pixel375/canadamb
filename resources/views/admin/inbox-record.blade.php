@php
    $item = $row['item'];
    $kind = $row['kind'];
    $report = in_array($kind, ['content-reports', 'open-listing-reports'], true);
    $recordKey = $kind.'-'.$row['id'];
@endphp
<div class="admin-inbox-content">
    @if($report)
        @if($kind === 'content-reports' && filled($item->explanation))<p class="prose-text">{{ $item->explanation }}</p>@endif
        @if(!$row['live'] && !($kind === 'content-reports' && \App\Support\ContentReports::privateType($item->target_type)))<p class="field-note">Content is not currently public.</p>@endif
        <x-moderation-report-actions :report="$item" :target="$row['target']" :legacy="$kind === 'open-listing-reports'" :inbox="true"/>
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
        @if($kind === 'discussions')
            <x-discussion-photo-thumbnails :photos="$item->photos" :base="'/admin/community/threads/'.$item->id.'/photos'" :viewer="false"/>
        @endif
        @if($kind === 'business-profiles')
            @php
                $ownPreview = \App\Support\ModerationAccess::previewOwner(auth()->user()) && $item->members()->whereKey(auth()->id())->exists();
                $verification = $ownPreview ? null : \App\Support\BusinessVerification::application($item->id, null);
                $unclaimedImport = $verification === null && $item->isUnclaimedImport();
            @endphp
            @if($ownPreview)<p class="field-note">Approving your own test profile does not verify ownership.</p>@endif
            <x-review-decision :action="'/admin/business-review/'.$item->id" :version="$item->profileVersion()" :inbox-record="$recordKey" :business-verification="$verification" :requires-verification="! $ownPreview && ! $unclaimedImport && (\App\Support\BusinessVerification::enabled() || $verification !== null)"/>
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
                <input type="hidden" name="simple_review" value="1">
                <div class="inline-actions">
                    <button class="button button-primary" name="{{ $market ? 'status' : 'action' }}" value="{{ $market ? 'active' : 'approve' }}">Approve</button>
                    <button class="button button-outline" name="{{ $market ? 'status' : 'action' }}" value="{{ $market ? 'rejected' : 'reject' }}">Reject</button>
                </div>
            </form>
        @endif
    @endif
</div>
