@props(['action', 'version' => null, 'returnFilters' => [], 'businessVerification' => null, 'requiresVerification' => false, 'inboxRecord' => null, 'simple' => false, 'rejectLabel' => 'Reject', 'showNote' => true, 'confirmCommonOwnership' => false])
<form class="form-stack" method="post" action="{{ $action }}">
    @csrf
    @if($inboxRecord)<input type="hidden" name="return_to_inbox" value="1"><input type="hidden" name="inbox_record" value="{{ $inboxRecord }}">@endif
    @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
    @if($version)<input type="hidden" name="version" value="{{ $version }}">@endif
    @if($requiresVerification)
        @if($businessVerification)
            <p>{{ $businessVerification->contact_name }} · {{ $businessVerification->contact_role }}</p>
            <p>Private verification email: {{ $businessVerification->business_email }}</p>
            <p class="prose-text">{{ $businessVerification->authority_evidence }}</p>
            <input type="hidden" name="verification_version" value="{{ \App\Support\BusinessVerification::version($businessVerification) }}">
            <label class="checkbox-line"><input type="checkbox" name="business_email_confirmed" value="1"> Confirmed applicant by independently sourced business email</label>
            <label class="checkbox-line"><input type="checkbox" name="business_authority_confirmed" value="1"> Verified business identity and applicant authority</label>
        @else<p class="notice">Verification details missing. Applicant must complete the application before approval.</p>@endif
    @endif
    @if($confirmCommonOwnership)<label class="checkbox-line"><input type="checkbox" name="common_ownership_confirmed" value="1"> Verified common ownership of these locations</label>@endif
    @if($simple || $inboxRecord)<input type="hidden" name="simple_review" value="1">@endif
    @if($showNote)<label>{{ $simple || $inboxRecord ? 'Note' : 'Review notes' }}<textarea name="notes" @if(!$simple && !$inboxRecord) required @else placeholder="Optional" @endif minlength="8" maxlength="1200" rows="2">{{ $inboxRecord && old('inbox_record') === $inboxRecord ? old('notes') : '' }}</textarea></label>@endif
    <div class="inline-actions"><button class="button button-primary" name="decision" value="approved" @disabled($requiresVerification && !$businessVerification)>Approve</button><button class="button button-outline" name="decision" value="rejected">{{ $rejectLabel }}</button></div>
</form>
