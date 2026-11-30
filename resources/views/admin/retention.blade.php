<x-layouts.admin title="Retention inspection">
    <div class="page-intro"><div><h1>Retention inspection</h1><p>Aggregate record counts older than {{ $days }} days.</p></div><a class="button button-outline" href="/admin/readiness">Back to readiness</a></div>
    <section class="panel form-stack"><p class="notice">Age is not eligibility for deletion. These counts do not assess legal holds, disputes, evidence, dependencies or backup obligations. No records or files were changed.</p>
        @foreach($counts as $label => $count)<div class="item-row"><h2>{{ $label }}</h2><strong>{{ $count ?? 'Not installed' }}</strong></div>@endforeach
    </section>
</x-layouts.admin>
