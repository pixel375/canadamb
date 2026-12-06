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
                await visit(host, '/account/notifications');
                check(await page.locator('details.notification-settings').count() === 1, 'Integrated notification preferences missing');
                check(await page.locator('[data-push-register]').count() === 0, 'Push registration exposed without valid key');
                check(await page.locator('select[name=job_summary]').count() === 0, 'Retired alert preferences exposed');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Integrated notification layout overflows');
            }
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
