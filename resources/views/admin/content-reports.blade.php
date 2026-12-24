<x-layouts.admin title="Content reports">
    <div class="page-intro"><h1>Content reports</h1></div>
    <x-admin-moderation-navigation/>
    <nav class="admin-queue-tabs" aria-label="Report review status">
        @foreach(['all', 'pending', 'resolved'] as $status)
            @php($params = array_filter(array_replace($filters, ['status' => $status === 'all' ? null : $status])))
            <a class="seller-status-tile" href="/admin/content-reports{{ $params ? '?'.http_build_query($params) : '' }}" @if(($filters['status'] ?? 'all') === $status) aria-current="page" @endif><strong>{{ $status === 'all' ? $counts->sum() : ($counts[$status] ?? 0) }}</strong><span>{{ ucfirst($status) }}</span></a>
        @endforeach
    </nav>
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
        <article class="admin-review-card form-stack"><h2>Report #{{ $item->id }} · {{ \App\Support\ContentReports::TYPES[$item->target_type] }} #{{ $item->target_id }}</h2><div class="inline-actions"><span class="member-listing-status" data-status="{{ $item->status }}">{{ ucfirst($item->status) }}</span><span>{{ \App\Support\ContentReports::REASONS[$item->reason] }}</span><time class="field-note" datetime="{{ \Illuminate\Support\Carbon::parse($item->created_at)->toIso8601String() }}">Submitted {{ \Illuminate\Support\Carbon::parse($item->created_at)->diffForHumans() }}</time></div><p class="prose-text">{{ $item->explanation }}</p>
            @php($related = $relatedCounts[$item->target_type.':'.$item->target_id] ?? 0)
            @if($related > ($item->status === 'pending' ? 1 : 0))
                <a class="text-link" href="/admin/content-reports?status=pending&amp;type={{ $item->target_type }}&amp;target_reference={{ $item->target_id }}">{{ $related }} pending {{ \Illuminate\Support\Str::plural('report', $related) }} for this content</a>
            @endif
            @if(\App\Support\ContentReports::privateType($item->target_type))
                <div class="panel form-stack">
                    <h3>Restricted reported evidence</h3>
                    <p class="field-note">Only the individually reported item is accessible while this report is pending. Access is audited. Do not copy private content into review notes.</p>
                    @if($item->status === 'pending')
                        @if($item->target_type === 'message-photo' && \App\Support\MessageAttachments::enabled())<form method="post" action="/admin/content-reports/{{ $item->id }}/photo">@csrf<button class="button button-outline">Download reported photo</button></form>
                        @elseif($item->target_type === 'message' || ($item->target_type === 'message-document' && \App\Support\MessageDocuments::enabled()))
                            <form method="post" action="/admin/content-reports/{{ $item->id }}/evidence">@csrf<button class="button button-outline">{{ $item->target_type === 'message-document' ? 'Download reported text attachment' : 'View reported message' }}</button></form>
                        @endif
                    @else<p>Evidence access closed after resolution.</p>@endif
                </div>
            @elseif($target)<div class="panel"><p class="section-label">{{ $item->target_type === 'property' ? 'Reported advertisement' : 'Current target' }} @if($target->status) · {{ ucfirst($target->status) }} @endif</p><h3>@if($livePath)<a class="text-link" href="{{ $livePath }}" target="_blank" rel="noopener noreferrer">{{ \App\Support\ContentReports::label($target) }}</a>@else{{ \App\Support\ContentReports::label($target) }}@endif</h3>
                @if($livePath)<a class="text-link" href="{{ $livePath }}" target="_blank" rel="noopener noreferrer">View live content</a>@elseif(!\App\Support\ContentReports::privateType($item->target_type))<p class="field-note">Not currently public.</p>@endif<p class="prose-text">{{ \App\Support\ContentReports::summary($target) }}</p></div>@else<p>{{ $item->target_type === 'property' ? 'Original advertisement evidence unavailable.' : 'Target no longer exists.' }}</p>@endif
            @if($item->status === 'pending' && $target && ($reviewPath = \App\Support\ContentReports::relatedReviewPath($item->target_type, $target)))
                <a class="button button-outline" href="{{ $reviewPath }}">{{ in_array($item->target_type, ['business', 'business-update'], true) ? 'Find business review record' : 'Open related review record' }}</a>
            @endif
            @if($item->status === 'pending' && $item->target_type === 'property' && $target && in_array($target->status, ['published', 'sold'], true) && config('network.property_drafts'))
                <a class="button button-outline" href="/admin/properties/{{ $item->target_id }}">Review property / withdraw advertisement</a>
            @endif
            @if($item->status === 'pending')<form method="post" action="/admin/content-reports/{{ $item->id }}" class="form-stack">@csrf @foreach(['status', 'type', 'reference', 'target_reference', 'reason', 'sort'] as $key) @if(isset($filters[$key]))<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $filters[$key] }}">@endif @endforeach
                @if($items->currentPage() > 1)
                    <input type="hidden" name="return_filters[page]" value="{{ $items->currentPage() }}">
                @endif
                <label>Internal review note<textarea name="note" minlength="8" maxlength="1000" required></textarea></label><p class="field-note">Resolving a report does not change content visibility.</p><button class="button button-primary">Resolve report</button></form>@else<p>{{ $item->review_note }}</p>@endif
        </article>
    @empty<p>No reports match these filters.</p><a class="text-link" href="/admin/content-reports">Reset report filters</a>@endforelse{{ $items->links() }}</section>
</x-layouts.admin>
