<x-layouts.admin title="Privacy request review">
    <div class="page-intro"><div><h1>Privacy requests</h1><p>Restricted intake queue. Review identity, retention and shared records before arranging a lawful response. This page never deletes accounts or marks deletion complete.</p></div></div>
    @php
        $activeCount = collect(\Illuminate\Support\Arr::only($filters, ['status', 'kind', 'reference', 'response']))->filter(fn ($value) => filled($value))->count();
    @endphp
    @php($summaryFilters = array_filter(\Illuminate\Support\Arr::only($filters, ['kind', 'reference']), fn ($value) => filled($value)))
    <nav class="seller-status-grid mb-4" aria-label="Open requests by initial response">
        <a class="seller-status-tile" href="/admin/privacy-requests?{{ http_build_query($summaryFilters + ['response' => 'waiting']) }}"><strong>{{ $waiting }}</strong><span>Awaiting initial response</span></a>
        <a class="seller-status-tile" href="/admin/privacy-requests?{{ http_build_query($summaryFilters + ['response' => 'recorded']) }}"><strong>{{ $acknowledged }}</strong><span>Initial response recorded</span></a>
    </nav>
    <p class="field-note">Aim for an initial private response within five business days. Queue targets count weekdays, not holidays; they are not legal deadlines.</p>
    <details class="search-disclosure" @if($errors->any() || $activeCount) open @endif>
        <summary><x-icon name="search" size="18"/> <span>Search &amp; filters @if($activeCount)<small>({{ $activeCount }} active {{ \Illuminate\Support\Str::plural('filter', $activeCount) }})</small>@endif</span> <x-icon name="chevron-down" class="disclosure-arrow" size="17"/></summary>
    <nav class="seller-status-grid mb-4" aria-label="Privacy request status">
        @foreach(['' => 'Open requests', 'pending' => 'Pending', 'in-review' => 'In review', 'withdrawn' => 'Withdrawn', 'responded' => 'Responded'] as $state => $label)
            @php($params = array_filter(['status' => $state, 'kind' => $filters['kind'] ?? null, 'reference' => $filters['reference'] ?? null, 'response' => $filters['response'] ?? null], fn ($value) => $value !== null && $value !== ''))
            <a class="seller-status-tile" href="/admin/privacy-requests{{ $params ? '?'.http_build_query($params) : '' }}" @if(($filters['status'] ?? '') === $state) aria-current="page" @endif><strong>{{ $state === '' ? ($counts['pending'] ?? 0) + ($counts['in-review'] ?? 0) : ($counts[$state] ?? 0) }}</strong><span>{{ $label }}</span></a>
        @endforeach
    </nav>
    <form class="panel form-stack mb-4" method="get">
        <div class="form-grid"><label>Status<select name="status"><option value="">Open requests</option>@foreach(['pending','in-review','withdrawn','responded'] as $state)<option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ ucfirst(str_replace('-', ' ', $state)) }}</option>@endforeach</select></label>
        <label>Kind<select name="kind"><option value="">All types</option><option value="deletion" @selected(($filters['kind'] ?? '') === 'deletion')>Account deletion</option><option value="data-review" @selected(($filters['kind'] ?? '') === 'data-review')>Data review</option></select></label>
        <label>Initial response<select name="response"><option value="">Any response status</option><option value="waiting" @selected(($filters['response'] ?? '') === 'waiting')>Awaiting initial response</option><option value="recorded" @selected(($filters['response'] ?? '') === 'recorded')>Response recorded</option></select></label>
        <label>Reference number<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label></div>
        <div class="inline-actions"><button class="button button-primary">Filter requests</button><a class="button button-outline" href="/admin/privacy-requests">Reset filters</a></div>
    </form>
    </details>
    @php($returnFilters = array_filter($filters, fn ($value) => $value !== null && $value !== '') + ($items->currentPage() > 1 ? ['page' => $items->currentPage()] : []))
    <p class="field-note seller-results-count">{{ $items->total() }} matching privacy requests</p>
    <section class="panel form-stack">@forelse($items as $item)
        <article class="admin-review-card form-stack"><h2>{{ $item->kind === 'deletion' ? 'Account deletion' : 'Data review' }}</h2><p>Reference #{{ $item->id }} · Account #{{ $item->user_id }} · {{ ucfirst(str_replace('-', ' ', $item->status)) }}</p><p class="field-note">Submitted {{ \Illuminate\Support\Carbon::parse($item->created_at, config('app.timezone'))->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }} · Updated {{ \Illuminate\Support\Carbon::parse($item->updated_at, config('app.timezone'))->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }}</p>
            @php($initialResponse = $responses[(int) $item->id] ?? null)
            @if($initialResponse !== null)
                <p class="field-note">Initial response recorded {{ \Illuminate\Support\Carbon::parse($initialResponse, config('app.timezone'))->timezone('America/Winnipeg')->format('M j, Y · g:i a T') }}</p>
            @elseif(in_array($item->status, ['pending', 'in-review'], true))
                @php($target = \App\Support\PrivacyRequests::responseTarget($item->created_at))
                <p><strong>Awaiting initial response</strong> · Weekday target {{ $target->format('M j, Y') }}
                    @if($target->isPast())
                        · Past weekday target
                    @endif
                </p>
            @endif
            @if(in_array($item->status, ['pending','in-review'], true))
            <form method="post" action="/admin/privacy-requests/{{ $item->id }}/inspect">@csrf @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach <button class="button button-outline">Inspect record impact</button></form>
            <form class="form-stack" method="post" action="/admin/privacy-requests/{{ $item->id }}">@csrf @foreach($returnFilters as $key => $value)<input type="hidden" name="return_filters[{{ $key }}]" value="{{ $value }}">@endforeach <input type="hidden" name="version" value="{{ \App\Support\PrivacyRequests::reviewVersion($item) }}">
                @if($item->reviewer_id)<p class="field-note">Last reviewer: account #{{ $item->reviewer_id }}</p>@endif
                <label>Internal review note<textarea name="note" minlength="10" maxlength="1000" required>{{ $item->review_note }}</textarea></label>
                <p class="field-note">Record only necessary review information; do not paste passwords or private conversation contents.</p>
                <x-password-field name="current_password" label="Current password" autocomplete="current-password" :field-id="'privacy-review-password-'.$item->id"/>
                <button class="button button-primary" name="decision" value="review">Record review progress</button>
                @if($initialResponse === null || ($item->kind === 'data-review' && $item->status === 'in-review'))
                    <details><summary>Record private response</summary>
                        <p class="field-note">Only after the verified member received a response through an approved private channel. Nothing is sent by this form; no records are erased.</p>
                        <label class="checkbox"><input type="checkbox" name="confirm_response" value="1"> Confirm the response has been delivered securely</label>
                        @if($initialResponse === null)
                            <label class="checkbox"><input type="checkbox" name="confirm_identity" value="1"> Confirm the member's identity was verified</label>
                            <button class="button button-outline" name="decision" value="initial-response">Record initial response (keep open)</button>
                        @endif
                        @if($item->kind === 'data-review' && $item->status === 'in-review')
                            <p class="field-note">Only use the completed response action after fulfilling the data-review request.</p>
                            <button class="button button-outline" name="decision" value="responded">Record completed data-review response</button>
                        @endif
                    </details>
                @endif
            </form>
            @else<p class="field-note">{{ $item->status === 'responded' ? 'Reviewer recorded a completed response. No data was deleted.' : 'Withdrawn by the member. No further review action is available.' }}</p>@endif
        </article>
    @empty<p>No eligible privacy requests.</p>@endforelse{{ $items->links() }}</section>
</x-layouts.admin>
