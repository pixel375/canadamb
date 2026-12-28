const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const scriptURL = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
const providerFixture = String.raw`
    (() => {
        let mount;
        window.turnstile = {
            ready(callback) { callback(); },
            render(element, options) {
                if (!element.matches('[data-turnstile-widget]') || options.action !== 'contact' ||
                    options.sitekey !== '1x00000000000000000000AA' || options.execution !== 'execute') {
                    throw new Error('Incorrect Turnstile render options');
                }
                mount = element;
                window.contactChallenge = options;
                return 'contact-fixture';
            },
            execute(element) {
                if (element !== mount) throw new Error('Cannot execute an unmounted widget');
                window.contactChallenge['before-interactive-callback']();
            },
            remove(id) {
                if (id !== 'contact-fixture') throw new Error('Cannot remove an unknown widget');
                mount = undefined;
                delete window.contactChallenge;
            },
        };
    })();
`;

async function checkPortal(browser, host, viewport) {
    const context = await browser.newContext({ viewport, serviceWorkers: 'block' });
    try {
        const page = await context.newPage();
        const url = 'http://' + host + ':8003/contact';
        await page.goto(url + '?topic=privacy', { waitUntil: 'networkidle' });
        const form = page.locator('[data-contact-form]');
        const topic = form.getByLabel('Topic');
        const email = form.getByLabel('Reply email');
        const message = form.getByRole('textbox', { name: 'Message', exact: true });
        const status = form.locator('[data-turnstile-status]');
        const send = form.getByRole('button', { name: 'Send message' });

        assert.equal(await page.locator('.page-shell form').count(), 1);
        assert.equal(await topic.inputValue(), 'privacy');
        await topic.selectOption('appeal');
        await form.getByText('Include the decision or page reference and why it should be reconsidered.').waitFor();
        assert.equal(await page.locator('[data-contact-email]').getAttribute('href'),
            'mailto:browser-support@example.test?subject=' + encodeURIComponent(
                (host.startsWith('brandon') ? 'BrandonMB' : 'CanadaMB') + ' — Moderation appeal',
            ));
        await email.fill('browser-sender@example.test');
        await message.fill('The draft must survive a verification problem.');

        let loads = 0;
        let submissions = 0;
        await page.route(url => url.href === scriptURL, route => ++loads === 1 ? route.abort() : route.fulfill({
            contentType: 'application/javascript',
            body: providerFixture,
        }));
        await page.route(url, route => {
            assert.equal(route.request().method(), 'POST');
            const data = new URLSearchParams(route.request().postData());
            assert.equal(data.get('topic'), 'appeal');
            assert.equal(data.get('email'), 'browser-sender@example.test');
            assert.equal(data.get('message'), 'The draft must survive a verification problem.');
            assert.equal(data.get('cf-turnstile-response'), 'fresh-browser-fixture');
            assert.ok(data.get('_token'));
            submissions++;

            return route.fulfill({ status: 204 });
        });

        await send.click();
        await status.filter({ hasText: 'Verification could not be completed' }).waitFor();
        await send.click();
        await status.filter({ hasText: 'Complete the verification check' }).waitFor();
        await page.evaluate(() => window.contactChallenge['expired-callback']());
        await status.filter({ hasText: 'Verification expired' }).waitFor();
        assert.equal(submissions, 0);
        assert.equal(await topic.inputValue(), 'appeal');
        assert.equal(await email.inputValue(), 'browser-sender@example.test');
        assert.equal(await message.inputValue(), 'The draft must survive a verification problem.');

        await send.click();
        await status.filter({ hasText: 'Complete the verification check' }).waitFor();
        const submitted = page.waitForResponse(response => response.url() === url && response.request().method() === 'POST');
        await page.evaluate(() => window.contactChallenge.callback('fresh-browser-fixture'));
        assert.equal((await submitted).status(), 204);
        assert.equal(submissions, 1);
        assert.equal(await form.locator('[name="cf-turnstile-response"]').inputValue(), '');
    } finally {
        await context.close();
    }
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        await checkPortal(browser, 'canadamb.localhost', { width: 1280, height: 900 });
        await checkPortal(browser, 'brandonmb.localhost', { width: 390, height: 780 });
        console.log('Contact guidance and Turnstile stop, recover and submit correctly on both portals.');
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
