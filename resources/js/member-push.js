// No third-party SDK or permission request before explicit member consent.
const root = document.querySelector('[data-member-push]');
if (root) {
    const prompt = root.querySelector('[data-member-push-prompt]');
    const controls = [...document.querySelectorAll('[data-member-push-control]')];
    const buttons = [...document.querySelectorAll('[data-member-push-toggle]')];
    const key = 'canadamb-push-v1:' + root.dataset.memberKey;
    const promptKey = 'canadamb-push-prompt:' + root.dataset.promptKey;
    const scope = location.origin + '/push/onesignal/';
    const supported = window.isSecureContext && 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window;
    let busy = false, subscribed = false, uncertain = false, sdk, identity, lastChecked = 0, record;
    const note = message => document.querySelectorAll('[data-member-push-status]').forEach(el => el.textContent = message);
    const render = () => {
        for (const button of buttons) {
            const label = button.querySelector('[data-member-push-label]') || button;
            const action = uncertain ? 'Cancel notification setup' : subscribed ? 'Turn off Notifications' : 'Turn on Notifications';
            label.textContent = action;
            if (button.getAttribute('role') === 'switch') {
                button.setAttribute('aria-checked', String(subscribed));
                button.dataset.pushState = uncertain ? 'unknown' : subscribed ? 'on' : 'off';
            } else {
                button.setAttribute('aria-label', action);
            }
            button.title = action;
            button.disabled = busy;
            button.setAttribute('aria-busy', String(busy));
        }
        controls.forEach(el => { el.hidden = false; el.setAttribute('aria-busy', String(busy)); });
        if (subscribed || uncertain) prompt.hidden = true;
    };
    const post = async (action, data) => {
        const result = await fetch('/account/notifications/push/' + action, {
            method: 'POST', credentials: 'same-origin', redirect: 'error', signal: AbortSignal.timeout(25000),
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': root.querySelector('input[name="_token"]').value},
            body: JSON.stringify(data)
        });
        if (!result.ok) throw new Error('Request not confirmed');
        return result.json();
    };
    const dismiss = () => {
        prompt.hidden = true;
        try { sessionStorage.setItem(promptKey, '1'); } catch {}
    };
    const getRecord = () => {
        try { return JSON.parse(localStorage.getItem(key) || 'null'); } catch { return null; }
    };
    const saveRecord = confirmed => {
        if (!record?.id) return;
        record = {id: record.id, confirmed};
        try { localStorage.setItem(key, JSON.stringify(record)); } catch {}
    };
    const clearRecord = () => {
        record = null;
        subscribed = false;
        uncertain = false;
        try { localStorage.removeItem(key); } catch {}
    };
    const browserSubscription = async () => {
        if (!supported) return null;
        const worker = await navigator.serviceWorker.getRegistration(scope);
        return worker?.scope === scope ? worker.pushManager.getSubscription() : null;
    };
    const refresh = async (force = false) => {
        if (busy || (!force && Date.now() - lastChecked < 15000)) return;
        lastChecked = Date.now();
        record = getRecord();
        // Paint the last confirmed state immediately, not after the network
        // request. Legacy records are reconciled on the first status check.
        subscribed = !!record?.id && record.confirmed !== false && (!supported || Notification.permission === 'granted');
        uncertain = !!record?.id && record.confirmed === false;
        if (!supported) {
            render();
            note('Notifications require a supported browser or installed app.');
            return;
        }
        if (!record?.id) { render(); note(''); return; }
        // Avoid provider calls on unrelated pages once the prompt was shown.
        if (!controls.length && shown) { render(); return; }
        busy = true;
        render();
        try {
            if (Notification.permission !== 'granted' || !await browserSubscription()) {
                subscribed = false;
                uncertain = false;
                render();
                await post('revoke', {subscription: record.id});
                clearRecord();
                note('');
            } else {
                const result = await post('status', {subscription: record.id});
                if (result.subscribed === null) {
                    uncertain = !subscribed;
                    note('Notification status could not be confirmed. Try again later.');
                } else if (result.subscribed === true) {
                    subscribed = true;
                    uncertain = false;
                    saveRecord(true);
                    note('');
                } else {
                    clearRecord();
                    note('');
                }
            }
        } catch {
            // Keep a handle for revocation if the provider or server failed.
            uncertain = !!record?.id && !subscribed;
            note('Notification status could not be refreshed. Try again later.');
        } finally { busy = false; render(); }
    };
    const load = async credentials => {
        if (sdk) {
            await sdk.setConsentGiven(true);
            await sdk.login(credentials.external_id, credentials.token);
            return;
        }
        await new Promise((resolve, reject) => {
            let expired = false;
            const timer = setTimeout(() => { expired = true; reject(new Error('SDK timeout')); }, 20000);
            window.OneSignalDeferred = window.OneSignalDeferred || [];
            window.OneSignalDeferred.push(async OneSignal => {
                if (expired) return;
                try {
                    OneSignal.setConsentRequired(true);
                    await OneSignal.init({appId: credentials.app_id, serviceWorkerPath: '/push/onesignal/OneSignalSDKWorker.js', serviceWorkerParam: {scope: '/push/onesignal/'}, autoResubscribe: false, welcomeNotification: {disable: true}, notifyButton: {enable: false}, promptOptions: {slidedown: {prompts: [{type: 'push', autoPrompt: false}]} }});
                    await OneSignal.setConsentGiven(true);
                    await OneSignal.login(credentials.external_id, credentials.token);
                    sdk = OneSignal;
                    clearTimeout(timer); resolve();
                } catch (error) { clearTimeout(timer); reject(error); }
            });
            const script = document.createElement('script');
            script.src = 'https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js';
            script.onerror = () => { clearTimeout(timer); reject(new Error('SDK unavailable')); };
            document.head.append(script);
        });
    };
    const waitForSubscription = async () => {
        for (let i = 0; i < 20; i++) {
            if (sdk.User.externalId === identity.external_id && sdk.User.PushSubscription.optedIn && sdk.User.PushSubscription.id) return sdk.User.PushSubscription.id;
            await new Promise(resolve => setTimeout(resolve, 500));
        }
        throw new Error('Subscription not confirmed');
    };
    const toggle = async () => {
        if (busy) return;
        if (!supported && !record?.id) { note('Use a supported browser or install the app first.'); return; }
        busy = true; render(); note('');
        let pendingId;
        try {
            if (record?.id) {
                await post('revoke', {subscription: record.id});
                clearRecord();
                dismiss();
                render();
                try {
                    if (sdk && sdk.User.externalId === identity?.external_id) {
                        await sdk.User.PushSubscription.optOut();
                        await sdk.logout();
                        await sdk.setConsentGiven(false);
                    } else {
                        const browser = await browserSubscription();
                        if (browser) await browser.unsubscribe();
                    }
                    note('');
                } catch { note('CanadaMB delivery is off. You can also remove browser notification permission in device settings.'); }
                return;
            }
            if (Notification.permission === 'denied') {
                note('Notifications are blocked. Allow notifications in your browser or device settings, then try again.');
                return;
            }
            // Permission request must be a direct response to the member's click.
            localStorage.setItem(key + ':check', '1');
            localStorage.removeItem(key + ':check');
            const permission = Notification.permission === 'granted' ? 'granted' : await Notification.requestPermission();
            if (permission !== 'granted') { note('Notifications were not enabled. You can try again later.'); return; }
            identity = await post('start', {consent: true});
            await load(identity);
            await sdk.User.PushSubscription.optIn();
            pendingId = await waitForSubscription();
            record = {id: pendingId, confirmed: false};
            // Preserve a recovery handle even if the enrollment response is lost.
            localStorage.setItem(key, JSON.stringify(record));
            const result = await post('enroll', {subscription: pendingId, consent: true});
            if (result.subscribed !== true) throw new Error('Enrollment not confirmed');
            subscribed = true;
            uncertain = false;
            saveRecord(true);
            dismiss();
            render();
            note('');
        } catch {
            if (pendingId) {
                subscribed = false;
                uncertain = true;
                note('Enrollment not confirmed. Cancel setup or refresh to check status.');
            } else {
                note('Notifications could not be enabled. Check browser permission and try again.');
            }
        } finally { busy = false; render(); }
    };
    buttons.forEach(button => button.addEventListener('click', toggle));
    root.querySelector('[data-member-push-dismiss]').addEventListener('click', dismiss);
    let shown = false;
    try { shown = sessionStorage.getItem(promptKey) === '1'; } catch {}
    refresh(true).then(() => {
        if (!subscribed && !uncertain && supported && !shown) {
            prompt.hidden = false;
            try { sessionStorage.setItem(promptKey, '1'); } catch {}
        }
    });
    window.addEventListener('focus', () => refresh());
    window.addEventListener('pageshow', event => { if (event.persisted) refresh(true); });
    window.addEventListener('storage', event => { if (event.key === key) refresh(true); });
    // Browser-level permission changes should update the switch without a
    // reload or a second consent prompt. Safari may not support this query.
    if (supported && navigator.permissions?.query) {
        navigator.permissions.query({name: 'notifications'}).then(permission => {
            permission.addEventListener('change', () => refresh(true));
        }).catch(() => {});
    }
}
