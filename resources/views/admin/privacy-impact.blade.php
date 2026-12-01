<x-layouts.admin title="Privacy request impact">
    <div class="page-intro"><div><h1>Record impact · request #{{ $inspection['reference'] }}</h1><p>Current aggregate counts, not an erasure plan or proof of completeness.</p></div><a class="button button-outline" href="/admin/privacy-requests?reference={{ $inspection['reference'] }}">Back to request</a></div>
    <section class="panel form-stack"><p class="notice">No private contents, tokens or filenames are displayed. Review shared records, retention and backups separately. Inspection is audited and does not change account records.</p>
        @if($inspection['erasure_plan'])
            <h2>Erasure planning — review only</h2>
            <p class="notice">Execution is not available. Even zero counts do not approve deletion. Counts overlap and must not be summed.</p>
            @foreach($inspection['erasure_plan']['required_reviews'] as $review)<p>{{ $review }}</p>@endforeach
            @if(!$inspection['erasure_plan']['schema_scan_complete'])<p class="notice">Schema scan limit reached; review the complete schema separately.</p>@endif
            <h3>Unmapped direct account references</h3>
            @forelse($inspection['erasure_plan']['unknown_references'] as $reference)<p><code>{{ $reference }}</code></p>@empty<p>No unmapped direct foreign keys found in the scanned tables. Indirect and non-FK references still require review.</p>@endforelse
            @foreach($inspection['erasure_plan']['groups'] as $group => $records)
                <details open><summary>{{ $group }}</summary>
                    @foreach($records as $label => $count)<div class="item-row"><span>{{ $label }}</span><strong>{{ $count ?? 'Not installed' }}</strong></div>@endforeach
                </details>
            @endforeach
        @else
            @foreach($inspection['counts'] as $label => $count)<div class="item-row"><span>{{ $label }}</span><strong>{{ $count ?? 'Not installed' }}</strong></div>@endforeach
        @endif
    </section>
</x-layouts.admin>
