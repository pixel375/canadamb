<x-layouts.site :title="$item->name.' team'">
    <div class="container page-shell listing-editor">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id) }}">Business dashboard</a><h1>{{ $item->name }} team</h1></div></div>
        <x-business-management-navigation :business="$item" current="team"/>
        <x-section-links label="Team management sections" :links="array_filter(['team-members' => 'Team members', 'team-permissions' => 'Role permissions', 'team-requests' => ($accessEnabled ? 'Invitations and transfers' : null), 'team-grant' => (!$accessEnabled && \App\Support\BusinessAccess::legacyGrantAllowed() && $isOwner && $item->status === 'active' ? 'Add member' : null)])"/>
        <section class="panel form-stack"><h2 id="team-members" tabindex="-1" data-section-link-target>Team members ({{ $members->count() }})</h2>
            @foreach($members as $member)
                <article class="item-row business-team-row"><div><strong>{{ $member->name }}</strong>
                    <p><span class="member-listing-status">{{ ucfirst($member->pivot->role) }}</span> @if($member->id === auth()->id()) · You @endif</p></div>
                @if($isOwner && $item->status === 'active' && in_array($member->pivot->role, ['manager','editor'], true))
                    <details><summary>Manage access</summary><form class="form-stack mt-2" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/team/'.$member->id) }}">@csrf @method('PUT')<input type="hidden" name="expected_role" value="{{ $member->pivot->role }}"><label>Role<select name="role"><option value="manager" @selected($member->pivot->role === 'manager')>Manager</option><option value="editor" @selected($member->pivot->role === 'editor')>Editor</option></select></label><button class="button button-outline">Save role</button></form>
                    <form class="form-stack mt-3" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/team/'.$member->id) }}">@csrf @method('DELETE')<input type="hidden" name="expected_role" value="{{ $member->pivot->role }}"><p class="field-note">Removal immediately revokes business access.</p><button class="button button-outline">Confirm remove member</button></form></details>
                @endif
                @if($member->id === auth()->id() && in_array($member->pivot->role, ['manager', 'editor'], true))
                    <details><summary>Leave business team</summary>
                        <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/team/leave') }}" class="form-stack mt-2">@csrf
                            <input type="hidden" name="expected_role" value="{{ $member->pivot->role }}">
                            <p class="field-note">Leaving revokes your management access. Existing authored records and conversations are not deleted or reassigned.</p>
                            <label class="checkbox-line"><input type="checkbox" name="confirm_leave" value="1" required> Confirm leaving this team</label>
                            <button class="button button-outline">Leave team</button>
                        </form>
                    </details>
                @endif
                </article>
            @endforeach
        </section>
        <section class="panel form-stack"><h2 id="team-permissions" tabindex="-1" data-section-link-target>Permissions</h2><dl class="job-detail-facts"><div><dt>Owner</dt><dd>Manage team, profile, updates and jobs.</dd></div><div><dt>Manager</dt><dd>Manage profile, updates and jobs.</dd></div><div><dt>Editor</dt><dd>Manage profile and updates only.</dd></div></dl><p class="field-note">Ownership changes and disputes require independent review. Owners cannot be removed or demoted here.</p><a class="text-link" href="/contact?topic=business">Contact about ownership</a></section>
        @if($accessEnabled)
            <section class="panel form-stack"><h2 id="team-requests" tabindex="-1" data-section-link-target>Access requests</h2><div class="inline-actions">
                <a class="button button-outline" href="{{ \App\Support\LocationScope::detailUrl('/account/business-access', ['business' => $item->id, 'status' => 'open']) }}">Open requests ({{ $openRequests }})</a>
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/business-access', ['business' => $item->id]) }}">Request history</a>
                <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/business-access') }}">All invitations and transfers</a>
            </div>
                @if($isOwner && $item->status === 'active')
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/access-requests') }}" class="form-stack">@csrf
                        <label>Verified account email<input name="email" type="email" maxlength="254" required autocomplete="off" value="{{ old('email') }}"></label>
                        <label>Request type<select name="kind"><option value="editor" @selected(old('kind') === 'editor')>Invite editor</option><option value="manager" @selected(old('kind') === 'manager')>Invite manager</option><option value="transfer" @selected(old('kind') === 'transfer')>Transfer ownership</option></select></label>
                        <p class="field-note">Requests expire in seven days and must be accepted in the recipient's account. No email is sent. Ownership transfers require independent review and remove your membership on approval.</p>
                        <x-password-field name="current_password" label="Current password" autocomplete="current-password" :maximum="72" field-id="business-team-password"/>
                        <button class="button button-primary">Send access request</button>
                    </form>
                @endif
            </section>
        @elseif(\App\Support\BusinessAccess::legacyGrantAllowed() && $isOwner && $item->status === 'active')
            <section class="panel form-stack"><h2 id="team-grant" tabindex="-1" data-section-link-target>Add a team member</h2><p>Grant access to an existing verified CanadaMB account. Confirm the account holder agrees before granting access. No invitation email is sent.</p>
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/businesses/'.$item->id.'/team') }}" class="form-stack">@csrf
                    <label>Account email<input name="email" type="email" maxlength="254" required autocomplete="off"></label>
                    <label>Role<select name="role"><option value="editor">Editor</option><option value="manager">Manager</option></select></label>
                    <label class="checkbox"><input name="consent" type="checkbox" value="1" required> I have confirmed this account holder agrees to the role.</label>
                    <button class="button button-primary">Grant access</button>
                </form>
                <p class="field-note">Maximum 20 team members, including the owner.</p>
            </section>
        @elseif($isOwner && $item->status === 'active')
            <p class="notice">New team invitations are temporarily unavailable. Existing team management remains available; access cannot be granted without the recipient accepting.</p>
        @endif
    </div>
</x-layouts.site>
