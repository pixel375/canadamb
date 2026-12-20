<x-layouts.admin title="Public opening check">
    <div class="page-intro"><div><h1>Public opening check</h1><p>Inspect a chosen phase without changing any production setting.</p></div><a class="button button-outline" href="/admin/readiness">Launch readiness</a></div>
    <form method="get" action="/admin/readiness/opening" class="panel form-stack">
        <label>Opening phase<select name="phase">
            @foreach($phases as $value => $label)
                <option value="{{ $value }}" @selected($report['phase'] === $value)>{{ $label }}</option>
            @endforeach
        </select></label>
        <label class="checkbox-line"><input type="checkbox" name="property" value="1" @checked($report['property_selected'])> Include public real estate and bookmarks</label>
        <label class="checkbox-line"><input type="checkbox" name="activity_email" value="1" @checked($report['activity_email_selected'])> Include ordinary activity email</label>
        <label class="checkbox-line"><input type="checkbox" name="active" value="1" @checked($report['mode'] === 'Read-only active phase verification')> Verify actual phase after approved opening</label>
        <div><button class="button button-primary">Check readiness</button></div>
    </form>
    <section class="panel form-stack readiness-panel mt-4">
        <h2>Technical checks</h2><p>{{ $report['mode'] }} · v{{ $report['release'] }}</p>
        @if($report['technical_checks_passed'])
            <p>All evaluated technical checks passed. This is not launch approval.</p>
        @else
            <p>{{ count($report['blockers']) }} blocking technical checks require review.</p>
            <ul class="help-guidelines">
                @foreach($report['blockers'] as $blocker)
                    <li>{{ $blocker }}</li>
                @endforeach
            </ul>
        @endif
        <p class="field-note">{{ count(array_filter($report['checks'])) }} of {{ count($report['checks']) }} checks passed.</p>
        <h3>Selected phase checks</h3>
        <p class="field-note">{{ $report['phase_checks_mode'] }}. These evaluate configuration and feature guards, not actual delivery or public acceptance.</p>
        @foreach($report['phase_checks'] as $label => $passed)
            <article class="item-row readiness-row"><div><h3>{{ $label }}</h3></div><strong>{{ $passed ? 'Passed' : 'Review required' }}</strong></article>
        @endforeach
        <p class="field-note">Scheduler: {{ $report['scheduler_observation']['state'] }}</p>
        <h3>Current and required settings</h3>
        @foreach($report['target'] as $name => $value)
            <article class="item-row readiness-row"><div><h3>{{ $name }}</h3><p class="field-note">Current: {{ is_bool($report['current'][$name]) ? ($report['current'][$name] ? 'On' : 'Off') : $report['current'][$name] }}</p></div><strong>Required: {{ is_bool($value) ? ($value ? 'On' : 'Off') : $value }}</strong></article>
        @endforeach
    </section>
    <section class="panel form-stack readiness-panel mt-4">
        <div class="section-heading"><h2>Currently visible content</h2><a class="button button-outline" href="/admin/readiness/content">Review visible records</a></div>
        <p class="field-note">Counts use current visibility and portal scope. They can overlap between portals. A dash means the module is unavailable. Review records before opening; numbers do not establish whether content is genuine.</p>
        @foreach($report['content_inventory'] as $host => $counts)
            <article class="item-row readiness-row"><div><h3>{{ $host }}</h3><p class="field-note">
                @foreach($counts as $module => $count)
                    {{ str_replace('_', ' ', ucfirst($module)) }}: {{ $count ?? '—' }}@unless($loop->last) · @endunless
                @endforeach
            </p></div></article>
        @endforeach
    </section>
    <section class="panel form-stack readiness-panel mt-4">
        <h2>Final governance review</h2>
        <div class="item-row readiness-row"><div><h3>Legacy manual email verification</h3><p class="field-note">Only the specifically identified legacy preview accounts need review; no account is changed here.</p></div><strong>{{ $governance['legacy_preview_verification_outstanding'] ?? 'Unavailable' }}</strong></div>
        @if(config('network.prelaunch'))<a class="button button-outline" href="/admin/test-accounts?status=manual">Review preview accounts</a>@endif
        <div class="item-row readiness-row"><div><h3>Privacy intake</h3><p class="field-note">Open: {{ $governance['privacy_open_requests'] ?? 'Unavailable' }} · Awaiting initial response: {{ $governance['privacy_waiting_initial_response'] ?? 'Unavailable' }}</p></div>@if(\App\Support\PrivacyRequests::enabled())<a class="text-link" href="/admin/privacy-requests">Review requests</a>@endif</div>
        <div class="item-row readiness-row"><div><h3>Provider configuration</h3><p class="field-note">Hostinger SMTP: {{ $governance['hostinger_authenticated_smtp'] ? 'Configured' : 'Review' }} · WeatherAPI: {{ $governance['weatherapi_configured'] ? 'Configured' : 'Review' }} · OneSignal: {{ !in_array(false, $governance['onesignal_member_delivery'], true) ? 'Both portals configured' : 'Review' }}</p><p class="field-note">Contract, processing region, mailbox operation and real-device acceptance are not verified by configuration.</p></div></div>
        <div class="item-row readiness-row"><div><h3>Support contact</h3><p class="field-note">Approved privacy inbox: {{ $governance['primary_privacy_contact_matches'] ? 'Matches' : 'Review required' }}. Portal contact aliases: {{ !in_array(false, $governance['portal_support_contact_matches'], true) ? 'Match' : 'Confirm routing' }}.</p></div></div>
        <details><summary>Approved retention review targets</summary><ul class="help-guidelines">@foreach($governance['retention_targets'] as $record => $target)<li>{{ $record }} — {{ $target }}</li>@endforeach</ul><p class="field-note">Review targets are not automatic erasure. Preserve necessary evidence and applicable holds; inspect record dependencies before disposition.</p><a class="text-link" href="/admin/readiness">Retention inventory and operations</a></details>
        <div class="inline-actions"><a class="text-link" href="/privacy-overview">Privacy overview</a><a class="text-link" href="/policies">Community policies</a><a class="text-link" href="{{ \App\Support\LaunchTerms::PATH }}">Versioned terms</a></div>
    </section>
    <section class="panel form-stack readiness-panel mt-4"><h2>Separate acceptance</h2><ul class="help-guidelines">
        @foreach($report['manual_acceptance'] as $item)
            <li>{{ $item }}</li>
        @endforeach
    </ul><p>No configuration, publication or data changes are made by this check.</p></section>
</x-layouts.admin>
