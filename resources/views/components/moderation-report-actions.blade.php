@props(['report', 'target' => null, 'legacy' => false, 'inbox' => false, 'returnFilters' => []])
@php
    $type = $legacy ? 'listing' : $report->target_type;
    $version = \App\Support\ReportActions::removalVersion($type, $target);
    $member = $legacy ? null : \App\Support\ReportActions::member($type, (int) $report->target_id);
    $memberOptions = $member ? \App\Support\ReportActions::memberOptions($member) : [];
    $recordKey = ($legacy ? 'open-listing-reports' : 'content-reports').'-'.$report->id;
@endphp
@if(!$legacy && \App\Support\ContentReports::privateType($type))
    <div class="inline-actions">
        @if($type === 'message-photo' && \App\Support\MessageAttachments::enabled())
            <form method="post" action="/admin/content-reports/{{ $report->id }}/photo">@csrf<button class="button button-outline">Download reported photo</button></form>
        @elseif($type === 'message' || ($type === 'message-document' && \App\Support\MessageDocuments::enabled()))
            <form method="post" action="/admin/content-reports/{{ $report->id }}/evidence">@csrf<button class="button button-outline">{{ $type === 'message-document' ? 'Download reported text attachment' : 'View reported message' }}</button></form>
        @endif
    </div>
@endif
<form method="post" action="{{ $legacy ? '/admin/moderation/reports/'.$report->id : '/admin/content-reports/'.$report->id }}" class="form-stack moderation-action-form" data-moderation-action>
    @csrf
    @if($inbox)<input type="hidden" name="return_to_inbox" value="1">@endif
    <input type="hidden" name="inbox_record" value="{{ $recordKey }}">
    <x-return-filter-fields :filters="$returnFilters"/>
    @if($version)<input type="hidden" name="target_version" value="{{ $version }}">@endif
    @if($memberOptions)
        <input type="hidden" name="access_version" value="{{ \App\Support\ReportActions::accessVersion($member) }}">
        <input type="hidden" name="warning_version" value="{{ \App\Support\AccountRestrictions::warningVersion($member->id) }}">
    @endif
    <label>Action<select name="moderation_action" required>
        <option value="">Choose action</option>
        <option value="dismiss" @selected(old('inbox_record') === $recordKey && old('moderation_action') === 'dismiss')>Dismiss report</option>
        @if($version)<option value="remove" @selected(old('inbox_record') === $recordKey && old('moderation_action') === 'remove')>Remove content</option>@endif
        @foreach($memberOptions as $key => $label)<option value="{{ $key }}" @selected(old('inbox_record') === $recordKey && old('moderation_action') === $key)>{{ $label }}</option>@endforeach
    </select></label>
    @if($memberOptions)<label data-moderation-password>Confirm with your password<input name="current_password" type="password" autocomplete="current-password" maxlength="72"></label>@endif
    <label>Note<input name="note" @if(!$legacy) minlength="8" @endif maxlength="{{ $legacy ? 240 : 1000 }}" placeholder="Optional" value="{{ old('inbox_record') === $recordKey ? old('note') : '' }}"></label>
    <div><button class="button button-primary">Apply action</button></div>
</form>
