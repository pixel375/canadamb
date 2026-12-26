<x-layouts.admin title="Marketplace moderation">
    <div class="page-intro"><div><h1>Marketplace moderation</h1></div></div>
    <x-admin-moderation-navigation/>
    @php($returnFilters = array_filter($filters + request()->only(['page', 'reports_page']), fn ($value) => $value !== null && $value !== ''))
    @php($reportFilters = array_intersect_key($returnFilters, array_flip(['report_status', 'reference', 'reports_page', 'listing_reference'])))
    @if(filled($filters['listing_reference'] ?? null))
        <p class="notice">Reviewing exact listing #{{ $filters['listing_reference'] }}. <a href="/admin/moderation?status=active#listing-review-results">Show all active listings</a></p>
    @endif
    <x-admin-queue-filters :carry="$reportFilters" path="/admin/moderation" :filters="$filters" :counts="$counts" :statuses="['pending','active','rejected','expired','sold','removed']" :places="$places" search-label="Search listing title or description"/>
    <section class="panel mb-4" id="reports" tabindex="-1" data-section-link-target>
        <h2>Listing report queue</h2>
        <form method="get" action="/admin/moderation#reports" class="form-grid">
            @foreach(['status', 'q', 'location', 'page', 'listing_reference'] as $field)
                @if(filled($returnFilters[$field] ?? null))<input type="hidden" name="{{ $field }}" value="{{ $returnFilters[$field] }}">@endif
            @endforeach
            <label>Report status<select name="report_status"><option value="pending" @selected(($filters['report_status'] ?? 'pending') === 'pending')>Open listing reports</option><option value="resolved" @selected(($filters['report_status'] ?? '') === 'resolved')>Resolved listing reports</option></select></label>
            <label>Report reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            <button class="button button-outline">Filter reports</button>
        </form>
        @forelse($reports as $report)
                <div class="item-row">
                    <div>@php($reportedListing = \App\Models\Listing::find($report->listing_id))
                    @php($live = $reportedListing ? \App\Support\ContentReports::livePath('listing', $reportedListing) : null)
                    <h3>@if($live)<a class="text-link" href="{{ $live }}" target="_blank" rel="noopener noreferrer">{{ $report->title }}</a>@else{{ $report->title }}@endif</h3>
                    <p class="field-note">Report #{{ $report->id }} · Submitted {{ \Illuminate\Support\Carbon::parse($report->created_at)->diffForHumans() }}</p><p>{{ $report->reason }}</p></div>
                    @if(!$report->resolved_at)
                    <x-moderation-report-actions :report="$report" :target="$reportedListing" :legacy="true" :return-filters="$returnFilters"/>
                    @else
                        <p class="field-note">Review completed</p>
                    @endif
                </div>
            @empty
                <p>No listing reports match these filters.</p>
            @endforelse
            {{ $reports->fragment('reports')->links() }}
    </section>
    <h2 id="listing-review-results" tabindex="-1" data-section-link-target>Listings for review ({{ $items->total() }})</h2>
    <section class="panel" aria-labelledby="listing-review-results">
    @forelse($items as $item)
        <article class="form-stack admin-review-card">
            <div><span class="member-listing-status" data-status="{{ $item->status }}">{{ ucfirst($item->status) }}</span><h3>@if($item->status === 'active' && $item->expires_at?->isFuture())<a class="text-link" href="/marketplace/{{ $item->id }}">{{ $item->title }}</a>@else{{ $item->title }}@endif</h3><p>{{ $item->seller?->name ?? 'Former member' }} · {{ $item->location->name }} · {{ $item->categoryRecord->name }} · {{ $item->priceLabel() }} · Submitted {{ $item->created_at->diffForHumans() }}</p></div>
            @if($item->media->isNotEmpty())
                <div class="listing-photo-preview">@foreach($item->media as $photo)<figure><a href="/marketplace/{{ $item->id }}/photo/{{ $photo->id }}" aria-label="Open photo {{ $loop->iteration }} for review"><img src="/marketplace/{{ $item->id }}/thumbnail/{{ $photo->id }}" alt="Listing photo {{ $loop->iteration }}" loading="lazy"></a><figcaption>{{ $loop->first ? 'Cover photo' : 'Photo '.$loop->iteration }}</figcaption></figure>@endforeach</div>
            @endif
            <p class="prose-text">{{ $item->description }}</p>
            @if(in_array($item->status, ['pending', 'active'], true))
            <form action="/admin/moderation/{{ $item->id }}" method="post" class="form-stack">
                @csrf
                <x-return-filter-fields :filters="$returnFilters"/>
                <input type="hidden" name="version" value="{{ $item->reviewVersion() }}">
                <input type="hidden" name="simple_review" value="1">
                <div class="inline-actions">
                    @if($item->status === 'pending')
                        <button class="button button-primary" name="status" value="active">Approve</button>
                        <button class="button button-outline" name="status" value="rejected">Reject</button>
                    @else<button class="button button-outline" name="status" value="removed">Remove from public view</button>@endif
                </div>
            </form>
            @else
                <p class="field-note">Historical record · no moderation actions available.</p>
            @endif
        </article>
    @empty<div><p>No listings match these filters.</p><a class="text-link" href="{{ '/admin/moderation'.($reportFilters ? '?'.http_build_query($reportFilters) : '').'#listing-review-results' }}">Reset listing filters</a></div>@endforelse
    {{ $items->fragment('listing-review-results')->links() }}
    </section>
</x-layouts.admin>
