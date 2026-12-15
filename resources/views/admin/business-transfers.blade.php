<x-layouts.admin title="Business transfer review">
    <div class="page-intro"><div><h1>Ownership transfer review</h1><p>Verify actual authority and both parties independently before approving. Approval removes the former owner from the team.</p></div><a class="button button-outline" href="/admin/business-ownership">Ownership lookup</a></div>
    <x-saved-search-disclosure :filters="$filters">
        <form method="get" action="/admin/business-transfers" class="panel form-stack mb-4">
            <div class="form-grid"><label>Reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label><label>Business reference<input name="business" type="number" min="1" value="{{ $filters['business'] ?? '' }}"></label></div>
            <div class="inline-actions"><button class="button button-primary">Filter requests</button><a class="text-link" href="/admin/business-transfers">Reset filters</a></div>
        </form>
    </x-saved-search-disclosure>
    <p class="field-note">{{ $items->total() }} matching requests</p>
    <section class="panel form-stack">@forelse($items as $item)
        <article class="admin-review-card form-stack"><h2>{{ $item->business_name }}</h2><p>Request #{{ $item->id }} · Business #{{ $item->business_id }} · {{ $item->requester_name }} (#{{ $item->requester_id }}) to {{ $item->recipient_name }} (#{{ $item->recipient_id }})</p>
            <form method="post" action="/admin/business-transfers/{{ $item->id }}" class="form-stack">@csrf
                    <x-return-filter-fields :filters="$filters"/>
                <label>Verification notes<textarea name="note" minlength="10" maxlength="1000" required></textarea></label>
                <label>Current password<input name="current_password" type="password" required maxlength="72" autocomplete="current-password"></label>
                <div class="inline-actions"><button class="button button-primary" name="decision" value="approve">Approve transfer</button><button class="button button-outline" name="decision" value="reject">Reject transfer</button></div>
            </form>
        </article>
    @empty<p>{{ array_filter($filters) ? 'No eligible transfers match these filters.' : 'No eligible transfers await review.' }}</p>@endforelse{{ $items->links() }}</section>
</x-layouts.admin>
