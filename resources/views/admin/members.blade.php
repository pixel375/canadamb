<x-layouts.admin title="Members">
    <div class="page-intro"><div><h1>Members</h1></div><a class="button button-outline" href="/admin">Moderation inbox</a></div>
    <x-saved-search-disclosure :filters="$filters" default-sort="newest">
    <form method="get" action="/admin/members" class="panel form-stack">
        <div class="form-grid">
            <label>Display name<input type="search" name="q" maxlength="100" value="{{ $filters['q'] ?? '' }}"></label>
            <label>Member reference<input type="number" name="reference" min="1" value="{{ $filters['reference'] ?? '' }}"></label>
            <label>Role<select name="role"><option value="">All roles</option>@foreach($roles as $key => $label)<option value="{{ $key }}" @selected(($filters['role'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label>Verification<select name="verification"><option value="">All accounts</option><option value="verified" @selected(($filters['verification'] ?? '') === 'verified')>Verified</option><option value="unverified" @selected(($filters['verification'] ?? '') === 'unverified')>Unverified</option></select></label>
            @if($signupLocationsEnabled)
                <x-community-id-filter :places="$signupChoices" :selected="$filters['signup_location'] ?? null" field="signup_location" label="Signup community" empty-label="All communities"/>
            @endif
            <label>Sort by<select name="sort">@foreach(['newest' => 'Newest', 'oldest' => 'Oldest', 'name' => 'Display name'] as $key => $label)<option value="{{ $key }}" @selected(($filters['sort'] ?? 'newest') === $key)>{{ $label }}</option>@endforeach</select></label>
        </div>
        <div class="inline-actions"><button class="button button-primary">Filter members</button><a class="text-link" href="/admin/members">Reset</a></div>
    </form>
    </x-saved-search-disclosure>
    <section class="panel form-stack mt-4" aria-label="Member search results">
        <h2>{{ number_format($members->total()) }} matching accounts</h2>
        @forelse($members as $member)
            <article class="item-row">
                @php
                    $restriction = $restrictions->get($member->id);
                    $ip = $memberIps->get($member->id);
                    $shared = $ip && ($sharedIps->contains($ip->registered_ip) || $sharedIps->contains($ip->last_ip));
                    $memberActions = $restrictionsEnabled && $member->role === 'member' ? \App\Support\ReportActions::memberOptions($member, true) : [];
                @endphp
                <div><h3><a class="text-link" href="/users/{{ $member->id }}">{{ $member->name }}</a> <small>#{{ $member->id }}</small> @if($shared)<span class="admin-shared-ip" title="Another account has the same registration or recent IP. This can be a shared network.">Shared IP</span>@endif</h3>
                    <p>{{ $roles[$member->role] ?? 'Other role' }} · {{ $member->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}@if($restriction && $restriction->status !== 'active') · {{ ucfirst($restriction->status) }}@endif</p>
                    <p class="field-note">Registered {{ $member->created_at?->timezone('America/Winnipeg')->format('M j, Y') ?? 'Unknown' }}@if($signupLocationsEnabled && $signupNames->has($member->id)) · Signup community: {{ $signupNames->get($member->id) }}@endif</p>
                    <p class="field-note admin-member-ip">Registered IP: {{ $ip->registered_ip ?? 'Not recorded' }}<br>Last used IP: {{ $ip->last_ip ?? 'Not recorded' }}</p>
                </div>
                @if($memberActions)
                    <form method="post" action="/admin/members/{{ $member->id }}/moderate" class="form-stack admin-members-actions">@csrf
                        <input type="hidden" name="access_version" value="{{ \App\Support\ReportActions::accessVersion($member) }}">
                        <input type="hidden" name="warning_version" value="{{ \App\Support\AccountRestrictions::warningVersion($member->id) }}">
                        <label>Action<select name="member_action" required><option value="">Choose action</option>@foreach($memberActions as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                        <label>Reason<select name="reason">@foreach(['review'=>'Policy concern','spam'=>'Spam','abuse'=>'Abuse','fraud'=>'Fraud','security'=>'Security'] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                        <label>Confirm with your password<input type="password" name="current_password" autocomplete="current-password" maxlength="72" required></label>
                        <div><button class="button button-primary">Apply action</button></div>
                    </form>
                @endif
                <div class="inline-actions admin-members-links">
                    @if($reportsEnabled)<a class="text-link" href="/admin/content-reports?type=profile&amp;target_reference={{ $member->id }}">Profile reports</a>@endif
                    @if($localModerationEnabled && $member->role === 'member')<a class="text-link" href="/admin/members?reference={{ $member->id }}&amp;assignment=1">Moderator role</a>@endif
                </div>
                @if($localModerationEnabled && $member->role === 'member' && request()->boolean('assignment') && (int) ($filters['reference'] ?? 0) === $member->id)
                    @php
                        $assignment = $localAssignments->get($member->id);
                    @endphp
                    <form method="post" action="/admin/members/{{ $member->id }}/local-moderator" class="form-stack">@csrf
                        <h4>Moderator role</h4>
                        <input type="hidden" name="version" value="{{ \App\Support\LocalModeration::version($member->id, $assignment) }}">
                        <label>Community<select name="location_id"><option value="">No assignment</option>@foreach($localChoices as $place)<option value="{{ $place->id }}" @selected(($assignment->location_id ?? null) == $place->id)>{{ $place->name }}</option>@endforeach</select></label>
                        <x-password-field name="current_password" label="Current password" autocomplete="current-password" :field-id="'local-moderator-password-'.$member->id"/>
                        <label class="checkbox"><input type="checkbox" name="confirm_change" value="1" required> Confirm assignment</label><button class="button button-outline">Save assignment</button>
                    </form>
                @endif
            </article>
        @empty
            <p>No members match these filters.</p>
        @endforelse
        {{ $members->links() }}
    </section>
</x-layouts.admin>
