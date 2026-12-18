<x-layouts.site title="My settings">
    <div class="container page-shell narrow compact-account-settings">
        <div class="page-intro"><div><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">My account</a><h1>My settings</h1></div></div>
        <x-section-links label="Settings sections" :links="array_filter([
            'display-name-heading' => 'Display name',
            'email-notifications-heading' => $emailPreferences !== null ? 'Email notifications' : null,
            'profile-picture' => ($avatarEnabled || $avatar?->image_path) ? 'Profile picture' : null,
            'public-profile-heading' => $profilePreferences !== null ? 'Public profile' : null,
            'weather-location-heading' => 'Weather',
            'device-preferences-heading' => 'Device',
            'account-privacy-heading' => 'Account and privacy',
            'direct-messaging-preferences' => ($member->hasVerifiedEmail() && \App\Support\DirectMessaging::enabled()) ? 'Messaging' : null,
            'account-security-heading' => 'Security',
        ])"/>
        <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">
            @csrf
            <input type="hidden" name="version" value="{{ old('version', $member->profileVersion()) }}">
            <h2 id="display-name-heading" tabindex="-1" class="section-link-target">Public display name</h2>
            <label>Name<input name="name" value="{{ old('name', $member->name) }}" maxlength="80" autocomplete="name" required></label>
            
            @error('version')<p role="alert">{{ $message }} <a href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Reload settings</a></p>@enderror
            <div><button class="button button-primary">Save changes</button></div>
        </form>
        @if($emailPreferences !== null)
            <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/email-preferences') }}">@csrf
                <h2 id="email-notifications-heading" tabindex="-1" class="section-link-target">Email notifications</h2>
                <input type="hidden" name="email_version" value="{{ \App\Support\MemberEmailPreferences::version($emailPreferences) }}">
                <label>Messages<select name="messages"><option value="1" @selected($emailPreferences['messages'])>On</option><option value="0" @selected(!$emailPreferences['messages'])>Off</option></select></label>
                <label>Notifications<select name="notifications"><option value="1" @selected($emailPreferences['notifications'])>On</option><option value="0" @selected(!$emailPreferences['notifications'])>Off</option></select></label>
                <button class="button button-primary">Save email preferences</button>
            </form>
        @endif
        @if($avatarEnabled || $avatar?->image_path)
            <section class="panel form-stack" id="profile-picture" tabindex="-1" data-section-link-target>
                <h2>Profile picture</h2>
                <span class="member-profile-avatar">@if(\App\Support\MemberAvatars::visible($member))<img src="/users/{{ $member->id }}/avatar" alt="Current profile picture" width="68" height="68">@else<x-icon name="person" size="30"/>@endif</span>
                @if($avatarEnabled && $member->hasVerifiedEmail() && !\App\Support\AccountRestrictions::blocked($member->id))
                    <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/avatar') }}" enctype="multipart/form-data">@csrf
                        <input type="hidden" name="avatar_version" value="{{ \App\Support\MemberAvatars::version($avatar) }}">
                        <label>Choose picture<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-avatar-photo required></label>
                        <div class="avatar-upload-selection" data-avatar-selection hidden>
                            <img class="avatar-upload-preview" data-avatar-preview alt="Selected profile picture preview" width="96" height="96" hidden>
                            <button type="button" class="button button-outline" data-avatar-clear>Clear selection</button>
                        </div>
                        <p class="field-note" data-avatar-feedback role="status" aria-live="polite"></p>
                        <p class="field-note">JPEG, PNG or WebP, up to 5 MB. Your picture is public after saving.</p>
                        @error('photo')<p role="alert">{{ $message }}</p>@enderror
                        <button class="button button-primary">Update picture</button>
                    </form>
                @endif
                @if($avatar?->image_path)
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/avatar/remove') }}" data-confirm-action="Remove your profile picture?">@csrf
                        <input type="hidden" name="avatar_version" value="{{ \App\Support\MemberAvatars::version($avatar) }}">
                        <button class="button button-outline">Remove picture</button>
                    </form>
                @endif
            </section>
        @endif
        @if($profilePreferences !== null)
            <form class="panel form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/public-profile') }}">@csrf
                <h2 id="public-profile-heading" tabindex="-1" class="section-link-target">Public profile</h2>
                <input type="hidden" name="profile_version" value="{{ old('profile_version', \App\Support\MemberProfiles::version($profilePreferences)) }}">
                <label>About me (optional)<textarea name="biography" maxlength="500" rows="3" data-character-count>{{ old('biography', $profilePreferences['biography']) }}</textarea><small class="field-note" data-character-feedback></small></label>
                <h3>Activity visibility</h3>
                <p class="field-note">Hide all activity overrides the individual activity choices below. Your individual choices can still be saved for later.</p>
                <label class="checkbox-line"><input type="checkbox" name="hide_all" value="1" @checked(old('profile_version') ? old('hide_all') : $profilePreferences['hide_all'])> Hide all activity from my profile</label>
                @foreach(['marketplace' => 'Marketplace listings', 'discussions' => 'Discussion posts', 'businesses' => 'Verified business profiles', 'active_properties' => 'Available properties', 'sold_properties' => 'Sold properties'] as $key => $label)
                    <label class="checkbox-line"><input type="checkbox" name="{{ $key }}" value="1" @checked(old('profile_version') ? old($key) : $profilePreferences[$key])> Show {{ $label }}</label>
                @endforeach
                <p class="field-note">Hiding activity here does not remove it from the original website section.</p>
                @error('profile_version')<p role="alert">{{ $message }}</p>@enderror
                <button class="button button-primary">Save public profile</button>
            </form>
        @endif
        @php($weatherSite = request()->attributes->get('site'))
        <section class="panel form-stack" aria-labelledby="weather-location-heading">
            <h2 id="weather-location-heading" tabindex="-1" class="section-link-target">Weather location</h2>
            @if(!$weatherSite->isNetwork())
                <p>Weather on this site is fixed to {{ $weatherSite->location?->name ?? 'the local community' }}.</p>
            @elseif(\App\Support\MemberWeather::available() && \App\Support\LocalWeather::configured(app(\App\Support\NetworkSettings::class)->forSite($weatherSite)))
                @php($weatherPreference = \App\Support\MemberWeather::preference($member->id))
                @php($weatherOffer = session(\App\Http\Controllers\WeatherPreferencesController::MATCHES))
                @php($accountWeatherCommunity = \App\Support\MemberWeather::accountCommunity($member->id))
                <p><strong>{{ $weatherPreference?->place_name ?? $accountWeatherCommunity?->name ?? 'Winnipeg' }}</strong> <span class="field-note">({{ $weatherPreference ? 'Custom weather location' : ($accountWeatherCommunity ? 'Account community' : 'Default location') }})</span></p>
                <a class="text-link" href="/local-weather/account/forecast">View forecast</a>
                <p class="field-note">Separate from your browsing community. CanadaMB doesn’t use your device location or IP address.</p>
                <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/weather-location/search') }}">@csrf
                    <label>Manitoba community <input name="community" maxlength="80" value="{{ is_string(old('community')) ? old('community') : '' }}" required></label>
                    @if(session('errors')?->has('community'))<p role="alert">{{ session('errors')->first('community') }}</p>@endif
                    <button class="button button-outline">Find community</button>
                </form>
                @if(is_array($weatherOffer) && ($weatherOffer['member'] ?? null) === $member->id && ($weatherOffer['expires'] ?? 0) >= now()->timestamp)
                    <form class="form-stack" method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/weather-location') }}">@csrf
                        <input type="hidden" name="action" value="save">
                        <label>Verified Manitoba results
                            <select name="provider_id" required>
                                <option value="">Choose a community</option>
                                @foreach($weatherOffer['places'] as $result)
                                    <option value="{{ $result['provider_id'] }}" @selected(old('provider_id') === (string) $result['provider_id'] || old('provider_id') === $result['provider_id'])>{{ $result['place_name'] }}, Manitoba ({{ round($result['latitude'], 2) }}°, {{ round($result['longitude'], 2) }}°)</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="button button-primary">Save weather location</button>
                    </form>
                @endif
                @if(session('errors')?->has('provider_id'))<p role="alert">{{ session('errors')->first('provider_id') }}</p>@endif
                @if($weatherPreference)
                    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/weather-location') }}">@csrf
                        <input type="hidden" name="action" value="reset">
                        <button class="button button-outline">{{ $accountWeatherCommunity ? 'Use my account community' : 'Use Winnipeg default' }}</button>
                    </form>
                @endif
            @else
                <p>Weather location settings are unavailable right now.</p>
            @endif
        </section>

        <section class="panel form-stack" aria-labelledby="device-preferences-heading">
            <h2 id="device-preferences-heading" tabindex="-1" class="section-link-target">Device preferences</h2>
            <div class="device-community-setting">
                <?php $settingsSite = request()->attributes->get("site"); $savedCommunity = \App\Support\LocationScope::preferred($settingsSite, request()->cookie(\App\Support\LocationScope::PREFERENCE_COOKIE)); ?>
                <strong>Browsing community</strong>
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
            <h2 id="account-privacy-heading" tabindex="-1" class="section-link-target">Account and privacy</h2>
            <div><strong>Email verification</strong><p>{{ $member->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</p>@unless($member->hasVerifiedEmail())<a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/email/verify') }}">Complete email verification</a>@endunless</div>
            <div><strong>Email address</strong><p>{{ $member->email }} (visible only to you)</p></div>
            @if(\App\Support\SignupLocations::enabled())
                @php($signupCommunity = \App\Support\SignupLocations::publicName($member->id))
                <div><strong>Signup community</strong><p>{{ $signupCommunity ?? ($pendingCommunity ? 'Not yet set' : 'Not recorded') }}</p>@if($signupCommunity)<a class="text-link" href="{{ \App\Support\PrivacyRequests::enabled() ? \App\Support\LocationScope::detailUrl('/account/privacy-requests') : '/contact?topic=privacy' }}">Request a privacy review</a>@endif</div>
            @endif
            @if($pendingCommunity)
                <div><strong>Signup community</strong>
                    @if(\App\Support\SignupLocations::otherRuralEnabled())
                        @if(!$settingsSite->isNetwork())
                            <a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/account/settings') }}">Set community on CanadaMB.ca</a>
                        @elseif($member->hasVerifiedEmail())
                            <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/signup-community') }}" class="form-stack" data-other-rural-form>@csrf
                                <label>Location<select name="location_id" required><option value="">Choose community</option>@foreach(\App\Support\SignupLocations::choices() as $choice)<option value="{{ $choice->id }}" @selected((string) old('location_id', 'other-rural') === (string) $choice->id)>{{ $choice->name }}</option>@endforeach<option value="other-rural" @selected(old('location_id', 'other-rural') === 'other-rural')>Other / Custom</option></select></label>
                                <div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ old('custom_community', $pendingCommunity->name) }}" autocomplete="off"></label></div>
                                <label class="checkbox-line"><input type="checkbox" name="location_public" value="1" required> Show this community on my public profile</label>
                                <button class="button button-primary">Set community</button>
                            </form>
                        @endif
                    @endif
                </div>
            @endif

            <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/profile') }}">View my public profile</a>
            <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/notifications') }}">Notifications</a>
            <a class="text-link" href="/privacy-overview">Account privacy overview</a>
            <a class="text-link" href="/account/terms">Terms of Service agreement</a>
            <a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/data-export') }}">Download my data</a>
            @if(\App\Support\PrivacyRequests::enabled())<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/privacy-requests') }}">Request account deletion or data review</a>@endif
        </div>
        @if($member->hasVerifiedEmail() && \App\Support\DirectMessaging::enabled())
            @php($directPreferences = \App\Support\DirectMessaging::preferences($member->id))
            <section id="direct-messaging-preferences" tabindex="-1" data-section-link-target class="panel form-stack" aria-labelledby="direct-messaging-heading">
                <h2 id="direct-messaging-heading">Direct messaging preferences</h2>
                <p>Choose who can message you directly. Existing conversations stay available.</p>
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/messages/preferences') }}" class="form-stack">@csrf
                    <input type="hidden" name="version" value="{{ \App\Support\DirectMessaging::version($directPreferences) }}">
                    @error('version')<p role="alert">{{ $message }} <a href="{{ \App\Support\LocationScope::detailUrl('/account/settings') }}">Reload settings</a></p>@enderror
                    <label>Direct member messages<select name="member_messages"><option value="0" @selected(!$directPreferences['member_messages'])>Do not accept</option><option value="1" @selected($directPreferences['member_messages'])>Accept</option></select></label>
                    <label>Official administrator messages<select name="official_messages"><option value="0" @selected(!$directPreferences['official_messages'])>Do not accept</option><option value="1" @selected($directPreferences['official_messages'])>Accept</option></select></label>
                    <button class="button button-primary">Save messaging preferences</button>
                </form>
                <p class="field-note">Applies across CanadaMB communities. Direct member messages include real estate inquiries. Marketplace, business and job inquiries are separate.</p>
            </section>
        @endif
        <section class="panel form-stack" aria-labelledby="account-security-heading">
            <h2 id="account-security-heading" tabindex="-1" class="section-link-target">Account security</h2>
            @if($member->hasVerifiedEmail())<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/blocked-members') }}">Manage blocked members</a><a class="text-link" href="{{ \App\Support\LocationScope::detailUrl(\App\Support\ContentReports::enabled() ? '/account/content-reports' : '/account/listing-reports') }}">My reports</a> @endif
            <details @if($errors->has('current_password') || $errors->has('password')) open @endif>
                <summary>Change password</summary>
                <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/settings/password') }}" class="form-stack mt-3">@csrf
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
