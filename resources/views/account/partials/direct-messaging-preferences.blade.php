@php
    $inboxSettings = $inboxSettings ?? false;
    $directPreferences = \App\Support\DirectMessaging::preferences(auth()->id());
    $preferenceErrorBag = $inboxSettings ? 'messagePreferences' : 'default';
@endphp
<section id="direct-messaging-preferences" tabindex="-1" data-section-link-target class="panel form-stack" aria-labelledby="direct-messaging-heading">
    <h2 id="direct-messaging-heading">Direct messaging preferences</h2>
    <form method="post" action="{{ \App\Support\LocationScope::detailUrl('/account/messages/preferences', $settingsFilters ?? []) }}" class="form-stack">@csrf
        @if($inboxSettings)<input type="hidden" name="return_to" value="inbox">@endif
        <input type="hidden" name="version" value="{{ \App\Support\DirectMessaging::version($directPreferences) }}">
        @error('version', $preferenceErrorBag)<p role="alert">{{ $message }}</p>@enderror
        <label>Direct member messages<select name="member_messages"><option value="0" @selected(!$directPreferences['member_messages'])>Do not accept</option><option value="1" @selected($directPreferences['member_messages'])>Accept</option></select></label>
        @error('member_messages', $preferenceErrorBag)<p role="alert">{{ $message }}</p>@enderror
        <label>Official administrator messages<select name="official_messages"><option value="0" @selected(!$directPreferences['official_messages'])>Do not accept</option><option value="1" @selected($directPreferences['official_messages'])>Accept</option></select></label>
        @error('official_messages', $preferenceErrorBag)<p role="alert">{{ $message }}</p>@enderror
        <button class="button button-primary">Save messaging preferences</button>
    </form>
    <p class="field-note">Marketplace, business and job inquiries are separate.</p>
    @if($inboxSettings)<a class="text-link" href="{{ \App\Support\LocationScope::detailUrl('/account/blocked-members') }}">Blocked members</a>@endif
</section>
