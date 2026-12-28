@php
    [$title, $action] = match ($mode) {
        'register' => ['Create an account', '/register'],
        'forgot' => ['Reset your password', '/forgot-password'],
        'reset' => ['Choose a new password', '/reset-password'],
        'verify' => ['Verify your email', $verificationAction ?? '/email/verification-notification'],
        default => ['Sign in', '/login'],
    };
    $site = request()->attributes->get('site');
    $name = old('name');
    $email = old('email', request()->query->all()['email'] ?? null);
    $continuation = request()->query->all()['continuation'] ?? old('continuation');
    $continuation = is_string($continuation) && preg_match('/^[a-zA-Z0-9]{40}$/D', $continuation) ? $continuation : null;
    $returnPath = \App\Support\AccountReturn::target(request(), request()->query->all()['return'] ?? old('return'));
    $authParams = array_filter(['continuation' => $continuation, 'return' => $returnPath]);
    $authQuery = $authParams ? '?'.http_build_query($authParams, '', '&', PHP_QUERY_RFC3986) : '';
    $verificationCheck = $verificationCheck ?? '/email/verify';
@endphp
<x-layouts.site :title="$title">
    <div class="container page-shell auth-shell">
        <div class="auth-intro"><span class="member-profile-avatar"><x-icon name="person" size="27"/></span><div><p class="section-label">One CanadaMB account</p><h1>{{ $title }}</h1><p>{{ match($mode) { 'register' => 'One account for all Manitoba communities.', 'login' => 'Welcome back.', 'verify' => 'Verify your account before posting or messaging.', default => 'Manage access to your CanadaMB account.' } }}</p></div></div>
        @if(config('network.prelaunch') && in_array($mode, ['verify', 'forgot'], true) && !($mode === 'verify' && request()->user() ? \App\Support\PrivateMail::identity(request()->user()) : \App\Support\PrivateMail::ready('identity')))
            <div class="panel form-stack">
                @if($mode === 'verify')
                    <p>Prelaunch does not send verification email. Ask the administrator coordinating your test to verify your account, then check again.</p>
                    <a class="button button-primary" href="{{ $verificationCheck }}">Check verification</a>
                @else
                    <p>Password reset email is unavailable during prelaunch. Contact the administrator coordinating your test if you cannot sign in.</p>
                @endif
            </div>
        @elseif(!config('network.prelaunch') && in_array($mode, ['verify', 'forgot'], true) && !\App\Support\IdentityMail::publicUsable())
            <div class="panel form-stack">
                <p>Account email is temporarily unavailable. Try again later or <a class="text-link" href="/contact">contact support</a>.</p>
                @if($mode === 'verify')
                    <a class="button button-primary" href="{{ $verificationCheck }}">Check verification</a>
                @endif
            </div>
        @else
        <form class="panel form-stack" method="post" action="{{ $action }}" @if($mode === 'register' && ($signupOtherRural ?? false)) data-other-rural-form @endif>
            @csrf
            @if($continuation && in_array($mode, ['login', 'register'], true))<input type="hidden" name="continuation" value="{{ $continuation }}">@endif
            @if($returnPath && in_array($mode, ['login', 'register'], true))
                <input type="hidden" name="return" value="{{ $returnPath }}">
            @endif
            @if($mode === 'register' && $registrationCommunity)<input type="hidden" name="community" value="{{ $registrationCommunity }}">@endif
            @if($mode === 'register' && config('network.prelaunch') && !app(\App\Support\NetworkSettings::class)->privateRegistrationEnabled())
                <p>Prelaunch does not send verification email. Your testing administrator will review your account before you can post or use verified features.</p>
            @endif
            @if($mode === 'register')
                <label>Public display name<input name="name" value="{{ is_string($name) ? $name : '' }}" required maxlength="80" autocomplete="name"></label>
                <div hidden aria-hidden="true"><label>Leave this field empty<input type="text" name="contact_confirmation" value="" tabindex="-1" autocomplete="off"></label></div>
            @endif
            @if($mode === 'register' && ($signupLocationsEnabled ?? false))
                @if($site->isNetwork())
                    <label>Signup community<select name="location_id" required><option value="">Select a Manitoba community</option>@foreach($signupChoices as $choice)<option value="{{ $choice->id }}" @selected(is_scalar(old('location_id')) && (string) old('location_id') === (string) $choice->id)>{{ $choice->name }}</option>@endforeach @if($signupOtherRural ?? false)<option value="other-rural" @selected(old('location_id') === 'other-rural')>Other / Custom</option>@endif</select></label>
                    @if($signupOtherRural ?? false)
                        <div data-other-rural-field><label>City / Town / Community<input name="custom_community" maxlength="150" value="{{ is_string(old('custom_community')) ? old('custom_community') : '' }}" autocomplete="off"></label></div>
                        <noscript><small class="field-note">Enter a name only when choosing Other / Custom.</small></noscript>
                    @endif
                @else
                    <label>Signup community<input value="{{ $site->location->name }}" readonly></label>
                    <p class="field-note">This signup is for {{ $site->location->name }}. Live elsewhere? <a class="text-link" href="{{ \App\Support\NetworkUrl::to(\App\Support\NetworkUrl::main(), '/register') }}">Register at CanadaMB.ca</a>.</p>
                @endif
                <p class="field-note">Your signup community will be shown on your public profile.</p>
                <label class="checkbox-line"><input type="checkbox" name="location_public" value="1" required @checked(old('location_public'))> I understand my signup community is public.</label>
            @endif
            @if($mode !== 'verify')<label>Email<input type="email" name="email" value="{{ is_string($email) ? $email : '' }}" required maxlength="254" autocomplete="email"></label>@endif
            @if($mode === 'reset')<input type="hidden" name="token" value="{{ $token }}">@endif
            @if(in_array($mode, ['login', 'register', 'reset'], true))
                <x-password-field name="password" label="Password" :autocomplete="$mode === 'login' ? 'current-password' : 'new-password'" :minimum="$mode === 'login' ? null : 8" :described-by="$mode === 'login' ? null : 'password-rules'"/>
                @if($mode !== 'login')<small id="password-rules" class="field-note">Use at least 8 characters, including a letter and a number. A longer unique password is recommended (maximum 72 bytes).</small>@endif
            @endif
            @if($mode === 'login')<input type="hidden" name="remember" value="0"><label class="checkbox-line"><input type="checkbox" name="remember" value="1" @checked(old('remember', '1'))><span>Keep me signed in</span></label>@endif
            @if(in_array($mode, ['register', 'reset'], true))<x-password-field name="password_confirmation" label="Confirm password" autocomplete="new-password" :minimum="8"/>@endif
            @if($mode === 'register')
                <input type="hidden" name="terms_version" value="{{ \App\Support\LaunchTerms::VERSION }}">
                <div>
                    <label class="checkbox-line"><input type="checkbox" name="terms_accepted" value="1" required @checked(old('terms_accepted') === '1')> <span>I am 18 or older and agree to the Terms of Service.</span></label>
                    <p class="field-note"><a class="text-link" href="{{ \App\Support\LaunchTerms::PATH }}">Read the Terms of Service</a> · <a class="text-link" href="/privacy-overview">Account privacy</a></p>
                </div>
            @endif
            @if($mode === 'verify')
                <p>Open the verification link in your email. Check your junk folder if it has not arrived.</p>
                <p class="field-note">Still having trouble? <a class="text-link" href="/contact">Contact support</a>.</p>
                @if($localVerification ?? false)
                    <p>The link opens CanadaMB.ca. Sign in with the same account if asked, then return here and check verification.</p>
                @endif
                <a class="text-link" href="{{ $verificationCheck }}">Check verification</a>
            @endif
            @if($mode === 'forgot')
                <p class="field-note">If no email arrives, check your junk folder, try again in a few minutes or <a class="text-link" href="/contact">contact support</a>.</p>
            @endif
            @if($mode === 'reset')
                <a class="text-link" href="/forgot-password">Request a new reset link</a>
            @endif
            @if(in_array($mode, ['login', 'register', 'forgot', 'reset'], true))
                <x-turnstile :action="match($mode) { 'forgot' => 'forgot-password', 'reset' => 'reset-password', default => $mode }" />
            @endif
            <div><button class="button button-primary">{{ match($mode) { 'forgot' => 'Send reset link', 'verify' => 'Resend verification link', default => $title } }}</button></div>
        </form>
        @endif
        @if($mode === 'login')
            @if(\App\Support\IdentityMail::publicRegistrationPaused())
                <p>Account creation is temporarily unavailable. Existing members can still sign in.</p>
            @endif
            <div class="inline-actions">@if(app(\App\Support\NetworkSettings::class)->registrationAllowed())<a class="text-link" href="{{ '/register'.$authQuery }}">Create account</a>@endif<a class="text-link" href="/forgot-password">Forgot password?</a></div>
        @elseif($mode !== 'verify')<a class="text-link" href="{{ '/login'.$authQuery }}">Back to sign in</a>
        @else<form action="/account/logout" method="post">@csrf<button class="button button-outline">Sign out</button></form>@endif
    </div>
</x-layouts.site>
