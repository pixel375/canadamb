const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');

const { thread } = JSON.parse(fs.readFileSync('test-results/discussion-photos.json', 'utf8'));
const network = 'http://canadamb.localhost:8000';
const brandon = 'http://brandonmb.localhost:8000';
const portrait = 'test-results/discussion-portrait.png';
const landscape = 'test-results/discussion-landscape.png';

async function verifyViewer(page, host, width) {
    await page.setViewportSize({ width, height: 880 });
    const response = await page.goto(host + '/community/' + thread);
    assert.ok(response.ok());
    const gallery = page.getByRole('group', { name: 'Discussion photos' });
    assert.equal(await gallery.locator('a[data-gallery-item]').count(), 2);
    assert.ok(await gallery.evaluate(element =>
        element.previousElementSibling.matches('.discussion-original-copy') &&
        element.nextElementSibling.matches('.discussion-original-footer')));
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

    const first = gallery.getByRole('link', { name: 'View photo 1 of 2' });
    await first.focus();
    await first.press('Enter');
    const viewer = page.getByRole('dialog', { name: 'Discussion photo viewer' });
    await viewer.waitFor({ state: 'visible' });
    const preview = viewer.locator('[data-gallery-preview]');
    await page.waitForFunction(() => {
        const image = document.querySelector('dialog[open] [data-gallery-preview]');
        return image?.naturalHeight === 192 && image.naturalWidth === 96;
    });
    assert.equal(await preview.evaluate(image => getComputedStyle(image).objectFit), 'contain');
    await viewer.getByRole('button', { name: 'Next photo' }).click();
    await page.waitForFunction(() => {
        const image = document.querySelector('dialog[open] [data-gallery-preview]');
        return image?.naturalHeight === 96 && image.naturalWidth === 192;
    });
    await viewer.getByRole('button', { name: 'Close photo viewer' }).press('ArrowLeft');
    await viewer.locator('[data-gallery-counter]').filter({ hasText: '1 of 2' }).waitFor();
    await viewer.getByRole('button', { name: 'Close photo viewer' }).press('Escape');
    await viewer.waitFor({ state: 'hidden' });
    assert.ok(await first.evaluate(link => link === document.activeElement));

    await page.goto(host + '/community');
    assert.equal(await page.locator('.discussion-photo-thumbnails').count(), 0);
}

async function verifyEditor(page) {
    await page.setViewportSize({ width: 390, height: 840 });
    await page.goto(network + '/login');
    await page.getByLabel('Email').fill('discussion-photos@example.test');
    await page.locator('input[name="password"]').fill('browser-discussion-photos-only');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await page.waitForURL(url => url.pathname !== '/login');

    await page.goto(network + '/community/new?location=brandon&category=help');
    const picker = page.getByLabel('Add photos');
    const body = page.getByLabel('Your post', { exact: false });
    await body.fill('Keep this text when changing photo selections.');
    await picker.setInputFiles([portrait, landscape]);
    const previews = page.locator('[data-photo-preview]');
    await previews.getByRole('img', { name: 'Selected photo 2' }).waitFor();
    assert.equal(await previews.getByRole('button', { name: /^(Move|Make)/i }).count(), 0);
    await previews.getByRole('button', { name: 'Remove photo 1' }).click();
    assert.equal(await picker.evaluate(input => input.files.length), 1);
    assert.equal(await body.inputValue(), 'Keep this text when changing photo selections.');
    await picker.setInputFiles([{ name: 'wrong.txt', mimeType: 'text/plain', buffer: Buffer.from('A local non-image fixture') }]);
    await page.locator('[data-photo-feedback]').filter({ hasText: 'unsupported format or size' }).waitFor();

    await page.goto(network + '/account/discussions/' + thread + '/edit');
    const keep = page.getByRole('checkbox', { name: 'Keep photo 1' });
    assert.ok(await keep.isChecked());
    await keep.uncheck();
    await page.getByText('Will be removed', { exact: true }).waitFor();
    await picker.setInputFiles(portrait);
    await previews.getByRole('button', { name: /Remove photo/ }).waitFor();
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await Promise.all([
        page.waitForURL(url => url.pathname === '/account/discussions'),
        page.getByRole('button', { name: 'Save for review' }).click(),
    ]);
    await page.getByText('Discussion submitted for review.', { exact: true }).waitFor();
    const pending = await page.goto(network + '/community/' + thread);
    assert.equal(pending.status(), 404);
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await browser.newPage({ serviceWorkers: 'block' });
        for (const host of [network, brandon]) {
            for (const width of [320, 390, 1280]) await verifyViewer(page, host, width);
        }
        await verifyEditor(page);
        console.log('PASS: discussion photo selection and removal, editor submission, compact thumbnails and keyboard gallery on both portals');
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
