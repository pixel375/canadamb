const assert = require('node:assert/strict');
const { devices, webkit } = require('playwright');
const hosts = ['http://canadamb.localhost:8000', 'http://brandonmb.localhost:8000'];
const replies = ['WebKit QA reply from CanadaMB.', 'WebKit QA reply from BrandonMB.'];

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
                const desktop = await browser.newPage({ viewport: { width: 1366, height: 900 }, serviceWorkers: 'block' });
                try {
                    for (const profilePage of [page, desktop]) {
                        for (const status of ['unclaimed', 'claimed']) {
                            const response = await profilePage.goto(host + '/businesses/webkit-' + status);
                            assert(response?.ok(), 'Business profile unavailable: ' + host + ' ' + status);
                            assert.equal(await profilePage.getByRole('heading', { name: 'Own this business?' }).count(), status === 'unclaimed' ? 1 : 0);
                            assert.equal(await profilePage.getByRole('heading', { name: 'Hours', exact: true }).count(), 1);
                            assert.equal(await profilePage.locator('.business-hours dt').count(), 7);
                            assert.match(await profilePage.locator('.business-hours dd').first().innerText(), /9 a.m.–noon, 1–5 p.m./);
                            assert.equal(await profilePage.locator('.business-hours dd').nth(5).innerText(), 'Closed');
                            assert.equal(await profilePage.locator('.business-hours dd').nth(6).innerText(), 'Unavailable');
                            assert(await profilePage.evaluate(() => {
                                const claim = document.querySelector('.business-claim-panel')?.getBoundingClientRect();
                                const about = document.querySelector('#business-about').closest('.panel').getBoundingClientRect();
                                const contact = document.querySelector('#business-contact').closest('.panel').getBoundingClientRect();
                                const gap = innerWidth <= 850 ? contact.top - about.bottom : contact.left - about.right;
                                return gap >= 12 && gap <= 24 && (!claim || (about.top - claim.bottom >= 12 && about.top - claim.bottom <= 24))
                                    && document.documentElement.scrollWidth <= innerWidth + 1;
                            }), 'Unexpected profile spacing or overflow on ' + host);
                        }
                        const multiple = await profilePage.goto(host + '/businesses/webkit-location-contacts');
                        assert(multiple?.ok());
                        const cards = profilePage.locator('.business-branch-contact');
                        assert.equal(await cards.count(), 2);
                        assert.match(await cards.first().innerText(), /20 Fixture Lane[\s\S]*9 am–5 pm[\s\S]*204-555-0100/);
                        assert.match(await cards.last().innerText(), /30 Fixture Lane[\s\S]*Closed[\s\S]*204-555-0101/);
                        assert(await profilePage.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
                    }
                } finally {
                    await desktop.close();
                }
                assert((await page.goto(host + '/'))?.ok());
                console.log('PASS: WebKit mobile and desktop business profiles, branch contacts, claims, hours, and card spacing: ' + host);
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

                assert((await app.goto(host + '/businesses/webkit-location-contacts'))?.ok());
                await app.locator('.business-claim-panel summary').click();
                const locations = app.getByRole('group', { name: 'Locations you own' });
                const first = locations.getByRole('checkbox', { name: /20 Fixture Lane/ });
                const second = locations.getByRole('checkbox', { name: /30 Fixture Lane/ });
                await first.check();
                assert(!(await second.isChecked()));
                await second.check();
                assert(await first.isChecked() && await second.isChecked());
                await app.getByRole('link', { name: 'Include locations on other profiles', exact: true }).click();
                await app.waitForURL(url => url.pathname === '/businesses/webkit-location-contacts/claim-locations');
                const claimSearch = app.locator('#claim-location-search');
                await claimSearch.locator('input[name=q]').fill('Separate Westman');
                await claimSearch.getByRole('button', { name: 'Search', exact: true }).click();
                await app.getByRole('checkbox', { name: /80 Fixture Lane/ }).check();
                await app.getByRole('checkbox', { name: /20 Fixture Lane/ }).check();
                await claimSearch.getByRole('button', { name: 'Continue', exact: true }).click();
                await app.getByRole('button', { name: 'Submit claim', exact: true }).waitFor();
                assert.equal(await app.locator('input[type=hidden][name="branch_ids[]"]').count(), 2);
                console.log('PASS: WebKit combines locations on separate profiles into one claim: ' + host);

                const businessCreate = '/account/businesses/new';
                assert((await app.goto(host + businessCreate))?.ok());
                assert.equal(new URL(app.url()).pathname, businessCreate, 'Business creation URL changed');
                const newBusiness = app.locator('form#create-business');
                assert.equal(await newBusiness.count(), 1, 'Missing creation form on ' + host);
                const draftName = (host === hosts[0] ? 'Brandon Circle' : 'Prairie Circle') + ' WebKit cafe';
                await newBusiness.locator('input[name=name]').fill(draftName);
                await newBusiness.locator('select[name=category]').selectOption('services');
                await newBusiness.locator('input[name=address]').fill('20 Fixture Ln.');
                if (host === hosts[0]) await newBusiness.locator('[name=location_id]').selectOption({ label: 'Brandon' });
                await newBusiness.getByRole('button', { name: 'Submit profile' }).click();
                await app.waitForURL(url => url.pathname === businessCreate && url.hash === '#business-matches');
                const matches = app.locator('#business-matches');
                await matches.getByRole('heading', { name: 'Is this your business?' }).waitFor();
                const claim = matches.getByRole('link', { name: 'Claim this business', exact: true });
                const claimUrl = new URL(await claim.getAttribute('href'), host);
                assert(claimUrl.origin === host && claimUrl.searchParams.has('claim_location'));
                assert((await app.goto(claimUrl.href))?.ok());
                assert(await app.getByRole('checkbox', { name: /20 Fixture Lane/ }).isChecked());
                assert((await app.goto(host + businessCreate))?.ok());
                assert.equal(await newBusiness.locator('input[name=name]').inputValue(), draftName);
                await matches.getByRole('button', { name: 'This is not my business — Continue', exact: true }).click();
                await app.waitForURL(url => url.origin === host && url.pathname === '/account/businesses');
                await app.getByRole('heading', { name: draftName, exact: true }).waitFor();
                console.log('PASS: WebKit normalized business match, selected claim branch and continuation with preserved draft: ' + host);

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
                    const [navigation] = await Promise.all([
                        app.waitForNavigation({ waitUntil: 'domcontentloaded' }),
                        link.click(),
                    ]);
                    await app.waitForURL(url => url.origin === host && url.pathname === path);
                    assert(navigation?.ok(), 'Protected navigation failed: ' + path);
                    assert.match(navigation.headers()['cache-control'] || '', /no-store/i, 'Protected page can be cached: ' + path);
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
                const reply = replies[hosts.indexOf(host)];
                if (host === hosts[1])
                    await app.locator('.chat-message.is-own').getByText(replies[0], { exact: true }).waitFor();
                const composer = app.locator('form.chat-composer');
                const action = await composer.getAttribute('action');
                assert(action);
                const postUrl = new URL(action, app.url());
                assert.equal(postUrl.origin, host, 'Reply form switches portal');
                assert.equal(postUrl.pathname, threadPath);
                await composer.getByRole('textbox', { name: 'Message' }).fill(reply);
                const [afterReply] = await Promise.all([
                    app.waitForNavigation({ waitUntil: 'domcontentloaded' }),
                    composer.getByRole('button', { name: 'Reply', exact: true }).click(),
                ]);
                assert(afterReply?.ok() && new URL(app.url()).origin === host);
                assert.equal(new URL(app.url()).pathname, threadPath);
                assert.match(afterReply.headers()['cache-control'] || '', /no-store/i);
                assert.equal(new URL(app.url()).searchParams.get('browse'), host === hosts[0] ? '' : null);
                const sent = app.locator('.chat-message.is-own').getByText(reply, { exact: true });
                await sent.waitFor();
                assert.equal(await sent.count(), 1, 'Reply was duplicated');
                assert.equal(await composer.getByRole('textbox', { name: 'Message' }).inputValue(), '', 'Successful reply did not clear composer');
                const refreshed = await app.reload();
                assert(refreshed?.ok() && new URL(app.url()).origin === host);
                assert.match(refreshed.headers()['cache-control'] || '', /no-store/i);
                await sent.waitFor();
                assert.equal(await sent.count(), 1, 'Reply did not persist exactly once after refresh');
                await follow(app.getByRole('link', { name: 'Back to messages', exact: true }), '/account/messages');
                await thread.getByText('You: ' + reply, { exact: true }).waitFor();
                await follow(tab('/account/notifications'), '/account/notifications');
                await follow(tab('/account/messages'), '/account/messages');
                assert(committed.length >= 5 && committed.every(origin => origin === host), 'Authenticated internal navigation crossed an origin');
                console.log('PASS: authenticated WebKit simulated standalone inbox, conversation, real reply, refresh, return and notifications stay within portal scope: ' + host);

                if (host === hosts[1]) {
                    // Both hosts have real authenticated sessions in this context.
                    // Use the visible logout control, then probe only disposable
                    // protected routes. Cross-origin auth redirects are expected here.
                    assert((await app.goto(host + '/account/settings'))?.ok());
                    await app.getByText('Sign out everywhere', { exact: true }).click();
                    await app.getByRole('button', { name: 'Confirm sign out everywhere', exact: true }).click();
                    await app.waitForURL(url => url.origin === host && url.pathname === '/');
                    for (const protectedHost of hosts) {
                        const guest = await app.goto(protectedHost + '/account/messages');
                        assert(guest?.ok(), 'Signed-out login response unavailable');
                        assert.equal(new URL(app.url()).origin, hosts[0]);
                        assert.equal(new URL(app.url()).pathname, '/login');
                        await app.getByRole('button', { name: 'Sign in', exact: true }).waitFor();
                        assert.equal(await app.locator('a.message-thread').count(), 0, 'Signed-out inbox leaked a conversation');
                    }
                    console.log('PASS: WebKit network-wide sign-out invalidates both protected inbox sessions');
                }
            } finally {
                await normal.close();
                await standalone.close();
            }
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
