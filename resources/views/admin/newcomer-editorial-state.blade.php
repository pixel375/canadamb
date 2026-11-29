<div class="field-note">
    <p><strong>{{ ['draft' => 'Editorial review outstanding', 'review-recorded' => 'Review recorded for current fingerprint', 'changed' => 'Content changed since recorded review', 'withdrawn' => 'Withdrawn from preview', 'invalid' => 'Invalid editorial record'][$editorial['status']] }}</strong></p>
    @if($editorial['reference'])<p>Review reference: {{ $editorial['reference'] }}</p>@endif
    <p>Data fingerprint: <code style="overflow-wrap: anywhere">{{ $editorial['fingerprint'] }}</code></p>
</div>
