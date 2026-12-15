<x-layouts.admin title="Ownership dispute review">
    <div class="page-intro"><div><h1>Ownership dispute review</h1><p>Private intake and independent triage. Neither decision changes team membership or awards ownership.</p></div><a class="button button-outline" href="/admin/business-ownership">Ownership lookup</a></div>
    <x-saved-search-disclosure :filters="$filters">
    <form method="get" class="panel form-stack mb-4">
        <div class="form-grid"><label>Status<select name="status"><option value="">Open disputes</option>@foreach(['pending','escalated','closed','withdrawn'] as $state)<option value="{{ $state }}" @selected(($filters['status'] ?? '') === $state)>{{ ucfirst($state) }}</option>@endforeach</select></label><label>Reference<input type="number" min="1" name="reference" value="{{ $filters['reference'] ?? '' }}"></label></div>
        <div class="inline-actions"><button class="button button-primary">Filter disputes</button><a class="text-link" href="/admin/business-disputes">Reset filters</a></div>
    </form>
    </x-saved-search-disclosure>
    <p class="field-note">{{ $items->total() }} matching disputes</p>
    <section class="panel form-stack">@forelse($items as $item)
        <article class="admin-review-card form-stack"><h2>{{ $item->business_name }}</h2><p>Reference #{{ $item->id }} · Account #{{ $item->claimant_id }} · {{ ucfirst($item->status) }}</p><p>{{ $item->contact_email }}</p><p class="prose-text">{{ $item->explanation }}</p>
            @if(in_array($item->status, ['pending','escalated'], true))
            <form method="post" action="/admin/business-disputes/{{ $item->id }}" class="form-stack">
                @csrf
                <x-return-filter-fields :filters="$filters"/>
                <input type="hidden" name="expected_status" value="{{ $item->status }}">
                <label>Internal review note<textarea name="note" minlength="10" maxlength="1000" required></textarea></label>
                <div class="inline-actions">@if($item->status === 'pending')<button class="button button-primary" name="decision" value="escalated">Escalate for verification</button>@endif<button class="button button-outline" name="decision" value="closed">Close dispute</button></div>
            </form>
            @else<p class="field-note">This dispute is no longer open.</p>@endif
        </article>
    @empty<p>No disputes await independent review.</p>@endforelse{{ $items->links() }}</section>
</x-layouts.admin>
