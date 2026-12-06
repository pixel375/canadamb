<x-layouts.admin title="Existing business verification">
    <div class="page-intro"><div><h1>Existing business verification</h1><p>Confirm current authority independently. These applications do not change directory status or management roles.</p></div><a class="button button-outline" href="/admin/business-review">Business review</a></div>
    <section class="panel">
        @forelse($items as $application)
            @php($record = (object) array_diff_key((array) $application, ['business_name' => true]))
            <article class="admin-review-card form-stack">
                <h2>{{ $application->business_name }}</h2>
                <p>{{ $application->contact_name }} · {{ $application->contact_role }}</p>
                <p>{{ $application->business_email }}</p>
                <p class="prose-text">{{ $application->authority_evidence }}</p>
                <form method="post" action="/admin/business-verifications/{{ $application->id }}" class="form-stack">@csrf
                    <input type="hidden" name="verification_version" value="{{ \App\Support\BusinessVerification::version($record) }}">
                    <label class="checkbox-line"><input type="checkbox" name="business_email_confirmed" value="1"> Independently confirmed business contact email</label>
                    <label class="checkbox-line"><input type="checkbox" name="business_authority_confirmed" value="1"> Independently confirmed current owner authority</label>
                    <label>Private review note<textarea name="note" required minlength="8" maxlength="1200"></textarea></label>
                    <div class="inline-actions"><button name="decision" value="approved" class="button button-primary">Confirm</button><button name="decision" value="rejected" class="button button-outline">Reject</button></div>
                </form>
            </article>
        @empty<p>No pending applications.</p>@endforelse
        {{ $items->links() }}
    </section>
</x-layouts.admin>
