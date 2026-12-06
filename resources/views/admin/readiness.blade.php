<x-layouts.admin title="Launch readiness">
    <div class="page-intro"><div><p class="section-label">Operations</p><h1>Launch readiness</h1><p>Read-only configuration indicators and outstanding acceptance checks.</p></div><a class="button button-outline" href="/admin">Network overview</a></div>
    <p class="notice">Configuration is not proof of service health or authorization to launch. This page cannot change operational settings.</p>
    <section class="panel form-stack"><h2>Private launch candidate</h2><p>Release configuration observations only; no automatic launch authorization.</p>
        @foreach($launch['checks'] as $label => $passed)<article class="item-row readiness-row"><h3>{{ $label }}</h3><strong>{{ $passed ? 'Expected' : 'Review required' }}</strong></article>@endforeach
        <p>Registration: {{ $launch['registration_mode'] }} · Indexing: {{ $launch['indexing_mode'] }}</p>
        <article class="item-row readiness-row"><div><h3>Weather — selected launch scope</h3><p class="field-note">Configuration only; provider and physical-device acceptance remain separate.</p></div><strong>{{ $launch['weather']['provider_configured'] ? 'Configured' : ($launch['weather']['enabled'] ? 'Provider configuration required' : 'Disabled') }}</strong></article>
        <p class="field-note">Manual approval, physical-device acceptance, legal policy and live service evidence remain separate. <a class="text-link" href="/policies">Review draft community policies</a>.</p>
    </section>
    <section class="panel admin-overview-section"><h2>Current configuration</h2>
        @foreach($checks as $check)<article class="item-row readiness-row"><div><h3>{{ $check['label'] }}</h3><p class="field-note">{{ $check['note'] }}</p></div><strong>{{ $check['value'] }}</strong></article>@endforeach
        <article class="item-row readiness-row"><div><h3>Unverified accounts</h3><p class="field-note">Accounts still requiring verification.</p></div><strong>{{ $unverified }}</strong></article>
    </section>
    <section class="panel form-stack mt-4"><h2>Staged feature inventory</h2><p class="field-note">Read-only migration history and schema checks. A schema match does not approve activation, retention or public use.</p>
        <p class="field-note">{{ collect($staged)->where('configured', true)->count() }} enabled switches · {{ collect($staged)->where('schema_ready', true)->count() }} recorded schema checks passed · {{ collect($staged)->where('ready', true)->count() }} ready including dependencies · {{ collect($staged)->pluck('migration')->unique()->count() }} proposed migrations</p>
        @foreach($staged as $feature)
            <article class="item-row readiness-row"><div><h3>{{ $feature['label'] }}</h3><p>{{ ucfirst($feature['group']) }} · {{ $feature['state'] }} · {{ $feature['configured'] ? 'Feature switch on' : 'Feature switch off' }}</p><p class="field-note">{{ $feature['note'] }}</p>
                @if($feature['problems'])<details><summary>Schema and dependency details</summary>@foreach($feature['problems'] as $problem)<p class="field-note">{{ $problem }}</p>@endforeach</details>@endif</div>
                @if($feature['drift'])<strong>Schema drift — reconcile</strong>@elseif($feature['configured'] && !$feature['ready'])<strong>Configuration mismatch</strong>@else<strong>{{ $feature['schema_ready'] ? 'Schema recorded' : 'Review required' }}</strong>@endif
            </article>
        @endforeach
    </section>
    <section class="panel form-stack mt-4"><h2>Professional profiles — review only</h2>
        <p class="field-note">{{ $professional['proposal_count'] }} separate proposals. No production migration or activation authorized.</p>
        @foreach($professional['migrations'] as $name => $proposal)
            <article class="item-row readiness-row"><div><h3>{{ str_replace('_', ' ', $proposal['table']) }}</h3><p class="field-note">{{ $proposal['configured'] ? 'Switch on' : 'Switch off' }}</p></div><strong>{{ $proposal['drift'] ? 'Schema drift' : ($proposal['schema_ready'] ? 'Recorded schema' : 'Not applied') }}</strong></article>
        @endforeach
        <article class="item-row readiness-row"><h3>Report index transition</h3><strong>{{ $professional['report_index_transition']['state'] }}</strong></article>
        @foreach($professional['blockers'] as $blocker)<p class="field-note">{{ $blocker }}</p>@endforeach
        <p class="field-note">{{ $professional['production_guard_note'] }}</p>
    </section>
    <section class="panel form-stack mt-4"><h2>Queue observations</h2>
        <p class="field-note">Job states are counted in one database snapshot across all queues in the configured table. Failed jobs are counted separately. A quiet queue does not prove the scheduler is running. No payloads or exceptions are exposed.</p>
        @if($queue['database_queue'])
            @foreach(['ready' => 'Ready jobs', 'delayed' => 'Delayed jobs', 'reserved' => 'Reserved jobs', 'retryable_reservations' => 'Reservations past retry window', 'oldest_ready_seconds' => 'Oldest ready job (seconds)', 'failed' => 'Recorded failed jobs'] as $key => $label)
                <article class="item-row readiness-row"><h3>{{ $label }}</h3><strong>{{ $key === 'oldest_ready_seconds' && $queue['ready'] === 0 ? 'No ready jobs' : ($queue[$key] ?? 'Unavailable') }}</strong></article>
            @endforeach
        @else
            <p>Database queue observations unavailable.</p>
        @endif
    </section>
    <section class="panel form-stack mt-4"><h2>Operational observations</h2>
        <p class="field-note">Read-only signals, not proof of cron execution, recovery or hosting quota. No log contents or private paths are displayed.</p>
        <article class="item-row readiness-row"><h3>Scheduler log activity</h3><strong>{{ $operations['scheduler']['state'] }}</strong></article>
        <article class="item-row readiness-row"><h3>Scheduler log age (seconds)</h3><strong>{{ $operations['scheduler']['age_seconds'] ?? 'Unavailable' }}</strong></article>
        <article class="item-row readiness-row"><h3>Shared filesystem free space</h3><strong>{{ $operations['filesystem']['free_bytes'] === null ? 'Unavailable' : number_format($operations['filesystem']['free_bytes'] / 1073741824, 2).' GiB' }}</strong></article>
        <article class="item-row readiness-row"><h3>Queue review</h3><strong>{{ $operations['queue_review'] }}</strong></article>
        @foreach($operations['observations'] as $observation)<p class="field-note">{{ $observation }}</p>@endforeach
        <p class="field-note">Verify actual hPanel account quotas, scheduler canary and isolated backup restoration separately.</p>
    </section>
    @can('manage-theme')
        <section class="panel form-stack mt-4"><h2>Retention review</h2><p class="field-note">Audited aggregate age observations only. No record or file deletion, no automatic expiry, and no legal retention policy inferred.</p><form method="post" action="/admin/retention-inventory" class="inline-actions">@csrf<label>Older than<select name="days">@foreach([30,90,180,365] as $days)<option value="{{ $days }}">{{ $days }} days</option>@endforeach</select></label><button class="button button-outline">Inspect retention counts</button></form></section>
        <section class="panel form-stack mt-4"><h2>Media storage observations</h2><p class="field-note">Inspect bounded aggregate media counts, missing files and potential orphan candidates. The report does not reveal file paths or change stored data.</p><a class="button button-outline" href="/admin/media-inventory">Inspect media storage</a></section>
    @endcan
    <section class="panel form-stack mt-4"><h2>Separate acceptance required</h2><ul class="help-guidelines"><li>Real-device authentication and Android standalone installation.</li><li>Verified outgoing mail and monitored support mailbox.</li><li>Existing reporting and privacy intake: real acceptance, retention and fulfillment policy. Professional-profile and property-report schemas remain separate review proposals.</li><li>Privacy policy, terms, retention and moderation procedures.</li><li>Current backup and restore evidence, scheduler health and external access checks.</li><li>Explicit approval before public registration and removal of prelaunch access controls.</li></ul><p class="field-note">None of these items is marked complete automatically.</p></section>
</x-layouts.admin>
