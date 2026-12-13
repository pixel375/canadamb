<x-layouts.site title="Private OneSignal test">
    <div class="container page-shell narrow">
        <div class="page-intro"><div><h1>Private OneSignal test</h1><p>Owner-only test for this portal. Ordinary activity notifications are off.</p></div></div>
        <section class="panel form-stack" data-onesignal-test>
            <p>This explicit test connects this browser to OneSignal, which processes browser/device subscription information and a pseudonymous account identifier. No message content, email or account profile is sent. Enable Token Identity Verification in this portal's OneSignal dashboard before connecting. Do not use dashboard broadcasts.</p>
            <form hidden data-onesignal-csrf>@csrf</form>
            <label class="checkbox"><input type="checkbox" data-onesignal-verification> Token Identity Verification is enabled for this app.</label>
            <label class="checkbox"><input type="checkbox" data-onesignal-consent> I consent to connecting this browser to OneSignal for this private test.</label>
            <button type="button" class="button button-primary" data-onesignal-connect>Connect to OneSignal</button>
            <button type="button" class="button button-outline" data-onesignal-enable disabled>Enable notifications</button>
            <button type="button" class="button button-outline" data-onesignal-send disabled>Send one test notification</button>
            <button type="button" class="button button-outline" data-onesignal-stop disabled>Unsubscribe and disconnect</button>
            <p role="status" data-onesignal-status>Not connected. No SDK has been loaded.</p>
            <p class="field-note">Keep this page open until you see the notification, then unsubscribe and disconnect. If you leave or sign out, no scheduled test or activity send is possible; return to this page to explicitly unsubscribe. Browser permission can also be removed in device settings.</p>
            <a href="/account/notifications">Return to notifications</a>
        </section>
    </div>
</x-layouts.site>
