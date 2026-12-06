const { chromium } = require('playwright');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const disabled = process.argv.includes('--disabled');
const port = disabled ? 8003 : 8002;
const main = 'http://canadamb.localhost:' + port;
const city = 'http://brandonmb.localhost:' + port;
const ids = JSON.parse(fs.readFileSync('database/professional-browser-fixtures.json', 'utf8'));
const profile = '/users/' + ids.member;
const property = id => '/account/properties/' + id;
const publicProperty = id => '/real-estate/' + id;
const business = '/account/businesses/' + ids.business + '/verification';
const activeTitle = 'Professional Browser Active House';
const soldTitle = 'Professional Browser Sold House';
const check = (condition, message) => assert.ok(condition, message);

(async () => {
    fs.mkdirSync('test-results', { recursive: true });
    const browser = await chromium.launch({ headless: true });
    const contexts = [];
    let lastPage;
    async function newPage(width) {
        const context = await browser.newContext({ viewport: { width, height: 900 }, serviceWorkers: 'block' });
        contexts.push(context);
        return context.newPage();
    }
    async function visit(page, host, path) {
        lastPage = page;
        const response = await page.goto(host + path);
        check(response?.ok(), 'Page failed: ' + path + ' (' + response?.status() + ')');
        check(new URL(page.url()).origin === host && new URL(page.url()).pathname === path.split('?')[0], 'Unexpected navigation: ' + page.url());
        check(response.headers()['x-robots-tag']?.includes('noindex'), 'Noindex missing: ' + path);
        return response;
    }
    async function login(page, email, password = 'professional-browser-fixture-only') {
        await visit(page, main, '/login');
        await page.locator('form[action="/login"] input[name="email"][type="email"]').fill(email);
        await page.locator('input[name=password]').fill(password);
        await page.getByRole('button', { name: 'Sign in', exact: true }).click();
        await page.waitForURL(url => url.pathname !== '/login');
    }
    async function absent(page, text) {
        check(!(await page.locator('body').innerText()).includes(text), 'Unexpected public/private text: ' + text);
    }
    async function visible(page, text) {
        await page.getByText(text, { exact: true }).first().waitFor({ state: 'visible' });
    }
    async function noOverflow(page) {
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), 'Horizontal overflow: ' + page.url());
    }
    async function submit(page, form, button, path) {
        lastPage = page;
        const response = page.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === path);
        await form.getByRole('button', { name: button, exact: true }).click();
        const result = await response;
        check(result.status() === 302 || result.status() === 303, 'Form rejected: ' + path + ' (' + result.status() + ')');
        await page.waitForLoadState('domcontentloaded');
    }
    async function deny(page, host, path, statuses = [404]) {
        lastPage = page;
        const response = await page.request.get(host + path, { maxRedirects: 0 });
        check(statuses.includes(response.status()), 'Expected denial: ' + path + ' got ' + response.status());
    }
    async function attest(page, id, action, button) {
        const path = property(id) + '/' + action;
        const form = page.locator('form[action="' + path + '"]');
        await form.locator('[name=authorization_capacity]').selectOption('authorized-agent');
        for (const name of ['advertising_consent', 'public_copy_confirmed', 'advertiser_eligibility']) {
            await form.locator('[name=' + name + ']').check();
        }
        await submit(page, form, button, path);
    }
    async function checkPrivate(page) {
        for (const text of ['PRIVATE-FIXTURE-ADDRESS', 'BROWSER-PRIVATE-REGISTRATION', 'agent-private@example.test', 'business-private@example.test', 'Private authority evidence for synthetic browser verification.']) {
            await absent(page, text);
        }
    }
    try {
        const member = await newPage(390);
        const reader = await newPage(1440);
        await login(member, 'professional-browser@example.test');
        await login(reader, 'professional-reader@example.test');
        if (disabled) {
            for (const host of [main, city]) {
                await visit(member, host, '/account/settings');
                check(await member.locator('form[action="/account/settings/public-profile"]').count() === 0, 'Disabled profile editor exposed');
                check(await member.locator('form[action="/account/settings/avatar"]').count() === 0, 'Disabled avatar upload exposed');
                // Existing privacy controls must remain effective after feature pause.
                await deny(member, host, '/account/agent-profile');
                await deny(member, host, '/users/' + ids.member + '/avatar');
                await deny(member, host, publicProperty(ids.active));
                await deny(member, host, publicProperty(ids.sold));
                await visit(reader, host, profile);
                for (const text of ['Verified real estate agent', 'Available properties', 'Sold properties', 'Verified business profiles', 'Public Marketplace listings']) await absent(reader, text);
                check(await reader.locator('img[src="/users/' + ids.member + '/avatar"]').count() === 0, 'Disabled avatar displayed');
                await checkPrivate(reader);
                await noOverflow(reader);
            }
            console.log('PASS: disabled professional writes, public property/avatar denial and retained hidden profile preference on both hosts');
            return;
        }

        const admin = await newPage(1440);
        await login(admin, 'browser-admin@example.test', 'browser-qa-admin-password-only');
        await visit(member, city, '/account/agent-profile');
        const agent = member.locator('form[action="/account/agent-profile"]');
        await agent.locator('[name=registered_name]').fill('Professional Browser Agent');
        await agent.locator('[name=brokerage_name]').fill('Browser Fixture Realty');
        await agent.locator('[name=designation]').selectOption('salesperson');
        await agent.locator('[name=registration_reference]').fill('BROWSER-PRIVATE-REGISTRATION');
        await agent.locator('[name=registration_expires_on]').fill(ids.expiry);
        await agent.locator('[name=business_email]').fill('agent-private@example.test');
        await agent.locator('[name=business_phone]').fill('204-555-0199');
        await noOverflow(member);
        await submit(member, agent, 'Submit application', '/account/agent-profile');
        await visible(member, 'Your agent profile is pending approval.');
        await visit(reader, city, profile);
        await absent(reader, 'Verified real estate agent');
        await deny(member, main, '/admin/agent-profiles', [403, 404]);
        await visit(admin, main, '/admin/agent-profiles');
        const review = admin.locator('form').filter({ has: admin.locator('input[name=action][value=approve]') });
        await review.locator('[name=registry_confirmed]').check();
        await review.locator('[name=email_confirmed]').check();
        await submit(admin, review, 'Approve agent', '/admin/agent-profiles/' + ids.member);
        await visit(member, main, '/account/agent-profile');
        await member.getByRole('heading', { name: 'Approved', exact: true }).waitFor();

        await visit(member, city, business);
        const request = member.locator('form[action="' + business + '"]');
        await request.locator('[name=contact_name]').fill('Fixture Contact');
        await request.locator('[name=contact_role]').fill('Owner');
        await request.locator('[name=business_email]').fill('business-private@example.test');
        await request.locator('[name=authority_evidence]').fill('Private authority evidence for synthetic browser verification.');
        await request.locator('[name=authority_declaration]').check();
        await submit(member, request, 'Request verification', business);
        await visible(member, 'Waiting for independent review.');
        await visit(admin, main, '/admin/business-verifications');
        const businessReview = admin.locator('article').filter({ has: admin.getByRole('heading', { name: 'Professional Browser Business', exact: true }) });
        const businessForm = businessReview.locator('form');
        await businessForm.locator('[name=business_email_confirmed]').check();
        await businessForm.locator('[name=business_authority_confirmed]').check();
        await businessForm.locator('[name=note]').fill('Synthetic independent authority confirmation.');
        await submit(admin, businessForm, 'Confirm', await businessForm.getAttribute('action'));
        await visit(member, main, business);
        await visible(member, 'Current business authority verified.');

        await visit(member, city, '/account/settings');
        const avatar = member.locator('form[action="/account/settings/avatar"]');
        await avatar.locator('input[type=file]').setInputFiles('database/professional-browser-avatar.png');
        await submit(member, avatar, 'Update picture', '/account/settings/avatar');
        await member.locator('img[alt="Current profile picture"]').waitFor();
        const settings = member.locator('form[action="/account/settings/public-profile"]');
        await settings.locator('[name=biography]').fill('Synthetic Manitoba community profile.');
        await submit(member, settings, 'Save public profile', '/account/settings/public-profile');
        await noOverflow(member);
        for (const id of [ids.active, ids.sold]) {
            await visit(member, city, property(id));
            await attest(member, id, 'publish', 'Submit advertisement');
            await member.locator('[data-status=published]').waitFor();
        }
        await visit(member, city, property(ids.active));
        await member.getByText('Renew advertisement', { exact: true }).first().click();
        await attest(member, ids.active, 'renew', 'Renew advertisement');
        await member.locator('[data-status=published]').waitFor();

        // Each portal and both viewport widths exercise the same real browser links.
        for (const host of [main, city]) {
            for (const width of [390, 1440]) {
                await reader.setViewportSize({ width, height: 900 });
                await visit(reader, host, profile);
                await reader.getByRole('heading', { name: 'Verified real estate agent' }).waitFor();
                await reader.getByRole('heading', { name: 'Available properties' }).waitFor();
                await reader.getByRole('link', { name: 'Professional Browser Business', exact: true }).waitFor();
                await visible(reader, 'Synthetic Manitoba community profile.');
                const image = reader.locator('img[src="/users/' + ids.member + '/avatar"]');
                await image.waitFor();
                await image.evaluate(img => img.decode());
                check(await image.evaluate(img => img.naturalWidth > 0), 'Avatar failed to load');
                const avatarResponse = await reader.request.get(host + '/users/' + ids.member + '/avatar');
                check(avatarResponse.ok() && avatarResponse.headers()['content-type'] === 'image/webp', 'Avatar response invalid');
                await checkPrivate(reader);
                await noOverflow(reader);
                await reader.getByRole('link', { name: activeTitle, exact: true }).first().click();
                await reader.waitForURL(url => url.origin === host && url.pathname === publicProperty(ids.active));
                await reader.getByRole('heading', { name: activeTitle, exact: true }).waitFor();
                await checkPrivate(reader);
                await noOverflow(reader);
                await reader.getByRole('link', { name: 'View agent profile' }).click();
                await reader.waitForURL(url => url.origin === host && url.pathname === profile);
            }
        }
        // Public child pages do not initiate SSO. Establish the reader's local
        // verified session through the normal protected report-history page.
        await visit(reader, city, '/account/content-reports');
        await reader.getByRole('heading', { name: 'My content reports', exact: true }).waitFor();
        await visit(reader, city, publicProperty(ids.active));
        await reader.getByRole('link', { name: 'Report a property concern' }).click();
        await reader.waitForURL(city + '/account/report/property/' + ids.active);
        const report = reader.locator('form[action="/account/report/property/' + ids.active + '"]');
        await report.locator('[name=reason]').selectOption('misleading');
        await report.locator('[name=explanation]').fill('Synthetic property concern for independent review.');
        // Use the real rendered submit button, without assuming its label.
        await submit(reader, report, (await report.locator('button[type=submit], button:not([type])').first().innerText()).trim(), '/account/report/property/' + ids.active);
        await reader.waitForURL(url => url.pathname === '/account/content-reports');
        await visit(admin, main, '/admin/content-reports?status=pending&type=property');
        const reportReview = admin.locator('article').filter({ hasText: 'Synthetic property concern for independent review.' });
        await reportReview.locator('[name=note]').fill('Synthetic independent report review.');
        const reportForm = reportReview.locator('form').filter({ has: admin.locator('[name=note]') });
        await submit(admin, reportForm, 'Resolve report', await reportForm.getAttribute('action'));

        await visit(member, city, publicProperty(ids.sold));
        const sold = member.locator('form[action="' + property(ids.sold) + '/sold"]');
        await sold.locator('[name=confirm_sold]').check();
        await sold.locator('[name=show_sold]').check();
        await submit(member, sold, 'Mark sold', property(ids.sold) + '/sold');
        await member.waitForURL(city + '/account/profile');
        for (const host of [main, city]) {
            await visit(reader, host, profile);
            await reader.getByRole('heading', { name: 'Sold properties', exact: true }).waitFor();
            await visible(reader, 'Detached house · Brandon');
            await absent(reader, soldTitle);
            await deny(reader, host, publicProperty(ids.sold));
            await checkPrivate(reader);
        }
        await visit(member, main, property(ids.sold));
        await member.getByRole('button', { name: 'Hide from sold portfolio' }).click();
        await member.waitForLoadState('domcontentloaded');
        await visible(member, 'Hidden from your sold portfolio.');
        await visit(reader, city, profile);
        await absent(reader, 'Sold properties');

        await visit(member, city, '/account/settings');
        const hide = member.locator('form[action="/account/settings/public-profile"]');
        await hide.locator('[name=hide_all]').check();
        await submit(member, hide, 'Save public profile', '/account/settings/public-profile');
        for (const host of [main, city]) {
            await visit(reader, host, profile);
            for (const text of ['Available properties', 'Sold properties', 'Verified business profiles', 'Public Marketplace listings']) await absent(reader, text);
            await visit(reader, host, publicProperty(ids.active)); // Profile privacy does not withdraw an advertisement.
            await checkPrivate(reader);
        }
        // Keep the live synthetic listing in the database for the disabled phase.
        // No deletion, archive, external delivery or production interaction.
        console.log('PASS: agent and business intake/review, avatar upload, privacy, automatic property publication/renewal/reporting/sold visibility and same-host navigation');
    } catch (error) {
        if (lastPage) await lastPage.screenshot({ path: 'test-results/professional-' + (disabled ? 'disabled' : 'enabled') + '-failure.png', fullPage: true }).catch(() => {});
        throw error;
    } finally {
        for (const context of contexts) await context.close();
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
