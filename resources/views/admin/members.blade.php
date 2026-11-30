<x-layouts.admin title="Members">
    <div class="page-intro"><div><p class="section-label">Manitoba network</p><h1>Members</h1><p>Find an account by display name or exact member reference. Email addresses, credentials and private conversations are not displayed.</p></div><a class="button button-outline" href="/admin">Network overview</a></div>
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
                <div class="inline-actions"><a class="text-link" href="/users/{{ $member->id }}">Public profile</a><a class="text-link" href="/admin/audit?actor_id={{ $member->id }}">Audit activity</a>@can('manage-theme')<a class="text-link" href="/admin/audit?member_id={{ $member->id }}">Moderation history</a>@endcan @if($reportsEnabled)<a class="text-link" href="/admin/content-reports?type=profile&amp;target_reference={{ $member->id }}">Profile reports</a>@endif</div>
                @if($localModerationEnabled && $member->role === 'member')
                    @php($assignment = $localAssignments->get($member->id))
                    <details class="form-stack"><summary>Community moderator assignment</summary>
                        <form method="post" action="/admin/members/{{ $member->id }}/local-moderator" class="form-stack">@csrf
                            <input type="hidden" name="version" value="{{ \App\Support\LocalModeration::version($member->id, $assignment) }}">
                            <label>Community<select name="location_id"><option value="">No assignment</option>@foreach($localChoices as $place)<option value="{{ $place->id }}" @selected(($assignment->location_id ?? null) == $place->id)>{{ $place->name }}</option>@endforeach</select></label>
                            <p class="field-note">Grants only discussion, reply and event moderation in one community. No network settings, private reports or account controls.</p>
                            <x-password-field name="current_password" label="Current password" autocomplete="current-password" :field-id="'local-moderator-password-'.$member->id"/>
                            <label class="checkbox"><input type="checkbox" name="confirm_change" value="1" required> Confirm assignment</label><button class="button button-outline">Save assignment</button>
                        </form>
                    </details>
                @endif
                @if($warningsEnabled && $member->role === 'member' && ($restrictions->get($member->id)->status ?? 'active') === 'active')
                    <details class="form-stack"><summary>Issue member warning</summary>
                        <form method="post" action="/admin/members/{{ $member->id }}/warning" class="form-stack">@csrf
                            <input type="hidden" name="version" value="{{ \App\Support\AccountRestrictions::warningVersion($member->id) }}">
                            <label>Reason<select name="reason">@foreach(['spam'=>'Spam','abuse'=>'Abuse','fraud'=>'Fraud','security'=>'Security','review'=>'Other policy concern'] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                            <p class="field-note">Records an audited warning and sends a generic private in-site notice; does not suspend access.</p>
                            <x-password-field name="current_password" label="Current password" autocomplete="current-password" :field-id="'warning-password-'.$member->id"/>
                            <label class="checkbox"><input type="checkbox" name="confirm_change" value="1" required> Confirm warning</label><button class="button button-outline">Issue warning</button>
                        </form>
                    </details>
                @endif
                @if($restrictionsEnabled && $member->role === 'member')
                    @php($restriction = $restrictions->get($member->id))
                    <details class="form-stack"><summary>Account access · {{ ucfirst($restriction->status ?? 'active') }}</summary>
                        <form method="post" action="/admin/members/{{ $member->id }}/access" class="form-stack mt-2">@csrf
                            <input type="hidden" name="version" value="{{ \App\Support\AccountRestrictions::version($restriction, (int) $member->session_version) }}">
                            <label>Access<select name="status"><option value="active" @selected(($restriction->status ?? 'active') === 'active')>Active</option><option value="suspended" @selected(($restriction->status ?? '') === 'suspended')>Suspended</option><option value="banned" @selected(($restriction->status ?? '') === 'banned')>Banned</option></select></label>
                            <label>Reason<select name="reason">@foreach(['spam' => 'Spam', 'abuse' => 'Abuse', 'fraud' => 'Fraud', 'security' => 'Security', 'review' => 'Review'] as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                            <p class="field-note">Suspension and bans block sign-in on all communities and revoke any local moderation assignment. Restoring access does not restore that assignment. Existing public posts remain until separately moderated.</p>
                            <x-password-field name="current_password" label="Current password" autocomplete="current-password" :field-id="'member-access-password-'.$member->id"/>
                            <label class="checkbox"><input type="checkbox" name="confirm_change" value="1" required> Confirm account access change</label>
                            <button class="button button-outline">Save access</button>
                        </form>
                    </details>
                @endif
            </article>
        @empty
            <p>No members match these filters.</p>
        @endforelse
        {{ $members->links() }}
    </section>
</x-layouts.admin>
