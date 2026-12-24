@props(['report', 'target' => null, 'legacy' => false, 'inbox' => false, 'returnFilters' => []])
@php
    $type = $legacy ? 'listing' : $report->target_type;
    $recordKey = ($legacy ? 'open-listing-reports' : 'content-reports').'-'.$report->id;
    $related = $legacy ? '/admin/moderation?listing_reference='.$report->listing_id.'#listing-review-results' : ($target ? \App\Support\ContentReports::relatedReviewPath($type, $target) : null);
    if (!$legacy && $type === 'property' && $target && config('network.property_drafts')) {
        $related = '/admin/properties/'.$report->target_id;
    }
    if (!$legacy && \App\Support\ContentReports::privateType($type)) {
        $sender = \App\Models\Message::whereKey($report->target_id)->value('sender_id');
        $related = $sender ? '/admin/members?reference='.$sender : null;
    }
@endphp
@if(!$legacy && \App\Support\ContentReports::privateType($type))
    <div class="inline-actions">
        @if($type === 'message-photo' && \App\Support\MessageAttachments::enabled())
            <form method="post" action="/admin/content-reports/{{ $report->id }}/photo">@csrf<button class="button button-outline">Download reported photo</button></form>
        @elseif($type === 'message' || ($type === 'message-document' && \App\Support\MessageDocuments::enabled()))
            <form method="post" action="/admin/content-reports/{{ $report->id }}/evidence">@csrf<button class="button button-outline">{{ $type === 'message-document' ? 'Download reported document' : 'View reported message' }}</button></form>
        @endif
    </div>
@endif
<div class="inline-actions">
    @if($related)<a class="button button-outline" href="{{ $related }}">{{ in_array($type, ['profile', 'message', 'message-photo', 'message-document'], true) ? 'Manage member' : 'Manage content' }}</a>@endif
    <form method="post" action="{{ $legacy ? '/admin/moderation/reports/'.$report->id : '/admin/content-reports/'.$report->id }}">
        @csrf
        @if($inbox)<input type="hidden" name="return_to_inbox" value="1">@endif
        <input type="hidden" name="inbox_record" value="{{ $recordKey }}">
        <input type="hidden" name="moderation_action" value="dismiss">
        <x-return-filter-fields :filters="$returnFilters"/>
        <button class="button button-primary">Mark reviewed</button>
    </form>
</div>
