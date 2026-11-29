<x-layouts.admin title="Members">
    <div class="page-intro"><div><p class="section-label">Manitoba network</p><h1>Members</h1><p>Find an account by display name or exact member reference. The directory is read-only; it does not expose email addresses, credentials or private conversations.</p></div><a class="button button-outline" href="/admin">Network overview</a></div>
    <form method="get" action="/admin/members" class="panel form-stack">
        <div class="form-grid">
            <label>Display name<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
            <label>Member reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            <label>Role<select name="role"><option value="">All roles</option>@foreach($roles as $key => $label)<option value="{{ $key }}" @selected(($filters['role'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Verification<select name="verification"><option value="">All accounts</option><option value="verified" @selected(($filters['verification'] ?? '') === 'verified')>Verified</option><option value="unverified" @selected(($filters['verification'] ?? '') === 'unverified')>Unverified</option></select></label>
            @if($signupLocationsEnabled)
                <label>Signup community<select name="signup_location"><option value="">All communities</option>@foreach($signupChoices as $place)<option value="{{ $place->id }}" @selected((int) ($filters['signup_location'] ?? 0) === $place->id)>{{ $place->name }}</option>@endforeach</select></label>
            @endif
            <label>Sort by<select name="sort">@foreach(['newest' => 'Newest', 'oldest' => 'Oldest', 'name' => 'Display name'] as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>@endforeach</select></label>
        </div>
        <div class="inline-actions"><button class="button button-primary">Filter members</button><a class="text-link" href="/admin/members">Reset</a></div>
    </form>
    <section class="panel form-stack mt-4" aria-label="Member search results">
        <h2>{{ number_format($members->total()) }} matching accounts</h2>
        @forelse($members as $member)
            <article class="item-row">
                <div><h3>{{ $member->name }} <small>#{{ $member->id }}</small></h3><p>{{ $roles[$member->role] ?? 'Other role' }} · {{ $member->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}</p><p class="field-note">Registered {{ $member->created_at?->timezone('America/Winnipeg')->format('M j, Y') ?? 'Unknown' }}</p>
                    @if($signupLocationsEnabled)<p class="field-note">Signup community: {{ $signupNames->get($member->id, 'Not recorded or unavailable') }}</p>@endif
                </div>
                <div class="inline-actions"><a class="text-link" href="/users/{{ $member->id }}">Public profile</a><a class="text-link" href="/admin/audit?actor_id={{ $member->id }}">Audit activity</a>@if($reportsEnabled)<a class="text-link" href="/admin/content-reports?type=profile&amp;target_reference={{ $member->id }}">Profile reports</a>@endif</div>
            </article>
        @empty
            <p>No members match these filters.</p>
        @endforelse
        {{ $members->links() }}
    </section>
</x-layouts.admin>
