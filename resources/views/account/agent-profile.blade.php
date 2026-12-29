<x-layouts.site title="Real estate agent profile">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/properties') }}">My properties</a><h1>Real estate agent profile</h1></div></div>
                @if($profile)
            <section class="panel form-stack">
                <h2 id="agent-status" tabindex="-1" data-section-link-target>{{ $profile->status === 'withdrawn' ? 'Inactive' : ucfirst($profile->status) }}</h2>
                @if($profile->status === 'pending')<p>Your agent profile is pending approval.</p>@elseif($card)<p>{{ $card['name'] }} · {{ $card['brokerage'] }} · {{ $card['designation'] }}</p>@elseif($profile->status === 'approved')<p>Registration confirmation needs renewal before your agent profile can be shown.</p>@endif
                <p>Contact <a class="text-link" href="mailto:support@canadamb.ca">support@canadamb.ca</a> for status or questions.</p>
                @if($profile->status === 'approved')
                    <x-delete-confirmation :action="\App\Support\LocationScope::detailUrl('/account/agent-profile/withdraw')"
                        id="delete-agent-profile" item="agent profile" :version="\App\Support\AgentProfiles::version($profile)"/>
                @elseif($profile->status === 'pending')
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/agent-profile/withdraw') }}"
                        data-confirm-action="Cancel this application?">
                        @csrf
                        <input type="hidden" name="version" value="{{ \App\Support\AgentProfiles::version($profile) }}">
                        <button class="button button-outline">Cancel application</button>
                    </form>
                @endif
            </section>
        @endif
        @if(!$profile || $profile->status !== 'revoked')
            <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/agent-profile') }}">@csrf
                @if($profile)<input type="hidden" name="version" value="{{ old('version', \App\Support\AgentProfiles::version($profile)) }}">@endif
                <h2 id="agent-application" tabindex="-1" data-section-link-target>{{ $profile ? 'Update application' : 'Apply for an agent profile' }}</h2>
                @if($profile)<p>Submitting changes requires a new approval.</p>@endif
                <p class="field-note">Use your current Manitoba registration and brokerage details. Approval is independent of account email verification.</p>
                <label>Registered professional name<input name="registered_name" required maxlength="180" value="{{ old('registered_name', $profile->registered_name ?? '') }}"></label>
                <label>Brokerage name<input name="brokerage_name" required maxlength="180" value="{{ old('brokerage_name', $profile->brokerage_name ?? '') }}"></label>
                <label>Registration category<select name="designation" required><option value="">Choose category</option>@foreach(\App\Support\AgentProfiles::DESIGNATIONS as $key => $label)<option value="{{ $key }}" @selected(old('designation', $profile->designation ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
                <label>Manitoba registration reference<input name="registration_reference" required maxlength="120" value="{{ old('registration_reference', $profile->registration_reference ?? '') }}"></label>
                <label>Registration expiry<input type="date" name="registration_expires_on" required value="{{ old('registration_expires_on', $profile->registration_expires_on ?? '') }}"></label>
                <label>Business email<input type="email" name="business_email" required maxlength="254" value="{{ old('business_email', $profile->business_email ?? '') }}"></label>
                <label>Business telephone<input type="tel" name="business_phone" required maxlength="40" value="{{ old('business_phone', $profile->business_phone ?? '') }}"></label>
                <p class="field-note">Your business contact details are for verification. Your sign-in email will not change.</p>
                <button class="button button-primary">Submit application</button>
            </form>
        @endif
    </div>
</x-layouts.site>
