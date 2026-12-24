<x-layouts.admin title="Restricted reported evidence">
    <div class="page-intro"><div><h1>Reported message #{{ $report }}</h1></div></div>
    <section class="panel form-stack"><p class="prose-text preserve-lines">{{ $body }}</p><a class="button button-outline" href="/admin/content-reports?reference={{ $report }}">Return to report</a></section>
</x-layouts.admin>
