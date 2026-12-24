const fs = require('node:fs');

// Isolated browser fixture: no real provider calls, permission prompts, or
// production subscriptions. The same source is bundled by Vite in production.
module.exports = async function memberPushControls(browser, host, check) {
    const page = await browser.newPage({viewport: {width: 390, height: 900}, serviceWorkers: 'block'});
    const device = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    const alias = 'fixture-member-alias';
    let enrolled = false, sdkLoads = 0, calls = [];
    const html = '<!doctype html><html><body>' +
        '<div data-member-push data-member-key="fixture-member" data-prompt-key="fixture-session">' +
        '<form hidden><input name="_token" value="fixture"></form>' +
        '<section data-member-push-prompt hidden><button data-member-push-toggle>Turn on Notifications</button>' +
        '<button data-member-push-dismiss>Not now</button><p data-member-push-status></p></section></div>' +
        '<section data-member-push-control hidden><button data-member-push-toggle><span data-member-push-label>Turn on Notifications</span></button><p data-member-push-status></p></section>' +
        '<section data-member-push-control hidden><button data-member-push-toggle><span data-member-push-label>Turn on Notifications</span></button><p data-member-push-status></p></section>' +
        '</body></html>';
    try {
        await page.addInitScript(() => {
            window.Notification = {
                get permission() { return sessionStorage.getItem('qa-permission') || 'default'; },
                requestPermission: async () => {
                    sessionStorage.setItem('qa-permission-requested', '1');
                    sessionStorage.setItem('qa-permission', 'granted');
                    return 'granted';
                }
            };
            window.PushManager = function () {};
            Object.defineProperty(navigator, 'serviceWorker', {configurable: true, value: {
                getRegistration: async () => ({
                    scope: location.origin + '/push/onesignal/',
                    pushManager: {getSubscription: async () => localStorage.getItem('qa-browser-push') ? {
                        unsubscribe: async () => { localStorage.removeItem('qa-browser-push'); return true; }
                    } : null}
                })
            }});
        });
        await page.route(host + '/__qa_member_push', route => route.fulfill({contentType: 'text/html', body: html}));
        await page.route('**/account/notifications/push/*', async route => {
            const action = new URL(route.request().url()).pathname.split('/').pop();
            const data = route.request().postDataJSON();
            calls.push(action);
            if (action === 'start') {
                check(data.consent === true, 'Managed SDK start without consent');
                return route.fulfill({json: {app_id: 'fixture-app', external_id: alias, token: 'fixture-token'}});
            }
            check(data.subscription === device, 'Wrong browser subscription');
            if (action === 'enroll') {
                check(data.consent === true, 'Enrollment without consent');
                enrolled = true;
            }
            if (action === 'revoke') enrolled = false;
            return route.fulfill({json: {subscribed: enrolled}});
        });
        await page.route('https://cdn.onesignal.com/sdks/web/v16/OneSignalSDK.page.js', route => {
            sdkLoads++;
            return route.fulfill({contentType: 'application/javascript', body: `
                const fake = {
                    setConsentRequired() {}, async init(options) {
                        if (options.serviceWorkerPath !== '/push/onesignal/OneSignalSDKWorker.js' || options.serviceWorkerParam.scope !== '/push/onesignal/') throw new Error('Wrong worker scope');
                    }, async setConsentGiven() {},
                    async login(alias) { this.User.externalId = alias; },
                    async logout() { this.User.externalId = null; },
                    User: {externalId: null, PushSubscription: {
                        id: '${device}', optedIn: false,
                        async optIn() { this.optedIn = true; localStorage.setItem('qa-browser-push', '1'); },
                        async optOut() { this.optedIn = false; localStorage.removeItem('qa-browser-push'); }
                    }}
                };
                for (const callback of window.OneSignalDeferred) callback(fake);
            `});
        });
        const open = async () => {
            await page.goto(host + '/__qa_member_push');
            await page.addScriptTag({content: fs.readFileSync('resources/js/member-push.js', 'utf8')});
        };
        const prompt = page.locator('[data-member-push-prompt]');
        const toggles = page.locator('[data-member-push-control] button');
        await open();
        await prompt.waitFor({state: 'visible'});
        check(sdkLoads === 0 && calls.length === 0, 'Provider contacted before consent');
        check(await page.evaluate(() => sessionStorage.getItem('qa-permission-requested')) === null, 'Permission requested without gesture');
        await prompt.getByRole('button', {name: 'Turn on Notifications'}).click();
        await page.waitForFunction(() => [...document.querySelectorAll('[data-member-push-control] button')].every(button => button.textContent.includes('Turn off Notifications')));
        check(enrolled && sdkLoads === 1 && calls.join(',') === 'start,enroll', 'Initial opt-in did not enroll');
        check(await toggles.first().getAttribute('aria-pressed') === 'true' && await toggles.first().getAttribute('aria-label') === 'Turn off Notifications', 'Enabled icon state inaccessible');
        check(await prompt.isHidden(), 'Prompt remained visible after opt-in');
        await open();
        await page.waitForFunction(() => [...document.querySelectorAll('[data-member-push-control] button')].every(button => button.textContent.includes('Turn off Notifications')));
        check(sdkLoads === 1 && calls.includes('status'), 'Reload failed to verify status without SDK reload');
        await toggles.first().click();
        await page.waitForFunction(() => [...document.querySelectorAll('[data-member-push-control] button')].every(button => button.textContent.includes('Turn on Notifications')));
        check(!enrolled && calls.includes('revoke'), 'Turn off did not revoke');
        check(await toggles.first().getAttribute('aria-pressed') === 'false' && await toggles.first().getAttribute('aria-label') === 'Turn on Notifications', 'Disabled icon state inaccessible');
        check(await page.evaluate(() => localStorage.getItem('qa-browser-push')) === null, 'Browser subscription was not removed');
        await open();
        await toggles.first().waitFor({state: 'visible'});
        check(await prompt.isHidden(), 'Dismissed prompt repeated in same session');
        await page.evaluate(() => sessionStorage.setItem('qa-permission', 'denied'));
        const before = calls.length;
        await toggles.last().click();
        await page.waitForFunction(() => document.querySelector('[data-member-push-control] [data-member-push-status]').textContent.includes('blocked'));
        check(calls.length === before, 'Denied permission still initiated provider enrollment');
        console.log('PASS: managed push initial consent, both toggles, reload status, revoke, denied permission');
    } finally {
        await page.close();
    }
};
