<x-layouts.site title="My content reports">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Account settings</a><h1>My content reports</h1></div></div>
        <x-report-history-navigation current="content"/>
        <x-report-history-status path="/account/content-reports" :filters="$filters" :pending="$counts['pending'] ?? 0" :resolved="$counts['resolved'] ?? 0"/>
        <x-query-filter-chips path="/account/content-reports" :filters="$filters" :labels="['status' => ($filters['status'] ?? '') === 'pending' ? 'Awaiting review' : 'Review completed', 'type' => \App\Support\ContentReports::TYPES[$filters['type'] ?? ''] ?? null, 'reference' => 'Report #'.($filters['reference'] ?? '')]"/>
        <x-saved-search-disclosure :filters="$filters">
        <form method="get" action="/account/content-reports" class="panel form-stack mb-4">
            @foreach(\App\Support\LocationScope::detailParams() as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <div class="form-grid">
                <label>Status<select name="status"><option value="">All statuses</option><option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Awaiting review</option><option value="resolved" @selected(($filters['status'] ?? '') === 'resolved')>Review completed</option></select></label>
                <label>Content type<select name="type"><option value="">All types</option>@foreach(\App\Support\ContentReports::TYPES as $key => $label)<option value="{{ $key }}" @selected(($filters['type'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label>Report reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            </div>
            <div class="inline-actions"><button class="button button-primary">Filter reports</button><a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/content-reports') }}">Reset</a></div>
        </form>
        </x-saved-search-disclosure>
        <p class="field-note">Individual moderation decisions and internal reviewer notes remain private.</p>
        <section class="panel">
            @forelse($items as $item)
                <article class="admin-review-card form-stack">
                    <h2>{{ \App\Support\ContentReports::TYPES[$item->target_type] }} #{{ $item->target_id }}</h2>
                    <div class="inline-actions"><span class="member-listing-status" data-status="{{ $item->status }}">{{ $item->status === 'pending' ? 'Awaiting review' : 'Review completed' }}</span><span>{{ \App\Support\ContentReports::REASONS[$item->reason] }}</span></div>
                    <p class="field-note">Report #{{ $item->id }} · Submitted {{ \Illuminate\Support\Carbon::parse($item->created_at)->timezone('America/Winnipeg')->format('M j, Y') }}</p>
                    @if($item->resolved_at)
                        <p class="field-note">Reviewed {{ \Illuminate\Support\Carbon::parse($item->resolved_at)->timezone('America/Winnipeg')->format('M j, Y') }}</p>
                    @endif
                    <p class="prose-text">{{ $item->explanation }}</p>
                    @if(isset($publicPaths[$item->id]))
                        <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl($publicPaths[$item->id]) }}">View content</a>
                    @endif
                </article>
            @empty
                @if(array_filter($filters))
                    <p>No reports match these filters.</p><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/content-reports') }}">View all content reports</a>
                @else
                    <p>No content reports submitted on this portal.</p>
                @endif
            @endforelse
            {{ $items->links() }}
        </section>
    </div>
</x-layouts.site>
