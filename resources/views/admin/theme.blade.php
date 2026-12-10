<x-layouts.admin title="Theme & appearance">
    <div class="page-intro"><div><h1>Theme & appearance</h1><p>Published configuration {{ $state->version }}{{ $state->draft_id ? ' · Draft available' : '' }}</p></div></div>
    <section class="panel form-stack">
        <h2>Network header logo</h2>
        @if(\App\Support\NetworkBranding::headerUrl($theme))
            <img src="/admin/theme/branding/header.png?v={{ $theme['header_logo'] }}" alt="Logo preview" width="84" height="84" style="object-fit:contain">
        @else
            <p class="field-note">Default portal branding is used.</p>
        @endif
        <form class="form-stack" method="post" action="/admin/theme/branding" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
            <label>Header logo (PNG)<input type="file" name="header_logo" accept="image/png"></label>
            <p class="field-note">32–2048 px per side, up to 4 MB. Transparency and proportions are preserved.</p>
            <div class="inline-actions">
                <button class="button button-primary" name="branding_action" value="upload">Save logo draft</button>
                @if(!empty($theme['header_logo']))<button class="button button-outline" name="branding_action" value="reset">Restore default</button>@endif
            </div>
        </form>
    </section>
    <section class="panel form-stack">
        <h2>Network website and app icon</h2>
        @if(\App\Support\NetworkBranding::iconVersion($theme) !== '2')
            <div class="inline-actions">
                <div><img src="/admin/theme/branding/icon.png" alt="Standard icon preview" width="84" height="84"><p>Standard</p></div>
                <div><img src="/admin/theme/branding/icon.png?maskable=1" alt="Circular mask preview" width="84" height="84" style="border-radius:50%"><p>Maskable</p></div>
            </div>
        @else
            <p class="field-note">Default portal icons are used.</p>
        @endif
        <form class="form-stack" method="post" action="/admin/theme/branding/icon" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
            <label>Master icon (square PNG)<input type="file" name="icon_master" accept="image/png"></label>
            <label>Apple touch and maskable background<input type="color" name="icon_background" value="{{ \App\Support\NetworkBranding::iconBackground($theme) }}"></label>
            <p class="field-note">128–2048 px square, up to 4 MB; 512 px or larger recommended. Standard icons preserve transparency. Maskable icons are padded so cropping does not remove the artwork. Installed apps may refresh on their own schedule.</p>
            <div class="inline-actions">
                <button class="button button-primary" name="branding_action" value="upload">Save icon draft</button>
                @if(!empty($theme['icon_master']))<button class="button button-outline" name="branding_action" value="reset">Restore default icons</button>@endif
            </div>
        </form>
    </section>
    @php($presetPalettes = array_combine(array_keys($presets), $palettes))
    <form class="panel form-stack" method="post" action="/admin/theme" x-data="themeEditor(@js($presetPalettes), @js($theme['palette']), @js($theme['preset']))">
        @csrf
        <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
        <label>Theme preset<select name="preset" x-model="selected" x-on:change="preset()">
            @foreach($presets as $key => $label)<option value="{{ $key }}" @selected($theme['preset'] === $key)>{{ $label }}</option>@endforeach
        </select></label>
        <p class="field-note">Choose a network palette or customize the light and dark colors separately. Local community accents and separately selected local theme presets remain independent.</p>
        <div class="theme-samples">
            @foreach(['light', 'dark'] as $mode)
                <div class="theme-sample" x-bind:style="preview('{{ $mode }}')" style="@foreach($theme['palette'][$mode] as $token => $value)--sample-{{ str_replace('_', '-', $token) }}:{{ $value }};@endforeach">
                    <div><h3>{{ ucfirst($mode) }} preview</h3><p>Marketplace · Local community</p><span>Post a listing</span></div>
                </div>
            @endforeach
        </div>
        @foreach(['light', 'dark'] as $mode)
            <fieldset class="form-grid">
                <legend class="font-bold mb-2">{{ ucfirst($mode) }} colors</legend>
                @foreach($tokens as $key => $label)
                    <label>{{ $label }}<span class="color-row">
                        <input type="color" aria-label="{{ $label }} color picker" x-bind:value="current.{{ $mode }}.{{ $key }}" x-on:input="modify('{{ $mode }}', '{{ $key }}', $event.target.value)">
                        <input type="text" name="palette[{{ $mode }}][{{ $key }}]" value="{{ $theme['palette'][$mode][$key] }}" pattern="#[a-fA-F0-9]{6}" maxlength="7" required x-bind:value="current.{{ $mode }}.{{ $key }}" x-on:input="modify('{{ $mode }}', '{{ $key }}', $event.target.value)">
                    </span></label>
                @endforeach
            </fieldset>
            <p class="field-note" x-show="contrast('{{ $mode }}')" style="display:none">{{ ucfirst($mode) }} preview has text contrast below 4.5:1.</p>
        @endforeach
        @if($warnings)<ul class="notice notice-error">@foreach($warnings as $warning)<li>{{ $warning }}</li>@endforeach</ul>@endif
        <div class="inline-actions"><button class="button button-primary" name="action" value="draft">Save draft</button><button class="button button-outline" type="button" x-on:click="selected = 'blue'; preset()">Reset to defaults</button></div>
    </form>
    <p class="notice">Publishing or restoring a configuration applies every included setting, not just colors. <a class="text-link" href="/admin/settings">Review pending configuration changes</a> before publishing.</p>
    <div class="panel inline-actions">
        @if($state->draft_id || $state->previous_id)<a class="button button-primary" href="/admin/settings">Review publication or restoration</a>@else<p>Save a draft to publish a new theme.</p>@endif
    </div>
</x-layouts.admin>
