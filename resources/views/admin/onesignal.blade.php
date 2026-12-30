<x-layouts.admin title="OneSignal">
    <div class="page-intro"><div><p class="section-label">Configuration</p><h1>OneSignal</h1><p>Manage notification credentials for both portals. Members opt in on their own devices.</p></div></div>
    <section class="panel form-stack">
        <h2>Private credential setup</h2>
        <p>In each OneSignal application, open Settings → Keys &amp; IDs. Use its Identity Verification private key (PEM) and App API key. Keep Token Identity Verification enabled for each application. Saved credentials alone do not confirm provider-side identity enforcement.</p>
        <p>Keys are encrypted in private persistent storage, never shown again, and not sent to OneSignal by this page. Both keys must be supplied together when replacing credentials. Revoke retired keys at OneSignal separately.</p>
        @if(!$state['available'])
            <p role="alert">Credential storage is unavailable. No changes can be made.</p>
        @endif
    </section>
    <section class="panel form-stack">
        <h2>Private owner test</h2>
        <p>Only explicitly enrolled member devices receive automatic activity alerts. Enable identity verification at OneSignal before using these links; each test requires explicit consent.</p>
        @foreach($portals as $portal)
            @if(!isset($apps[$portal->domain->host]))
                <p>{{ $portal->name }} ({{ $portal->domain->host }}) · Add its OneSignal app ID in hosting settings.</p>
            @endif
        @endforeach
        @foreach($apps as $host => $app)
            @if(config('network.prelaunch') && ($state['configured'][$host] ?? false))
                <a class="button button-outline" href="https://{{ $host }}/account/notifications/onesignal">Test {{ $host }}</a>
            @endif
        @endforeach
    </section>
    @foreach($apps as $host => $app)
        <form method="post" action="/admin/onesignal" class="panel form-stack" autocomplete="off">@csrf
            <h2>{{ $host === 'canadamb.ca' ? 'CanadaMB' : 'BrandonMB' }}</h2>
            <p>App ID: <code>{{ $app['id'] }}</code></p>
            <p>Credential status: <strong>{{ !$state['available'] ? 'Unavailable' : (($state['configured'][$host] ?? false) ? 'Configured (hidden)' : 'Not configured') }}</strong></p>
            @if($state['available'])
                <input type="hidden" name="host" value="{{ $host }}">
                <input type="hidden" name="version" value="{{ $state['version'] }}">
                <label>Action<select name="action"><option value="replace">Save or replace both keys</option><option value="remove">Remove saved keys</option></select></label>
                <label>Identity Verification private key<textarea name="onesignal_identity_key" rows="5" maxlength="4096" autocomplete="off" spellcheck="false" placeholder="-----BEGIN PRIVATE KEY-----"></textarea></label>
                <label>App API key<input name="onesignal_api_key" type="password" maxlength="512" autocomplete="new-password" spellcheck="false"></label>
                <label>Your CanadaMB current password<input name="current_password" type="password" maxlength="72" autocomplete="current-password" required></label>
                <label class="checkbox"><input type="checkbox" name="confirm_change" value="1" required> Confirm credential change for {{ $host }}. No notifications will be sent.</label>
                <button class="button button-primary">Save credentials</button>
            @endif
        </form>
    @endforeach
</x-layouts.admin>
