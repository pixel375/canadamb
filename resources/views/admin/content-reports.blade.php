<x-layouts.admin title="Content reports">
    <div class="page-intro"><h1>Content reports</h1></div>
    <x-admin-moderation-navigation/>
    <x-query-filter-chips path="/admin/content-reports" :scoped="false" :filters="$filters" :remove-together="['type' => ['target_reference']]" :labels="['status' => ucfirst($filters['status'] ?? ''), 'type' => \App\Support\ContentReports::TYPES[$filters['type'] ?? ''] ?? null, 'reference' => 'Report #'.($filters['reference'] ?? ''), 'target_reference' => 'Content #'.($filters['target_reference'] ?? ''), 'reason' => \App\Support\ContentReports::REASONS[$filters['reason'] ?? ''] ?? null, 'sort' => match($filters['sort'] ?? 'priority') { 'newest' => 'Newest first', 'oldest' => 'Oldest first', default => null }]"/>
    <x-saved-search-disclosure :filters="$filters" default-sort="priority">
    <form class="panel saved-search" method="get"><label>Status<select name="status"><option value="">All</option>@foreach(['pending','resolved'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></label><label>Content type<select name="type"><option value="">All</option>@foreach(\App\Support\ContentReports::TYPES as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label><label>Report reference<input type="number" min="1" name="reference" value="{{ $filters['reference'] ?? '' }}"></label><label>Content reference<input type="number" min="1" name="target_reference" value="{{ $filters['target_reference'] ?? '' }}"><small class="field-note">Choose a content type to search by its reference.</small></label>
        <label>Reason<select name="reason"><option value="">All reasons</option>@foreach(\App\Support\ContentReports::REASONS as $key => $label)<option value="{{ $key }}" @selected(($filters['reason'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
        <label>Sort<select name="sort"><option value="priority" @selected(($filters['sort'] ?? 'priority') === 'priority')>Safety/privacy first, then oldest</option><option value="newest" @selected(($filters['sort'] ?? '') === 'newest')>Newest first</option><option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Oldest first</option></select></label>
        <button class="button button-primary">Filter</button><a class="text-link" href="/admin/content-reports">Reset</a></form>
    </x-saved-search-disclosure>
    <p class="field-note seller-results-count">{{ $items->total() }} matching reports</p>
    <section class="panel">@forelse($items as $item)
        @php($target = $targets[$item->id])
        @php($livePath = $target ? \App\Support\ContentReports::livePath($item->target_type, $target) : null)
        <article class="admin-review-card form-stack"><h2>Report #{{ $item->id }} · {{ \App\Support\ContentReports::TYPES[$item->target_type] }} #{{ $item->target_id }}</h2><div class="inline-actions"><span class="member-listing-status" data-status="{{ $item->status }}">{{ ucfirst($item->status) }}</span><span>{{ \App\Support\ContentReports::REASONS[$item->reason] }}</span><time class="field-note" datetime="{{ \Illuminate\Support\Carbon::parse($item->created_at)->toIso8601String() }}">Submitted {{ \Illuminate\Support\Carbon::parse($item->created_at)->diffForHumans() }}</time></div><p>{{ \App\Models\User::whereKey($item->reporter_id)->value('name') ?? 'Former member' }} reported this.</p><p class="prose-text">{{ $item->explanation }}</p>
            @php($related = $relatedCounts[$item->target_type.':'.$item->target_id] ?? 0)
            @if($related > ($item->status === 'pending' ? 1 : 0))
                <a class="text-link" href="/admin/content-reports?status=pending&amp;type={{ $item->target_type }}&amp;target_reference={{ $item->target_id }}">{{ $related }} pending {{ \Illuminate\Support\Str::plural('report', $related) }} for this content</a>
            @endif
            @if(!\App\Support\ContentReports::privateType($item->target_type))
                @if($target)
                    <h3>@if($livePath)<a class="text-link" href="{{ $livePath }}" target="_blank" rel="noopener noreferrer">{{ \App\Support\ContentReports::label($target) }}</a>@else{{ \App\Support\ContentReports::label($target) }}@endif</h3>
                    @if(!$livePath)<p class="field-note">Not currently public.</p>@endif
                    @if($item->target_type !== 'profile')<p class="prose-text">{{ \App\Support\ContentReports::summary($target) }}</p>@endif
                @else<p>{{ $item->target_type === 'property' ? 'Original advertisement evidence unavailable.' : 'Target no longer exists.' }}</p>@endif
            @endif
            @if($item->status === 'pending')
                <x-moderation-report-actions :report="$item" :target="$target" :return-filters="$filters + ($items->currentPage() > 1 ? ['page' => $items->currentPage()] : [])"/>
            @else<p>{{ $item->review_note }}</p>@endif
        </article>
    @empty<p>No reports match these filters.</p><a class="text-link" href="/admin/content-reports">Reset report filters</a>@endforelse{{ $items->links() }}</section>
</x-layouts.admin>
