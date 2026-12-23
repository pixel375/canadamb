<x-layouts.admin title="Global settings">
    <div class="page-intro"><div><h1>Global settings</h1><p>Version {{ $state->version }} · Saves apply across the network</p></div></div>
    <div class="admin-settings-grid mb-4"><a class="panel admin-settings-card" href="/admin/theme"><x-icon name="moon" size="22"/><h3>Theme &amp; appearance</h3><p>Light and dark theme editor</p></a><a class="panel admin-settings-card" href="/admin/local-context"><x-icon name="clock" size="22"/><h3>Local time &amp; weather</h3><p>Clock and weather configuration</p></a><a class="panel admin-settings-card" href="/admin/publication-policy"><x-icon name="shield" size="22"/><h3>Moderation policy</h3><p>Publication and review rules</p></a></div>
    @if($state->previous_id)
        <section class="panel form-stack">
            <h2>Restore previous published configuration</h2>
            <details><summary>Review what restoration would change</summary>
                <x-configuration-changes :changes="$restoreChanges" target="Previous published"/>
                <p class="field-note">Restores the entire previous network configuration, not just appearance. Local overrides are unaffected. Revoke old weather credentials with the provider if needed.</p>
                <form method="post" action="/admin/settings/rollback" class="form-stack">@csrf
                    <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
                    <label class="checkbox"><input type="checkbox" name="confirm_restore" value="1" required> Restore the previous published network configuration</label>
                    <div><button class="button button-outline">Restore previous configuration</button></div>
                </form>
            </details>
        </section>
    @endif
    <form method="post" action="/admin/settings" class="panel form-stack">
        @csrf
        <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
        <h2>Module availability</h2>
        @foreach($modules as $key => $label)
            <fieldset class="form-stack pb-3">
                <legend class="font-bold">{{ $label }}</legend>
                <label class="checkbox"><input type="checkbox" name="modules[{{ $key }}]" value="1" @checked($settings['modules'][$key] ?? false)> Available network-wide</label>
                <label class="checkbox"><input type="checkbox" name="overrides[{{ $key }}]" value="1" @checked(in_array($key, $settings['permitted_module_overrides'], true))> Allow local portals to hide this module</label>
            </fieldset>
        @endforeach
        <fieldset class="form-stack pb-3">
            <legend class="font-bold">Optional web app installation</legend>
            <label class="checkbox"><input type="checkbox" name="pwa_install_enabled" value="1" @checked($settings['pwa_install_enabled'] ?? true)> Allow mobile visitors to install this website as an app</label>
            <p class="field-note">Shows an install link in the mobile footer only when the browser supports it. Each city has its own branded app; no private pages are stored for offline use.</p>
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
    <section class="panel form-stack"><h2>Commercial planning</h2><p>Internal rate cards are versioned with network settings. They cannot activate payments or advertising.</p><a class="text-link" href="/admin/commercial">Advertising and subscription planning</a></section>

    <section id="configuration-revision-history" class="panel form-stack">
        <h2>Configuration revision history</h2>
        <p class="field-note">Read-only revision metadata. Historical revisions are not necessarily published versions; settings values and credentials are never displayed here.</p>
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
    </section>
</x-layouts.admin>
