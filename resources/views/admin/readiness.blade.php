<x-layouts.admin title="Launch readiness">
    <div class="page-intro"><div><p class="section-label">Operations</p><h1>Launch readiness</h1><p>Read-only configuration indicators and outstanding acceptance checks.</p></div><a class="button button-outline" href="/admin">Network overview</a></div>
    <p class="notice">Configuration is not proof of service health or authorization to launch. This page cannot change operational settings.</p>
    @can('manage-theme')
        <div class="inline-actions"><a class="button button-primary" href="/admin/readiness/opening">Public opening check</a></div>
    @endcan
    <section class="panel form-stack readiness-panel"><h2>Private launch candidate</h2><p>Release configuration observations only; no automatic launch authorization.</p>
        @foreach($launch['checks'] as $label => $passed)<article class="item-row readiness-row"><h3>{{ $label }}</h3><strong>{{ $passed ? 'Expected' : 'Review required' }}</strong></article>@endforeach
        <p>Registration: {{ $launch['registration_mode'] }} · Indexing: {{ $launch['indexing_mode'] }}</p>
        <article class="item-row readiness-row"><div><h3>Weather — selected launch scope</h3><p class="field-note">Configuration only; provider and physical-device acceptance remain separate.</p></div><strong>{{ $launch['weather']['provider_configured'] ? 'Configured' : ($launch['weather']['enabled'] ? 'Provider configuration required' : 'Disabled') }}</strong></article>
        <p class="field-note">Manual approval, physical-device acceptance, legal policy and live service evidence remain separate. <a class="text-link" href="/policies">Review community policies</a>.</p>
    </section>
    <section class="panel admin-overview-section readiness-panel"><h2>Current configuration</h2>
        @foreach($checks as $check)<article class="item-row readiness-row"><div><h3>{{ $check['label'] }}</h3><p class="field-note">{{ $check['note'] }}</p></div><strong>{{ $check['value'] }}</strong></article>@endforeach
        <article class="item-row readiness-row"><div><h3>Unverified accounts</h3><p class="field-note">Accounts still requiring verification.</p></div><strong>{{ $unverified }}</strong></article>
    </section>
    <section class="panel form-stack readiness-panel mt-4"><h2>Property listings and bookmarks</h2>
        <article class="item-row readiness-row"><div><h3>Password-protected preview</h3><p class="field-note">Preview and public advertising are independent. Preview does not open the portals.</p></div><strong>{{ $propertyPreview['enabled'] ? 'Preview enabled' : 'Preview off' }}</strong></article>
        <p>Listings and bookmarks: {{ $propertyPreview['listing_and_bookmark_portals'] ? implode(', ', $propertyPreview['listing_and_bookmark_portals']) : 'No portals ready' }}</p>
    </section>
    <section class="panel form-stack readiness-panel mt-4"><h2>Email, support and Web Push</h2>
        <p class="field-note">Read-only setup checks. No email or push notification is sent from this page, and configuration alone does not verify delivery.</p>
        <article class="item-row readiness-row"><div><h3>Account email</h3><p class="field-note">SMTP endpoint: {{ $delivery['mail']['smtp_endpoint_configured'] ? 'Configured' : 'Needs setup' }} · Branded sender: {{ $delivery['mail']['branded_sender_configured'] ? 'Configured' : 'Needs setup' }}. Verify delivery for sign-up and password reset separately.</p></div><strong>{{ $delivery['mail']['suppressed_for_preview'] ? ($delivery['mail']['private_identity_mail_ready'] ? 'Private account email configured' : 'Not sent during preview') : ($delivery['mail']['non_delivering_transport'] ? 'Non-delivering transport' : 'Delivery unverified') }}</strong></article>
        <article class="item-row readiness-row"><div><h3>Public account email</h3><p class="field-note">The post-preview mailer must use the configured authenticated CanadaMB sender. Public registration stays paused if account email is not configured. This checks setup only, not delivery.</p></div><strong>{{ $delivery['mail']['public_identity_mail_configured_after_preview'] ? 'Configured for public opening' : 'Review before opening registration' }}</strong></article>
        <article class="item-row readiness-row"><div><h3>Support inbox</h3><p class="field-note">Confirm someone receives and monitors the mailbox before launch.</p></div><strong>{{ $delivery['support']['address_configured'] ? 'Address set; monitoring unverified' : 'Address needed' }}</strong></article>
        <article class="item-row readiness-row"><div><h3>Legacy direct Web Push</h3><p class="field-note">Device registration: {{ $delivery['web_push']['device_intake_enabled'] ? 'Enabled' : 'Off' }} · Signing configuration: {{ $delivery['web_push']['signing_configuration_valid'] ? 'Valid' : 'Needs setup' }}. Real-device delivery and opt-in still need separate acceptance.</p></div><strong>{{ $delivery['web_push']['suppressed_for_preview'] ? 'Ordinary direct sender suppressed in preview' : ($delivery['web_push']['sender_enabled'] ? 'Sender on; delivery unverified' : 'Sender off') }}</strong></article>
        @can('manage-theme')
            <h3>OneSignal managed Web Push</h3>
            <p class="field-note">Managed activity: {{ $delivery['onesignal']['general_member_delivery_enabled'] ? 'Enabled for opted-in members' : ($delivery['onesignal']['owner_activity_enabled'] ? 'Owner test only' : 'Off') }}. Credential presence and provider acceptance counters do not verify identity enforcement or physical receipt.</p>
            @foreach($delivery['onesignal']['portals'] as $host => $portal)
                <article class="item-row readiness-row"><div><h3>{{ $host }}</h3><p class="field-note">Credentials: {{ $portal['credentials_configured'] ? 'Configured' : 'Unavailable or missing' }} · Device enrollment: {{ $portal['owner_activity_available'] ? 'Available' : 'Unavailable' }}</p><p class="field-note">Devices: {{ $portal['devices'] ?? 'Unavailable' }} · Accepted: {{ $portal['accepted'] ?? 'Unavailable' }} · Failed/retry: {{ $portal['failed'] ?? 'Unavailable' }}@if(isset($portal['devices']) && array_key_exists('oldest_due_seconds', $portal)) · Oldest due check: {{ $portal['oldest_due_seconds'] === null ? 'None due' : $portal['oldest_due_seconds'].' s' }}@endif</p></div></article>
            @endforeach
            <p class="field-note">Removing a device also removes its counters. These are not lifetime totals or proof of delivery. <a href="/admin/onesignal" class="text-link">OneSignal settings</a>.</p>
        @endcan
    </section>
    <section class="panel form-stack readiness-panel mt-4"><h2>Staged feature inventory</h2><p class="field-note">Read-only migration history and schema checks. A schema match does not approve activation, retention or public use.</p>
        <p class="field-note">{{ collect($staged)->where('configured', true)->count() }} enabled switches · {{ collect($staged)->where('schema_ready', true)->count() }} recorded schema checks passed · {{ collect($staged)->where('ready', true)->count() }} ready including dependencies · {{ collect($staged)->pluck('migration')->unique()->count() }} proposed migrations</p>
        @foreach($staged as $feature)
            <article class="item-row readiness-row"><div><h3>{{ $feature['label'] }}</h3><p>{{ ucfirst($feature['group']) }} · {{ $feature['state'] }} · {{ $feature['configured'] ? 'Feature switch on' : 'Feature switch off' }}</p><p class="field-note">{{ $feature['note'] }}</p>
                @if($feature['problems'])<details><summary>Schema and dependency details</summary>@foreach($feature['problems'] as $problem)<p class="field-note">{{ $problem }}</p>@endforeach</details>@endif</div>
                @if($feature['drift'])<strong>Schema drift — reconcile</strong>@elseif($feature['configured'] && !$feature['ready'])<strong>Configuration mismatch</strong>@else<strong>{{ $feature['schema_ready'] ? 'Schema recorded' : 'Review required' }}</strong>@endif
            </article>
        @endforeach
    </section>
    <section class="panel form-stack readiness-panel mt-4"><h2>Professional profiles and property schema</h2>
        <p class="field-note">{{ $professional['proposal_count'] }} tracked migrations. Status below reflects current schema and settings; this panel cannot authorize changes.</p>
        @foreach($professional['migrations'] as $name => $proposal)
            <article class="item-row readiness-row"><div><h3>{{ str_replace('_', ' ', $proposal['table']) }}</h3><p class="field-note">{{ $name === '2026_12_06_000041_extend_content_report_generations' && $propertyPreview['enabled'] ? 'Private preview on' : ($proposal['configured'] ? 'Switch on' : 'Switch off') }}</p></div><strong>{{ $proposal['drift'] ? 'Schema drift' : ($proposal['schema_ready'] ? 'Recorded schema' : 'Not applied') }}</strong></article>
        @endforeach
        <article class="item-row readiness-row"><h3>Report index transition</h3><strong>{{ $professional['report_index_transition']['state'] }}</strong></article>
        @foreach($professional['blockers'] as $blocker)<p class="field-note">{{ $blocker }}</p>@endforeach
        <p class="field-note">{{ $professional['production_guard_note'] }}</p>
    </section>
    <section class="panel form-stack readiness-panel mt-4"><h2>Queue observations</h2>
        <p class="field-note">Job states are counted in one database snapshot across all queues in the configured table. Failed jobs are counted separately. A quiet queue does not prove the scheduler is running. No payloads or exceptions are exposed.</p>
        @if($queue['database_queue'])
            @foreach(['ready' => 'Ready jobs', 'delayed' => 'Delayed jobs', 'reserved' => 'Reserved jobs', 'retryable_reservations' => 'Reservations past retry window', 'oldest_ready_seconds' => 'Oldest ready job (seconds)', 'failed' => 'Recorded failed jobs'] as $key => $label)
                <article class="item-row readiness-row"><h3>{{ $label }}</h3><strong>{{ $key === 'oldest_ready_seconds' && $queue['ready'] === 0 ? 'No ready jobs' : ($queue[$key] ?? 'Unavailable') }}</strong></article>
            @endforeach
        @else
            <p>Database queue observations unavailable.</p>
        @endif
    </section>
    <section class="panel form-stack readiness-panel mt-4"><h2>Operational observations</h2>
        <p class="field-note">Read-only signals, not proof of cron execution, recovery or hosting quota. No log contents or private paths are displayed.</p>
        <article class="item-row readiness-row"><h3>Scheduler log activity</h3><strong>{{ $operations['scheduler']['state'] }}</strong></article>
        <article class="item-row readiness-row"><h3>Scheduler log age (seconds)</h3><strong>{{ $operations['scheduler']['age_seconds'] ?? 'Unavailable' }}</strong></article>
        <article class="item-row readiness-row"><h3>Shared filesystem free space</h3><strong>{{ $operations['filesystem']['free_bytes'] === null ? 'Unavailable' : number_format($operations['filesystem']['free_bytes'] / 1073741824, 2).' GiB' }}</strong></article>
        <article class="item-row readiness-row"><h3>Queue review</h3><strong>{{ $operations['queue_review'] }}</strong></article>
        @foreach($operations['observations'] as $observation)<p class="field-note">{{ $observation }}</p>@endforeach
        <p class="field-note">Verify actual hPanel account quotas and scheduler execution separately.</p>
    </section>
    @can('manage-theme')
        <section class="panel form-stack readiness-panel mt-4"><h2>Private scheduled monitoring</h2>
            <p class="field-note">Latest observations only; scheduled checks may be delayed. Gate observations older than 45 minutes and daily observations older than 36 hours require review. Security reviews do not close automatically. No incident details are sent to GitHub.</p>
            @foreach(\App\Support\PrivateOperationalMonitor::hosts() as $host)
                @php($gate = $monitoring['gates'][$host] ?? [])
                @php($freshness = \App\Support\PrivateOperationalMonitor::gateFreshness($gate))
                @php($signal = $gate['open'] ?? $gate['last'] ?? 'Unavailable')
                @php($signalLabel = $signal === 'defer_availability' ? 'Planned maintenance' : str_replace('_', ' ', $signal))
                <article class="item-row readiness-row"><div><h3>{{ $host }}</h3><p class="field-note">Last observation: {{ $gate['observed_at'] ?? 'Unavailable' }}@if($freshness !== 'fresh' && isset($gate['last'])) · Last status: {{ $signalLabel }}@endif</p></div><strong>{{ match ($freshness) { 'missing' => 'No observation — review required', 'stale' => 'Stale — review required', default => $signalLabel } }}</strong></article>
            @endforeach
            <p>Daily observation: {{ $monitoring['daily']['observed_at'] ?? 'Unavailable' }} @if(isset($monitoring['daily']['observed_at']) && \Illuminate\Support\Carbon::parse($monitoring['daily']['observed_at'])->lt(now()->subHours(36))) · Stale — review required @endif</p>
            @foreach(['failed_jobs' => 'Failed jobs', 'retryable_jobs' => 'Retryable reservations', 'oldest_ready_seconds' => 'Oldest ready job (seconds)', 'scheduler_age_seconds' => 'Scheduler log age (seconds)', 'push_retry_or_failed_states' => 'Recent push retry or failed states', 'news_sources_with_failures' => 'Enabled news sources with failures', 'news_failed_checks' => 'Recent failed feed checks'] as $key => $label)
                <article class="item-row readiness-row"><h3>{{ $label }}</h3><strong>{{ $monitoring['daily'][$key] ?? 'Unavailable' }}</strong></article>
            @endforeach
            @foreach(($monitoring['daily']['onesignal_portals'] ?? []) as $host => $portal)
                <article class="item-row readiness-row"><div><h3>{{ $host }} managed push snapshot</h3><p class="field-note">Devices: {{ $portal['devices'] ?? 'Unavailable' }} · Accepted: {{ $portal['accepted'] ?? 'Unavailable' }} · Failed/retry: {{ $portal['failed'] ?? 'Unavailable' }}@if(isset($portal['devices']) && array_key_exists('oldest_due_seconds', $portal)) · Oldest due check: {{ $portal['oldest_due_seconds'] === null ? 'None due' : $portal['oldest_due_seconds'].' s' }}@endif</p></div></article>
            @endforeach
            <p class="field-note">News polling: {{ isset($monitoring['daily']['news_polling_active']) ? ($monitoring['daily']['news_polling_active'] ? 'Active' : 'Off') : 'Unavailable' }}. A zero count does not prove delivery or polling.</p>
            @forelse(($monitoring['mail'] ?? []) as $day => $counts)
                <article class="item-row readiness-row"><div><h3>Activity mail — {{ $day }} UTC</h3><p class="field-note">Transport returned: {{ $counts['transport_returned'] ?? 0 }} · Uncertain: {{ $counts['uncertain'] ?? 0 }} · Dispatch uncertain: {{ $counts['dispatch_uncertain'] ?? 0 }}</p></div></article>
            @empty
                <p>No recorded mail outcomes; inbox delivery remains unverified.</p>
            @endforelse
            <p class="field-note">Mail counts are best effort, not delivery receipts; no recipient, event or content is stored.</p>
        </section>
        <section class="panel form-stack readiness-panel mt-4"><h2>Retention review</h2><p class="field-note">Audited aggregate age observations only. Compare the inventory with the approved retention review targets in the public opening check. Age alone is not deletion eligibility; no record or file is changed.</p><form method="post" action="/admin/retention-inventory" class="inline-actions">@csrf<label>Older than<select name="days">@foreach([30,90,180,365] as $days)<option value="{{ $days }}">{{ $days }} days</option>@endforeach</select></label><button class="button button-outline">Inspect retention counts</button></form></section>
        <section class="panel form-stack readiness-panel mt-4"><h2>Media storage observations</h2><p class="field-note">Inspect bounded aggregate media counts, missing files and potential orphan candidates. The report does not reveal file paths or change stored data.</p><a class="button button-outline" href="/admin/media-inventory">Inspect media storage</a></section>
    @endcan
    <section class="panel form-stack readiness-panel mt-4"><h2>Separate acceptance required</h2><ul class="help-guidelines"><li>Real-device authentication and Android standalone installation.</li><li>Verified outgoing mail and monitored support mailbox.</li><li>Reporting and privacy intake: real acceptance, retention and fulfillment policy.</li><li>Privacy policy, terms, retention and moderation procedures.</li><li>Scheduler health and external access checks.</li><li>Explicit approval before public registration and removal of prelaunch access controls.</li></ul><p class="field-note">None of these items is marked complete automatically.</p></section>
</x-layouts.admin>
