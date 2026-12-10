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
            } finally {
                await normal.close();
                await standalone.close();
            }
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
