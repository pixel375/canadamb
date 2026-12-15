<x-layouts.admin title="Real estate agents">
    <div class="page-intro"><div><h1>Real estate agents</h1><p>Verify the registration and independently confirm the brokerage business email before approval.</p></div></div>
    <form class="panel filter-bar mb-3" method="get" action="/admin/agent-profiles"><label>Status<select name="status">@foreach(['pending','approved','withdrawn','declined','revoked'] as $choice)<option value="{{ $choice }}" @selected($choice === $status)>{{ ucfirst($choice) }}</option>@endforeach</select></label><button class="button button-outline">Filter</button><a class="text-link" href="/admin/agent-profiles">Pending applications</a></form>
    <p class="field-note seller-results-count">{{ $profiles->total() }} matching agent profiles</p>
    <div class="form-stack">
        @forelse($profiles as $profile)
            <section class="panel form-stack">
                <h2>{{ $profile->registered_name }}</h2>
                <p>{{ $profile->brokerage_name }} · {{ \App\Support\AgentProfiles::DESIGNATIONS[$profile->designation] ?? 'Unknown category' }}</p>
                <p>Registration: {{ $profile->registration_reference }} · Expires {{ $profile->registration_expires_on }}</p>
                <p>Business email: {{ $profile->business_email }} · Phone: {{ $profile->business_phone }}</p>
                <p>Status: {{ ucfirst($profile->status) }} @if($profile->recheck_at) · Recheck {{ $profile->recheck_at }} @endif</p>
                @if(in_array($profile->status, ['pending','approved'], true))
                    <a class="text-link" href="https://rols.mb.ca/aspx/pubinquiry" target="_blank" rel="noopener noreferrer">Manitoba registration search</a>
                    <form method="post" action="/admin/agent-profiles/{{ $profile->user_id }}" class="form-stack">@csrf<input type="hidden" name="return_status" value="{{ $status }}"><input type="hidden" name="version" value="{{ \App\Support\AgentProfiles::version($profile) }}"><input type="hidden" name="action" value="approve">
                        <label class="checkbox-line"><input type="checkbox" name="registry_confirmed" value="1" required> Current registration, designation and brokerage verified</label>
                        <label class="checkbox-line"><input type="checkbox" name="email_confirmed" value="1" required> Independently confirmed business email and applicant authority</label>
                        <button class="button button-primary">{{ $profile->status === 'pending' ? 'Approve agent' : 'Confirm recheck' }}</button>
                    </form>
                @endif
                @foreach(match($profile->status) {'pending' => ['decline','revoke'], 'approved' => ['revoke'], 'revoked' => ['reopen'], default => []} as $action)
                    <form method="post" action="/admin/agent-profiles/{{ $profile->user_id }}" data-confirm-action="Confirm this agent review decision?">@csrf<input type="hidden" name="return_status" value="{{ $status }}"><input type="hidden" name="version" value="{{ \App\Support\AgentProfiles::version($profile) }}"><input type="hidden" name="action" value="{{ $action }}"><button class="button button-outline">{{ ucfirst($action) }}</button></form>
                @endforeach
            </section>
        @empty<p>No applications with this status.</p>@endforelse
        {{ $profiles->links() }}
    </div>
</x-layouts.admin>
