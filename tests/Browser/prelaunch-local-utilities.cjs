const { chromium } = require('playwright');
const fs = require('node:fs');

(async () => {
    const browser = await chromium.launch({ headless: true });
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    const network = 'http://canadamb.localhost:8000';
    const local = 'http://brandonmb.localhost:8000';
    try {
        const context = await browser.newContext({ viewport: { width: 390, height: 900 }, timezoneId: 'Asia/Tokyo' });
        const page = await context.newPage();
        for (const host of [network, local]) {
            await page.goto(host);
            await page.waitForFunction(() => !!navigator.serviceWorker.controller, null, { timeout: 15000 });
            const manifest = await page.evaluate(async () => (await fetch('/app.webmanifest')).json());
            check(manifest.name === (host === network ? 'CanadaMB' : 'BrandonMB'), 'Wrong portal identity');
            const worker = await page.evaluate(async () => (await fetch('/sw.js')).text());
            check(worker.includes('// Release: ' + process.env.QA_SHA), 'Worker is not bound to exact release');
            check(await page.evaluate(async () => (await caches.keys()).length === 0), 'Unexpected worker cache');
            await context.setOffline(true);
            try {
                const response = await page.goto(host + '/account/messages');
                check(response.status() === 503, 'Offline account navigation did not return generic 503');
                check(await page.getByRole('heading', { name: 'Connection unavailable' }).isVisible(), 'Generic offline page missing');
                check(await page.locator('form, input, script').count() === 0, 'Offline document exposes active controls');
                check(!(await page.locator('body').innerText()).includes('Browser QA Member'), 'Private information in offline page');
            } finally { await context.setOffline(false); }
            await page.goto(host);
            check(await page.locator('link[rel="manifest"]').count() === 1, 'Online recovery failed');
            check(await page.evaluate(async () => (await caches.keys()).length === 0), 'Offline navigation wrote cache');
        }
        await page.goto(network + '/login');
        await page.locator('input[name="email"]').fill('browser-notifications@example.test');
        await page.locator('input[name="password"]').fill('browser-qa-password-only');
        await page.getByRole('button', {name:'Sign in'}).click();
        await page.waitForURL(url => !url.pathname.startsWith('/login'));
        await page.goto(network + '/account/messages');
        check(new URL(page.url()).pathname === '/account/messages', 'Sign-in with active worker failed');
        await page.waitForFunction(() => !!navigator.serviceWorker.controller);
        check((await page.locator('body').innerText()).includes('Browser QA oak bookshelf'), 'Expected private conversation fixture missing');
        await context.setOffline(true);
        try {
            const response = await page.reload();
            check(response.status() === 503, 'Previously visited account page was replayed offline');
            check(!(await page.locator('body').innerText()).includes('Browser QA oak bookshelf'), 'Offline page exposed prior conversation');
        } finally { await context.setOffline(false); }
        await page.goto(network + '/account/messages');
        check((await page.locator('body').innerText()).includes('Browser QA oak bookshelf'), 'Online private session failed after recovery');
        await context.close();

        // Intercept the same-origin utility endpoint only. No real provider request.
        const weatherContext = await browser.newContext({ viewport: { width: 390, height: 900 }, timezoneId: 'Asia/Tokyo', serviceWorkers: 'block' });
        const weatherPage = await weatherContext.newPage();
        let calls = 0;
        await weatherPage.route('**/local-weather/*', route => {
            calls++;
            return route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({weather: {
                temperature_c: -12, condition: 'Cloudy', observed_at: Math.floor(Date.now() / 1000)
            }}) });
        });
        await weatherPage.goto(local);
        await weatherPage.locator('[data-manitoba-clock]').first().waitFor({ state: 'attached' });
        check(calls === 0, 'Hidden mobile drawer fetched weather');
        await weatherPage.locator('#site-menu-open').click();
        await weatherPage.locator('.drawer-local-context [data-weather-value]').waitFor({ state: 'visible' });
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
        await weatherContext.close();
        console.log('PASS: real service worker offline navigation, per-host release identity, no caches, responsive weather and Manitoba clock.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
