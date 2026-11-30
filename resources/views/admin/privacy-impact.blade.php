<x-layouts.admin title="Privacy request impact">
    <div class="page-intro"><div><h1>Record impact · request #{{ $inspection['reference'] }}</h1><p>Current aggregate counts, not an erasure plan or proof of completeness.</p></div><a class="button button-outline" href="/admin/privacy-requests?reference={{ $inspection['reference'] }}">Back to request</a></div>
    <section class="panel form-stack"><p class="notice">No private contents, tokens or filenames are displayed. Review shared records, retention and backups separately. Inspection is audited and does not change account records.</p>
        @foreach($inspection['counts'] as $label => $count)<div class="item-row"><span>{{ $label }}</span><strong>{{ $count ?? 'Not installed' }}</strong></div>@endforeach
    </section>
</x-layouts.admin>
