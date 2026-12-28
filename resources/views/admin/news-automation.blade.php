<x-layouts.admin title="News automation">
    <div class="page-intro">
        <div><a class="text-link" href="/admin/news">News editorial</a><h1>News automation</h1></div>
    </div>
    @if(!$settings['enabled'] || !$moduleEnabled || !$schemaAvailable || !$intakeApproved || !$credentialConfigured || !$hasActiveSource)
        <p class="notice">Automated intake is paused.
            @if(!$moduleEnabled) The News module is disabled.
            @elseif(!$schemaAvailable) The reviewed receipt tables are unavailable.
            @elseif(!$intakeApproved || !$credentialConfigured) Hosting approval and a scoped credential are required.
            @elseif($settings['enabled']) Select an approved source for automation.
            @endif
        </p>
    @endif
    <form class="panel form-stack" method="post" action="/admin/news/automation">
        @csrf
        @method('PUT')
        <input type="hidden" name="configuration_version" value="{{ \App\Support\NetworkSettings::stateVersion($state) }}">
        <input type="hidden" name="enabled" value="0">
        <label class="checkbox"><input name="enabled" type="checkbox" value="1" @checked(old('enabled', $settings['enabled']))> Enable due-run claims</label>
        <div class="form-grid">
            @foreach(['interval_hours' => 'Hours between runs', 'lookback_hours' => 'Article lookback (hours)', 'per_run_limit' => 'Maximum articles per run', 'daily_limit' => 'Maximum articles per Manitoba day'] as $field => $label)
                <label>{{ $label }}
                    <input name="{{ $field }}" type="number" min="{{ \App\Support\NewsAutomationSettings::BOUNDS[$field][0] }}" max="{{ \App\Support\NewsAutomationSettings::BOUNDS[$field][1] }}" value="{{ old($field, $settings[$field]) }}" required>
                </label>
            @endforeach
            <label>Discovery breadth
                <select name="breadth">@foreach(\App\Support\NewsAutomationSettings::BREADTH as $value => $limit)<option value="{{ $value }}" @selected(old('breadth', $settings['breadth']) === $value)>{{ ucfirst($value) }} (up to {{ $limit }} candidate checks per run)</option>@endforeach</select>
            </label>
            <label>Article reading depth
                <select name="reading_depth">@foreach(\App\Support\NewsAutomationSettings::READING_DEPTHS as $value => $label)<option value="{{ $value }}" @selected(old('reading_depth', $settings['reading_depth']) === $value)>{{ $label }}</option>@endforeach</select>
                <span class="field-note">Headline and snippet runs do not create drafts. Standard depth reads enough permitted material to verify the summary. Deeper reading can include the full public article where approved.</span>
            </label>
            <label>Publication mode
                <select name="mode">@foreach(\App\Support\NewsAutomationSettings::MODES as $value => $label)<option value="{{ $value }}" @selected(old('mode', $settings['mode']) === $value)>{{ $label }}</option>@endforeach</select>
            </label>
        </div>
        <fieldset class="form-stack">
            <legend class="font-bold">Active sources</legend>
            <p class="field-note">Review feeds and reuse rights in News editorial. Allow publisher pages only if the permission covers automated page access and original summaries.</p>
            @forelse($sources as $source)
                <div class="form-stack">
                    <label class="checkbox"><input name="source_ids[]" type="checkbox" value="{{ $source->id }}" @checked(in_array($source->id, old('source_ids', $settings['source_ids']), false))> {{ $source->name }}{{ \App\Support\NewsAutomationSettings::discoveryFeed($source) !== null ? ' · feed configured' : '' }}</label>
                    <label class="checkbox"><input name="article_page_source_ids[]" type="checkbox" value="{{ $source->id }}" @checked(in_array($source->id, old('article_page_source_ids', $settings['article_page_source_ids']), false))> Allow publisher pages for {{ $source->name }}</label>
                </div>
            @empty
                <p class="field-note">Enable a source with summary reuse rights in News editorial to make it available here.</p>
            @endforelse
        </fieldset>
        @if(!$publicationApproved)
            <p class="field-note">Automatic publication requires separate hosting approval. Intake submits drafts for editorial review.</p>
        @endif
        <div><button class="button button-primary">Save automation settings</button></div>
    </form>
    <section class="panel">
        <h2>Recent runs</h2>
        @forelse($receipts as $receipt)
            <div class="item-row">
                <div><strong>Run {{ $receipt['sequence'] }} · {{ ucfirst($receipt['status']) }}</strong>
                    <p><time datetime="{{ $receipt['started_at'] }}">{{ \Illuminate\Support\Carbon::parse($receipt['started_at'])->setTimezone('America/Winnipeg')->format('M j, Y · g:i a T') }}</time></p>
                </div>
                <p>{{ $receipt['counts']['candidates_checked'] }} candidates checked · {{ $receipt['counts']['drafts'] }} drafts · {{ $receipt['counts']['published'] }} published</p>
            </div>
        @empty
            <p>No automation runs yet.</p>
        @endforelse
    </section>
</x-layouts.admin>
