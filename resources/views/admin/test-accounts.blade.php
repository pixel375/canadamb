<x-layouts.admin title="Prelaunch test accounts">
    <div class="page-intro"><div><h1>Prelaunch test accounts</h1><p>Verify a pending account after confirming who registered it.</p></div></div>
    <form method="get" action="/admin/test-accounts" class="panel form-stack mb-4">
        <p>{{ $pending }} pending · {{ $verified }} verified test accounts · {{ $manual }} with unresolved manual verification</p>
        <p class="field-note">Legacy preview registration is not proof of a test or disposable account. Only explicitly recorded manual verification is flagged for real verification before public launch.</p>
        <div class="form-grid"><label>Status<select name="status"><option value="pending" @selected(($filters['status'] ?? 'pending') === 'pending')>Pending verification</option><option value="verified" @selected(($filters['status'] ?? '') === 'verified')>Verified</option><option value="manual" @selected(($filters['status'] ?? '') === 'manual')>Needs real verification</option><option value="all" @selected(($filters['status'] ?? '') === 'all')>All test accounts</option></select></label><label>Search test accounts<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}" placeholder="Name or email"></label></div>
        <div class="inline-actions"><button class="button button-primary">Filter accounts</button><a class="button button-outline" href="/admin/test-accounts">Reset</a></div>
    </form>
    <div class="form-stack">
        @forelse($accounts as $account)
            <article class="panel form-stack">
                <h2>{{ $account->name }}</h2>
                <p>{{ $account->email }}</p>
                <p class="field-note">Registered {{ $account->created_at->format('M j, Y') }}</p>
                @if($account->hasVerifiedEmail())
                    <p class="field-note">Verified {{ $account->email_verified_at->format('M j, Y') }}</p>
                    @if(in_array($account->id, $manualIds))
                        <details class="form-stack"><summary>Require real email verification</summary>
                            <form method="post" action="/admin/test-accounts/{{ $account->id }}/require-verification" class="form-stack mt-2">
                                @csrf
                                <input type="hidden" name="version" value="{{ \App\Support\PreviewAccounts::version($account) }}">
                                <p>This resets only the verified status, revokes existing sign-in sessions and device registrations, and preserves member content. No email is sent by this action.</p>
                                <label>Your current password<input type="password" name="current_password" required maxlength="72" autocomplete="current-password"></label>
                                <label class="checkbox"><input type="checkbox" name="confirm_reverification" value="1" required> I have reviewed this exact account and require verification of its email address.</label>
                                <div><button class="button button-outline">Require verification</button></div>
                            </form>
                        </details>
                    @endif
                @else
                <form method="post" action="/admin/test-accounts/{{ $account->id }}/verify">
                    @csrf
                    <input type="hidden" name="version" value="{{ $account->testVerificationVersion() }}">
                    <button class="button button-primary">Verify account</button>
                </form>
                @endif
            </article>
        @empty
            <p>{{ filled($filters['q'] ?? null) || ($filters['status'] ?? 'pending') !== 'pending' ? 'No test accounts match these filters.' : 'No pending test accounts.' }}</p>
        @endforelse
        {{ $accounts->links() }}
    </div>
    <a href="/admin/settings">Back to settings</a>
</x-layouts.admin>
