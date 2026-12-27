<x-layouts.admin title="News automation">
    <div class="page-intro">
        <div><a class="text-link" href="/admin/news">News editorial</a><h1>News automation</h1></div>
    </div>
    @if(!$settings['enabled'] || !$moduleEnabled || !$schemaAvailable || !$intakeApproved || !$credentialConfigured || !$sources->contains(fn ($source) => in_array($source->id, $settings['source_ids'], true)))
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
        <label class="checkbox"><input name="enabled" type="checkbox" value="1" @checked($settings['enabled'])> Enable due-run claims</label>
        <div class="form-grid">
            @foreach(['interval_hours' => 'Hours between runs', 'lookback_hours' => 'Hours of source coverage', 'per_run_limit' => 'Articles per run', 'daily_limit' => 'Articles per Manitoba day'] as $field => $label)
                <label>{{ $label }}
                    <input name="{{ $field }}" type="number" min="{{ \App\Support\NewsAutomationSettings::BOUNDS[$field][0] }}" max="{{ \App\Support\NewsAutomationSettings::BOUNDS[$field][1] }}" value="{{ $settings[$field] }}" required>
                </label>
            @endforeach
            <label>Search breadth
                <select name="breadth">@foreach(\App\Support\NewsAutomationSettings::BREADTH as $value => $label)<option value="{{ $value }}" @selected($settings['breadth'] === $value)>{{ $label }}</option>@endforeach</select>
            </label>
            <label>Publication mode
                <select name="mode">@foreach(\App\Support\NewsAutomationSettings::MODES as $value => $label)<option value="{{ $value }}" @selected($settings['mode'] === $value)>{{ $label }}</option>@endforeach</select>
            </label>
        </div>
        <fieldset class="form-stack">
            <legend class="font-bold">Sources for automation</legend>
            @forelse($sources as $source)
                <label class="checkbox"><input name="source_ids[]" type="checkbox" value="{{ $source->id }}" @checked(in_array($source->id, $settings['source_ids'], true))> {{ $source->name }}</label>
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
                <p>{{ $receipt['counts']['drafts'] }} drafts · {{ $receipt['counts']['published'] }} published</p>
            </div>
        @empty
            <p>No automation runs yet.</p>
        @endforelse
    </section>
</x-layouts.admin>
