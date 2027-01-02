<x-layouts.admin title="Private property review">
    <div class="page-intro"><h1>Property management</h1></div>
    <x-admin-queue-filters path="/admin/properties" :filters="$filters" :counts="$counts" :statuses="$statuses" :status-labels="['withdrawn' => 'Deleted']" :places="$places" search-label="Search property title or description" reference-label="Property reference"/>
    @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '') + ($items->currentPage() > 1 ? ['page' => $items->currentPage()] : []))
    @php($returnQuery = $returnFilters ? '?'.http_build_query(['return_filters' => $returnFilters], '', '&', PHP_QUERY_RFC3986) : '')
    <p class="field-note seller-results-count">{{ $items->total() }} matching {{ \Illuminate\Support\Str::plural('property', $items->total()) }}</p>
    <section class="panel">
        @forelse($items as $item)
            <article class="item-row"><div><h2>{{ $item->title }}</h2><p class="field-note">Property #{{ $item->id }}</p><p>{{ $item->location->name }} · {{ \App\Models\PropertyListing::TYPES[$item->property_type] }} · {{ $item->displayPrice() }}</p><span class="member-listing-status" data-status="{{ $item->status }}">{{ $item->status === 'withdrawn' ? 'Deleted' : ucfirst($item->status) }}</span></div><div class="inline-actions">
                @if($displayed->has($item->id))<a class="text-link" href="/real-estate/{{ $item->id }}">View listing</a>@endif
                <a class="button button-outline" href="/admin/properties/{{ $item->id }}{{ $returnQuery }}">Manage</a>
            </div></article>
        @empty<p>No property drafts match these filters.</p><a class="text-link" href="/admin/properties">Reset property filters</a>@endforelse
        {{ $items->links() }}
    </section>
</x-layouts.admin>
