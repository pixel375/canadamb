const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const network = 'http://canadamb.localhost:8000';
const brandon = 'http://brandonmb.localhost:8000';
const fixture = 'test-results/discussion-portrait.png';

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const admin = await browser.newPage({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
        await admin.goto(network + '/login');
        await admin.getByLabel('Email').fill('browser-admin@example.test');
        await admin.locator('input[name="password"]').fill('browser-qa-admin-password-only');
        await admin.getByRole('button', { name: 'Sign in', exact: true }).click();
        await admin.waitForURL(url => url.pathname !== '/login');
        await admin.goto(network + '/admin/og-images');
        await admin.getByRole('heading', { name: 'OG Images', exact: true }).waitFor();
        const sites = admin.getByRole('navigation', { name: 'Website to manage' });
        const publicPage = await browser.newPage({ serviceWorkers: 'block' });
        const versionPaths = [];
        for (const [name, origin] of [['CanadaMB', network], ['BrandonMB', brandon]]) {
            await sites.getByRole('link', { name, exact: true }).click();
            assert.equal(await sites.getByRole('link', { name, exact: true }).getAttribute('aria-current'), 'page');
            const market = admin.getByRole('region', { name: 'Marketplace', exact: true });
            for (const width of [320, 390, 1024, 1440]) {
                await admin.setViewportSize({ width, height: 900 });
                assert.ok(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    name + ' OG settings overflow at ' + width);
            }

            await market.locator('input[type="file"]').setInputFiles(fixture);
            await market.getByRole('button', { name: 'Save image', exact: true }).click();
            await market.getByText('Section image', { exact: true }).waitFor();
            const result = market.getByRole('img');
            await result.scrollIntoViewIfNeeded();
            await admin.waitForFunction(() =>
                Array.from(document.images).some(image => image.alt.startsWith('Marketplace sharing preview')
                    && image.complete && image.naturalWidth === 1200 && image.naturalHeight === 630));

            await publicPage.goto(origin + '/marketplace');
            const rawUrl = await publicPage.locator('meta[property="og:image"]').getAttribute('content');
            const publicPath = new URL(rawUrl).pathname;
            assert.match(publicPath, /^\/share-images\/fallback\/marketplace\/[a-f0-9]{64}\.jpg$/);
            assert.equal(new URL(rawUrl).hostname, new URL(origin).hostname);
            const image = await publicPage.request.get(origin + publicPath);
            assert.ok(image.ok());
            assert.match(image.headers()['content-type'], /^image\/jpeg/);
            versionPaths.push(publicPath);
        }
        assert.notEqual(versionPaths[0], versionPaths[1]);
        console.log('PASS: independent OG image administration, generated previews and responsive layouts on both portals');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
