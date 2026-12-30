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
        const terms = guest.getByRole('checkbox', { name: /18 or older and agree to the Terms of Service/ });
        check(await terms.isVisible() && await terms.getAttribute('required') !== null && !await terms.isChecked(), 'Registration should show mandatory, unchecked terms consent');
        check((await guest.getByRole('link', { name: 'Read the Terms of Service' }).getAttribute('href')).startsWith('/terms/'), 'Registration should link to the edition the member will accept');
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
        // Actual preference POST creates a usable hidden location without review.
        await visit(member, '/communities');
        await member.locator('select[name=location]').selectOption('other-rural');
        await input(member).fill('disposable browser rural fixture');
        await input(member).press('Tab');
        const name = 'Disposable Browser Rural Fixture';
        check(await input(member).inputValue() === name, 'Custom location capitalization not normalized');
        await member.getByRole('button', { name: 'Set location', exact: true }).click();
        await member.waitForURL(url => url.pathname === '/' && url.searchParams.get('location')?.startsWith('custom-'));
        const slug = new URL(member.url()).searchParams.get('location');
        for (const path of ['/marketplace?view=all', '/businesses', '/business-updates', '/community', '/events', '/jobs', '/news', '/real-estate']) {
            await visit(member, path + (path.includes('?') ? '&' : '?') + 'location=other-rural&custom_community=' + encodeURIComponent(name.toUpperCase()));
            check(new URL(member.url()).searchParams.get('location') === (path === '/jobs' ? 'place:' + slug : slug), 'Custom filter did not resolve on ' + path);
            if (path === '/news') {
                check(await member.getByText('News feature coming soon.', { exact: true }).isVisible(), 'Scoped News coming-soon page missing');
                continue;
            }
            check(await member.locator('select[name=location] option[value=other-rural]').count() === 1, 'Custom choice missing on ' + path);
            check(await member.locator('select[name=location] option').filter({hasText: name}).count() === 0, 'Unlisted community leaked into standard dropdown');
        }
        await login(admin, 'browser-admin@example.test', 'browser-qa-admin-password-only');
        await visit(admin, '/admin/community-suggestions');
        const suggestionForm = admin.locator('form[method=get][action="/admin/community-suggestions"]');
        await suggestionForm.locator('xpath=ancestor::details[1]/summary').click();
        await suggestionForm.getByLabel('Community name').fill(name);
        await suggestionForm.getByRole('button', { name: 'Filter suggestions', exact: true }).click();
        await admin.waitForURL(url => url.pathname === '/admin/community-suggestions' && url.searchParams.get('q') === name);
        await admin.getByText('1 matching custom communities', { exact: true }).waitFor();
        const card = admin.locator('article').filter({ has: admin.getByRole('heading', { name, exact: true }) });
        await card.getByText('1 member', { exact: true }).waitFor();
        await card.getByText(/^Suggestion #[1-9][0-9]*$/).waitFor();
        await card.getByRole('button', { name: 'Add to list', exact: true }).click();
        await card.waitFor({ state: 'detached' });
        await admin.getByText('0 matching custom communities', { exact: true }).waitFor();
        check(new URL(admin.url()).searchParams.get('q') === name, 'Promotion lost community search context');
        await visit(member, '/communities');
        check(await member.locator('select[name=location] option:checked').textContent() === name, 'Promotion did not preserve the selected location');
        check(await member.locator('select[name=location]').inputValue() === slug, 'Promotion changed the location identity');
        await member.locator('select[name=location]').selectOption('');
        await member.getByRole('button', { name: 'Set location', exact: true }).click();
        await member.waitForURL(url => url.pathname === '/' && !url.searchParams.has('location'));
        console.log('PASS: immediate custom location, all public filters, promotion preserving identity');

        await member.setViewportSize({ width: 390, height: 844 });
        await visit(member, '/marketplace?view=all');
        const marketForm = member.locator('form.filter-bar[action="/marketplace"]');
        await marketForm.locator('xpath=ancestor::details[1]/summary').click();
        const communitySelect = marketForm.locator('select[name=location]');
        const customText = marketForm.locator('input[name=custom_community]');
        await communitySelect.selectOption('other-rural');
        await customText.fill('Incomplete fixture name');
        await marketForm.getByRole('button', { name: 'Search', exact: true }).click();
        await member.waitForURL(url => url.pathname === '/marketplace' && url.searchParams.get('location') === '');
        await member.getByText('No matching community. Enter the full name or choose a listed community.', { exact: true }).first().waitFor();
        check(await communitySelect.inputValue() === 'other-rural', 'Custom selection lost after validation');
        await customText.waitFor({ state: 'visible' });
        check((await customText.inputValue()).toLowerCase() === 'incomplete fixture name', 'Typed custom name lost after validation');
        await communitySelect.selectOption('');
        await marketForm.getByRole('button', { name: 'Search', exact: true }).click();
        await member.waitForURL(url => url.pathname === '/marketplace' && url.searchParams.get('view') === 'all');
        check(await member.locator('h1').count() > 0, 'Empty search did not return a normal page');
        await visit(member, '/marketplace?view=all');
        await marketForm.locator('xpath=ancestor::details[1]/summary').click();
        await communitySelect.selectOption('other-rural');
        await customText.fill('Back navigation fixture');
        await visit(member, '/communities');
        await member.goBack();
        // Simulate late browser restoration without an input/change event.
        await marketForm.evaluate(form => {
            const select = form.querySelector('select[name=location]');
            select.value = 'other-rural';
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        });
        if (!await marketForm.isVisible()) await marketForm.locator('xpath=ancestor::details[1]/summary').click();
        await customText.waitFor({ state: 'visible' });
        check(await customText.evaluate(el => !el.disabled && el.required), 'Custom field not restored on Back');
        console.log('PASS: actual mobile filter form, invalid name recovery, empty search and restored custom controls');

        // Exercise the installed-app request path too; the main fixture blocks workers.
        const workerPage = await browser.newPage({ viewport: { width: 390, height: 844 }, serviceWorkers: 'allow' });
        try {
            await visit(workerPage, '/marketplace?view=all');
            await workerPage.waitForFunction(() => !!navigator.serviceWorker.controller, null, { timeout: 15000 });
            await workerPage.evaluate(() => fetch('/sw.js', { cache: 'no-store' }).then(response => response.text()));
            await visit(workerPage, '/marketplace?view=all&location=other-rural&custom_community=Unknown+worker+fixture');
            check(new URL(workerPage.url()).pathname === '/marketplace', 'Validation navigated to a background resource');
            await workerPage.getByText('No matching community. Enter the full name or choose a listed community.', { exact: true }).first().waitFor();
            await visit(workerPage, '/marketplace?view=all&q=&location=&category=&min_price=&max_price=');
            check(await workerPage.locator('h1').count() > 0, 'Empty installed-app search did not render HTML');
        } finally {
            await workerPage.close();
        }
        console.log('PASS: active service worker, invalid and empty search remain on normal HTML pages');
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
            const settingsLink = member.locator('#message-settings > summary[aria-label="Messaging preferences"]');
            await settingsLink.waitFor({ state: 'visible' });
            check(await settingsLink.evaluate(el => {
                const icon = el.getBoundingClientRect();
                const heading = document.querySelector('.message-inbox-heading h1').getBoundingClientRect();
                return icon.left >= heading.right && Math.abs((icon.top + icon.bottom) - (heading.top + heading.bottom)) <= 4 && icon.width >= 44 && icon.height >= 44;
            }), 'Messaging settings must align on the same row, right of the title at ' + width);
            await member.locator('a.message-thread').filter({ hasText: 'Browser QA oak bookshelf' }).first().click();
            await member.locator('.chat-composer label.chat-file-icon').filter({ has: member.locator('input[name=photo]') }).waitFor({ state: 'visible' });
            await member.locator('.chat-composer label.chat-file-icon').filter({ has: member.locator('input[name=document]') }).waitFor({ state: 'visible' });
            const body = member.locator('.chat-composer textarea[name=body]');
            // Navigation can expose the server-rendered composer before the module
            // initializes attachment-dependent native validation. Wait for the
            // same required/empty constraint, rather than sampling it mid-load.
            await member.waitForFunction(() => {
                const field = document.querySelector('.chat-composer textarea[name=body]');
                return field?.required && field.validity.valueMissing;
            }, null, { timeout: 5000 });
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
        const inlineSettings = member.locator('#message-settings');
        check(await inlineSettings.evaluate(el => !el.open), 'Messaging settings must be collapsed initially');
        await inlineSettings.locator('summary').click();
        check(new URL(member.url()).pathname === '/account/messages', 'Messaging settings navigated away from inbox');
        await member.locator('#direct-messaging-preferences').waitFor({ state: 'visible' });
        check(await member.locator('select[name=member_messages]').inputValue() === '0', 'Member consent should default off');
        await member.locator('select[name=member_messages]').selectOption('1');
        await member.getByRole('button', { name: 'Save messaging preferences', exact: true }).click();
        await member.getByText('Direct messaging preferences saved.', { exact: true }).waitFor();
        check(new URL(member.url()).pathname === '/account/messages', 'Saving messaging settings left inbox');
        check(await inlineSettings.evaluate(el => el.open), 'Saved messaging preferences did not remain visible');
        await visit(member, '/account/settings');
        check(await member.locator('select[name=member_messages]').inputValue() === '1', 'Explicit consent did not persist');
        check(await member.locator('select[name=official_messages]').inputValue() === '0', 'Member consent unexpectedly changed official consent');
        console.log('PASS: messaging preference discoverability and independent explicit consent');

        for (const width of [390, 1440]) {
            await member.setViewportSize({ width, height: 900 });
            await visit(member, '/account/notifications');
            const preferences = member.locator('details.notification-settings');
            check(await preferences.count() === 1, 'Notification settings unavailable');
            check(await preferences.evaluate(el => !el.open && !!(el.compareDocumentPosition(document.querySelector('.notification-list')) & Node.DOCUMENT_POSITION_FOLLOWING)), 'Settings must be collapsed and before the feed');
            await preferences.locator('summary').click();
            await preferences.getByRole('heading', { name: 'Member announcements', exact: true }).waitFor({ state: 'visible' });
            check(await preferences.locator('select[name=opted_in]').inputValue() === '0', 'Announcement consent default changed');
            check(await preferences.locator('select[name=job_summary]').count() === 0, 'Retired job-search preferences exposed');
            check(await preferences.locator('[data-push-register]').count() === 0, 'Device registration offered without key');
            await preferences.locator('select[name=discussion_replies]').selectOption(width === 390 ? '0' : '1');
            await preferences.getByRole('button', { name: 'Save notification preferences', exact: true }).click();
            await member.getByText('Notification preferences saved across the network.', { exact: true }).waitFor();
            await visit(member, '/account/notifications');
            await member.locator('details.notification-settings summary').click();
            check(await member.locator('select[name=discussion_replies]').inputValue() === (width === 390 ? '0' : '1'), 'Discussion preference not persisted');
            check(await member.locator('select[name=opted_in]').inputValue() === '0', 'Discussion preference altered broadcast consent');
            await member.screenshot({ path: 'test-results/notification-settings-' + width + '.png' });
        }
        await visit(admin, '/admin/notifications');
        await admin.getByRole('heading', { name: 'Preview a member announcement', exact: true }).waitFor({ state: 'visible' });
        const diagnostics = admin.locator('details').filter({ has: admin.locator('summary', { hasText: 'Delivery diagnostics' }) });
        check(!(await diagnostics.evaluate(el => el.open)), 'Delivery diagnostics should start collapsed');
        await diagnostics.locator(':scope > summary').click();
        await admin.getByText('In-site delivery: Disabled', { exact: true }).waitFor({ state: 'visible' });
        await admin.getByRole('link', { name: 'Site announcements', exact: true }).last().click();
        await admin.waitForURL(url => url.pathname === '/admin/announcements');
        console.log('PASS: compact notification settings, independent consent, disabled external delivery and separate admin banner navigation');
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
