<x-layouts.site title="Private OneSignal test">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><h1>Private OneSignal test</h1><p>Owner-only test for this portal. Only explicitly opted-in owner devices can receive private activity alerts.</p></div></div>
        <section class="panel form-stack" data-onesignal-test>
            <p>This explicit test connects this browser to OneSignal, which processes browser/device subscription information and a pseudonymous account identifier. No message content, email or account profile is sent. Enable Token Identity Verification in this portal's OneSignal dashboard before connecting. Do not use dashboard broadcasts.</p>
            <form hidden data-onesignal-csrf>@csrf</form>
            <label class="checkbox"><input type="checkbox" data-onesignal-verification> Token Identity Verification is enabled for this app.</label>
            <label class="checkbox"><input type="checkbox" data-onesignal-consent> I consent to connecting this browser to OneSignal for this private test.</label>
            <button type="button" class="button button-primary" data-onesignal-connect>Connect to OneSignal</button>
            <button type="button" class="button button-outline" data-onesignal-enable disabled>Enable notifications</button>
            <button type="button" class="button button-outline" data-onesignal-send disabled>Send one test notification</button>
            @if(\App\Support\OneSignalActivity::available(request()->attributes->get('site')))
                <h2>Private automatic activity test</h2>
                <p>Optional: retain this device for new activity while signed in. Existing unread activity will not be replayed. Messages and other eligible activity are independently adjustable by saving again. No other members receive push.</p>
                <label class="checkbox"><input type="checkbox" data-onesignal-messages checked> New messages</label>
                <label class="checkbox"><input type="checkbox" data-onesignal-activity checked> Other activity (respects your account preferences)</label>
                <button type="button" class="button button-outline" data-onesignal-enroll disabled>Save activity opt-in on this device</button>
            @endif
            <button type="button" class="button button-outline" data-onesignal-stop disabled>Unsubscribe and disconnect</button>
            <p role="status" data-onesignal-status>Not connected. No SDK has been loaded.</p>
            <p class="field-note">For a one-off test, keep this page open until you see the notification, then unsubscribe and disconnect. For the automatic activity test, save the opt-in and leave this page without disconnecting. New activity can arrive until you remove the device or sign out. Signing out or removing the device from Notifications revokes CanadaMB delivery. Return here to unsubscribe at OneSignal. Browser permission can also be removed in device settings.</p>
            <a href="/account/notifications">Return to notifications</a>
        </section>
    </div>
</x-layouts.site>
