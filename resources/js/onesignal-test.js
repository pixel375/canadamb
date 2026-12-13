// Loaded from the existing Vite bundle, but no third-party request is made
// until the authenticated owner explicitly consents on the test page.
const panel = document.querySelector('[data-onesignal-test]');
if (panel) {
    const status = panel.querySelector('[data-onesignal-status]');
    const connect = panel.querySelector('[data-onesignal-connect]');
    const enable = panel.querySelector('[data-onesignal-enable]');
    const send = panel.querySelector('[data-onesignal-send]');
    const stop = panel.querySelector('[data-onesignal-stop]');
    const enroll = panel.querySelector('[data-onesignal-enroll]');
    let sdk, alias, subscription, attempted = false, disconnected = false, enrolling = false;
    const post = async (action, data) => {
        const response = await fetch('/account/notifications/onesignal/' + action, {
            method: 'POST', credentials: 'same-origin', redirect: 'error', signal: AbortSignal.timeout(25000),
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': panel.querySelector('input[name="_token"]').value},
            body: JSON.stringify(data)
        });
        if (!response.ok) throw new Error('Request not confirmed');
        return response.json();
    };
    const update = () => {
        const linked = sdk && sdk.User.externalId === alias;
        const push = linked && sdk.User.PushSubscription;
        if (push?.id) subscription = push.id;
        send.disabled = disconnected || attempted || !(linked && push?.optedIn && push.id);
        if (enroll) enroll.disabled = enrolling || disconnected || !(linked && push?.optedIn && push.id);
        if (!send.disabled) status.textContent = 'This device is subscribed. Send one private test.';
    };
    connect.addEventListener('click', async () => {
        if (!panel.querySelector('[data-onesignal-verification]').checked || !panel.querySelector('[data-onesignal-consent]').checked) {
            status.textContent = 'Confirm identity verification and consent first.';
            return;
        }
        connect.disabled = true;
        panel.querySelector('[data-onesignal-verification]').disabled = true;
        panel.querySelector('[data-onesignal-consent]').disabled = true;
        try {
            const identity = await post('start', {consent: true, verification_enabled: true});
            alias = identity.external_id;
            window.OneSignalDeferred = window.OneSignalDeferred || [];
            await new Promise((resolve, reject) => {
                const timer = setTimeout(() => reject(new Error('SDK timeout')), 20000);
                window.OneSignalDeferred.push(async OneSignal => {
                    try {
                        sdk = OneSignal;
                        OneSignal.setConsentRequired(true);
                        await OneSignal.init({appId: identity.app_id, serviceWorkerPath: '/push/onesignal/OneSignalSDKWorker.js', serviceWorkerParam: {scope: '/push/onesignal/'}, autoResubscribe: false, welcomeNotification: {disable: true}, notifyButton: {enable: false}, promptOptions: {slidedown: {prompts: [{type: 'push', autoPrompt: false}]} }});
                        await OneSignal.setConsentGiven(true);
                        await OneSignal.login(alias, identity.token);
                        clearTimeout(timer);
                        resolve();
                    } catch (error) { clearTimeout(timer); reject(error); }
                });
                const script = document.createElement('script');
                script.src = 'https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js';
                script.onerror = () => { clearTimeout(timer); reject(new Error('SDK unavailable')); };
                document.head.append(script);
            });
            sdk.User.PushSubscription.addEventListener('change', update);
            sdk.User.addEventListener('change', update);
            enable.disabled = false;
            stop.disabled = false;
            status.textContent = 'Connected. Select Enable notifications to subscribe.';
            update();
        } catch {
            stop.disabled = !sdk;
            status.textContent = 'Connection not confirmed. Check the dashboard verification setting and reload before retrying.';
        }
    });
    enable.addEventListener('click', async () => {
        enable.disabled = true;
        try {
            if (!sdk || sdk.User.externalId !== alias) throw new Error('Identity not linked');
            await sdk.User.PushSubscription.optIn();
            status.textContent = 'Waiting for browser subscription confirmation…';
            update();
        } catch {
            status.textContent = 'Subscription not confirmed. Check notification permission and identity.';
        } finally { enable.disabled = false; }
    });
    send.addEventListener('click', async () => {
        if (attempted || !sdk || sdk.User.externalId !== alias || !sdk.User.PushSubscription.optedIn || !subscription) return;
        attempted = true;
        send.disabled = true;
        stop.disabled = true;
        enable.disabled = true;
        try {
            const result = await post('send', {subscription, confirm_send: true});
            status.textContent = result.accepted ? 'OneSignal accepted the test. Confirm actual receipt on this device.' : 'Delivery was not confirmed. Do not resend automatically.';
        } catch {
            status.textContent = 'Test not confirmed. Check actual receipt before starting another test.';
        } finally { stop.disabled = false; }
    });
    enroll?.addEventListener('click', async () => {
        if (disconnected || !sdk || sdk.User.externalId !== alias || !sdk.User.PushSubscription.optedIn || !subscription) return;
        enrolling = true;
        enroll.disabled = true;
        stop.disabled = true;
        try {
            await post('enroll', {subscription, confirm_activity: true,
                messages: panel.querySelector('[data-onesignal-messages]').checked,
                activity: panel.querySelector('[data-onesignal-activity]').checked});
            status.textContent = 'Private activity opt-in saved. Only new activity will trigger notifications.';
        } catch {
            status.textContent = 'Activity opt-in not confirmed. Reconnect before trying again.';
        } finally {
            enrolling = false;
            if (!disconnected) { enroll.disabled = false; stop.disabled = false; }
        }
    });
    stop.addEventListener('click', async () => {
        disconnected = true;
        if (enroll) enroll.disabled = true;
        stop.disabled = true;
        send.disabled = true;
        enable.disabled = true;
        attempted = true;
        try {
            if (sdk && sdk.User.externalId === alias) {
                subscription = sdk.User.PushSubscription.id || subscription;
                if (subscription) await post('revoke', {subscription});
                await sdk.User.PushSubscription.optOut();
            }
            const result = await post('stop', {subscription: subscription || null});
            if (sdk && sdk.User.externalId === alias) {
                await sdk.logout();
                await sdk.setConsentGiven(false);
            }
            status.textContent = result.disabled ? 'Provider confirms subscription disabled. Test disconnected.' : 'Local test closed; provider unsubscribe not confirmed. Check device notification permissions or the OneSignal dashboard.';
        } catch {
            status.textContent = 'Disconnect not confirmed. Check device notification permissions and remove the subscription in the provider dashboard.';
        }
    });
}
