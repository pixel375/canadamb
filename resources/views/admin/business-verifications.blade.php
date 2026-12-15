<x-layouts.admin title="Existing business verification">
    <div class="page-intro"><div><h1>Existing business verification</h1><p>Confirm current authority independently. These applications do not change directory status or management roles.</p></div><a class="button button-outline" href="/admin/business-review">Business review</a></div>
    <x-saved-search-disclosure :filters="$filters">
        <form method="get" action="/admin/business-verifications" class="panel form-stack mb-4">
            <div class="form-grid"><label>Reference<input name="reference" type="number" min="1" value="{{ $filters['reference'] ?? '' }}"></label><label>Business reference<input name="business" type="number" min="1" value="{{ $filters['business'] ?? '' }}"></label></div>
            <div class="inline-actions"><button class="button button-primary">Filter requests</button><a class="text-link" href="/admin/business-verifications">Reset filters</a></div>
        </form>
    </x-saved-search-disclosure>
    <p class="field-note">{{ $items->total() }} matching requests</p>
    <section class="panel">
        @forelse($items as $application)
            @php($record = (object) array_diff_key((array) $application, ['business_name' => true]))
            <article class="admin-review-card form-stack">
                <h2>{{ $application->business_name }}</h2><p class="field-note">Reference #{{ $application->id }} · Business #{{ $application->business_id }}</p>
                <p>{{ $application->contact_name }} · {{ $application->contact_role }}</p>
                <p>{{ $application->business_email }}</p>
                <p class="prose-text">{{ $application->authority_evidence }}</p>
                <form method="post" action="/admin/business-verifications/{{ $application->id }}" class="form-stack">@csrf
                    <x-return-filter-fields :filters="$filters"/>
                    <input type="hidden" name="verification_version" value="{{ \App\Support\BusinessVerification::version($record) }}">
                    <label class="checkbox-line"><input type="checkbox" name="business_email_confirmed" value="1"> Independently confirmed business contact email</label>
                    <label class="checkbox-line"><input type="checkbox" name="business_authority_confirmed" value="1"> Independently confirmed current owner authority</label>
                    <label>Private review note<textarea name="note" required minlength="8" maxlength="1200"></textarea></label>
                    <div class="inline-actions"><button name="decision" value="approved" class="button button-primary">Confirm</button><button name="decision" value="rejected" class="button button-outline">Reject</button></div>
                </form>
            </article>
        @empty<p>{{ array_filter($filters) ? 'No pending applications match these filters.' : 'No pending applications.' }}</p>@endforelse
        {{ $items->links() }}
    </section>
</x-layouts.admin>
