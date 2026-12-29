const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { chromium } = require('playwright');

const providerOrigin = 'https://challenges.cloudflare.com';
const scriptURL = providerOrigin + '/turnstile/v0/api.js?render=explicit&onload=canadambTurnstileReady';
const input = '[name="cf-turnstile-response"]';
const providerFixture = String.raw`
    (() => {
        window.turnstile = {
            render(element, options) {
                if (!element.matches('[data-turnstile-widget]') ||
                    !['contact', 'discussion-reply', 'marketplace-report'].includes(options.action) ||
                    options.sitekey !== '1x00000000000000000000AA' || options.execution !== 'render' ||
                    options.appearance !== 'always' || options.retry !== 'auto' ||
                    options['refresh-expired'] !== 'auto' || options['refresh-timeout'] !== 'auto' ||
                    options['response-field'] !== false) {
                    throw new Error('Incorrect Turnstile render options');
                }
                const iframe = document.createElement('iframe');
                iframe.title = 'Cloudflare Turnstile test fixture';
                iframe.dataset.size = options.size;
                iframe.style.display = 'block';
                iframe.style.border = '0';
                iframe.style.width = options.size === 'compact' ? '150px' : '100%';
                iframe.style.minWidth = options.size === 'compact' ? '150px' : '300px';
                iframe.height = options.size === 'compact' ? '140' : '65';
                element.append(iframe);
                window.challenge = { options, resets: 0 };
                return 'contact-fixture';
            },
            reset(id) {
                if (id !== 'contact-fixture') throw new Error('Cannot reset an unknown widget');
                window.challenge.resets++;
            },
        };
        const onload = new URL(document.currentScript.src).searchParams.get('onload');
        setTimeout(() => window[onload](), 50);
    })();
`;

const deliverFixture = route => route.fulfill({ contentType: 'application/javascript', body: providerFixture });

async function draft(page, url) {
    await page.goto(url + '?topic=privacy', { waitUntil: 'domcontentloaded' });
    const form = page.locator('[data-contact-form]');
    const topic = form.getByLabel('Topic');
    const email = form.getByLabel('Reply email');
    const message = form.getByRole('textbox', { name: 'Message', exact: true });

    assert.equal(await page.locator('.page-shell form').count(), 1);
    assert.equal(await topic.inputValue(), 'privacy');
    await topic.selectOption('appeal');
    await form.getByText('Include the decision or page reference and why it should be reconsidered.').waitFor();
    assert.equal(await page.locator('[data-contact-email]').getAttribute('href'),
        'mailto:browser-support@example.test?subject=' + encodeURIComponent(
            (new URL(url).hostname.startsWith('brandon') ? 'BrandonMB' : 'CanadaMB') + ' — Moderation appeal',
        ));
    await email.fill('browser-sender@example.test');
    await message.fill('This draft must survive verification.');
    return { form, topic, email, message, send: form.getByRole('button', { name: 'Send message' }),
        status: form.locator('[data-turnstile-status]'), iframe: form.locator('[data-turnstile-widget] iframe') };
}

async function capturePosts(page, url) {
    const posts = [];
    await page.route(request => request.href === url, route => {
        assert.equal(route.request().method(), 'POST');
        const body = new URLSearchParams(route.request().postData());
        assert.equal(body.get('topic'), 'appeal');
        assert.equal(body.get('email'), 'browser-sender@example.test');
        assert.equal(body.get('message'), 'This draft must survive verification.');
        assert.ok(body.get('_token'));
        assert.equal(body.getAll('cf-turnstile-response').length, 1);
        posts.push(body.get('cf-turnstile-response'));
        return route.fulfill({ status: 204 });
    });
    return posts;
}

async function passChallenge(page, url, token) {
    const submitted = page.waitForResponse(response => response.url() === url && response.request().method() === 'POST');
    await page.evaluate(token => window.challenge.options.callback(token), token);
    assert.equal((await submitted).status(), 204);
}

async function checkSlowFirstSubmit(page, url) {
    let finishDownload;
    const download = new Promise(resolve => { finishDownload = resolve; });
    let loads = 0;
    await page.route(url => url.href === scriptURL, async route => {
        if (++loads === 1) return route.abort();
        await download;
        return deliverFixture(route);
    });
    const posts = await capturePosts(page, url);
    const { send, status, iframe } = await draft(page, url);
    await send.click();
    await status.filter({ hasText: 'Waiting for verification…' }).waitFor();
    await send.click();
    assert.deepEqual(posts, []);

    finishDownload();
    await iframe.waitFor({ state: 'visible' });
    await passChallenge(page, url, 'first-browser-token');
    await send.click();
    assert.deepEqual(posts, ['first-browser-token']);
    assert.equal(await iframe.isVisible(), true);
    assert.equal(loads, 2);
}

async function checkExpiration(page, url) {
    await page.route(url => url.href === scriptURL, deliverFixture);
    const posts = await capturePosts(page, url);
    const { form, send, status, iframe } = await draft(page, url);
    await iframe.waitFor({ state: 'visible' });
    await page.evaluate(() => window.challenge.options.callback('expired-browser-token'));
    assert.equal(await form.locator(input).inputValue(), 'expired-browser-token');
    await page.evaluate(() => window.challenge.options['expired-callback']());
    assert.equal(await form.locator(input).inputValue(), '');

    await send.click();
    await page.evaluate(() => window.challenge.options['error-callback']('200500'));
    await status.filter({ hasText: 'Refreshing verification…' }).waitFor();
    assert.deepEqual(posts, []);
    await passChallenge(page, url, 'fresh-browser-token');
    assert.deepEqual(posts, ['fresh-browser-token']);
}

async function checkFailureRecovery(page, url) {
    await page.route(url => url.href === scriptURL, deliverFixture);
    const posts = await capturePosts(page, url);
    const { topic, email, message, send, status, iframe } = await draft(page, url);
    await iframe.waitFor({ state: 'visible' });
    await send.click();
    await page.evaluate(() => window.challenge.options['unsupported-callback']());
    await status.filter({ hasText: 'Verification could not be completed' }).waitFor();
    assert.equal(await topic.inputValue(), 'appeal');
    assert.equal(await email.inputValue(), 'browser-sender@example.test');
    assert.equal(await message.inputValue(), 'This draft must survive verification.');
    assert.deepEqual(posts, []);

    await send.click();
    assert.equal(await page.evaluate(() => window.challenge.resets), 1);
    await passChallenge(page, url, 'retried-browser-token');
    assert.deepEqual(posts, ['retried-browser-token']);
}

async function checkRealWidget(page, url) {
    // Use Cloudflare's public dummy key with its actual script and iframe.
    // The POST is intercepted locally, so no Siteverify or mail request is made.
    const posts = await capturePosts(page, url);
    const diagnostics = [];
    page.on('requestfailed', request => {
        if (request.url().startsWith(providerOrigin + '/')) diagnostics.push(request.failure()?.errorText);
    });
    page.on('response', response => {
        if (response.url().startsWith(providerOrigin + '/') && response.status() >= 400) diagnostics.push('HTTP ' + response.status());
    });
    page.on('console', message => {
        if (message.text().startsWith('[Cloudflare Turnstile]')) diagnostics.push(message.text());
    });
    const { form, send } = await draft(page, url);
    try {
        await page.waitForFunction(() => {
            const widget = document.querySelector('[data-turnstile-widget]');
            return widget?.offsetHeight >= 55 && document.querySelector('[data-turnstile-response]')?.value;
        }, null, { timeout: 40000 });
    } catch (error) {
        const widget = await page.evaluate(() => ({
            apiReady: typeof window.turnstile?.render === 'function',
            height: document.querySelector('[data-turnstile-widget]')?.offsetHeight,
            hasToken: Boolean(document.querySelector('[data-turnstile-response]')?.value),
            status: document.querySelector('[data-turnstile-status]')?.textContent,
        }));
        throw new Error('Cloudflare dummy widget failed on ' + new URL(url).hostname + ' ' + JSON.stringify({ widget, diagnostics }), { cause: error });
    }
    assert.ok(page.frames().some(frame => frame.url().startsWith(providerOrigin + '/')));
    const token = await form.locator(input).inputValue();
    const submitted = page.waitForResponse(response => response.url() === url && response.request().method() === 'POST');
    await send.click();
    assert.equal((await submitted).status(), 204);
    assert.deepEqual(posts, [token]);
    console.log('Visible Cloudflare dummy widget verified automatically on ' + new URL(url).hostname);
}

async function checkWidgetWidth(row, expectedSize) {
    const iframe = row.locator('[data-turnstile-widget] iframe');
    await iframe.waitFor({ state: 'visible' });
    const { width, widgetWidth, size } = await row.evaluate(element => {
        const frame = element.querySelector('iframe');
        return { width: element.clientWidth, widgetWidth: frame.getBoundingClientRect().width, size: frame.dataset.size };
    });
    assert.equal(size, expectedSize ?? (width < 300 ? 'compact' : 'flexible'));
    assert.ok(widgetWidth <= width + 1, 'Turnstile exceeds the space available to the form');
}

async function checkFormLayouts(page, origin) {
    const thread = JSON.parse(readFileSync('test-results/turnstile-layout-thread.json', 'utf8'));
    const { single } = JSON.parse(readFileSync('test-results/recommendation-fixtures.json', 'utf8'));
    await page.route(url => url.href === scriptURL, deliverFixture);
    const central = new URL(origin);
    central.hostname = 'canadamb.localhost';
    await page.goto(new URL('/login', central).href);
    await page.getByLabel('Email').fill('turnstile-layout@example.test');
    await page.locator('input[name="password"]').fill('browser-turnstile-layout-only');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await page.waitForURL(url => url.origin === central.origin && url.pathname !== '/login');
    const saved = await page.goto(origin + '/account/saved');
    assert.ok(saved?.ok() && page.url() === origin + '/account/saved', 'The portal did not establish a member session');

    for (const width of [320, 390, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        await page.goto(origin + '/community/' + thread);
        const composer = page.locator('#reply-composer');
        const row = composer.locator('[data-turnstile-action="discussion-reply"]');
        await checkWidgetWidth(row, width === 320 ? 'compact' : 'flexible');
        assert.ok(await row.evaluate(element =>
            element.previousElementSibling?.querySelector('textarea[name="body"]') &&
            element.nextElementSibling?.matches('.discussion-reply-submit')));
        const [widget, terms, submit] = await Promise.all([
            row.boundingBox(),
            composer.getByRole('link', { name: 'Terms of Service' }).boundingBox(),
            composer.getByRole('button', { name: 'Post reply', exact: true }).boundingBox(),
        ]);
        assert.ok(terms.y >= widget.y + widget.height && submit.y >= widget.y + widget.height);
        if (width !== 320) {
            await composer.screenshot({
                path: 'test-results/reply-turnstile-' + new URL(origin).hostname.split('.')[0] + '-' + width + '.png',
                animations: 'disabled',
            });
        }

        await page.goto(origin + '/contact');
        await checkWidgetWidth(page.locator('[data-turnstile-action="contact"]'));
        await page.goto(origin + '/marketplace/' + single);
        const report = page.locator('details.seller-report');
        const reportWidget = report.locator('[data-turnstile-action="marketplace-report"]');
        assert.equal(await report.getAttribute('open'), null);
        await reportWidget.locator('iframe').waitFor({ state: 'attached' });
        await report.locator('summary').click();
        await checkWidgetWidth(reportWidget);
    }
    console.log('Turnstile reply, contact and listing report layouts passed at three widths on ' + new URL(origin).hostname);
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        for (const [host, width] of [['canadamb.localhost', 1280], ['brandonmb.localhost', 390]]) {
            const context = await browser.newContext({ viewport: { width, height: 900 }, serviceWorkers: 'block' });
            try {
                const url = 'http://' + host + ':8003/contact';
                for (const check of [checkSlowFirstSubmit, checkExpiration, checkFailureRecovery, checkRealWidget]) {
                    const page = await context.newPage();
                    try {
                        await check(page, url);
                    } finally {
                        await page.close();
                    }
                }
                console.log('Turnstile first submit, recovery and duplicate prevention passed on ' + host);
                const layoutPage = await context.newPage();
                try {
                    await checkFormLayouts(layoutPage, new URL(url).origin);
                } finally {
                    await layoutPage.close();
                }
            } finally {
                await context.close();
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
