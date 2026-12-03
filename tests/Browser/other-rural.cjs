const { chromium } = require('playwright');
const fs = require('node:fs');
const host = 'http://canadamb.localhost:8000';
const check = (condition, message) => { if (!condition) throw new Error(message); };

(async () => {
    fs.mkdirSync('test-results', { recursive: true });
    const browser = await chromium.launch({ headless: true });
    const member = await browser.newPage({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' });
    const admin = await browser.newPage({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
    const guest = await browser.newPage({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' });
    const visit = async (page, path) => {
        const response = await page.goto(host + path);
        check(response?.ok(), path + ': HTTP ' + response?.status());
    };
    const login = async (page, email, password) => {
        await visit(page, '/login');
        await page.getByLabel('Email').fill(email);
        await page.locator('input[name=password]').fill(password);
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL(url => url.pathname !== '/login');
    };
    const field = page => page.locator('[data-other-rural-field]');
    const select = page => page.locator('select[name=location_id]');
    const input = page => page.locator('input[name=custom_community]');
    const chooseCustom = async page => {
        await select(page).selectOption('other-rural');
        await field(page).waitFor({ state: 'visible' });
        check(await input(page).evaluate(el => el.required && !el.disabled), 'Custom field not required and enabled');
        check(await input(page).inputValue() === '', 'Custom input retained previous selection');
    };
    const checkKnown = async page => {
        await chooseCustom(page);
        await input(page).fill('  bRaNdOn  ');
        await input(page).press('Tab');
        await page.waitForFunction(() => document.querySelector('[data-other-rural-form] select[name=location_id]').value !== 'other-rural', null, { timeout: 5000 });
        await field(page).waitFor({ state: 'hidden', timeout: 5000 });
        check(await select(page).locator('option:checked').textContent() === 'Brandon', 'Known community was not selected');
        check(await input(page).evaluate(el => el.disabled && !el.required), 'Hidden custom input still participates in submission');
    };
    try {
        await visit(guest, '/register');
        await field(guest).waitFor({ state: 'hidden' });
        await checkKnown(guest);
        console.log('PASS: registration conditional field and exact normalized match');

        await login(member, 'browser-notifications@example.test', 'browser-qa-password-only');
        await visit(member, '/marketplace/new');
        for (const width of [390, 1440]) {
            await member.setViewportSize({ width, height: 900 });
            await checkKnown(member);
            check(await member.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Location form overflows at ' + width);
            console.log('PASS: repeated Marketplace canonical match at width ' + width);
        }
        await member.setViewportSize({ width: 390, height: 844 });
        await chooseCustom(member);
        await member.locator('input[name=title]').fill('Unsubmitted browser listing fixture');
        const photo = member.locator('input[type=file][name="photos[]"]');
        await photo.setInputFiles({
            name: 'fixture.png', mimeType: 'image/png',
            buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV9sAAAAASUVORK5CYII=', 'base64'),
        });
        const name = 'Disposable Browser Rural Fixture';
        await input(member).fill(name);
        const request = member.waitForRequest(r => r.url().endsWith('/communities/request') && r.method() === 'POST');
        await member.getByRole('button', { name: 'Request community', exact: true }).click();
        const sent = (await request).postDataJSON();
        check(Object.keys(sent).length === 1 && sent.custom_community === name, 'Inline request transmitted other form data');
        await member.getByText('Requested. Choose an existing community or return after approval.', { exact: true }).waitFor();
        check(new URL(member.url()).pathname === '/marketplace/new', 'Inline request navigated away');
        check(await member.locator('input[name=title]').inputValue() === 'Unsubmitted browser listing fixture', 'Inline request lost text');
        check(await photo.evaluate(el => el.files.length) === 1, 'Inline request lost selected photo');
        await member.screenshot({ path: 'test-results/other-rural-pending-mobile.png', fullPage: true });
        console.log('PASS: real inline request preserves text and photo without transmitting them');

        await login(admin, 'browser-admin@example.test', 'browser-qa-admin-password-only');
        await visit(admin, '/admin/community-suggestions');
        const card = admin.locator('article').filter({ has: admin.getByRole('heading', { name, exact: true }) });
        check(await card.count() === 1, 'Requested community missing or duplicated in administrator queue');
        await card.getByText('1 requests', { exact: true }).waitFor();
        await card.locator('summary').click();
        await card.locator('select[name=action]').selectOption('add');
        await card.locator('textarea[name=review_note]').fill('Disposable isolated browser QA verification fixture.');
        await card.locator('input[name=confirm]').check();
        await card.getByRole('button', { name: 'Submit review' }).click();
        await card.waitFor({ state: 'detached' });
        await member.getByRole('button', { name: 'Request community', exact: true }).click();
        await field(member).waitFor({ state: 'hidden' });
        check(await select(member).locator('option:checked').textContent() === name, 'Reviewed community was not added to the open selector');
        check(await photo.evaluate(el => el.files.length) === 1, 'Approval lookup lost selected photo');
        check(await member.locator('input[name=title]').inputValue() === 'Unsubmitted browser listing fixture', 'Approval lookup lost text');
        console.log('PASS: administrator approval updates an already open form without publication');
        await visit(member, '/account/listings');
        check(!(await member.getByText('Unsubmitted browser listing fixture', { exact: true }).count()), 'Request accidentally created content');
        await visit(member, '/community/new');
        await checkKnown(member);
        await visit(member, '/community/new?type=event');
        await checkKnown(member);
        await visit(member, '/account/properties/new');
        await checkKnown(member);
        await visit(member, '/account/businesses/new');
        await checkKnown(member);
        console.log('PASS: all central creation selectors share conditional matching');

        // Explicitly exercise the rendered controls of previously hidden features.
        // Only disposable browser fixtures; never write to live member preferences.
        for (const width of [390, 1440]) {
            await member.setViewportSize({ width, height: 900 });
            await visit(member, '/community');
            await member.getByRole('link', { name: 'Community garden neighbours', exact: true }).first().click();
            await member.locator('[data-reply-to]').first().waitFor({ state: 'visible' });
            const parent = await member.locator('[data-reply-to]').first().getAttribute('data-reply-to');
            await member.locator('[data-reply-to]').first().click();
            await member.locator('[data-reply-selection]').waitFor({ state: 'visible' });
            check(await member.locator('input[name=parent_reply_id]').inputValue() === parent, 'Wrong selected parent comment');
            await member.locator('[data-reply-cancel]').click();
            await member.locator('[data-reply-selection]').waitFor({ state: 'hidden' });
            check(await member.locator('input[name=parent_reply_id]').inputValue() === '', 'Parent selection not cleared');
            await visit(member, '/account/messages');
            await member.getByRole('link', { name: 'Messaging preferences', exact: true }).waitFor({ state: 'visible' });
            await member.locator('a.message-thread').filter({ hasText: 'Browser QA oak bookshelf' }).first().click();
            await member.locator('.chat-composer label.chat-file-icon').filter({ has: member.locator('input[name=photo]') }).waitFor({ state: 'visible' });
            await member.locator('.chat-composer label.chat-file-icon').filter({ has: member.locator('input[name=document]') }).waitFor({ state: 'visible' });
            const body = member.locator('.chat-composer textarea[name=body]');
            check(await body.evaluate(el => el.required && el.validity.valueMissing), 'Empty message without an attachment must be rejected');
            await member.locator('input[name=document]').setInputFiles({ name: 'qa.txt', mimeType: 'text/plain', buffer: Buffer.from('Disposable text attachment fixture') });
            await member.locator('[data-chat-selected-file]').waitFor({ state: 'visible' });
            check(await body.evaluate(el => !el.required && el.validity.valid), 'Selected text attachment should allow empty message');
            await member.locator('input[name=photo]').setInputFiles({
                name: 'qa.png', mimeType: 'image/png',
                buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aV9sAAAAASUVORK5CYII=', 'base64'),
            });
            check(await body.evaluate(el => !el.required && el.validity.valid), 'Selected photo attachment should allow empty message');
            check(await member.locator('input[name=document]').evaluate(el => el.files.length === 0), 'Selecting a photo did not clear the previous text attachment');
            await member.locator('[data-chat-clear-file]').click();
            check(await member.locator('input[name=photo]').evaluate(el => el.files.length === 0), 'Clearing attachment did not clear input');
            check(await body.evaluate(el => el.required && el.validity.valueMissing), 'Removing attachment must restore required message validation');
            await member.screenshot({ path: 'test-results/enabled-chat-' + width + '.png' });
            console.log('PASS: per-comment reply and attachment controls at width ' + width);
        }
        await visit(member, '/account/messages');
        await member.getByRole('link', { name: 'Messaging preferences', exact: true }).click();
        await member.locator('#direct-messaging-preferences').waitFor({ state: 'visible' });
        check(await member.locator('select[name=member_messages]').inputValue() === '0', 'Member consent should default off');
        await member.locator('select[name=member_messages]').selectOption('1');
        await member.getByRole('button', { name: 'Save messaging preferences', exact: true }).click();
        await member.getByText('Direct messaging preferences saved.', { exact: true }).waitFor();
        await visit(member, '/account/settings');
        check(await member.locator('select[name=member_messages]').inputValue() === '1', 'Explicit consent did not persist');
        check(await member.locator('select[name=official_messages]').inputValue() === '0', 'Member consent unexpectedly changed official consent');
        console.log('PASS: messaging preference discoverability and independent explicit consent');
    } catch (error) {
        for (const [label, page] of [['member', member], ['admin', admin], ['guest', guest]]) {
            try {
                await page.screenshot({ path: 'test-results/other-rural-failure-' + label + '.png', fullPage: true, timeout: 5000 });
            } catch { /* retain original failure */ }
        }
        throw error;
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
