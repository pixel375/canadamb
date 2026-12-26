const { chromium } = require('playwright');
const http = require('node:http');

(async () => {
    const browser = await chromium.launch({ headless: true });
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    const network = 'http://canadamb.localhost:8003';
    const local = 'http://brandonmb.localhost:8003';
    const liveNetwork = 'http://canadamb.localhost:8000';
    const liveLocal = 'http://brandonmb.localhost:8000';
    // Browser-context offline emulation may leave the service worker's own
    // networking online. Interrupt a real loopback transport instead.
    let disconnected = false;
    // Change only the release marker on the disposable loopback proxy to
    // exercise Chromium's actual worker install/activate replacement path.
    const updateHosts = new Set();
    const observedUpdates = new Set();
    const proxy = http.createServer((req, res) => {
        if (disconnected) { req.socket.destroy(); return; }
        const updateWorker = req.method === 'GET' && req.url === '/sw.js' && updateHosts.has(req.headers.host);
        const upstream = http.request({hostname:'127.0.0.1', port:8000, path:req.url,
            method:req.method, headers:{...req.headers, connection:'close', 'accept-encoding':'identity'}}, incoming => {
            if (updateWorker && incoming.statusCode === 200) {
                let source = '';
                incoming.setEncoding('utf8');
                incoming.on('data', chunk => { source += chunk; });
                incoming.on('end', () => {
                    const marker = '// Release: ' + process.env.QA_SHA;
                    if (source.startsWith(marker + '\n')) {
                        source = source.replace(marker, marker + '-qa-update');
                        observedUpdates.add(req.headers.host);
                    }
                    const headers = {...incoming.headers, connection:'close'};
                    delete headers['content-length'];
                    res.writeHead(incoming.statusCode, headers);
                    res.end(source);
                });
                return;
            }
            res.writeHead(incoming.statusCode, {...incoming.headers, connection:'close'});
            incoming.pipe(res);
        });
        upstream.on('error', () => res.destroy());
        req.pipe(upstream);
    });
    await new Promise((resolve, reject) => {
        proxy.once('error', reject);
        proxy.listen(8003, '127.0.0.1', resolve);
    });
    try {
        const context = await browser.newContext({ viewport: { width: 390, height: 900 }, timezoneId: 'Asia/Tokyo' });
        const page = await context.newPage();
        for (const host of [network, local]) {
            await page.goto(host);
            check(new URL(page.url()).origin === host, 'Unexpected origin after loading proxy: ' + page.url());
            await page.waitForFunction(() => !!navigator.serviceWorker.controller, null, { timeout: 15000 });
            const manifest = await page.evaluate(async () => (await fetch('/app.webmanifest')).json());
            check(manifest.name === (host === network ? 'CanadaMB' : 'BrandonMB'), 'Wrong portal identity');
            const worker = await page.evaluate(async () => (await fetch('/sw.js')).text());
            check(worker.includes('// Release: ' + process.env.QA_SHA), 'Worker is not bound to exact release');

            const hostWithPort = new URL(host).host;
            updateHosts.add(hostWithPort);
            await page.evaluate(async () => {
                window.qaOldController = navigator.serviceWorker.controller;
                const registration = await navigator.serviceWorker.getRegistration('/');
                await registration.update();
            });
            await page.waitForFunction(() => navigator.serviceWorker.controller?.state === 'activated'
                && navigator.serviceWorker.controller !== window.qaOldController, null, { timeout: 15000 });
            check(observedUpdates.has(hostWithPort), 'Replacement worker did not use the updated release fixture');
            const afterUpdate = await page.evaluate(async () => (await fetch('/sw.js', {cache:'no-store'})).text());
            check(afterUpdate.startsWith('// Release: ' + process.env.QA_SHA + '-qa-update\n'), 'Updated release marker missing');
            check(await page.evaluate(async () => (await caches.keys()).length === 0), 'Unexpected worker cache');
            disconnected = true;
            try {
                const response = await page.goto(host + '/account/messages');
                check(response.status() === 503 && response.fromServiceWorker(), 'Offline account navigation returned ' + response.status() + ' from worker=' + response.fromServiceWorker() + ' at ' + response.url());
                check(await page.getByRole('heading', { name: 'Connection unavailable' }).isVisible(), 'Generic offline page missing');
                check(await page.locator('form, input, script').count() === 0, 'Offline document exposes active controls');
                check(!(await page.locator('body').innerText()).includes('Offline QA Member'), 'Private information in offline page');
            } finally { disconnected = false; }
            await page.goto(host);
            check(await page.locator('link[rel="manifest"]').count() === 1, 'Online recovery failed');
            const notFound = await page.goto(host + '/offline-qa-nonexistent-page');
            check(notFound.status() === 404, 'Online 404 was masked by worker: ' + notFound.status());
            check(await page.evaluate(async () => (await caches.keys()).length === 0), 'Offline navigation wrote cache');
        }
        // Authenticate against the ordinary central origin. Cookies are host-only,
        // not port-scoped; the proxy uses the identical development hostname.
        await page.goto(liveNetwork + '/login');
        await page.locator('input[name="email"]').fill('offline-qa@example.test');
        await page.locator('input[name="password"]').fill('offline-qa-password-only');
        await page.getByRole('button', {name:'Sign in'}).click();
        await page.waitForURL(url => !url.pathname.startsWith('/login'));
        check((await context.cookies(liveNetwork)).some(cookie => cookie.name.startsWith('remember_web_')), 'Dedicated QA login did not establish persistent session');
        await page.goto(network + '/account/messages');
        check(new URL(page.url()).pathname === '/account/messages' && new URL(page.url()).origin === network, 'Sign-in with active worker failed at ' + page.url());
        await page.waitForFunction(() => !!navigator.serviceWorker.controller);
        check((await page.locator('body').innerText()).includes('Offline QA private conversation'), 'Expected private conversation fixture missing');
        disconnected = true;
        try {
            const response = await page.reload();
            check(response.status() === 503 && response.fromServiceWorker(), 'Previously visited account page returned ' + response.status() + ' from worker=' + response.fromServiceWorker());
            check(!(await page.locator('body').innerText()).includes('Offline QA private conversation'), 'Offline page exposed prior conversation');
        } finally { disconnected = false; }
        await page.goto(network + '/account/messages');
        check((await page.locator('body').innerText()).includes('Offline QA private conversation'), 'Online private session failed after recovery');
        await context.close();

        // Intercept the same-origin utility endpoint only. No real provider request.
        const weatherContext = await browser.newContext({ viewport: { width: 390, height: 900 }, timezoneId: 'Asia/Tokyo', serviceWorkers: 'block' });
        const weatherPage = await weatherContext.newPage();
        let calls = 0;
        let stale = false;
        let observedAt = Date.now();
        await weatherPage.clock.install({time: new Date()});
        await weatherPage.route('**/local-weather/*', route => {
            calls++;
            return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({weather: {
                temperature_c: -12, condition: 'Cloudy', observed_at: Math.floor(observedAt / 1000) - (stale ? 3 * 3600 : 0)
            }}) });
        });
        await weatherPage.goto(liveLocal);
        await weatherPage.locator('[data-manitoba-clock]').first().waitFor({ state: 'attached' });
        check(calls === 0, 'Hidden mobile drawer fetched weather');
        await weatherPage.locator('#site-menu-open').click();
        await weatherPage.waitForFunction(() => document.querySelector('.drawer-local-context [data-weather-value]')?.textContent.includes('-12°C'));
        check(calls === 1, 'Mobile drawer did not deduplicate weather fetch');
        check((await weatherPage.locator('.drawer-local-context [data-weather-value]').innerText()).includes('-12°C · Cloudy'), 'Weather missing');
        check(await weatherPage.evaluate(() => {
            const clock = document.querySelector('.drawer-local-context [data-manitoba-clock]');
            const expected = new Intl.DateTimeFormat('en-CA', {timeZone:'America/Winnipeg', hour:'numeric', minute:'2-digit', hour12: false}).format(new Date(clock.dateTime));
            return clock.textContent === expected;
        }), 'Clock used visitor timezone or wrong format');
        await weatherPage.locator('#site-menu-close').click();
        await weatherPage.locator('#site-menu-open').click();
        check(calls === 1, 'Reopening drawer repeated fetch');
        await weatherPage.locator('#site-menu-close').click();
        await weatherPage.setViewportSize({ width: 1440, height: 900 });
        await weatherPage.locator('.local-context-bar [data-weather-value]').waitFor({state:'visible'});
        check(calls === 1, 'Desktop resize repeated fetch');
        check(await weatherPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Desktop utility overflow');
        await weatherPage.screenshot({path:'test-results/local-utilities-desktop.png'});
        await weatherPage.setViewportSize({width:320,height:900});
        await weatherPage.locator('#site-menu-open').click();
        check(await weatherPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Mobile utility overflow');
        await weatherPage.screenshot({path:'test-results/local-utilities-mobile.png'});
        // Explicit page lifecycle simulation: a visible but departing page
        // must not schedule weather, even if drawer/visibility events fire.
        await weatherPage.evaluate(() => {
            window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true }));
            document.dispatchEvent(new Event('visibilitychange'));
        });
        stale = true;
        await weatherPage.clock.fastForward(46 * 60 * 1000);
        check(calls === 1, 'Suspended page requested weather');
        const weatherResponse = response => /\/local-weather\/\d+$/.test(response.url());
        const resumedWeather = weatherPage.waitForResponse(weatherResponse);
        await weatherPage.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
        await resumedWeather;
        check(calls === 2, 'Restored page did not refresh overdue weather exactly once');
        check((await weatherPage.locator('.drawer-local-context [data-weather-value]').innerText()).includes('-12°C'), 'Temporary failure discarded a usable observation');
        await weatherPage.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await weatherPage.clock.runFor(100);
        await weatherPage.clock.fastForward(9 * 60 * 1000);
        check(calls === 2, 'Temporary weather failure retried inside the cache backoff');
        stale = false;
        observedAt = await weatherPage.evaluate(() => Date.now());
        const recoveredWeather = weatherPage.waitForResponse(weatherResponse);
        await weatherPage.clock.fastForward(2 * 60 * 1000);
        await recoveredWeather;
        check(calls === 3, 'Visible weather did not recover after its first backoff');

        stale = true;
        await weatherPage.setViewportSize({ width: 1440, height: 900 });
        await weatherPage.reload();
        await weatherPage.waitForFunction(() => document.querySelector('.local-context-bar [data-weather-value]')?.textContent === 'Weather unavailable');
        const forecastLink = weatherPage.locator('.local-context-bar .weather-forecast-link');
        check(await forecastLink.isVisible() && /\/local-weather\/\d+\/forecast$/.test(await forecastLink.getAttribute('href')), 'Forecast navigation disappeared without current weather');
        check(calls === 4, 'Unavailable page made more than one initial weather request');
        await weatherContext.close();

        // Isolated DOM fixture using the real site module. All push APIs and
        // mutation requests are mocked before script execution; no delivery,
        // provider permission prompt, or account change is possible.
        const pushContext = await browser.newContext({ serviceWorkers: 'block' });
        try {
            await pushContext.addInitScript(() => {
                const state = window.qaPush = { requests: 0, unsubscribes: 0, stall: true };
                Object.defineProperty(window, 'PushManager', { configurable: true, value: function () {} });
                Object.defineProperty(window, 'Notification', { configurable: true, value: { requestPermission: async () => 'granted' } });
                const subscription = { endpoint: 'https://fcm.googleapis.com/fcm/send/disposable-fixture',
                    unsubscribe: async () => { state.unsubscribes++; return true; } };
                const worker = { pushManager: { getSubscription: async () => subscription } };
                Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: {
                    getRegistration: async () => worker, register: async () => worker,
                    ready: new Promise(() => {}), addEventListener: () => {}
                } });
                const original = window.fetch.bind(window);
                window.fetch = (url, options) => {
                    if (url !== '/account/notifications/devices/unsubscribe') return original(url, options);
                    state.requests++;
                    if (!state.stall) return Promise.resolve(new Response('{}', { status: 200 }));
                    return new Promise((resolve, reject) => {
                        options.signal.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')), { once: true });
                    });
                };
            });
            const pushPage = await pushContext.newPage();
            await pushPage.clock.install();
            await pushPage.route(liveNetwork + '/safety', async route => {
                const response = await route.fetch();
                const html = await response.text();
                const fixture = '<section data-push-devices data-public-key="fixture" data-delivery-enabled="0"><input name="_token" value="fixture"><div data-push-controls hidden><button type="button" data-push-register>Enable fixture</button><button type="button" data-push-unsubscribe>Disable fixture</button></div><p data-push-status></p></section>';
                await route.fulfill({ response, body: html.replace('</body>', fixture + '</body>') });
            });
            await pushPage.goto(liveNetwork + '/safety');
            const panel = pushPage.locator('[data-push-devices]');
            const enable = panel.locator('[data-push-register]');
            const disable = panel.locator('[data-push-unsubscribe]');
            const status = panel.locator('[data-push-status]');
            await enable.click();
            check(await disable.isDisabled(), 'Device controls were not locked during worker readiness');
            await pushPage.clock.fastForward(16000);
            await status.filter({ hasText: 'could not be updated' }).waitFor();
            check(await enable.isEnabled() && await disable.isEnabled(), 'Worker readiness timeout left controls disabled');
            await disable.click();
            check(await enable.isDisabled(), 'Device controls were not locked during account request');
            await pushPage.clock.fastForward(16000);
            await status.filter({ hasText: 'could not be confirmed' }).waitFor();
            check(await enable.isEnabled() && await disable.isEnabled(), 'Request timeout left controls disabled');
            check(await pushPage.evaluate(() => qaPush.requests === 1 && qaPush.unsubscribes === 0), 'Timed-out mutation retried or removed the local subscription');
            await pushPage.evaluate(() => { qaPush.stall = false; });
            await disable.click();
            await status.filter({ hasText: 'Browser unsubscribed' }).waitFor();
            check(await pushPage.evaluate(() => qaPush.requests === 2 && qaPush.unsubscribes === 1), 'Explicit retry failed or duplicated mutation');
        } finally {
            await pushContext.close();
        }
        console.log('PASS: real service worker offline navigation, per-host release identity and worker replacement, no caches, responsive weather, Manitoba clock and bounded device request recovery.');
    } finally {
        await browser.close();
        proxy.closeAllConnections();
        await new Promise(resolve => proxy.close(resolve));
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
