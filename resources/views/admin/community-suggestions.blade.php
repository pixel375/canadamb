<x-layouts.admin title="Custom communities">
    <div class="page-intro"><div><h1>Custom communities</h1><p>Most used first</p></div><a class="text-link" href="/admin/communities">Community websites</a></div>
    <x-saved-search-disclosure :filters="$filters">
        <form method="get" action="/admin/community-suggestions" class="panel form-stack mb-3">
            <div class="form-grid"><label>Community name<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label><label>Suggestion reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label></div>
            <div class="inline-actions"><button class="button button-primary">Filter suggestions</button><a class="button button-outline" href="/admin/community-suggestions">Reset</a></div>
        </form>
    </x-saved-search-disclosure>
    @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '') + ($suggestions->currentPage() > 1 ? ['page' => $suggestions->currentPage()] : []))
    <p class="field-note seller-results-count">{{ $suggestions->total() }} matching custom communities</p>
    @forelse($suggestions as $suggestion)
        <article class="panel item-row">
            <div><h2>{{ $suggestion->name }}</h2><small class="field-note"><span>Suggestion #{{ $suggestion->id }}</span> · <span>{{ $suggestion->request_count }} {{ \Illuminate\Support\Str::plural('member', $suggestion->request_count) }}</span></small></div>
            <form method="post" action="/admin/community-suggestions/{{ $suggestion->id }}">@csrf
                <input type="hidden" name="action" value="add">
                @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach
                <button class="button button-primary">Add to list</button>
            </form>
        </article>
    @empty
        <div class="panel"><p>No unlisted custom communities match these filters.</p><a class="text-link" href="/admin/community-suggestions">Reset community filters</a></div>
    @endforelse
    {{ $suggestions->links() }}
</x-layouts.admin>
