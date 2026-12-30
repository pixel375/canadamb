<x-layouts.admin title="Global settings">
    <div class="page-intro"><div><h1>Global settings</h1><p>Version {{ $state->version }} · Saves apply across the network</p></div></div>
    <form method="post" action="/admin/settings" class="panel form-stack">
        @csrf
        <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
        <h2>Module availability</h2>
        <div class="form-grid">
            @foreach($modules as $key => $label)
                <fieldset class="form-stack pb-3">
                    <legend class="font-bold">{{ $label }}</legend>
                    <label class="checkbox"><input type="checkbox" name="modules[{{ $key }}]" value="1" @checked($settings['modules'][$key] ?? false)> Available network-wide</label>
                    <label class="checkbox"><input type="checkbox" name="overrides[{{ $key }}]" value="1" @checked(in_array($key, $settings['permitted_module_overrides'], true))> Allow local portals to hide this module</label>
                </fieldset>
            @endforeach
        </div>
        <fieldset class="form-stack pb-3">
            <legend class="font-bold">Optional web app installation</legend>
            <label class="checkbox"><input type="checkbox" name="pwa_install_enabled" value="1" @checked($settings['pwa_install_enabled'] ?? true)> Allow mobile visitors to install this website as an app</label>

        </fieldset>
        <fieldset class="form-stack pb-3">
            <legend class="font-bold">Prelaunch registration</legend>
            <input type="hidden" name="prelaunch_test_registration_enabled" value="0">
            <label class="checkbox"><input type="checkbox" name="prelaunch_test_registration_enabled" value="1" @checked($settings['prelaunch_test_registration_enabled'] ?? false)> Allow prelaunch test registration</label>
            <p class="field-note">This permits test registration through CanadaMB while the prelaunch access gate is enabled. It does not enable public registration.</p>
            @if(config('network.prelaunch'))<a href="/admin/test-accounts">Review pending test accounts</a>@endif
        </fieldset>
        <div><button class="button button-primary">Save settings</button></div>
    </form>
    @php
        $turnstile = app(\App\Support\Turnstile::class);
        $verification = $settings['turnstile'] ?? [];
        $verificationSiteKey = $verification['site_key'] ?? '';
        $verificationHosts = $turnstile->verifiedHosts($verificationSiteKey);
    @endphp
    <form id="turnstile" method="post" action="{{ route('admin.turnstile.update', absolute: false) }}" class="panel form-stack">
        @csrf
        @method('PUT')
        <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
        <h2>Turnstile verification</h2>
        <p class="field-note">Add each active domain to the Managed widget in Cloudflare, then test its website. Each successful test is valid for 24 hours.</p>
        <label>Public site key
            <input name="turnstile_site_key" type="text" value="{{ $verificationSiteKey }}" maxlength="128" autocomplete="off" spellcheck="false">
        </label>
        <p class="field-note">{{ $turnstile->credentialProfile($verificationSiteKey) !== null ? 'Hosting credentials are ready to test.' : 'A public site key and CANADAMB_TURNSTILE_SECRET_KEY in the hosting environment are required.' }}</p>
        @if($turnstile->forcedOff())
            <p class="notice">The hosting emergency override has paused visitor verification.</p>
        @endif
        <ul class="form-stack" aria-label="Verification tests">
            @foreach($turnstile->testSites() as $testSite)
                @php($host = $testSite->domain->host)
                <li>
                    <a href="{{ \App\Support\NetworkUrl::to($testSite, route('admin.turnstile.test.show', absolute: false)) }}" target="_blank" rel="noopener">Test {{ $testSite->name }} (opens in new tab)</a>
                    <span class="field-note"> · {{ ($verificationHosts[$host] ?? false) ? 'Verified' : 'Test required' }}</span>
                </li>
            @endforeach
        </ul>
        <input type="hidden" name="turnstile_enabled" value="0">
        <label class="checkbox"><input type="checkbox" name="turnstile_enabled" value="1" @checked($verification['enabled'] ?? false)> Enable verification</label>
        <fieldset class="form-stack">
            <legend class="font-bold">Protected forms</legend>
            @foreach(\App\Support\Turnstile::GROUPS as $key => $label)
                <label class="checkbox"><input type="checkbox" name="turnstile_groups[{{ $key }}]" value="1" @checked($verification['groups'][$key] ?? false)> {{ $label }}</label>
            @endforeach
        </fieldset>
        <p class="field-note">If sign-in becomes unavailable, set CANADAMB_TURNSTILE_FORCE_OFF=true in hosting and refresh the Laravel configuration cache.</p>
        <div><button type="submit" class="button button-primary">Save verification settings</button></div>
    </form>
    @if($state->previous_id)
        <details class="panel form-stack" @if($errors->has('confirm_restore')) open @endif>
            <summary>Review what restoration would change</summary>
            <x-configuration-changes :changes="$restoreChanges" target="Previous published"/>
            <p class="field-note">Restores network settings, including branding and weather credentials. Local overrides are kept. Revoke old credentials with the provider if needed.</p>
            <form method="post" action="/admin/settings/rollback" class="form-stack">@csrf
                <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
                <label class="checkbox"><input type="checkbox" name="confirm_restore" value="1" required> Restore the previous published network configuration</label>
                <div><button class="button button-outline">Restore previous configuration</button></div>
            </form>
        </details>
    @endif

    <details id="configuration-revision-history" class="panel form-stack" @if(request()->has('revisions')) open @endif>
        <summary>Configuration revision history</summary>
        <div class="form-stack">
            @foreach($revisions as $revision)
                <div class="inline-actions">
                    <strong>Revision #{{ $revision->id }}</strong>
                    <span>{{ $revision->id == $state->published_id ? 'Currently published' : ($revision->id == $state->draft_id ? 'Legacy unpublished revision' : ($revision->id == $state->previous_id ? 'Previous published' : 'Historical')) }}</span>
                    <span>{{ $revision->created_at }}</span>
                    <span>Actor: {{ $revision->actor_id ? '#'.$revision->actor_id : 'System or removed account' }}</span>
                </div>
            @endforeach
        </div>
        {{ $revisions->links() }}
    </details>
</x-layouts.admin>
