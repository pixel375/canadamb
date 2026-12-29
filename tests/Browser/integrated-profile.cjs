const { chromium } = require('playwright');
const fs = require('node:fs');
const main = 'http://canadamb.localhost:8001';
const city = 'http://brandonmb.localhost:8001';
const check = (condition, message) => { if (!condition) throw new Error(message); };

const http = require('node:http');
async function pwaAcceptance(browser, storageState, check) {
    let disconnected = false;
    const proxy = http.createServer((req, res) => {
        if (disconnected) { req.socket.destroy(); return; }
        const upstream = http.request({ hostname: '127.0.0.1', port: 8001, path: req.url,
            method: req.method, headers: { ...req.headers, connection: 'close' } }, incoming => {
            res.writeHead(incoming.statusCode, { ...incoming.headers, connection: 'close' });
            incoming.pipe(res);
        });
        upstream.on('error', () => res.destroy());
        req.pipe(upstream);
    });
    await new Promise((resolve, reject) => {
        proxy.once('error', reject);
        proxy.listen(8005, '127.0.0.1', resolve);
    });
    const offline = await browser.newContext({ viewport: { width: 390, height: 900 } });
    try {
        const page = await offline.newPage();
        for (const [host, name] of [['http://canadamb.localhost:8005', 'CanadaMB'], ['http://brandonmb.localhost:8005', 'BrandonMB']]) {
            await page.goto(host);
            await page.waitForFunction(() => !!navigator.serviceWorker.controller);
            disconnected = true;
            try {
                const response = await page.goto(host + '/account/messages');
                check(response.status() === 503 && response.fromServiceWorker(), 'Offline navigation not handled by worker');
                await page.getByRole('heading', { name: 'Connection unavailable', exact: true }).waitFor();
                check(await page.locator('form, input, script').count() === 0, 'Offline page has active controls');
            } finally { disconnected = false; }
            const reopen = page.getByRole('link', { name: 'Open community again', exact: true });
            check(await reopen.getAttribute('href') === '/', 'Offline return link is not local');
            const restored = page.waitForResponse(response => response.request().isNavigationRequest() && response.url() === host + '/');
            await reopen.click();
            check((await restored).ok(), 'Offline return link did not restore online page');
            await page.waitForURL(host + '/');
            const manifest = await page.evaluate(async () => (await fetch('/app.webmanifest')).json());
            check(manifest.name === name, 'Offline return changed community identity');
            check(await page.evaluate(async () => (await caches.keys()).length === 0), 'Offline return wrote a cache');
        }
    } finally {
        await offline.close();
        proxy.closeAllConnections();
        await new Promise(resolve => proxy.close(resolve));
    }
    const updates = await browser.newContext({ storageState, viewport: { width: 390, height: 900 } });
    try {
        await updates.addInitScript(() => {
            const qa = window.qaPwaUpdate = { offset: 0, attempts: 0, failures: 0, successes: 0, registered: false };
            const now = Date.now.bind(Date);
            Date.now = () => now() + qa.offset;
            const register = navigator.serviceWorker.register.bind(navigator.serviceWorker);
            navigator.serviceWorker.register = async (...args) => {
                const registration = await register(...args);
                const update = registration.update.bind(registration);
                registration.update = async () => {
                    qa.attempts++;
                    if (qa.attempts === 1) {
                        qa.failures++;
                        throw new Error('Synthetic update failure');
                    }
                    const result = await update();
                    qa.successes++;
                    return result;
                };
                qa.registered = true;
                return registration;
            };
        });
        const page = await updates.newPage();
        for (const host of [main, city]) {
            await page.goto(host + '/marketplace/new' + (host === main ? '?location=brandon' : ''));
            await page.waitForFunction(() => window.qaPwaUpdate?.registered && !!navigator.serviceWorker.controller);
            const title = page.locator('form[data-listing-review] [name=title]');
            const draft = 'Unsaved PWA reconnect fixture';
            await title.fill(draft);
            const original = page.url();
            const reconnect = async minutes => page.evaluate(value => {
                window.qaPwaUpdate.offset = value * 60 * 1000;
                window.dispatchEvent(new Event('online'));
            }, minutes);
            await reconnect(1);
            check(await page.evaluate(() => window.qaPwaUpdate.attempts) === 0, 'Update check ignored bounded interval');
            await reconnect(31);
            await page.waitForFunction(() => window.qaPwaUpdate.failures === 1);
            await reconnect(32);
            check(await page.evaluate(() => window.qaPwaUpdate.attempts) === 1, 'Failed update retried immediately');
            await reconnect(62);
            await page.waitForFunction(() => window.qaPwaUpdate.successes === 1);
            check(await page.evaluate(() => window.qaPwaUpdate.attempts) === 2, 'Update retry duplicated');
            check(page.url() === original && await title.inputValue() === draft, 'Update/reconnect lost unsaved form');
        }
    } finally { await updates.close(); }
    console.log('PASS: QA-03/04 actual offline return link and bounded failed-update retry with unsaved draft retained on both portals');
}

(async () => {
    fs.mkdirSync('test-results', { recursive: true });
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
    const page = await context.newPage();
    const visit = async (host, path) => {
        const response = await page.goto(host + path);
        check(response?.ok() && new URL(page.url()).origin === host, 'Integrated page unavailable: ' + host + path);
        check(response.headers()['x-robots-tag']?.includes('noindex'), 'Private noindex header missing: ' + path);
        return response;
    };
    try {
        await visit(main, '/login');
        await page.getByLabel('Email').fill('browser-notifications@example.test');
        await page.locator('input[name=password]').fill('browser-qa-password-only');
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL(url => url.pathname !== '/login');
        // A normal protected child route must use the locally provisioned
        // OAuth/PKCE flow, not a fixture cookie or authentication bypass.
        for (const host of [main, city]) {
            for (const width of [390, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                await page.emulateMedia({ colorScheme: width === 390 ? 'dark' : 'light' });
                await visit(host, '/account/saved');
                // Use a real first Tab, not programmatic focus: the shortcut must be
                // both reachable and actually painted above the masthead.
                const skip = page.getByRole('link', { name: 'Skip to content', exact: true });
                await page.keyboard.press('Tab');
                const revealed = await skip.evaluate(el => {
                    const box = el.getBoundingClientRect();
                    const x = box.left + box.width / 2, y = box.top + box.height / 2;
                    return document.activeElement === el && el.contains(document.elementFromPoint(x, y));
                });
                check(revealed, 'Focused skip link obscured or unreachable at ' + width + 'px: ' + host);
                await page.keyboard.press('Enter');
                check(await page.getByRole('main').evaluate(el => document.activeElement === el), 'Skip link did not move focus to main content: ' + host);
                if (width === 390) {
                    const openMenu = page.locator('#site-menu-open');
                    const drawer = page.locator('#site-drawer');
                    const closeMenu = drawer.locator('#site-menu-close');
                    await openMenu.focus();
                    await page.keyboard.press('Enter');
                    await drawer.waitFor({ state: 'visible' });
                    check(await openMenu.getAttribute('aria-expanded') === 'true' &&
                        await drawer.evaluate(el => el.matches(':modal')), 'Navigation did not open as an expanded modal: ' + host);
                    check((await drawer.ariaSnapshot()).includes('dialog "') &&
                        await closeMenu.evaluate(el => document.activeElement === el), 'Navigation lacks a spoken dialog name or initial close focus: ' + host);
                    await page.keyboard.press('Tab');
                    check(await drawer.evaluate(el => el.contains(document.activeElement)), 'Tab escaped the navigation drawer: ' + host);
                    await page.keyboard.press('Shift+Tab');
                    check(await closeMenu.evaluate(el => document.activeElement === el), 'Shift+Tab did not return to the close button: ' + host);
                    await page.keyboard.press('Escape');
                    await drawer.waitFor({ state: 'hidden' });
                    await page.waitForFunction(() => document.querySelector('#site-menu-open')?.getAttribute('aria-expanded') === 'false');
                    check(await openMenu.evaluate(el => document.activeElement === el), 'Escape did not restore navigation focus: ' + host);
                    await page.keyboard.press('Enter');
                    await drawer.waitFor({ state: 'visible' });
                    await page.setViewportSize({ width: 1440, height: 900 });
                    await drawer.waitFor({ state: 'hidden' });
                    await page.waitForFunction(() => document.activeElement?.matches('.masthead .brand'));
                    await page.setViewportSize({ width, height: 900 });
                }
                await page.getByRole('heading', { name: 'Saved listings', exact: true }).waitFor();
                check(await page.getByRole('link', { name: 'Browser QA oak bookshelf', exact: true }).count() > 0, 'Existing ordinary bookmark missing');
                const saved = page.locator('.saved-navigation');
                check(await saved.locator('a[href^="/account/saved-jobs"]').count() === 1, 'Ordinary job bookmarks missing');
                for (const path of ['/account/marketplace-searches', '/account/job-searches', '/account/saved-properties']) {
                    check(await saved.locator('a[href^="' + path + '"]').count() === 0, 'Disabled saved feature shown: ' + path);
                    const response = await page.request.get(host + path, { maxRedirects: 0 });
                    check(response.status() === 404, 'Disabled route returned ' + response.status() + ': ' + path);
                }
                await visit(host, '/account/saved-jobs');
                check(await page.getByRole('heading', { name: 'Saved jobs', exact: true }).isVisible(), 'Ordinary job bookmark page missing');
                await visit(host, '/marketplace?q=oak');
                check(await page.getByText('Save this Marketplace search', { exact: true }).count() === 0, 'Retired Marketplace save search shown');
                await visit(host, '/jobs?q=technician');
                check(await page.locator('form[action^="/account/job-searches"]').count() === 0, 'Retired job search form shown');
                const scope = host === main ? '&location=brandon' : '';
                await visit(host, '/events?q=Browser+discovery&category=community' + scope);
                const period = page.locator('#event-period');
                await period.focus();
                await period.selectOption('weekend');
                await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('period') === 'weekend');
                check(await period.inputValue() === 'weekend', 'Weekend selection not retained');
                await period.selectOption('week');
                await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('period') === 'week');
                check(await period.inputValue() === 'week', 'Seven-day selection not retained');
                check(await page.locator('details.search-disclosure').evaluate(el => !el.open), 'Event filters should stay collapsed');
                const card = page.locator('.event-discovery-card').filter({ has: page.getByRole('link', { name: 'Browser discovery weekend Brandon', exact: true }) });
                check(await card.count() === 1, 'Brandon event missing');
                check(await page.locator('.event-discovery-card').count() === 1, 'Location filter not preserved');
                check(await card.getByText('Date only · Time not specified', { exact: true }).isVisible(), 'Date-only label missing');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Events browse layout overflows');
                const original = new URL(page.url());
                await card.getByRole('link', { name: 'Browser discovery weekend Brandon', exact: true }).click();
                await page.waitForURL(url => url.origin === host && /^\/events\/\d+$/.test(url.pathname));
                check(await page.getByRole('link', { name: 'Join event discussion' }).isVisible(), 'Linked discussion missing');
                check(await page.locator('a[href="#event-details"]').count() === 0, 'Event detail repeats its section link');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Event detail layout overflows');
                const back = page.getByRole('link', { name: 'Back to results', exact: true });
                await back.focus();
                await page.keyboard.press('Enter');
                await page.waitForURL(url => url.pathname === '/events');
                const returned = new URL(page.url());
                check(returned.origin === original.origin && [...original.searchParams].every(([k, v]) => returned.searchParams.get(k) === v), 'Filtered results not restored');
                check(await card.count() === 1 && await period.inputValue() === 'week', 'Return lost selected result or date');
                await visit(host, '/events?period=weekend&q=No+matching+discovery+fixture' + scope);
                check(await page.getByText('No upcoming events match these filters.', { exact: true }).isVisible(), 'Events empty state missing');

                await visit(host, '/events?month=2026-12&category=community' + scope);
                check(await page.locator('main select[name="category"]').count() === 1, 'Events has duplicate category controls');
                check(await page.locator('main select[name="period"]').count() === 1, 'Events has duplicate period controls');
                await page.locator('#event-category').selectOption('sports');
                await page.waitForURL(url => url.searchParams.get('category') === 'sports' && url.searchParams.get('month') === '2026-12');
                await page.locator('#event-calendar-month').fill('2027-01');
                await page.waitForURL(url => url.searchParams.get('month') === '2027-01' && url.searchParams.get('category') === 'sports');
                check(await page.locator('details.browse-sidebar').evaluate(el => !el.open), 'Calendar navigation opened advanced filters');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Calendar layout overflows');
                await visit(host, '/account/notifications');
                check(await page.locator('details.notification-settings').count() === 1, 'Integrated notification preferences missing');
                check(await page.locator('[data-push-register]').count() === 0, 'Push registration exposed without valid key');
                check(await page.locator('select[name=job_summary]').count() === 0, 'Retired alert preferences exposed');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Integrated notification layout overflows');
            }
        }
        // Existing Other/Rural middleware resolves the name to a usable
        // hidden community. Follow the actual links, not guessed slugs.
        await page.setViewportSize({ width: 390, height: 900 });
        await visit(main, '/events?location=other-rural&custom_community=Discovery%20Rural%20Fixture&q=Browser+discovery');
        const customSlug = new URL(page.url()).searchParams.get('location');
        check(customSlug?.startsWith('custom-'), 'Other/Rural event filter not resolved');
        await page.locator('#event-period').selectOption('weekend');
        await page.waitForURL(url => url.searchParams.get('period') === 'weekend');
        const customCard = page.locator('.event-discovery-card');
        check(await customCard.count() === 1, 'Rural selection did not scope results');
        await customCard.getByRole('link', { name: 'Browser discovery weekend Discovery Rural Fixture', exact: true }).click();
        await page.getByRole('link', { name: 'Back to results', exact: true }).click();
        await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('location') === customSlug);
        check(await customCard.count() === 1 && new URL(page.url()).searchParams.get('period') === 'weekend', 'Rural return lost selection');

        await visit(main, '/events?location=&q=Browser+discovery');
        await page.locator('#event-period').selectOption('weekend');
        await page.waitForURL(url => url.searchParams.get('period') === 'weekend');
        check(new URL(page.url()).searchParams.get('location') === '', 'Explicit All Manitoba shortcut lost scope');
        check(await page.locator('.event-discovery-card').count() === 3, 'All Manitoba results not restored');
        await page.locator('.event-discovery-card').getByRole('link', { name: 'Browser discovery weekend Brandon', exact: true }).click();
        await page.getByRole('link', { name: 'Back to results', exact: true }).click();
        await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('location') === '');
        check(await page.locator('.event-discovery-card').count() === 3 && new URL(page.url()).searchParams.get('period') === 'weekend', 'All Manitoba return lost selection');
        console.log('PASS: mobile Events discovery and same-portal return with canonical town, hidden Other/Rural and explicit All Manitoba scope');
        // H02 / QA-09: ordinary claim and independent review through rendered forms.
        const claimTitle = 'Browser QA unclaimed ownership fixture';
        const claimPath = '/businesses/browser-qa-unclaimed-ownership';
        const claimEvidence = 'Synthetic ownership evidence for independent browser acceptance only.';
        const claimEmail = 'claim-private@example.test';
        await visit(city, claimPath);
        await page.locator('details > summary').filter({ hasText: /^Claim business$/ }).click();
        const claimForm = page.locator('form[action$="/claim"]');
        await claimForm.locator('[name=contact_email]').fill(claimEmail);
        await claimForm.locator('[name=evidence]').fill(claimEvidence);
        await claimForm.getByRole('button', { name: 'Claim business', exact: true }).click();
        await page.waitForURL(url => url.origin === city && url.pathname === '/account/businesses');
        for (const host of [main, city]) {
            await visit(host, '/account/businesses');
            const pending = page.locator('.item-row').filter({ has: page.getByRole('heading', { name: claimTitle, exact: true }) });
            check(await pending.locator('[data-status=pending]').count() === 1, 'Pending claim missing');
            check(await page.locator('section[aria-label="Managed business profiles"]').getByRole('heading', { name: claimTitle, exact: true }).count() === 0, 'Premature ownership granted');
            await visit(host, claimPath);
            check(!(await page.locator('main').innerText()).includes(claimEvidence), 'Private claim evidence exposed');
        }
        // Reuse only the normally authenticated administrator's own session
        // for later independent review; never share member or seller state.
        let independentReviewerState;
        const reviewerContext = await browser.newContext({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
        try {
            const reviewer = await reviewerContext.newPage();
            await reviewer.goto(main + '/login');
            await reviewer.getByLabel('Email').fill('browser-admin@example.test');
            await reviewer.locator('input[name=password]').fill('browser-qa-admin-password-only');
            await reviewer.getByRole('button', { name: 'Sign in', exact: true }).click();
            await reviewer.waitForURL(url => url.pathname !== '/login');
            await reviewer.goto(main + '/admin/business-review');
            const card = reviewer.locator('#claims article').filter({ has: reviewer.getByRole('heading', { name: claimTitle, exact: true }) });
            await card.waitFor();
            check((await card.innerText()).includes(claimEvidence), 'Reviewer cannot see submitted evidence');
            const claimReference = (await card.innerText()).match(/Claim #(\d+)/)?.[1];
            check(!!claimReference, 'Claim review reference missing');
            const filters = reviewer.locator('details.saved-search-disclosure').filter({ has: reviewer.locator('select[name=kind]') });
            await filters.locator('summary').click();
            await filters.locator('select[name=kind]').selectOption('claims');
            await filters.locator('input[name=reference]').fill(claimReference);
            await filters.getByRole('button', { name: 'Filter reviews', exact: true }).click();
            await reviewer.waitForURL(url => url.searchParams.get('kind') === 'claims' && url.searchParams.get('reference') === claimReference);
            await card.waitFor();
            check(await reviewer.locator('#profiles').count() === 0 && await reviewer.locator('#claims article').count() === 1, 'Exact claim filter did not isolate review record');
            await card.locator('[name=notes]').fill('Synthetic independent review of disposable fixture.');
            await card.getByRole('button', { name: 'Approve', exact: true }).click();
            await reviewer.waitForURL(url => url.pathname === '/admin/business-review' && url.hash === '#claims' && url.searchParams.get('reference') === claimReference);
            independentReviewerState = await reviewerContext.storageState();
        } finally { await reviewerContext.close(); }
        for (const host of [main, city]) {
            await visit(host, '/account/businesses');
            const owned = page.locator('section[aria-label="Managed business profiles"] article').filter({ has: page.getByRole('heading', { name: claimTitle, exact: true }) });
            await owned.getByRole('link', { name: 'Manage profile' }).waitFor();
            check((await owned.innerText()).includes('Owner'), 'Approved owner role missing');
            await owned.getByRole('link', { name: 'Manage profile' }).click();
            await page.waitForURL(url => url.origin === host && /^\/account\/businesses\/\d+$/.test(url.pathname));
            await visit(host, claimPath);
            check(await page.getByText('Owner-managed profile', { exact: true }).count() === 0, 'Legacy owner-managed label should be removed');
            check(!(await page.locator('main').innerText()).includes(claimEmail), 'Private claim contact exposed');
        }
        console.log('PASS: H02/QA-09 ordinary ownership claim, independent moderator approval and mirrored management access');

        // H03/B12: use the already independently approved owner, not another claim
        // or another login. Ordinary profile edits apply immediately across branches.
        let previousHours = null;
        for (const [host, hours] of [[main, 'Monday to Friday 9 am to 5 pm; serving Brandon and nearby communities.'], [city, 'Tuesday to Saturday 10 am to 6 pm; serving Brandon and rural customers.']]) {
            await page.setViewportSize({ width: 390, height: 700 });
            const scoped = host === main ? '?browse=brandon' : '';
            await visit(host, '/account/businesses' + scoped);
            const owned = page.locator('section[aria-label="Managed business profiles"] article').filter({ has: page.getByRole('heading', { name: claimTitle, exact: true }) });
            const manage = owned.getByRole('link', { name: 'Manage profile', exact: true });
            await manage.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && /^\/account\/businesses\/\d+$/.test(url.pathname));
            const editPath = new URL(page.url()).pathname;
            const overview = page.getByRole('region', { name: 'Business overview' });
            await overview.getByText('Your profile is public on this portal.', { exact: true }).waitFor();
            const editShortcut = overview.getByRole('link', { name: 'Edit profile information', exact: true });
            await editShortcut.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && url.pathname === editPath && url.hash === '#profile-information');
            check(new URL(page.url()).hash === '#profile-information', 'Profile edit shortcut did not land at form');
            const profile = page.locator('form').filter({ has: page.locator('#profile-information') });
            await profile.getByText('Saving profile information updates the approved profile immediately. Hours and service area apply to all branches.', { exact: true }).waitFor();
            const field = profile.getByLabel('Business-wide hours and service area');
            if (previousHours !== null) check(await field.inputValue() === previousHours, 'Mirrored editor lost saved hours');
            const description = await profile.locator('[name=description]').inputValue();
            await field.fill(hours);
            await field.focus();
            await page.keyboard.press('Tab');
            check(await profile.locator('[name=website]').evaluate(el => el === document.activeElement), 'Hours field not in natural keyboard sequence');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Owner editor overflows mobile viewport');
            await profile.getByRole('button', { name: 'Save profile', exact: true }).click();
            await page.getByText('Business profile saved.', { exact: true }).waitFor();
            check(new URL(page.url()).origin === host && new URL(page.url()).pathname === editPath, 'Profile save left originating portal');
            check(await field.inputValue() === hours && await profile.locator('[name=description]').inputValue() === description, 'Profile save lost hours or unrelated description');
            check(await overview.locator('[data-status=active]').count() === 1, 'Ordinary profile edit changed approval status');
            const viewPublic = overview.getByRole('link', { name: 'View public profile', exact: false });
            await viewPublic.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && url.pathname === claimPath);
            await page.getByText(hours, { exact: true }).waitFor();
            if (host === main) check(new URL(page.url()).searchParams.get('browse') === 'brandon', 'Public profile lost browsing context');
            check(!(await page.locator('main').innerText()).includes(claimEmail), 'Private ownership evidence appeared in public profile');
            previousHours = hours;
        }
        for (const host of [main, city]) {
            await visit(host, claimPath);
            await page.getByText(previousHours, { exact: true }).waitFor();
        }
        console.log('PASS: H03/B12 owner dashboard, keyboard profile shortcut, shared hours edit, unchanged approval and same-portal public detail');


        // H04 / QA-09 / QA-10 / QA-13: ordinary employer submission, review,
        // keyboard discovery, bookmark and existing in-site status destination.
        const jobTitle = 'Browser QA ordinary employer posting';
        const jobApply = 'https://example.test/ordinary-employer-apply';
        const jobEmail = 'browser-recruitment@example.test';
        await visit(city, '/account/businesses');
        const employerCard = page.locator('section[aria-label="Managed business profiles"] article').filter({ has: page.getByRole('heading', { name: claimTitle, exact: true }) });
        const jobsLink = employerCard.getByRole('link', { name: 'Manage jobs' });
        const jobsPath = new URL(await jobsLink.getAttribute('href'), city).pathname;
        check(/^\/account\/businesses\/\d+\/jobs$/.test(jobsPath), 'Invalid employer jobs destination');
        await jobsLink.focus();
        await page.keyboard.press('Enter');
        await page.waitForURL(url => url.origin === city && url.pathname === jobsPath);
        const editor = page.locator('details.job-posting-editor');
        const editorSummary = editor.locator('summary');
        check(!(await editor.evaluate(el => el.open)), 'Job composer should start collapsed');
        await editorSummary.focus();
        await page.keyboard.press('Enter');
        check(await editor.evaluate(el => el.open), 'Keyboard did not open job composer');
        const jobForm = editor.locator('form');
        const branchSelect = jobForm.locator('[name=business_location_id]');
        check(await branchSelect.locator('option').count() === 1 && (await branchSelect.locator('option:checked').innerText()).includes('Brandon'), 'Local employer branch not fixed');
        check(await jobForm.getByRole('link', { name: 'How it works', exact: true }).count() === 0, 'Job form has redundant guidance');
        await page.keyboard.press('Tab');
        check(await branchSelect.evaluate(el => document.activeElement === el), 'Branch field is not keyboard reachable from the composer');
        await jobForm.locator('[name=title]').fill(jobTitle);
        await jobForm.locator('[name=employment_type]').selectOption('full-time');
        await jobForm.locator('[name=workplace]').selectOption('on-site');
        await jobForm.locator('[name=closing_on]').fill(new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10));
        await jobForm.locator('[name=pay_unit]').selectOption('hour');
        await jobForm.locator('[name=pay_min]').fill('25');
        await jobForm.locator('[name=pay_max]').fill('30');
        await jobForm.getByRole('checkbox', { name: 'Website', exact: true }).check();
        await jobForm.locator('[name=apply_url]').fill(jobApply);
        const recruitmentEmail = jobForm.locator('[name=application_email]');
        check(!(await recruitmentEmail.isVisible()), 'Unselected Email method exposes its field');
        await jobForm.getByRole('checkbox', { name: 'Email', exact: true }).check();
        await recruitmentEmail.fill(jobEmail);
        await jobForm.locator('[name=description]').fill('Disposable local employer job acceptance fixture.');
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Employer composer overflows at mobile width');
        const submitJob = jobForm.getByRole('button', { name: 'Submit posting', exact: true });
        await submitJob.focus();
        await page.keyboard.press('Enter');
        await page.getByText('Job submitted for review.', { exact: true }).waitFor();
        let jobPath;
        for (const host of [main, city]) {
            await visit(host, jobsPath);
            const posting = page.locator('section[aria-label="Your job postings"] article').filter({ has: page.getByRole('heading', { name: jobTitle, exact: true }) });
            check(await posting.locator('[data-status=pending]').count() === 1, 'Pending employer posting missing');
            const reference = await posting.getByText(/^Reference #\d+$/).innerText();
            const id = reference.slice('Reference #'.length);
            check(/^\d+$/.test(id), 'Invalid job reference');
            if (jobPath) check(jobPath === '/jobs/' + id, 'Mirrored job identity differs');
            jobPath = '/jobs/' + id;
            await visit(host, '/jobs?q=' + encodeURIComponent(jobTitle) + (host === main ? '&location=Brandon' : ''));
            check(await page.getByRole('link', { name: jobTitle, exact: true }).count() === 0, 'Pending job exposed in discovery');
            check((await page.request.get(host + jobPath)).status() === 404, 'Pending job detail accessible');
        }
        const jobReviewerContext = await browser.newContext({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
        try {
            const reviewer = await jobReviewerContext.newPage();
            await reviewer.goto(main + '/login');
            await reviewer.getByLabel('Email').fill('browser-admin@example.test');
            await reviewer.locator('input[name=password]').fill('browser-qa-admin-password-only');
            await reviewer.getByRole('button', { name: 'Sign in', exact: true }).click();
            await reviewer.waitForURL(url => url.pathname !== '/login');
            await reviewer.goto(main + '/admin/jobs?q=' + encodeURIComponent(jobTitle));
            const card = reviewer.locator('article.admin-review-card').filter({ has: reviewer.getByRole('heading', { name: jobTitle, exact: true }) });
            await card.waitFor();
            check(await card.locator('[data-status=pending]').count() === 1 && await card.locator('a[href="' + jobApply + '"]').count() === 1, 'Pending job review evidence missing');
            await card.getByRole('button', { name: 'Approve', exact: true }).click();
            await reviewer.getByText('Job moderation saved.', { exact: true }).waitFor();
            check(await card.locator('[data-status=approved]').count() === 1, 'Independent approval not reflected in queue');
        } finally { await jobReviewerContext.close(); }
        for (const host of [main, city]) {
            await visit(host, '/jobs?q=' + encodeURIComponent(jobTitle) + (host === main ? '&location=Brandon' : ''));
            const result = page.getByRole('link', { name: jobTitle, exact: true });
            await result.waitFor();
            await result.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && url.pathname === jobPath);
            check(await page.getByRole('heading', { name: jobTitle, exact: true }).isVisible(), 'Approved job detail missing');
            check(await page.locator('main a[href="' + jobApply + '"]').isVisible(), 'Website application destination differs');
            check(await page.locator('main a[href^="mailto:' + jobEmail + '"]').isVisible(), 'Explicit recruitment email is unavailable');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Job detail overflows at mobile width');
        }
        const shareJob = page.locator('[data-content-share]');
        check(await shareJob.isVisible(), 'Job share action missing');
        const shareUrl = await shareJob.getAttribute('data-share-url');
        check(shareUrl === await page.locator('link[rel="canonical"]').getAttribute('href') && new URL(shareUrl).search === '', 'Share URL includes browsing state or differs from canonical');
        await page.evaluate(() => {
            Object.defineProperty(navigator, 'share', { value: undefined, configurable: true });
            Object.defineProperty(navigator, 'clipboard', { value: { writeText: async () => { throw Error('Clipboard unavailable'); } }, configurable: true });
        });
        await shareJob.getByRole('button', { name: 'Share', exact: true }).click();
        check(await shareJob.locator('[data-share-link]').isVisible() && await shareJob.locator('[data-share-link]').inputValue() === shareUrl, 'Manual share fallback did not reveal the canonical URL');
        await page.evaluate(() => {
            Object.defineProperty(navigator, 'clipboard', { value: { writeText: async value => { window.sharedJobUrl = value; } }, configurable: true });
        });
        await shareJob.getByRole('button', { name: 'Share', exact: true }).click();
        await shareJob.getByText('Link copied', { exact: true }).waitFor();
        check(await page.evaluate(() => window.sharedJobUrl) === shareUrl, 'Copied share URL differs from canonical');
        const saveJob = page.getByRole('button', { name: 'Save job', exact: true });
        check(await saveJob.getAttribute('aria-pressed') === 'false', 'New job unexpectedly saved');
        await saveJob.focus();
        await page.keyboard.press('Enter');
        await page.getByRole('button', { name: 'Remove saved job', exact: true }).waitFor();
        check(await page.getByRole('button', { name: 'Remove saved job', exact: true }).getAttribute('aria-pressed') === 'true', 'Saved state not conveyed');
        for (const host of [main, city]) {
            await visit(host, '/account/saved-jobs');
            check(await page.getByRole('link', { name: jobTitle, exact: true }).count() === 1, 'Mirrored bookmark missing');
        }
        const savedRow = page.locator('article.item-row').filter({ has: page.getByRole('link', { name: jobTitle, exact: true }) });
        await savedRow.getByRole('button', { name: 'Remove saved job', exact: true }).focus();
        await page.keyboard.press('Enter');
        await page.getByText('Job removed from your saved list.', { exact: true }).waitFor();
        for (const host of [main, city]) {
            await visit(host, '/account/saved-jobs');
            check(await page.getByRole('link', { name: jobTitle, exact: true }).count() === 0, 'Removed bookmark still visible');
        }
        for (const host of [main, city]) {
            await visit(host, '/account/notifications');
            const notice = page.locator('.notification-feed-item').filter({ hasText: 'Your job posting was approved.' });
            check(await notice.count() === 1, 'Expected one synthetic job approval notice');
            const open = notice.locator('.notification-feed-row');
            await open.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && url.pathname === jobsPath && url.searchParams.get('reference') === jobPath.split('/').pop());
            check(await page.locator('section[aria-label="Your job postings"] article').filter({ has: page.getByRole('heading', { name: jobTitle, exact: true }) }).locator('[data-status=approved]').count() === 1, 'Notice did not open approved employer record');
        }
        console.log('PASS: H04/QA-09 employer composer, independent review, pending denial and both-host publication');
        console.log('PASS: QA-10 ordinary mirrored job bookmark save/remove and synthetic in-site approval notice');
        console.log('PASS: QA-13 mobile keyboard composer, job detail, bookmark and notification navigation');

        // Batch 02: ordinary report resolution and non-destructive privacy intake.
        const reportExplanation = 'Synthetic member concern for ordinary browser acceptance.';
        const reportNote = 'Synthetic independent review note; no content action required.';
        const privacyNote = 'Synthetic intake review only; no deletion or data response.';
        await page.setViewportSize({ width: 390, height: 900 });
        await visit(city, '/community?q=Community+garden+neighbours');
        const discussion = page.getByRole('link', { name: 'Community garden neighbours', exact: true });
        await discussion.click();
        const discussionPath = new URL(page.url()).pathname;
        check(/^\/community\/\d+$/.test(discussionPath), 'Discussion destination invalid');
        const reportLink = page.locator('.discussion-original').getByRole('link', { name: 'Report content', exact: true });
        await reportLink.focus();
        await page.keyboard.press('Enter');
        const reportPath = '/account/report/discussion/' + discussionPath.split('/').pop();
        await page.waitForURL(url => url.origin === city && url.pathname === reportPath);
        const reportForm = page.locator('form[action^="' + reportPath + '"]');
        const reason = reportForm.locator('[name=reason]');
        await reason.focus();
        await reason.selectOption('other');
        await page.keyboard.press('Tab');
        const explanation = reportForm.locator('[name=explanation]');
        check(await explanation.evaluate(el => document.activeElement === el), 'Report explanation not keyboard reachable after reason');
        await explanation.fill(reportExplanation);
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Report form overflows at mobile width');
        await reportForm.getByRole('button', { name: 'Submit report' }).click();
        await page.waitForURL(url => url.origin === city && url.pathname === discussionPath);
        await page.getByText('Thank you for reporting. Moderators will review it shortly.', { exact: true }).waitFor();

        await visit(city, '/account/settings');
        await page.getByRole('link', { name: 'Request account deletion or data review', exact: true }).click();
        await page.waitForURL(url => url.origin === city && url.pathname === '/account/privacy-requests');
        const privacyForm = page.locator('form[action="/account/privacy-requests"][method=post]');
        const kind = privacyForm.locator('[name=kind]');
        await kind.selectOption('deletion');
        await kind.focus();
        await page.keyboard.press('Tab');
        const confirmation = privacyForm.locator('[name=confirm_request]');
        check(await confirmation.evaluate(el => document.activeElement === el), 'Privacy confirmation not keyboard reachable');
        await page.keyboard.press('Space');
        check(await confirmation.isChecked(), 'Keyboard did not confirm privacy request');
        await page.keyboard.press('Tab');
        const password = privacyForm.locator('[name=current_password]');
        check(await password.evaluate(el => document.activeElement === el), 'Privacy password not keyboard reachable after confirmation');
        await password.fill('incorrect-fixture-password');
        await privacyForm.getByRole('button', { name: 'Submit private request' }).click();
        await page.getByText('The current password is incorrect.', { exact: true }).first().waitFor();
        check(await page.getByRole('heading', { name: 'Account deletion', exact: true }).count() === 0, 'Incorrect password created a request');
        await confirmation.check();
        await password.fill('browser-qa-password-only');
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Privacy intake overflows at mobile width');
        await privacyForm.getByRole('button', { name: 'Submit private request' }).click();
        await page.getByText('Your request was received. No account data has been deleted.', { exact: true }).waitFor();
        const memberPrivacy = page.locator('article.admin-review-card').filter({ has: page.getByRole('heading', { name: 'Account deletion', exact: true }) });
        await memberPrivacy.waitFor();
        const privacyReference = (await memberPrivacy.innerText()).match(/Reference #(\d+)/)?.[1];
        check(!!privacyReference && (await memberPrivacy.innerText()).includes('Pending'), 'Pending privacy request reference missing');

        const safetyReviewerContext = await browser.newContext({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
        try {
            const reviewer = await safetyReviewerContext.newPage();
            await reviewer.goto(main + '/login');
            await reviewer.getByLabel('Email').fill('browser-admin@example.test');
            await reviewer.locator('input[name=password]').fill('browser-qa-admin-password-only');
            await reviewer.getByRole('button', { name: 'Sign in', exact: true }).click();
            await reviewer.waitForURL(url => url.pathname !== '/login');
            await reviewer.goto(main + '/admin/content-reports?type=discussion&target_reference=' + discussionPath.split('/').pop());
            const reportCard = reviewer.locator('article.admin-review-card').filter({ hasText: reportExplanation });
            await reportCard.waitFor();
            const reportReference = (await reportCard.locator('h2').innerText()).match(/Report #(\d+)/)?.[1];
            check(!!reportReference, 'Admin report reference missing');
            const discussionReference = discussionPath.split('/').pop();
            await reviewer.setViewportSize({ width: 768, height: 900 });
            const publicLink = reportCard.locator('a[href="' + discussionPath + '"]');
            check(await publicLink.count() === 1, 'Report does not link directly to live discussion');
            const publicTabPromise = safetyReviewerContext.waitForEvent('page');
            await publicLink.click();
            const publicTab = await publicTabPromise;
            await publicTab.waitForLoadState('domcontentloaded');
            check(new URL(publicTab.url()).pathname === discussionPath, 'Report did not open live discussion');
            await publicTab.close();
            check(await reportCard.getByRole('button', { name: 'Mark reviewed' }).count() === 1, 'Report must have one review button');
            check(await reviewer.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Report action overflows at tablet width');
            await reviewer.goto(main + '/admin/content-reports?reference=' + reportReference);
            await reviewer.setViewportSize({ width: 1440, height: 900 });
            await reportCard.getByRole('button', { name: 'Mark reviewed', exact: true }).click();
            await reviewer.getByText('Report review recorded. Content visibility has not been changed.', { exact: true }).waitFor();
            check((await reportCard.innerText()).includes('Resolved'), 'Moderator report status not resolved');
            await reviewer.goto(main + '/admin/privacy-requests?reference=' + privacyReference);
            const privacyCard = reviewer.locator('article.admin-review-card').filter({ has: reviewer.getByRole('heading', { name: 'Account deletion', exact: true }) });
            await privacyCard.waitFor();
            const reviewForm = privacyCard.locator('form[action="/admin/privacy-requests/' + privacyReference + '"]');
            await reviewForm.locator('[name=note]').fill(privacyNote);
            await reviewForm.locator('[name=current_password]').fill('browser-qa-admin-password-only');
            await reviewForm.getByRole('button', { name: 'Record review progress' }).click();
            await reviewer.getByText('Review recorded. No account data has been deleted.', { exact: true }).waitFor();
            check((await privacyCard.innerText()).includes('In review'), 'Privacy review progress not reflected');
        } finally { await safetyReviewerContext.close(); }
        for (const host of [main, city]) {
            await visit(host, '/account/settings');
            check(await page.getByRole('link', { name: 'My reports', exact: true }).count() === 0, 'Member report history is still exposed');
            await visit(host, discussionPath);
            check(await page.getByRole('heading', { name: 'Community garden neighbours', exact: true }).isVisible(), 'Report resolution changed content visibility');
            await visit(host, '/account/privacy-requests');
            check((await memberPrivacy.innerText()).includes('In review'), 'Privacy status not mirrored');
            check(!(await memberPrivacy.innerText()).includes(privacyNote), 'Internal privacy note exposed');
        }
        await memberPrivacy.getByText('Withdraw request', { exact: true }).click();
        const withdraw = memberPrivacy.locator('form[action$="/withdraw"]');
        await withdraw.locator('[name=current_password]').fill('browser-qa-password-only');
        await withdraw.getByRole('button', { name: 'Confirm withdrawal' }).click();
        await page.getByText('Request withdrawn.', { exact: true }).waitFor();
        await visit(main, '/account/privacy-requests');
        check((await memberPrivacy.innerText()).includes('Withdrawn'), 'Privacy withdrawal not retained');
        await visit(city, '/account/profile');
        check(await page.getByRole('heading', { name: 'My account', exact: true }).count() > 0 || new URL(page.url()).pathname === '/account/profile', 'Account unavailable after non-destructive privacy request');
        console.log('PASS: QA-11/J01-J04 ordinary report resolution and password-confirmed non-destructive privacy request/review/withdrawal on both portals');
        console.log('PASS: QA-13 report and privacy narrow-screen keyboard traversal');

        // C04 / QA-08: submit through the actual unified composer on both portals.
        for (const host of [main, city]) {
            await page.setViewportSize({ width: 390, height: 900 });
            await visit(host, '/events/new' + (host === main ? '?location=brandon' : ''));
            check(new URL(page.url()).pathname === '/community/new' && new URL(page.url()).searchParams.get('type') === 'event', 'Legacy event entry did not reach unified composer');
            const form = page.locator('form[method=post][action^="/events"]');
            const title = 'Browser QA composer ' + (host === main ? 'network date only' : 'city timed repeat');
            await form.locator('[name=title]').fill(title);
            await form.locator('[name=category]').selectOption('community');
            if (host === main) await form.locator('[name=location_id]').selectOption({ label: 'Brandon' });
            await form.locator('[name=venue]').fill('Synthetic community hall');
            await form.locator('[name=organizer]').fill('Synthetic local club');
            await form.locator('[name=body]').fill('Disposable event composer acceptance fixture.');
            const date = new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10);
            await form.locator('[name=starts_on]').fill(date);
            const eventStartTime = form.locator('[name=start_time]');
            const eventEndTime = form.locator('[name=end_time]');
            const eventEndDate = form.locator('[name=ends_on]');
            // Date-only and timed events must remain distinct, without discarding values.
            await eventEndDate.fill(date);
            check(await eventEndDate.evaluate(el => el.validity.valid), 'A same-day date-only range is invalid');
            await eventEndTime.fill('10:00');
            check(await eventStartTime.evaluate(el => el.required && el.validity.valueMissing), 'End time without start time is accepted');
            await eventEndTime.fill('');
            await eventStartTime.fill('10:00');
            check(await eventEndTime.evaluate(el => el.required && el.validity.valueMissing), 'Timed multi-date event does not require an end time');
            await eventEndTime.fill('09:59');
            check(await eventEndTime.evaluate(el => !el.validity.valid), 'Same-day end before start is accepted');
            await eventEndTime.fill('11:00');
            check(await eventEndTime.evaluate(el => el.validity.valid), 'Corrected end time is invalid');
            await eventEndDate.fill('');
            await eventStartTime.fill('');
            await eventEndTime.fill('');
            if (host === city) {
                await form.locator('[name=start_time]').fill('10:00');
                await form.locator('[name=end_time]').fill('11:00');
                await form.locator('[name=repeat]').selectOption('weekly');
                await form.locator('[name=occurrences]').selectOption('2');
            }
            const saved = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/events');
            await form.getByRole('button', { name: 'Submit event', exact: true }).click();
            const response = await saved;
            check([302, 303].includes(response.status()), 'Event submission did not redirect');
            await page.waitForURL(url => url.origin === host && url.pathname === '/account/events');
            const cards = page.locator('.event-discovery-card').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
            await cards.first().waitFor();
            check(await cards.count() === (host === main ? 1 : 2), 'Unexpected submitted occurrence count');
            for (const card of await cards.all()) {
                const summary = await card.innerText();
                check(summary.includes('Brandon') && summary.includes('Synthetic community hall'), 'Stored event location or venue differs');
                check(host === main ? summary.includes('Time not specified') : summary.includes('10:00 am'), 'Stored event timing differs');
            }
        }
        console.log('PASS: C04/QA-08 unified composer entry, date-only and timed recurring submission through both portals');

        // New Marketplace review stays entirely in the original form until
        // the member explicitly submits. Exercise both portals at mobile width.
        for (const host of [main, city]) {
            await page.setViewportSize({ width: 390, height: 900 });
            await visit(host, '/marketplace/new' + (host === main ? '?location=brandon' : ''));
            const form = page.locator('form[data-listing-review][data-review-ready=true]');
            await form.waitFor();
            const title = 'Browser QA review listing ' + (host === main ? 'network' : 'city');
            const trigger = form.getByRole('button', { name: 'Review listing', exact: true });
            const review = form.getByRole('dialog', { name: 'Review listing' });
            await trigger.click();
            check(!(await review.isVisible()), 'Incomplete form opened review');
            await form.locator('[name=title]').fill(title);
            await form.locator('[name=description]').fill('A disposable listing for the review and edit acceptance flow.');
            await form.locator('[name=category]').selectOption('cars');
            await form.locator('[name=condition]').selectOption('good');
            await form.locator('[name=price]').fill('1234.50');
            await form.locator('input[type=checkbox][name=negotiable]').check();
            if (host === main) await form.locator('[name=location_id]').selectOption({ label: 'Brandon' });
            const category = form.locator('[name=category]');
            const carMake = form.locator('fieldset:visible input[name="details[make]"]');
            await carMake.fill('Fixture make');
            const input = form.locator('[data-listing-photos][data-photo-ready=true]');
            const png = await page.evaluate(() => {
                const canvas = document.createElement('canvas');
                canvas.width = 64; canvas.height = 48;
                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#6a927a'; ctx.fillRect(0, 0, 64, 48);
                return canvas.toDataURL('image/png').split(',')[1];
            });
            await input.setInputFiles({ name: 'review-photo.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64') });
            let posts = 0;
            const countPost = request => {
                if (request.method() === 'POST' && new URL(request.url()).pathname === '/marketplace') posts++;
            };
            page.on('request', countPost);
            await trigger.focus();
            await page.keyboard.press('Enter');
            await review.waitFor({ state: 'visible' });
            check(await review.locator('[data-review-value=title]').innerText() === title, 'Review title missing');
            check((await review.locator('[data-review-value=price]').innerText()).includes('$1,234.50 CAD · Negotiable'), 'Formatted review price incorrect');
            check(await review.locator('[data-review-value=community]').innerText() === 'Brandon', 'Review community incorrect');
            check(await review.locator('[data-review-value=category]').innerText() === await category.locator('option:checked').innerText(), 'Review category incorrect');
            const reviewImage = review.locator('[data-review-photos] img');
            await reviewImage.evaluate(image => image.decode());
            check(await reviewImage.evaluate(image => image.naturalWidth === 64 && image.naturalHeight === 48), 'Review photo did not decode');
            check(posts === 0, 'Review submitted before confirmation');
            check(await review.evaluate(el => el.scrollWidth <= el.clientWidth + 1), 'Review overflows at mobile width');
            check(await review.evaluate(el => el.matches(':modal') && el.contains(document.activeElement)),
                'Keyboard did not place focus in the modal listing review: ' + host);
            await trigger.evaluate(el => el.focus());
            check(await review.evaluate(el => el.contains(document.activeElement)),
                'Background form took focus while listing review was open: ' + host);
            const reviewEdit = review.getByRole('button', { name: 'Edit listing', exact: true });
            const reviewSubmit = review.getByRole('button', { name: 'Submit listing', exact: true });
            await reviewEdit.focus();
            await page.keyboard.press('Tab');
            check(await reviewSubmit.evaluate(el => el === document.activeElement), 'Review confirmation not reachable by Tab');
            await page.keyboard.press('Shift+Tab');
            check(await reviewEdit.evaluate(el => el === document.activeElement), 'Review edit not reachable by reverse Tab');
            await page.setViewportSize({ width: 320, height: 700 });
            check(await review.evaluate(el => el.scrollWidth <= el.clientWidth + 1 && el.getBoundingClientRect().width <= innerWidth), 'Review overflows at 320px');
            await page.setViewportSize({ width: 390, height: 900 });
            await page.keyboard.press('Escape');
            await review.waitFor({ state: 'hidden' });
            check(await trigger.evaluate(el => el === document.activeElement) &&
                await form.locator('[name=title]').inputValue() === title &&
                await input.evaluate(el => el.files.length === 1) && posts === 0,
                'Escape must restore review focus without submitting or losing listing data: ' + host);
            await page.keyboard.press('Enter');
            await review.waitFor({ state: 'visible' });
            await review.getByRole('button', { name: 'Edit listing' }).click();
            await review.waitFor({ state: 'hidden' });
            check(await form.locator('[name=title]').inputValue() === title && await carMake.inputValue() === 'Fixture make', 'Edit lost entered details');
            check(await input.evaluate(el => el.files.length === 1 && el.files[0].name === 'review-photo.png'), 'Edit lost selected file');
            await category.selectOption('furniture');
            await form.locator('[name=price]').fill('42');
            await trigger.click();
            await review.waitFor({ state: 'visible' });
            check(await review.locator('[data-review-value=category]').innerText() === await category.locator('option:checked').innerText(), 'Review category stale after edit');
            check((await review.locator('[data-review-value=price]').innerText()).includes('$42.00 CAD'), 'Review price stale after edit');
            await reviewImage.evaluate(image => image.decode());
            check(posts === 0, 'Review/edit sent premature listing POST');
            const saved = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/marketplace');
            await review.getByRole('button', { name: 'Submit listing' }).click();
            const response = await saved;
            check(response.status() === 302 || response.status() === 303, 'Final form did not use existing submission');
            await page.waitForURL(url => url.origin === host && url.pathname === '/account/listings');
            check(posts === 1, 'Expected exactly one listing POST');
            page.off('request', countPost);
            const card = page.locator('.seller-listing-card').filter({ has: page.getByRole('heading', { name: title, exact: true }) });
            await card.waitFor();
            check((await card.innerText()).includes('Brandon') && (await card.innerText()).includes('42'), 'Saved listing summary differs from review');
            const storedPhoto = card.locator('.seller-listing-thumbnail img');
            await storedPhoto.evaluate(image => image.decode());
            check(await storedPhoto.evaluate(image => image.naturalWidth > 0), 'Selected photo not persisted');
        }
        console.log('PASS: Marketplace mobile review, edit with retained fields and selected file, category/price refresh, single final submission and saved photo on both portals');
        console.log('PASS: both portals expose named modal navigation, restore keyboard focus and dismiss listing review without data loss');

        // A no-JavaScript context uses the already authenticated local session
        // and ordinary native form submit, without requiring the review dialog.
        const noJs = await browser.newContext({ javaScriptEnabled: false, storageState: await context.storageState(), viewport: { width: 390, height: 900 }, serviceWorkers: 'block' });
        try {
            const fallback = await noJs.newPage();
            const response = await fallback.goto(main + '/marketplace/new?location=brandon');
            check(response?.ok() && new URL(fallback.url()).pathname === '/marketplace/new', 'No-JS listing form unavailable');
            const form = fallback.locator('form[data-listing-review]');
            await form.locator('[name=title]').fill('Browser QA ordinary no JS listing');
            await form.locator('[name=description]').fill('Disposable native form fallback acceptance.');
            await form.locator('[name=category]').selectOption('furniture');
            await form.locator('[name=condition]').selectOption('good');
            await form.locator('[name=price]').fill('15');
            await form.locator('[name=location_id]').selectOption({ label: 'Brandon' });
            check(await form.getByRole('button', { name: 'Submit', exact: true }).isVisible(), 'Native Submit missing');
            await form.getByRole('button', { name: 'Submit', exact: true }).click();
            await fallback.waitForURL(url => url.origin === main && url.pathname === '/account/listings');
            await fallback.getByRole('heading', { name: 'Browser QA ordinary no JS listing', exact: true }).waitFor();
        } finally { await noJs.close(); }
        console.log('PASS: ordinary Marketplace submission without JavaScript');
        await pwaAcceptance(browser, await context.storageState(), check);
        // QA-06/07: ordinary buyer inquiry, in-thread photo, mirrored seller reply and sold continuation.
        const saleTitle = 'Browser QA buyer journey cabinet';
        const inquiry = 'Is this cabinet still available? Synthetic browser inquiry.';
        const photoText = 'Synthetic photo for the cabinet inquiry.';
        const sellerReply = 'Yes, the cabinet is available. Synthetic seller reply.';
        await page.setViewportSize({ width: 390, height: 700 });
        await visit(city, '/marketplace?q=' + encodeURIComponent(saleTitle));
        await page.getByRole('link', { name: saleTitle, exact: true }).first().click();
        const listingPath = new URL(page.url()).pathname;
        check(new URL(page.url()).origin === city && /^\/marketplace\/\d+$/.test(listingPath), 'Wrong listing destination');
        const contact = page.locator('form.seller-contact');
        check(await contact.locator('input[type=file]').count() === 0, 'Initial inquiry must remain text-only');
        const inquiryBody = contact.locator('[name=body]');
        await inquiryBody.fill(inquiry);
        await inquiryBody.focus();
        await page.keyboard.press('Tab');
        const sendInquiry = contact.getByRole('button', { name: 'Send message', exact: true });
        check(await sendInquiry.evaluate(el => el === document.activeElement), 'Inquiry send not keyboard reachable');
        await page.keyboard.press('Enter');
        await page.waitForURL(url => url.origin === city && /^\/account\/messages\/\d+$/.test(url.pathname));
        const chatPath = new URL(page.url()).pathname;
        await page.getByText(inquiry, { exact: true }).waitFor();
        const composer = page.locator('form.chat-composer');
        await composer.locator('[name=body]').fill(photoText);
        const cabinetPhoto = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAEAAAAAwCAIAAAAuKetIAAAAeUlEQVR4nO3ZsQ2AIBBAUTVuQmPvLNTu4iYORO84LuCFwoTvJf+V0NzPdTCXek6ZLfQAXxlAM4BmAG2NLtpxj5yja7+21/P0GzCAZgDNAJoBNANoBtAMoBlAM4BmAM0AmgE0A2gG0Ayghf8D0Xv836TfgAE0A2gG0B4ExgVa2Xq7kwAAAABJRU5ErkJggg==', 'base64');
        await composer.locator('[name=photo]').setInputFiles({ name: 'cabinet.png', mimeType: 'image/png', buffer: cabinetPhoto });
        await composer.locator('[data-chat-selected-file]').waitFor({ state: 'visible' });
        const accepted = page.waitForEvent('framenavigated', frame => frame === page.mainFrame() && new URL(frame.url()).pathname === chatPath);
        await composer.getByRole('button', { name: 'Reply', exact: true }).click();
        await accepted;
        await page.waitForLoadState('domcontentloaded');
        const validation = page.locator('.notice-error [data-validation-field]');
        check(await validation.count() === 0, 'Photo submission rejected: ' + (await validation.allTextContents()).join('; '));
        check(new URL(page.url()).origin === city, 'Photo submission left buyer portal');
        const sentPhoto = page.locator('article.chat-message').filter({ hasText: photoText });
        await sentPhoto.waitFor({ state: 'visible' });
        await sentPhoto.getByRole('link', { name: 'View photo attachment' }).waitFor({ state: 'visible' });
        check(await sentPhoto.locator('img').evaluate(async img => { await img.decode(); return img.naturalWidth > 0; }), 'Buyer photo failed to render');
        const photoMessageId = await sentPhoto.getAttribute('data-message-id');
        check(/^\d+$/.test(photoMessageId || ''), 'Accepted photo message reference missing');
        const verifyRetainedPhoto = async (participant, host, role) => {
            const message = participant.locator('article.chat-message[data-message-id="' + photoMessageId + '"]');
            const link = message.getByRole('link', { name: 'View photo attachment', exact: true });
            const image = link.locator('img');
            const previewPath = chatPath + '/attachments/' + photoMessageId + '?preview=1';
            const responses = [];
            const record = response => {
                if (response.url() === host + previewPath) responses.push(response.status());
            };
            participant.on('response', record);
            try {
                await message.waitFor({ state: 'attached' });
                check(await message.getByText(photoText, { exact: true }).count() === 1, 'Retained message text differs');
                await link.waitFor({ state: 'attached' });
                check(await link.count() === 1 && await image.count() === 1, 'Retained attachment markup differs');
                check(new URL(await link.getAttribute('href'), host).href === host + chatPath + '/attachments/' + photoMessageId + '?inline=1', 'Retained attachment link changed');
                check(new URL(await image.getAttribute('src'), host).href === host + previewPath, 'Retained preview is not same-host');
                // Scroll the text-bearing article, not the possibly zero-size lazy link.
                await message.scrollIntoViewIfNeeded();
                await image.evaluate(async img => { await img.decode(); });
                await link.waitFor({ state: 'visible' });
                check(await image.evaluate(img => img.complete && img.naturalWidth > 0 && img.naturalHeight > 0), 'Retained preview did not decode');
                console.log('PASS: post-sale photo decoded for ' + role + ' at ' + host);
            } catch (error) {
                const evidence = await participant.evaluate(({ id, path }) => {
                    const article = document.querySelector('article.chat-message[data-message-id="' + id + '"]');
                    const anchor = article?.querySelector('a.chat-photo');
                    const img = anchor?.querySelector('img');
                    const rect = anchor?.getBoundingClientRect();
                    return { article: !!article, link: !!anchor, image: !!img,
                        linkWidth: rect?.width ?? null, linkHeight: rect?.height ?? null,
                        complete: img?.complete ?? null, naturalWidth: img?.naturalWidth ?? null,
                        naturalHeight: img?.naturalHeight ?? null,
                        previewMatches: img ? img.getAttribute('src') === path : false,
                        resourceStatus: performance.getEntriesByName(location.origin + path).slice(-2).map(entry => entry.responseStatus ?? null) };
                }, { id: photoMessageId, path: previewPath }).catch(() => ({ unavailable: true }));
                throw new Error('Post-sale photo failure for ' + role + ' at ' + host + ': ' + JSON.stringify({ ...evidence, responses: responses.slice(-3) }) + '; ' + error.message);
            } finally {
                participant.off('response', record);
            }
        };
        const sellerContext = await browser.newContext({ viewport: { width: 390, height: 700 }, serviceWorkers: 'block' });
        try {
            const seller = await sellerContext.newPage();
            await seller.goto(main + '/login');
            await seller.getByLabel('Email').fill('browser-marketplace-seller@example.test');
            await seller.locator('input[name=password]').fill('browser-qa-seller-password-only');
            await seller.getByRole('button', { name: 'Sign in', exact: true }).click();
            await seller.waitForURL(url => url.pathname !== '/login');
            await seller.goto(main + '/account/messages');
            const received = seller.locator('a.message-thread').filter({ hasText: saleTitle });
            await received.waitFor();
            await received.focus();
            await seller.keyboard.press('Enter');
            await seller.waitForURL(url => url.origin === main && url.pathname === chatPath);
            check(await seller.getByText(inquiry, { exact: true }).isVisible(), 'Seller did not receive inquiry');
            const photo = seller.locator('article.chat-message').filter({ hasText: photoText });
            check(await photo.locator('img').evaluate(async img => { await img.decode(); return img.naturalWidth > 0; }), 'Seller cannot view received photo');
            const contextCard = seller.locator('a.chat-context-card');
            check(new URL(await contextCard.getAttribute('href'), main).pathname === listingPath, 'Wrong listing in seller conversation');
            check(await seller.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Seller chat overflows narrow viewport');
            await seller.locator('form.chat-composer [name=body]').fill(sellerReply);
            await seller.getByRole('button', { name: 'Reply', exact: true }).click();
            await seller.getByText(sellerReply, { exact: true }).waitFor();
            await contextCard.click();
            await seller.waitForURL(url => url.origin === main && url.pathname === listingPath);
            await seller.getByRole('button', { name: 'Mark as sold', exact: true }).click();
            await seller.waitForURL(url => url.origin === main && url.pathname === '/account/listings');
            const sold = seller.locator('article.seller-listing-card').filter({ hasText: saleTitle });
            await sold.locator('[data-status=sold]').waitFor();
            for (const host of [main, city]) {
                await seller.goto(host + '/account/messages');
                await seller.locator('a.message-thread').filter({ hasText: saleTitle }).click();
                await seller.waitForURL(url => url.origin === host && url.pathname === chatPath);
                check(await seller.getByText(inquiry, { exact: true }).isVisible() && await seller.getByText(sellerReply, { exact: true }).isVisible(), 'Seller lost history after sale');
                check(await seller.locator('a.chat-context-card').count() === 0, 'Sold item still linked as active in seller chat');
                await verifyRetainedPhoto(seller, host, 'seller');
            }
        } finally { await sellerContext.close(); }
        for (const host of [main, city]) {
            await visit(host, '/account/messages');
            await page.locator('a.message-thread').filter({ hasText: saleTitle }).click();
            await page.waitForURL(url => url.origin === host && url.pathname === chatPath);
            check(await page.getByText(inquiry, { exact: true }).isVisible() && await page.getByText(sellerReply, { exact: true }).isVisible(), 'Buyer lost history after sale');
            check(await page.locator('a.chat-context-card').count() === 0, 'Sold item still linked as active in buyer chat');
            await verifyRetainedPhoto(page, host, 'buyer');
            await visit(host, '/marketplace?q=' + encodeURIComponent(saleTitle) + (host === main ? '&location=brandon' : ''));
            check(await page.getByRole('link', { name: saleTitle, exact: true }).count() === 0, 'Sold listing remains in discovery');
        }
        console.log('PASS: QA-06/F03-F04 and QA-07/E01-E03/E11 ordinary buyer inquiry, photo, independent mirrored seller reply and sold history');

        // The ordinary member's unprefixed Laravel throttle is shared by user ID
        // across hosts and methods (including profile PUT, Marketplace POST and
        // chat/activity requests). Let the configured one-minute window expire
        // before the four discussion submissions. A blank page stops app polling;
        // no cache, session, clock or limiter state is changed.
        await page.goto('about:blank');
        console.log('QA pacing: allowing the existing 60-second member throttle window to expire before discussion replies');
        await new Promise(resolve => setTimeout(resolve, 61000));
        const submitDiscussionReply = async (form, host, label) => {
            const pending = page.waitForResponse(response =>
                response.request().method() === 'POST' &&
                new URL(response.url()).origin === host &&
                new URL(response.url()).pathname === discussionPath + '/replies');
            await form.getByRole('button', { name: 'Post reply', exact: true }).click();
            const response = await pending;
            const headers = response.headers();
            console.log('QA discussion ' + label + ' at ' + host + ': HTTP ' + response.status() +
                ', limit=' + (headers['x-ratelimit-limit'] ?? 'unavailable') +
                ', remaining=' + (headers['x-ratelimit-remaining'] ?? 'unavailable') +
                ', retry-after=' + (headers['retry-after'] ?? 'unavailable'));
            check([302, 303].includes(response.status()), 'Discussion ' + label + ' at ' + host +
                ' returned HTTP ' + response.status() + ' (retry-after=' + (headers['retry-after'] ?? 'unavailable') + ')');
        };
        // Batch 05: change between comments and the original post without losing draft;
        // exercise ordinary server rejection (trimmed body) and independent approval.
        const replyFirst = 'Welcome to the new community garden project.';
        const replySecond = 'Bring your favourite gardening ideas to the local event.';
        const approvedReplies = [];
        for (const [host, suffix] of [[main, 'network'], [city, 'local']]) {
            await page.setViewportSize({ width: 390, height: 700 });
            const scoped = host === main ? '?browse=brandon' : '';
            await visit(host, discussionPath + scoped);
            const form = page.locator('#reply-composer');
            const body = form.locator('textarea[name=body]');
            const target = form.locator('[name=parent_reply_id]');
            const selection = form.locator('[data-reply-selection]');
            const first = page.locator('article.discussion-reply').filter({ has: page.getByText(replyFirst, { exact: true }) });
            const second = page.locator('article.discussion-reply').filter({ has: page.getByText(replySecond, { exact: true }) });
            const firstLink = first.getByRole('link', { name: 'Reply to comment', exact: true });
            const secondLink = second.getByRole('link', { name: 'Reply to comment', exact: true });
            const firstId = await firstLink.getAttribute('data-reply-to');
            const secondId = await secondLink.getAttribute('data-reply-to');
            check(firstId && secondId && firstId !== secondId, 'Expected distinct rendered comment targets');
            const draft = 'Unsent garden draft ' + suffix;
            await body.fill(draft);
            await firstLink.focus();
            await page.keyboard.press('Enter');
            check(await target.inputValue() === firstId && await selection.isVisible(), 'First parent selection missing');
            check((await selection.innerText()).includes(replyFirst), 'First parent preview missing');
            check(await body.evaluate(el => el === document.activeElement), 'Selected comment did not focus composer');
            await secondLink.click();
            check(await target.inputValue() === secondId && (await selection.innerText()).includes(replySecond), 'Changed parent not reflected');
            check(await body.inputValue() === draft, 'Changing parent lost draft');
            await selection.getByRole('link', { name: 'Cancel comment reply' }).click();
            check(await target.inputValue() === '' && !(await selection.isVisible()) && await body.inputValue() === draft, 'Cancel lost draft or retained parent');
            await firstLink.click();
            const root = page.locator('.discussion-original').getByRole('link', { name: 'Reply', exact: true });
            await root.focus();
            await page.keyboard.press('Enter');
            check(await target.inputValue() === '' && !(await selection.isVisible()) && await body.inputValue() === draft, 'Original post Reply retained comment target or lost draft');
            check(!new URL(page.url()).searchParams.has('reply_to'), 'Original post Reply retained target URL');
            await secondLink.click();
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Targeted reply overflows mobile viewport');
            // Browser accepts the length including spaces; normal Laravel TrimStrings
            // reduces the body to x and the real server returns a validation error.
            await body.fill('    x');
            const returned = page.waitForEvent('framenavigated', frame => frame === page.mainFrame() && new URL(frame.url()).pathname === discussionPath);
            await submitDiscussionReply(form, host, 'validation submission');
            await returned;
            await page.waitForLoadState('domcontentloaded');
            await page.locator('[data-validation-field="body"]').waitFor({ state: 'visible' });
            const recoveryUrl = new URL(page.url());
            check(recoveryUrl.origin === host && recoveryUrl.searchParams.get('reply_to') === secondId && recoveryUrl.hash === '#reply-composer', 'Validation lost portal or parent');
            if (host === main) check(recoveryUrl.searchParams.get('browse') === 'brandon', 'Validation lost browsing context');
            check(await body.inputValue() === 'x' && await target.inputValue() === secondId && (await selection.innerText()).includes(replySecond), 'Validation lost normalized unsent body or selected parent');
            const submitted = 'Batch 05 garden reply for independent review ' + suffix;
            await body.fill(submitted);
            await submitDiscussionReply(form, host, 'corrected submission');
            await page.getByText('Reply submitted for review.', { exact: true }).waitFor();
            check(new URL(page.url()).origin === host && new URL(page.url()).pathname === discussionPath, 'Submission left originating discussion');
            check(await page.getByText(submitted, { exact: true }).count() === 0, 'Pending reply leaked into public history');
            approvedReplies.push({ submitted, parentId: secondId });
        }
        check(independentReviewerState?.cookies.length > 0, 'Independent reviewer session missing');
        const discussionReviewerContext = await browser.newContext({ storageState: independentReviewerState, viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
        try {
            const reviewer = await discussionReviewerContext.newPage();
            const reviewHome = await reviewer.goto(main + '/admin/community');
            check(reviewHome?.ok() && new URL(reviewer.url()).origin === main && new URL(reviewer.url()).pathname === '/admin/community', 'Independent administrator session was not retained');
            await reviewer.getByRole('heading', { name: 'Community moderation', exact: true }).waitFor();
            for (const item of approvedReplies) {
                await reviewer.goto(main + '/admin/community?status=pending&q=' + encodeURIComponent(item.submitted));
                const card = reviewer.locator('#replies article.admin-review-card').filter({ hasText: item.submitted });
                await card.getByRole('button', { name: 'Approve', exact: true }).click();
                await reviewer.getByText('Moderation decision saved.', { exact: true }).waitFor();
            }
        } finally { await discussionReviewerContext.close(); }
        for (const host of [main, city]) {
            for (const item of approvedReplies) {
                await visit(host, discussionPath + (host === main ? '?browse=brandon' : ''));
                const child = page.locator('article.discussion-reply').filter({ has: page.getByText(item.submitted, { exact: true }) });
                await child.waitFor();
                const parentLink = child.locator('a.discussion-parent-reference');
                check((await parentLink.innerText()).includes(replySecond), 'Approved reply lost parent preview');
                await parentLink.focus();
                await page.keyboard.press('Enter');
                await page.waitForURL(url => url.origin === host && url.pathname === discussionPath && url.hash === '#reply-' + item.parentId);
                check(await page.locator('#reply-' + item.parentId).getByText(replySecond, { exact: true }).isVisible(), 'Parent permalink did not land on original comment');
                if (host === main) check(new URL(page.url()).searchParams.get('browse') === 'brandon', 'Parent permalink lost browsing context');
            }
        }
        console.log('PASS: C03/C09 QA-08 discussion root/comment targeting, draft retention, server validation, independent review and same-portal parent navigation');

        // Batch 07: a pre-existing approved series, one ordinary edit, independent
        // review and same-host calendar downloads. No new login or event creation.
        const recurringTitle = 'Browser QA recurring organizer workshop';
        const seriesCards = page.locator('article.seller-listing-card').filter({ has: page.getByRole('heading', { name: recurringTitle, exact: true }) });
        const occurrenceCard = position => seriesCards.filter({ hasText: 'Series occurrence ' + position + ' of 3' });
        let seriesKey, changedId, siblingId, changedDay, oldDay, siblingDay;
        const openSeries = async host => {
            await visit(host, '/account/events');
            const next = occurrenceCard(2);
            const link = next.getByRole('link', { name: 'Manage this series', exact: true });
            await link.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && url.pathname === '/account/events' && url.searchParams.get('sort') === 'upcoming');
            const key = new URL(page.url()).searchParams.get('series');
            check(key && (!seriesKey || key === seriesKey), 'Series identity or host changed');
            seriesKey = key;
            check(await seriesCards.count() === 2 && (await seriesCards.first().innerText()).includes('Series occurrence 2 of 3'), 'Nearest upcoming occurrence not first');
            const history = page.getByRole('link', { name: 'All series dates and history', exact: true });
            await history.click();
            await occurrenceCard(1).waitFor();
            check(await seriesCards.count() === 3 && new URL(page.url()).searchParams.get('series') === seriesKey, 'Series history unavailable');
            await page.getByRole('link', { name: 'Upcoming occurrences', exact: true }).click();
            await page.waitForURL(url => url.origin === host && url.searchParams.get('sort') === 'upcoming');
        };
        const calendar = async (host, link) => {
            const url = new URL(await link.getAttribute('href'), host);
            check(url.origin === host, 'Calendar export switched portal');
            const response = await page.request.get(url.href, { maxRedirects: 0 });
            check(response.status() === 200 && response.headers()['content-type']?.includes('text/calendar') && response.headers()['cache-control']?.includes('no-store'), 'Calendar response invalid: ' + response.status());
            const body = await response.text();
            check(!body.includes(seriesKey), 'Private series key exposed in calendar');
            return body;
        };
        await page.setViewportSize({ width: 390, height: 700 });
        await openSeries(main);
        const changedPath = new URL(await occurrenceCard(2).getByRole('link', { name: 'View event', exact: true }).getAttribute('href'), main).pathname;
        const siblingPath = new URL(await occurrenceCard(3).getByRole('link', { name: 'View event', exact: true }).getAttribute('href'), main).pathname;
        changedId = changedPath.split('/').pop();
        siblingId = siblingPath.split('/').pop();
        await visit(main, siblingPath);
        const beforeCalendar = await calendar(main, page.getByRole('link', { name: 'Download upcoming published series (.ics)', exact: true }));
        const eventBlocks = ics => ics.match(/^BEGIN:VEVENT\r\n[\s\S]*?^END:VEVENT\r\n/gm) || [];
        const eventBlock = (ics, id) => {
            const matches = eventBlocks(ics).filter(block => block.split('\r\n').includes('UID:event-' + id + '@canadamb.ca'));
            return matches.length === 1 ? matches[0] : undefined;
        };
        const siblingBefore = eventBlock(beforeCalendar, siblingId);
        const changedBefore = eventBlock(beforeCalendar, changedId);
        check(siblingBefore && changedBefore && eventBlocks(beforeCalendar).length === 2, 'Original approved series export incorrect');
        await page.getByRole('link', { name: 'Manage this series', exact: true }).click();
        await page.waitForURL(url => url.origin === main && url.searchParams.get('series') === seriesKey && url.searchParams.get('sort') === 'upcoming');
        await openSeries(city);
        const editorLink = occurrenceCard(2).getByRole('link', { name: 'Edit event', exact: true });
        await editorLink.focus();
        await page.keyboard.press('Enter');
        await page.waitForURL(url => url.origin === city && url.pathname === '/account/events/' + changedId + '/edit');
        await page.getByText(/Editing occurrence 2 of 3/).waitFor();
        const form = page.locator('form').filter({ has: page.getByRole('button', { name: 'Save event', exact: true }) });
        check(await form.locator('[name=series]').inputValue() === seriesKey, 'Editor lost series identity');
        oldDay = await form.locator('[name=starts_on]').inputValue();
        const nextDay = new Date(oldDay + 'T12:00:00Z');
        nextDay.setUTCDate(nextDay.getUTCDate() + 1);
        changedDay = nextDay.toISOString().slice(0, 10);
        await form.locator('[name=starts_on]').fill(changedDay);
        await form.locator('[name=ends_on]').fill(changedDay);
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Series editor overflows mobile viewport');
        const saveResponse = page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname === '/account/events/' + changedId);
        await form.getByRole('button', { name: 'Save event', exact: true }).click();
        const savedOccurrence = await saveResponse;
        check([302, 303].includes(savedOccurrence.status()), 'Single occurrence edit HTTP ' + savedOccurrence.status());
        await page.getByText('Event submitted for review.', { exact: true }).waitFor();
        check(new URL(page.url()).origin === city && new URL(page.url()).searchParams.get('series') === seriesKey && new URL(page.url()).searchParams.get('sort') === 'upcoming', 'Edit lost series return');
        check(await occurrenceCard(2).locator('[data-status=pending]').count() === 1 && await occurrenceCard(3).locator('[data-status=approved]').count() === 1, 'Single edit changed sibling approval');
        for (const host of [main, city]) {
            await visit(host, siblingPath);
            check(await page.getByRole('link', { name: 'Download upcoming published series (.ics)', exact: true }).count() === 0, 'Pending occurrence counted as published');
            const remaining = await calendar(host, page.getByRole('link', { name: 'Add to my calendar (.ics)', exact: true }));
            check(eventBlocks(remaining).length === 1 && eventBlock(remaining, siblingId) === siblingBefore, 'Sibling single-event calendar changed on ' + host);
        }
        const seriesReviewer = await browser.newContext({ storageState: independentReviewerState, serviceWorkers: 'block' });
        try {
            const reviewer = await seriesReviewer.newPage();
            await reviewer.goto(main + '/admin/community?status=pending&q=' + encodeURIComponent(recurringTitle));
            const card = reviewer.locator('#events article.admin-review-card').filter({ has: reviewer.locator('form[action="/admin/community/events/' + changedId + '"]') });
            await card.getByRole('button', { name: 'Approve', exact: true }).click();
            await reviewer.getByText('Moderation decision saved.', { exact: true }).waitFor();
        } finally { await seriesReviewer.close(); }
        for (const host of [main, city]) {
            await visit(host, changedPath);
            const single = await calendar(host, page.getByRole('link', { name: 'Add to my calendar (.ics)', exact: true }));
            const changedAfter = eventBlock(single, changedId);
            check(eventBlocks(single).length === 1 && changedAfter && changedAfter.includes('DTSTART:' + changedDay.replace(/-/g, '') + 'T') && !changedAfter.includes('DTSTART:' + oldDay.replace(/-/g, '') + 'T'), 'Rescheduled date or stable event UID missing');
            const exported = await calendar(host, page.getByRole('link', { name: 'Download upcoming published series (.ics)', exact: true }));
            check(eventBlocks(exported).length === 2, 'Approved series event count differs on ' + host);
            check(eventBlock(exported, changedId) === changedAfter, 'Approved series rescheduled event block differs on ' + host + ' for UID event-' + changedId);
            check(eventBlock(exported, siblingId) === siblingBefore, 'Approved series sibling event block differs on ' + host + ' for UID event-' + siblingId);
            await page.getByRole('link', { name: 'Manage this series', exact: true }).click();
            await page.waitForURL(url => url.origin === host && url.searchParams.get('series') === seriesKey && url.searchParams.get('sort') === 'upcoming');
            check(await occurrenceCard(2).locator('[data-status=approved]').count() === 1, 'Approved occurrence missing on owner return');
        }
        console.log('PASS: C08/C09/B12 recurring organizer upcoming/history navigation, single occurrence reschedule, independent review and mirrored calendar identity');

        // B12/QA-13: existing approved Brandon business, ordinary keyboard search
        // and explicit same-portal return. A fresh guest uses the real preference UI
        // so the All Manitoba case cannot silently pass without a remembered town.
        const directoryViewport = page.viewportSize();
        const directoryTerm = 'Browser QA Team';
        const directoryDetail = '/businesses/browser-qa-team';
        const rememberedCommunity = async browserContext => (await browserContext.cookies(main))
            .find(cookie => cookie.name === 'canadamb_community')?.value;
        const directoryJourney = async (page, browserContext, host, scope, drawer) => {
            const initialCommunity = await rememberedCommunity(browserContext);
            const visitDirectory = async (host, path) => {
                const response = await page.goto(host + path);
                check(response?.ok() && new URL(page.url()).origin === host, 'Directory page unavailable: ' + host + path);
                check(response.headers()['x-robots-tag']?.includes('noindex'), 'Directory private noindex header missing: ' + path);
                return response;
            };
            await visitDirectory(host, '/businesses' + (scope === null ? '' : '?location=' + scope));
            if (drawer) {
                const menu = page.getByRole('button', { name: 'Open all sections menu', exact: true });
                await menu.focus();
                await page.keyboard.press('Enter');
                const search = page.locator('#site-drawer-query');
                await search.waitFor({ state: 'visible' });
                await search.fill(directoryTerm);
                await search.focus();
                await page.keyboard.press('Enter');
            } else {
                // The directory form explicitly submits location=, overriding
                // the remembered community for this search only.
                const disclosure = page.locator('details.search-disclosure.browse-sidebar');
                await disclosure.locator(':scope > summary').focus();
                await page.keyboard.press('Enter');
                const form = disclosure.locator('form[action="/businesses"]');
                await form.getByRole('searchbox', { name: 'Business or service' }).fill(directoryTerm);
                await form.locator('select[name=location]').selectOption('');
                const submit = form.getByRole('button', { name: 'Find businesses', exact: true });
                await submit.focus();
                await page.keyboard.press('Enter');
            }
            await page.waitForURL(url => url.origin === host && url.pathname === '/businesses' && url.searchParams.get('q') === directoryTerm);
            const original = new URL(page.url());
            check(original.searchParams.get('location') === scope, 'Directory search did not establish expected scope: ' + host + ' / ' + String(scope));
            const results = page.locator('article.business-result-card');
            const result = results.getByRole('link', { name: directoryTerm, exact: true });
            await result.waitFor();
            const originalNames = await results.locator('h3').allTextContents();
            await result.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && url.pathname === directoryDetail);
            const detail = new URL(page.url());
            check(detail.searchParams.get('from_businesses[q]') === directoryTerm && detail.searchParams.get('from_businesses[location]') === scope, 'Directory detail lost typed search context');
            const canonical = await page.locator('link[rel=canonical]').getAttribute('href');
            const back = page.getByRole('link', { name: 'Back to search results', exact: true });
            const returnUrl = new URL(await back.getAttribute('href'), host);
            check(returnUrl.origin === host && returnUrl.pathname === '/businesses' && returnUrl.searchParams.get('location') === scope, 'Directory return link changed scope or portal');
            await back.focus();
            await page.keyboard.press('Enter');
            await page.waitForURL(url => url.origin === host && url.pathname === '/businesses' && url.searchParams.get('q') === directoryTerm);
            const returned = new URL(page.url());
            check(returned.searchParams.get('location') === scope && ['category', 'contact', 'sort', 'page'].every(key => (returned.searchParams.get(key) || '') === (original.searchParams.get(key) || '')), 'Directory return lost query filters');
            await result.waitFor();
            check(JSON.stringify(await results.locator('h3').allTextContents()) === JSON.stringify(originalNames), 'Directory return changed matching results');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Directory return overflows mobile viewport');
            await visitDirectory(host, directoryDetail);
            check(await back.count() === 0 && await page.getByRole('link', { name: 'Business directory', exact: true }).count() >= 1, 'Direct entry lost ordinary directory fallback');
            check(await page.locator('link[rel=canonical]').getAttribute('href') === canonical, 'Search context changed canonical metadata');
            check(await rememberedCommunity(browserContext) === initialCommunity, 'Directory search changed remembered community');
        };
        try {
            await page.setViewportSize({ width: 390, height: 700 });
            await directoryJourney(page, context, main, 'brandon', true);
            await directoryJourney(page, context, city, null, true);
        } finally {
            await page.setViewportSize(directoryViewport);
        }

        const directoryGuestContext = await browser.newContext({ viewport: { width: 390, height: 700 }, serviceWorkers: 'block' });
        try {
            const guest = await directoryGuestContext.newPage();
            check(await rememberedCommunity(directoryGuestContext) === undefined, 'Fresh directory guest already has a remembered community');
            // This case proves absence of the location parameter, without a cookie.
            await directoryJourney(guest, directoryGuestContext, main, null, true);

            const preferencePage = await guest.goto(main + '/communities');
            check(preferencePage?.ok(), 'Guest community preference page unavailable');
            const preferenceForm = guest.locator('form[action="/communities/preference"]');
            const preference = preferenceForm.getByLabel('Location', { exact: true });
            await preference.selectOption('winnipeg');
            const remember = preferenceForm.getByRole('button', { name: 'Set location', exact: true });
            const preferenceResponse = guest.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).origin === main && new URL(response.url()).pathname === '/communities/preference');
            await remember.focus();
            await guest.keyboard.press('Enter');
            const remembered = await preferenceResponse;
            check([302, 303].includes(remembered.status()), 'Community preference HTTP ' + remembered.status());
            await guest.waitForURL(url => url.origin === main && url.pathname === '/' && url.searchParams.get('location') === 'winnipeg');
            const cookie = await rememberedCommunity(directoryGuestContext);
            check(typeof cookie === 'string' && cookie.length > 0, 'Real remembered community cookie missing');
            // The Brandon-only fixture must not be returned by the remembered Winnipeg scope.
            const scopedResponse = await guest.goto(main + '/businesses?q=' + encodeURIComponent(directoryTerm));
            check(scopedResponse?.ok() && new URL(guest.url()).origin === main && new URL(guest.url()).searchParams.get('location') === 'winnipeg', 'Remembered community did not scope ordinary search');
            check(await guest.locator('article.business-result-card').getByRole('link', { name: directoryTerm, exact: true }).count() === 0, 'Winnipeg scope unexpectedly contains Brandon-only business');
            // Explicit location= must restore the Brandon fixture and stay empty on return.
            await directoryJourney(guest, directoryGuestContext, main, '', false);
            check(await rememberedCommunity(directoryGuestContext) === cookie, 'All Manitoba return changed the actual remembered community cookie');
            check((await guest.goto(main + '/businesses?location='))?.ok(), 'Explicit All Manitoba directory unavailable');
            const picker = guest.locator('footer.site-footer').getByRole('link', { name: 'Communities', exact: true });
            check(await picker.getAttribute('href') === '/communities?browse=', 'Community picker link lost All Manitoba scope');
            await picker.click();
            await guest.waitForURL(url => url.origin === main && url.pathname === '/communities' && url.searchParams.get('browse') === '');
            check(await preference.inputValue() === '', 'Community picker did not show temporary All Manitoba');
            check(await guest.getByText('Saved location: Winnipeg', { exact: true }).isVisible(), 'Remembered location is not distinguished from temporary selection');
            check(await rememberedCommunity(directoryGuestContext) === cookie, 'Opening the picker changed the remembered preference');
            const restoredPreference = await guest.goto(main + '/communities');
            check(restoredPreference?.ok() && await preference.inputValue() === 'winnipeg', 'All Manitoba return changed the remembered preference in the UI');
            console.log('PASS: explicit All Manitoba directory search and return with real remembered Winnipeg preference');
        } finally {
            await directoryGuestContext.close();
        }
        console.log('PASS: B12/QA-13 directory keyboard search, same-portal return, distinct scopes and canonical continuity');



        const policyViewport = page.viewportSize();
        try {
            for (const width of [320, 390, 1024, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                for (const host of [main, city]) {
                    for (const [path, heading] of [['/policies', 'Community policies'], ['/privacy-overview', 'Account privacy overview'], ['/contact?topic=privacy', 'Contact']]) {
                        check((await page.goto(host + path))?.ok(), 'Policy or support page unavailable: ' + host + path);
                        check(await page.getByRole('heading', { level: 1 }).first().isVisible(), 'Missing heading on ' + heading);
                        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Help page overflow: ' + host + path + ' at ' + width + 'px');
                    }
                }
            }
            console.log('PASS: policy, privacy and contact pages fit both portals at 320, 390, 1024 and 1440px');
        } finally {
            await page.setViewportSize(policyViewport);
        }

        console.log('PASS: integrated private profile with central-to-child SSO, existing listing bookmark, ordinary job bookmarks, retired search routes and controls, unavailable push registration, and protected noindex headers');
    } catch (error) {
        await page.screenshot({ path: 'test-results/integrated-profile-failure.png', fullPage: true }).catch(() => {});
        throw error;
    } finally {
        await context.close();
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
