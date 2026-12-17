const assert = require('node:assert/strict');
const { devices, webkit } = require('playwright');
const hosts = ['http://canadamb.localhost:8000', 'http://brandonmb.localhost:8000'];

(async () => {
    const browser = await webkit.launch({ headless: true });
    try {
        for (const host of hosts) {
            const normal = await browser.newContext({ ...devices['iPhone 13'], serviceWorkers: 'block' });
            const standalone = await browser.newContext({ ...devices['iPhone 13'], serviceWorkers: 'block' });
            await standalone.addInitScript(() => {
                Object.defineProperty(navigator, 'standalone', { value: true });
            });
            try {
                const page = await normal.newPage();
                const entry = await page.goto(host + '/');
                assert(entry?.ok() && new URL(page.url()).origin === host, 'Synthetic site scope changed: ' + host);
                assert.match(entry.headers()['x-robots-tag'] || '', /noindex/i, 'Private noindex missing');
                const manifestHref = await page.locator('link[rel="manifest"]').getAttribute('href');
                assert(manifestHref);
                const manifestUrl = new URL(manifestHref, host);
                assert.equal(manifestUrl.origin, host);
                const response = await normal.request.get(manifestUrl.href);
                assert(response.ok() && new URL(response.url()).origin === host);
                const manifest = await response.json();
                assert.equal(manifest.display, 'standalone');
                assert.equal(new URL(manifest.start_url, host).origin, host);
                assert.equal(new URL(manifest.scope || '/', host).origin, host);
                assert(Array.isArray(manifest.icons) && manifest.icons.length >= 2);
                for (const icon of manifest.icons)
                    assert.equal(new URL(icon.src, host).origin, host);
                const helpButton = page.getByRole('button', { name: 'App installation help', exact: true });
                await helpButton.waitFor();
                await helpButton.focus();
                await page.keyboard.press('Enter');
                const help = page.locator('#pwa-install-help[role=status]');
                await help.waitFor();
                assert.match(await help.innerText(), /In Safari.*Add to Home Screen/i);
                await page.keyboard.press('Enter');
                await help.waitFor({ state: 'hidden' });
                const app = await standalone.newPage();
                assert((await app.goto(host + '/'))?.ok());
                await app.locator('#pwa-install').waitFor({ state: 'attached' });
                assert(await app.locator('#pwa-install').evaluate(el => el.hidden), 'Already-installed help was not hidden');
                console.log('PASS: WebKit iPhone-style Safari help, same-site manifest and standalone suppression: ' + host);

                // Establish ordinary central authentication and, for the child,
                // its real SSO session before judging in-app navigation.
                assert((await app.goto(hosts[0] + '/login'))?.ok());
                await app.getByLabel('Email').fill('webkit-member@example.test');
                await app.locator('input[name=password]').fill('webkit-qa-password-only');
                await app.getByRole('button', { name: 'Sign in', exact: true }).click();
                await app.waitForURL(url => url.origin === hosts[0] && url.pathname !== '/login');
                const inbox = await app.goto(host + '/account/messages');
                assert(inbox?.ok() && new URL(app.url()).origin === host);
                assert.match(inbox.headers()['cache-control'] || '', /no-store/i);
                await app.getByRole('heading', { name: 'Messages', exact: true }).waitFor();

                if (host === hosts[0]) {
                    assert((await app.goto(host + '/communities'))?.ok());
                    await app.locator('#community-location').selectOption('winnipeg');
                    await app.getByRole('button', { name: 'Set location', exact: true }).click();
                    await app.waitForURL(url => url.origin === host && url.searchParams.get('location') === 'winnipeg');
                }
                assert((await app.goto(host + (host === hosts[0] ? '/?location=' : '/')))?.ok());
                const scope = new URL(manifest.scope || '/', host);
                const committed = [];
                app.on('framenavigated', frame => {
                    if (frame === app.mainFrame()) committed.push(new URL(frame.url()).origin);
                });
                const follow = async (link, path) => {
                    await link.waitFor();
                    const href = await link.getAttribute('href');
                    assert(href, 'Missing in-app link: ' + path);
                    const destination = new URL(href, app.url());
                    assert.equal(destination.origin, host, 'In-app link switched portal');
                    assert(destination.pathname.startsWith(scope.pathname), 'Link falls outside install scope');
                    assert.equal(destination.pathname, path);
                    assert([null, '', '_self'].includes(await link.getAttribute('target')), 'Link opens a separate window');
                    await link.click();
                    await app.waitForURL(url => url.origin === host && url.pathname === path);
                    assert.equal(standalone.pages().length, 1, 'Navigation opened a new page');
                    assert(await app.evaluate(() => navigator.standalone === true && document.documentElement.scrollWidth <= innerWidth + 1),
                        'Simulated standalone document lost its state or overflows');
                    const ownManifest = await app.locator('link[rel="manifest"]').getAttribute('href');
                    assert(ownManifest && new URL(ownManifest, app.url()).origin === host);
                    assert.match(await app.locator('meta[name="robots"]').getAttribute('content'), /noindex/i);
                    assert.equal(new URL(app.url()).searchParams.get('browse'), host === hosts[0] ? '' : null);
                };
                const tab = path => app.locator('.mobile-tab-bar a[href^="' + path + '"]');
                await follow(tab('/account/messages'), '/account/messages');
                const thread = app.locator('a.message-thread').filter({ hasText: 'WebKit QA bookshelf' });
                await thread.waitFor();
                const threadHref = await thread.getAttribute('href');
                assert(threadHref, 'Missing disposable conversation link');
                const threadPath = new URL(threadHref, host).pathname;
                assert.match(threadPath, /^\/account\/messages\/[1-9][0-9]*$/);
                await follow(thread, threadPath);
                await app.getByText('WebKit private inbox fixture.', { exact: true }).waitFor();
                await follow(app.getByRole('link', { name: 'Back to messages', exact: true }), '/account/messages');
                await follow(tab('/account/notifications'), '/account/notifications');
                await follow(tab('/account/messages'), '/account/messages');
                assert(committed.length >= 5 && committed.every(origin => origin === host), 'Authenticated internal navigation crossed an origin');
                console.log('PASS: authenticated WebKit simulated standalone inbox, conversation, return and notifications stay within portal scope: ' + host);
            } finally {
                await normal.close();
                await standalone.close();
            }
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
