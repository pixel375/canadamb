const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const network = 'http://canadamb.localhost:8004';
const community = 'http://virdenmb.localhost:8004';
const name = 'VirdenMB Test Portal';
const previewPassword = 'browser-expansion-preview-only';

async function unlock(page, origin, expectedStatus = 200) {
    assert.equal((await page.goto(origin + '/')).status(), 403);
    await page.getByLabel('Preview password').fill(previewPassword);
    const [response] = await Promise.all([
        page.waitForResponse(response => response.url() === origin + '/' && response.request().isNavigationRequest()),
        page.getByRole('button', { name: 'Continue', exact: true }).click(),
    ]);
    assert.equal(response.status(), expectedStatus);
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
        page.on('pageerror', error => console.error('Fixture page error:', error.message));
        page.on('response', response => {
            if (response.request().isNavigationRequest()) {
                const url = new URL(response.url());
                if (url.origin === network || url.origin === community) {
                    console.log(response.status(), url.hostname, url.pathname);
                }
            }
        });
        await unlock(page, network);
        await page.goto(network + '/login');
        await page.getByLabel('Email').fill('browser-admin@example.test');
        await page.locator('input[name="password"]').fill('browser-qa-admin-password-only');
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL(url => url.pathname !== '/login');
        const brandon = 'http://brandonmb.localhost:8004';
        await unlock(page, brandon);
        assert.equal((await page.goto(brandon + '/account/settings')).status(), 200);
        assert.equal(new URL(page.url()).origin, brandon);
        const preferences = page.locator('#homepage-preferences');
        for (const label of ['Business updates', 'Events', 'Jobs']) {
            await preferences.getByRole('checkbox', { name: label, exact: true }).uncheck();
        }
        await preferences.getByRole('button', { name: 'Save preferences', exact: true }).click();
        await page.getByText('Homepage preferences saved.', { exact: true }).waitFor();
        assert.equal((await page.goto(brandon + '/news')).status(), 200);
        assert.equal(await page.getByText('News feature coming soon.', { exact: true }).isVisible(), true);
        await page.goto(brandon + '/');
        for (const width of [1440, 390]) {
            await page.setViewportSize({ width, height: 900 });
            for (const grid of ['.home-community-grid', '.home-content-grid']) {
                assert.ok(await page.locator(grid).evaluate(row => row.children.length === 1
                    && Math.abs(row.firstElementChild.getBoundingClientRect().width - row.getBoundingClientRect().width) < 2), grid + ' at ' + width);
            }
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        console.log('PASS: hidden homepage modules pack into full-width rows on ' + brandon);
        await page.goto(network + '/account/settings');
        await preferences.getByRole('button', { name: 'Reset to defaults', exact: true }).click();
        await page.getByText('Homepage preferences saved.', { exact: true }).waitFor();
        await page.setViewportSize({ width: 1440, height: 900 });

        await page.goto(network + '/admin/communities/new');
        await page.getByLabel('Public name').fill(name);
        await page.locator('input[name="domain"]').fill(new URL(community).hostname);
        const locations = page.locator('select[name="location_id"]');
        const virden = await locations.locator('option').filter({ hasText: /^Virden ·/ }).getAttribute('value');
        await locations.selectOption(virden);
        await page.locator('textarea[name="description"]').fill('Disposable third portal for network readiness checks.');
        await page.getByText('Optional branding and module settings', { exact: true }).click();
        const creation = page.locator('form[action="/admin/communities"]');
        await creation.locator('input[name="accent_colors"]').fill('#22A06B');
        await creation.locator('input[name="accent_thickness"]').fill('4');
        await creation.locator('input[name="accent_direction"]').fill('90');
        const invalid = await creation.evaluate(form => [...form.elements].filter(field => field.validity && !field.validity.valid)
            .map(field => field.name + ': ' + field.validationMessage));
        assert.deepEqual(invalid, []);
        const [created] = await Promise.all([
            page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname === '/admin/communities'),
            page.getByRole('button', { name: 'Create draft', exact: true }).click(),
        ]);
        assert.match(created.headers().location || '', /\/admin\/communities\/\d+$/, (await page.locator('body').innerText({ timeout: 5000 })).slice(0, 1200));
        await page.waitForURL(/\/admin\/communities\/\d+$/);
        const editUrl = page.url();
        const previewUrl = await page.getByRole('link', { name: 'Preview portal' }).getAttribute('href');
        const preview = await page.goto(network + previewUrl);
        assert.equal(preview.status(), 200);
        assert.match(preview.headers()['x-robots-tag'], /noindex/);
        assert.match(await preview.text(), /VirdenMB Test Portal/);
        await unlock(page, community, 404);
        await page.goto(editUrl);

        const setStatus = async status => {
            await page.locator('select[name="status"]').selectOption(status);
            await page.getByRole('button', { name: 'Update status', exact: true }).click();
        };
        await setStatus('active');
        await page.getByText(/Confirm DNS routing and HTTPS/).waitFor();
        await page.locator('input[name="dns"]').check();
        await page.locator('input[name="tls"]').check();
        await page.getByRole('button', { name: 'Save operator confirmations', exact: true }).click();
        await page.getByText('Operator confirmations saved.', { exact: true }).waitFor();
        await setStatus('active');
        await page.waitForURL(editUrl);
        await page.getByText('Community status updated.', { exact: true }).waitFor();
        assert.equal(await page.locator('select[name="status"]').inputValue(), 'active');

        const guest = await browser.newPage({ serviceWorkers: 'block' });
        assert.equal((await guest.request.get(community + '/')).status(), 403);
        assert.equal((await guest.request.get(community + '/account/messages')).status(), 403);
        assert.equal((await guest.request.get(community + '/sw.js')).status(), 403);
        const robots = await guest.request.get(community + '/robots.txt');
        assert.equal(await robots.text(), 'User-agent: *\nDisallow: /\n');
        const manifestResponse = await guest.request.get(community + '/app.webmanifest');
        assert.equal(manifestResponse.status(), 200);
        assert.match(manifestResponse.headers()['x-robots-tag'], /noindex/);
        const manifest = await manifestResponse.json();
        assert.equal(manifest.name, name);
        assert.equal(manifest.scope, '/');
        assert.equal(new URL(manifest.start_url, community).origin, community);
        for (const icon of manifest.icons) {
            const url = new URL(icon.src, community);
            assert.equal(url.origin, community);
            assert.match((await guest.request.get(url.href)).headers()['content-type'], /image\/png/);
        }

        await guest.close();
        assert.equal((await page.goto(community + '/sitemap.xml')).status(), 404);
        const worker = await page.goto(community + '/sw.js');
        assert.equal(worker.status(), 200);
        assert.match(await worker.text(), /new URL\(event.request.url\).origin !== self.location.origin/);
        const loggedIn = await page.goto(community + '/account/listings');
        assert.equal(loggedIn.status(), 200);
        assert.equal(new URL(page.url()).origin, community);
        assert.equal(new URL(page.url()).pathname, '/account/listings');

        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.emulateMedia({ colorScheme: width === 390 ? 'dark' : 'light' });
            assert.equal((await page.goto(community + '/contact')).status(), 200);
            assert.equal(await page.locator('a[data-contact-email][data-address="browser-support@example.test"]').count() > 0, true);
            assert.equal(await page.locator('[data-turnstile-action="contact"]').count(), 1);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        }
        assert.equal((await page.goto(network + '/admin/settings')).status(), 200);
        const testLink = page.getByRole('link', { name: /Test VirdenMB Test Portal/ });
        assert.equal(await testLink.getAttribute('href'), community + '/admin/settings/turnstile/test');
        assert.equal((await page.goto(community + '/admin/settings/turnstile/test')).status(), 200);
        assert.equal(await page.locator('[data-turnstile-action="owner-test"]').count(), 1);
        for (const path of ['/admin/seo', '/admin/og-images', '/admin/announcements', '/admin/readiness']) {
            assert.equal((await page.goto(network + path)).status(), 200);
            assert.match(await page.locator('main').textContent(), /VirdenMB Test Portal|virdenmb\.localhost/, path);
        }

        assert.equal((await page.goto(network + '/admin/readiness/content?portal=virdenmb.localhost')).status(), 200);
        assert.equal(await page.locator('select[name="portal"]').inputValue(), 'virdenmb.localhost');
        await page.goto(network + '/admin/og-images');
        await page.getByRole('navigation', { name: 'Website to manage' }).getByRole('link', { name, exact: true }).click();
        const market = page.getByRole('region', { name: 'Marketplace', exact: true });
        await market.locator('input[type="file"]').setInputFiles('test-results/discussion-portrait.png');
        await market.getByRole('button', { name: 'Save image', exact: true }).click();
        await market.getByText('Section image', { exact: true }).waitFor();
        await page.goto(community + '/marketplace');
        const og = new URL(await page.locator('meta[property="og:image"]').getAttribute('content'));
        assert.equal(og.origin, community);
        assert.match(og.pathname, /^\/share-images\/fallback\/marketplace\/[a-f0-9]{64}\.jpg$/);

        await page.goto(editUrl);
        await setStatus('disabled');
        await page.getByText('Community status updated.', { exact: true }).waitFor();
        assert.equal((await page.goto(community + '/')).status(), 404);
        assert.equal((await page.goto(network + '/')).status(), 200);
        console.log('PASS: third portal draft, password gate, activation, shared sign-in, PWA, contact, admin, OG and disable');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
