<x-layouts.admin title="Newcomer source review">
    <div class="page-intro"><div><p class="section-label">Move to Manitoba</p><h1>Newcomer source review</h1><p>Read-only repository inventory. Contact snapshot dates are not legal or editorial approval.</p></div>@if(config('network.prelaunch'))<a class="button button-outline" href="/move-to-manitoba">View private preview</a>@endif</div>
    <div class="stat-grid">
        @foreach(['current' => 'Current snapshots', 'expired' => 'Review due', 'invalid' => 'Invalid review metadata'] as $status => $label)
            <a class="panel" href="/admin/newcomers?status={{ $status }}"><strong>{{ $counts[$status] ?? 0 }}</strong><small>{{ $label }}</small></a>
        @endforeach
    </div>
    <section class="panel form-stack newcomer-shell"><h2>Claim-level research queue</h2><p>Source checks are not publication approval. Expired and invalid claims are withheld automatically.</p>@foreach($notes as $note)<div><strong>{{ $note['title'] }}</strong><p>{{ $note['guide'] }} · {{ ucfirst($note['review']) }} · Due {{ $note['review_due'] ?? 'Unknown' }}</p></div>@endforeach</section>
    <section class="panel form-stack newcomer-shell">
        <h2>Country contact inventory</h2>
        <p>Editorial state is separate from contact freshness. Recorded reviews refer to exact content fingerprints; changed records need another review. Withdrawn or invalid records are omitted from the preview. No review state enables public launch.</p>
        <p>Expired or invalid contact snapshots are automatically hidden from the guide. Review the authoritative directories, then update only verified country records through the repository review process. No live checks or publication actions occur on this page.</p>
        <form class="filter-bar" method="get" action="/admin/newcomers">
            <label>Search countries<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
            <label>Review status<select name="status"><option value="">All statuses</option>@foreach(['current' => 'Current', 'expired' => 'Review due', 'invalid' => 'Invalid'] as $value => $label)<option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></label>
            <button class="button button-primary">Filter</button><a class="text-link" href="/admin/newcomers">Reset</a>
        </form>
        @forelse($countries as $slug => $country)
            <article class="panel form-stack" data-review-country="{{ $slug }}">
                <h3>{{ $country['name'] }} ({{ $country['code'] }})</h3>
                <p><strong>{{ ['current' => 'Current snapshot', 'expired' => 'Review due', 'invalid' => 'Invalid review metadata'][$country['review']['status']] }}</strong> · Checked {{ $country['review']['checked_on'] ?? 'Unknown' }} · Due {{ $country['review']['review_due'] ?? 'Unknown' }}</p>
                <p class="field-note">{{ $country['review']['independent'] ? 'Independent country dates' : 'Shared batch dates' }} · {{ count($country['vac_cities'] ?? []) }} stored VAC locations</p>
                @include('admin.newcomer-editorial-state', ['editorial' => $country['editorial']])
                <div class="inline-actions">
                    @if(!empty($country['mission']))<a class="text-link" href="{{ $country['mission'] }}" rel="noreferrer">Mission directory</a>@endif
                    @if(!empty($country['police']))<a class="text-link" href="{{ $country['police'] }}" rel="noreferrer">Police certificate instructions</a>@endif
                    @if(config('network.prelaunch') && $country['editorial']['previewable'])<a class="text-link" href="/move-to-manitoba/countries/{{ $slug }}">Preview guide</a>@endif
                </div>
            </article>
        @empty<p>No countries match these filters.</p>@endforelse
    </section>
    <section class="panel form-stack newcomer-shell">
        <h2>Official source registry ({{ count($sources) }})</h2>
        <p>These references are repository-managed starting points, not independently approved claims.</p>
        @foreach($sources as $id => $source)
            <div><a class="text-link" href="{{ $source['url'] }}" rel="noreferrer">{{ $source['title'] }}</a><p class="field-note">{{ $source['authority'] }} · {{ $id }}</p></div>
        @endforeach
    </section>
    <section class="panel form-stack newcomer-shell">
        <h2>Pathway inventory ({{ count($pathways) }})</h2>
        @foreach($pathways as $slug => $pathway)
            <div><strong>{{ $pathway['title'] }}</strong><p class="field-note">{{ count($pathway['sources']) }} configured source references</p>@include('admin.newcomer-editorial-state', ['editorial' => $pathway['editorial']])</div>
        @endforeach
    </section>
</x-layouts.admin>
