<x-layouts.site title="My settings">
    <div class="container page-shell narrow compact-account-settings">
        <div class="page-intro"><div><a class="text-link" href="/account/profile">My account</a><h1>My settings</h1></div></div>
        <form class="panel form-stack" method="post" action="/account/settings">
            @csrf
            <input type="hidden" name="version" value="{{ old('version', $member->profileVersion()) }}">
            <h2>Public display name</h2>
            <label>Name<input name="name" value="{{ old('name', $member->name) }}" maxlength="80" autocomplete="name" required></label>
            
            @error('version')<p role="alert">{{ $message }} <a href="/account/settings">Reload settings</a></p>@enderror
            <div><button class="button button-primary">Save changes</button></div>
        </form>
        <section class="panel form-stack" aria-labelledby="device-preferences-heading">
            <h2 id="device-preferences-heading">Device preferences</h2>
            <div class="device-community-setting">
                <?php $settingsSite = request()->attributes->get("site"); $savedCommunity = \App\Support\LocationScope::preferred($settingsSite, request()->cookie(\App\Support\LocationScope::PREFERENCE_COOKIE)); ?>
                <strong>Preferred community</strong>
                <p>{{ $settingsSite->isNetwork() ? ($savedCommunity?->name ?? "All Manitoba") : $settingsSite->location?->name }}</p>
                <a class="text-link" href="{{ $settingsSite->isNetwork() ? '/communities' : \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/communities') }}">Change community <x-icon name="arrow" size="16"/></a>
            </div>
            <label>Appearance
                <select id="theme-choice-settings">
                    <option value="system">Match system</option>
                    <option value="light">Light</option>
                    <option value="dark">Dark</option>
                </select>
            </label>
            <label class="checkbox"><input type="checkbox" id="activity-refresh-setting" checked> Update unread counts automatically</label>
            <p class="field-note">Applies to this browser.</p>
            <p class="field-note" id="device-preference-status" role="status" aria-live="polite"></p>
        </section>
        <div class="panel form-stack">
            <h2>Account and privacy</h2>
            <div><strong>Email verification</strong><p>{{ $member->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</p>@unless($member->hasVerifiedEmail())<a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/email/verify') }}">Complete email verification</a>@endunless</div>
            <div><strong>Email address</strong><p>{{ $member->email }} (visible only to you)</p></div>
            @if(\App\Support\SignupLocations::enabled())
                @php($signupCommunity = \App\Support\SignupLocations::publicName($member->id))
                <div><strong>Signup community</strong><p>{{ $signupCommunity ?? ($pendingCommunity ? 'Pending community confirmation' : 'Not recorded') }}</p>@if($signupCommunity)<a class="text-link" href="{{ \App\Support\PrivacyRequests::enabled() ? '/account/privacy-requests' : '/contact?topic=privacy' }}">Request a privacy review</a>@endif</div>
            @endif
            @if($pendingCommunity)
                <div><strong>Requested signup community (private)</strong><p>{{ $pendingCommunity->name }}</p>
                    @if($pendingCommunity->status === 'pending')
                        <p class="field-note">Awaiting review.</p>
                    @elseif($pendingCommunity->status === 'approved' && $pendingCommunity->selectable && $pendingCommunity->province === 'MB')
                        <p>Approved: {{ $pendingCommunity->approved_name }}</p>
                    @else
                        <p>Unavailable. @if($pendingCommunity->status !== 'rejected')Contact support.@endif</p>
                    @endif
                    @if($member->hasVerifiedEmail() && \App\Support\SignupLocations::otherRuralEnabled() && in_array($pendingCommunity->status, ['approved', 'rejected'], true))
                        @if(!$settingsSite->isNetwork())
                            <a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/account/settings') }}">Confirm on CanadaMB.ca</a>
                        @elseif($pendingCommunity->status === 'rejected' || ($pendingCommunity->selectable && $pendingCommunity->province === 'MB'))
                            <form method="post" action="/account/settings/signup-community" class="form-stack">@csrf
                                @if($pendingCommunity->status === 'approved')
                                    <input type="hidden" name="location_id" value="{{ $pendingCommunity->location_id }}">
                                @else
                                    <label>Choose a Manitoba community<select name="location_id" required><option value="">Choose community</option>@foreach(\App\Support\SignupLocations::choices() as $choice)<option value="{{ $choice->id }}">{{ $choice->name }}</option>@endforeach</select></label>
                                @endif
                                <label class="checkbox-line"><input type="checkbox" name="location_public" value="1" required> Show this community on my public profile</label>
                                <button class="button button-primary">Confirm community</button>
                            </form>
                        @endif
                    @endif
                </div>
            @endif

            <a class="text-link" href="/account/profile">View my public profile</a>
            <a class="text-link" href="/account/notifications">Notifications</a>
            <a class="text-link" href="/account/data-export">Download my data</a>
            @if(\App\Support\PrivacyRequests::enabled())<a class="text-link" href="/account/privacy-requests">Request account deletion or data review</a>@endif
        </div>
        @if($member->hasVerifiedEmail() && \App\Support\DirectMessaging::enabled())
            @php($directPreferences = \App\Support\DirectMessaging::preferences($member->id))
            <section id="direct-messaging-preferences" class="panel form-stack" aria-labelledby="direct-messaging-heading">
                <h2 id="direct-messaging-heading">Direct messaging preferences</h2>
                <p>Choose who can message you directly. Existing conversations stay available.</p>
                <form method="post" action="/account/messages/preferences" class="form-stack">@csrf
                    <input type="hidden" name="version" value="{{ \App\Support\DirectMessaging::version($directPreferences) }}">
                    @error('version')<p role="alert">{{ $message }} <a href="/account/settings">Reload settings</a></p>@enderror
                    <label>Direct member messages<select name="member_messages"><option value="0" @selected(!$directPreferences['member_messages'])>Do not accept</option><option value="1" @selected($directPreferences['member_messages'])>Accept</option></select></label>
                    <label>Official administrator messages<select name="official_messages"><option value="0" @selected(!$directPreferences['official_messages'])>Do not accept</option><option value="1" @selected($directPreferences['official_messages'])>Accept</option></select></label>
                    <button class="button button-primary">Save messaging preferences</button>
                </form>
                <p class="field-note">Applies across CanadaMB communities. Listing and job inquiries are separate.</p>
            </section>
        @endif
        <section class="panel form-stack" aria-labelledby="account-security-heading">
            <h2 id="account-security-heading">Account security</h2>
            @if($member->hasVerifiedEmail())<a class="text-link" href="/account/blocked-members">Manage blocked members</a><a class="text-link" href="/account/listing-reports">My listing reports</a>@if(\App\Support\ContentReports::enabled())<a class="text-link" href="/account/content-reports">My content reports</a>@endif @endif
            <details @if($errors->has('current_password') || $errors->has('password')) open @endif>
                <summary>Change password</summary>
                <form method="post" action="/account/settings/password" class="form-stack mt-3">@csrf
                    <p class="field-note">Changing your password signs you out on every device and community website, including this one.</p>
                    <x-password-field name="current_password" label="Current password" autocomplete="current-password"/>
                    <x-password-field name="password" label="New password" autocomplete="new-password" :minimum="8" described-by="account-password-rules"/>
                    <small id="account-password-rules" class="field-note">At least 8 characters, including a letter and a number. Maximum 72 bytes.</small>
                    <x-password-field name="password_confirmation" label="Confirm new password" autocomplete="new-password" :minimum="8"/>
                    <button class="button button-primary">Change password and sign out</button>
                </form>
            </details>
            <details><summary>Sign out everywhere</summary><form method="post" action="/account/logout">@csrf<button class="button button-outline">Confirm sign out everywhere</button></form></details>
        </section>
    </div>
</x-layouts.site>
