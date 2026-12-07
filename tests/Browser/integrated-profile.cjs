const { chromium } = require('playwright');
const fs = require('node:fs');
const main = 'http://canadamb.localhost:8001';
const city = 'http://brandonmb.localhost:8001';
const check = (condition, message) => { if (!condition) throw new Error(message); };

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
                await visit(host, '/account/saved');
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
                const shortcuts = page.getByRole('navigation', { name: 'Event date shortcuts' });
                const weekend = shortcuts.getByRole('link', { name: 'This weekend', exact: true });
                await weekend.focus();
                await page.keyboard.press('Enter');
                await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('period') === 'weekend');
                check(await weekend.getAttribute('aria-current') === 'page', 'Weekend selection not marked');
                await weekend.focus();
                await page.keyboard.press('Tab');
                const week = shortcuts.getByRole('link', { name: 'Next 7 days', exact: true });
                check(await week.evaluate(el => document.activeElement === el), 'Date shortcuts not keyboard reachable in sequence');
                await page.keyboard.press('Enter');
                await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('period') === 'week');
                check(await week.getAttribute('aria-current') === 'page', 'Seven-day selection not marked');
                const card = page.locator('.event-discovery-card').filter({ has: page.getByRole('link', { name: 'Browser discovery weekend Brandon', exact: true }) });
                check(await card.count() === 1, 'Brandon event missing');
                check(await page.locator('.event-discovery-card').count() === 1, 'Location filter not preserved');
                check(await card.getByText('Date only · Time not specified', { exact: true }).isVisible(), 'Date-only label missing');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Events browse layout overflows');
                const original = new URL(page.url());
                await card.getByRole('link', { name: 'Browser discovery weekend Brandon', exact: true }).click();
                await page.waitForURL(url => url.origin === host && /^\/events\/\d+$/.test(url.pathname));
                check(await page.getByRole('link', { name: 'Join event discussion' }).isVisible(), 'Linked discussion missing');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Event detail layout overflows');
                const back = page.getByRole('link', { name: 'Back to results', exact: true });
                await back.focus();
                await page.keyboard.press('Enter');
                await page.waitForURL(url => url.pathname === '/events');
                const returned = new URL(page.url());
                check(returned.origin === original.origin && [...original.searchParams].every(([k, v]) => returned.searchParams.get(k) === v), 'Filtered results not restored');
                check(await card.count() === 1 && await week.getAttribute('aria-current') === 'page', 'Return lost selected result or date');
                await visit(host, '/events?period=weekend&q=No+matching+discovery+fixture' + scope);
                check(await page.getByText('No upcoming events match these filters.', { exact: true }).isVisible(), 'Events empty state missing');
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
        await page.getByRole('link', { name: 'This weekend', exact: true }).click();
        await page.waitForURL(url => url.searchParams.get('period') === 'weekend');
        const customCard = page.locator('.event-discovery-card');
        check(await customCard.count() === 1, 'Rural selection did not scope results');
        await customCard.getByRole('link', { name: 'Browser discovery weekend Discovery Rural Fixture', exact: true }).click();
        await page.getByRole('link', { name: 'Back to results', exact: true }).click();
        await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('location') === customSlug);
        check(await customCard.count() === 1 && new URL(page.url()).searchParams.get('period') === 'weekend', 'Rural return lost selection');

        await visit(main, '/events?location=&q=Browser+discovery');
        await page.getByRole('link', { name: 'This weekend', exact: true }).click();
        await page.waitForURL(url => url.searchParams.get('period') === 'weekend');
        check(new URL(page.url()).searchParams.get('location') === '', 'Explicit All Manitoba shortcut lost scope');
        check(await page.locator('.event-discovery-card').count() === 3, 'All Manitoba results not restored');
        await page.locator('.event-discovery-card').getByRole('link', { name: 'Browser discovery weekend Brandon', exact: true }).click();
        await page.getByRole('link', { name: 'Back to results', exact: true }).click();
        await page.waitForURL(url => url.pathname === '/events' && url.searchParams.get('location') === '');
        check(await page.locator('.event-discovery-card').count() === 3 && new URL(page.url()).searchParams.get('period') === 'weekend', 'All Manitoba return lost selection');
        console.log('PASS: mobile Events discovery and same-portal return with canonical town, hidden Other/Rural and explicit All Manitoba scope');
        console.log('PASS: integrated private profile with central-to-child SSO, existing listing bookmark, ordinary job bookmarks, retired search routes and controls, unavailable push registration, and protected noindex headers');
    } catch (error) {
        await page.screenshot({ path: 'test-results/integrated-profile-failure.png', fullPage: true }).catch(() => {});
        throw error;
    } finally {
        await context.close();
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
