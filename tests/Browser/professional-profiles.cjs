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
const manualTitle = 'Professional Browser Manual House';
const expiredTitle = 'Professional Browser Expiry House';
const webpTitle = 'Professional Browser WebP House';
const revisedTitle = 'Professional Browser Revised House';
const check = (condition, message) => assert.ok(condition, message);
const photoReceipt = 'database/professional-browser-photos.json';
const photoFile = orientation => 'database/professional-browser-' + orientation + '.png';
const publicPhoto = (id, photo) => publicProperty(id) + '/photo/' + photo;
const privatePhoto = (id, photo) => property(id) + '/media/' + photo;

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
    async function attest(page, id, action, button, capacity = 'authorized-agent') {
        const path = property(id) + '/' + action;
        const form = page.locator('form[action="' + path + '"]');
        await form.locator('[name=authorization_capacity]').selectOption(capacity);
        for (const name of ['advertising_consent', 'public_copy_confirmed', 'advertiser_eligibility']) {
            await form.locator('[name=' + name + ']').check();
        }
        await submit(page, form, button, path);
    }
    async function approveProperty(admin, id, title) {
        const path = '/admin/properties/' + id;
        await visit(admin, main, path);
        await admin.getByRole('heading', { name: title, exact: true }).waitFor();
        if (id === ids.sold) await admin.screenshot({ path: 'test-results/property-review-manitoba.png' });
        const form = admin.locator('form[action="' + path + '/publish"]');
        for (const name of ['owner_authority_checked', 'seller_role_checked', 'property_details_checked', 'media_checked']) {
            await form.locator('[name=' + name + ']').check();
        }
        await submit(admin, form, 'Approve and publish', path + '/publish');
        await admin.waitForURL(url => url.origin === main && url.pathname === '/admin/properties');
    }
    async function status(page, host, id, expected) {
        await visit(page, host, property(id));
        await page.locator('[data-status=' + expected + ']').waitFor();
    }
    async function hiddenOnBoth(page, id) {
        for (const host of [main, city]) await deny(page, host, publicProperty(id));
    }
    async function deleteAdvertisement(page, host, id) {
        await status(page, host, id, 'published');
        const path = property(id) + '/withdraw-publication';
        const trigger = page.getByRole('button', { name: 'Delete advertisement', exact: true });
        const dialog = page.getByRole('dialog', { name: 'Delete advertisement?' });
        await trigger.click();
        await dialog.waitFor();
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        await page.waitForFunction(dialogId => document.activeElement?.dataset.deleteDialog === dialogId, 'delete-property-ad-' + id);
        await trigger.click();
        await submit(page, dialog.locator('form[action="' + path + '"]'), 'Delete', path);
        await status(page, host, id, 'withdrawn');
    }
    function gallery(page) {
        return page.locator('.property-private-detail > article [data-listing-gallery]');
    }
    async function decoded(image) {
        await image.scrollIntoViewIfNeeded();
        await image.evaluate(img => img.decode());
        return image.evaluate(img => [img.naturalWidth, img.naturalHeight]);
    }
    async function galleryIds(page, base, expectedCount) {
        const links = gallery(page).locator('[data-gallery-item]');
        assert.equal(await links.count(), expectedCount, 'Unexpected gallery length');
        const result = [];
        for (let i = 0; i < expectedCount; i++) {
            const link = links.nth(i);
            const href = await link.getAttribute('href');
            const match = href.match(/\/([0-9]+)\?size=full$/);
            check(match && href === base + '/' + match[1] + '?size=full', 'Unexpected gallery link: ' + href);
            await decoded(link.locator('img'));
            result.push(match[1]);
        }
        return result;
    }
    async function imageResponse(page, host, path) {
        const response = await page.request.get(host + path, { maxRedirects: 0 });
        check(response.ok() && response.headers()['content-type'] === 'image/webp', 'Photo response invalid: ' + path);
        check(response.headers()['cache-control']?.includes('no-store'), 'Photo response is cacheable: ' + path);
    }
    async function publicGallery(page, host, ordered) {
        assert.deepEqual(await galleryIds(page, publicProperty(ids.active) + '/photo', ordered.length), ordered);
        for (const id of ordered) {
            await imageResponse(page, host, publicPhoto(ids.active, id));
            await imageResponse(page, host, publicPhoto(ids.active, id) + '?size=full');
        }
        await gallery(page).locator('[data-gallery-item]').first().click();
        const dialog = gallery(page).locator('dialog[open]');
        await dialog.waitFor();
        await dialog.locator('[data-gallery-preview]').waitFor({ state: 'visible' });
        await decoded(dialog.locator('[data-gallery-preview]'));
        assert.equal(await dialog.locator('[data-gallery-counter]').innerText(), '1 of ' + ordered.length);
        if (ordered.length > 1) {
            await dialog.getByRole('button', { name: 'Next photo' }).click();
            await dialog.locator('[data-gallery-preview]').waitFor({ state: 'visible' });
            await decoded(dialog.locator('[data-gallery-preview]'));
            assert.equal(await dialog.locator('[data-gallery-counter]').innerText(), '2 of ' + ordered.length);
            check((await dialog.locator('[data-gallery-preview]').getAttribute('src')).endsWith(publicPhoto(ids.active, ordered[1]) + '?size=full'), 'Viewer selected wrong photo');
        } else {
            check(!(await dialog.getByRole('button', { name: 'Next photo', includeHidden: true }).isVisible()), 'Single photo next control exposed');
        }
        await dialog.getByRole('button', { name: 'Close photo viewer' }).click();
        await dialog.waitFor({ state: 'hidden' });
    }
    async function editPhotos(page, id) {
        await visit(page, city, property(id) + '/edit');
        const form = page.locator('form[action="' + property(id) + '"]');
        await form.locator('[data-listing-photos][data-photo-ready=true]').waitFor();
        return form;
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
            // Retained records must remain manageable even while new public
            // activity is disabled. No direct fixture mutation or delete route.
            const photos = JSON.parse(fs.readFileSync(photoReceipt, 'utf8'));
            await status(member, city, ids.active, 'published');
            assert.deepEqual(await galleryIds(member, property(ids.active) + '/media', 1), [photos.retained]);
            await imageResponse(member, city, privatePhoto(ids.active, photos.retained) + '?size=full');
            await deny(member, city, privatePhoto(ids.active, photos.removed));
            for (const host of [main, city]) {
                for (const photo of [photos.retained, photos.removed]) {
                    await deny(reader, host, publicPhoto(ids.active, photo));
                    await deny(reader, host, publicPhoto(ids.active, photo) + '?size=full');
                }
                await deny(reader, host, publicPhoto(ids.manual, photos.empty));
            }
            for (const action of ['renew', 'reopen', 'publish']) {
                check(await member.locator('form[action="' + property(ids.active) + '/' + action + '"]').count() === 0, 'Disabled lifecycle action exposed: ' + action);
            }
            await status(member, city, ids.sold, 'sold');
            await visible(member, 'Allowed in your sold portfolio, subject to your profile privacy settings and current verification.');
            await submit(member, member.locator('form[action="' + property(ids.sold) + '/sold-visibility"]'), 'Hide from sold portfolio', property(ids.sold) + '/sold-visibility');
            await status(member, city, ids.sold, 'sold');
            await visible(member, 'Hidden from your sold portfolio.');
            check(await member.getByRole('button', { name: 'Show in sold portfolio', exact: true }).count() === 0, 'Disabled consent restoration exposed');
            await status(member, city, ids.expired, 'published');
            check(await member.locator('form[action="' + property(ids.expired) + '/renew"]').count() === 0, 'Disabled expiry renewal exposed');
            await deleteAdvertisement(member, city, ids.active);
            await status(member, main, ids.active, 'withdrawn');
            for (const host of [main, city]) {
                for (const id of [ids.active, ids.sold, ids.manual, ids.expired]) await deny(reader, host, publicProperty(id));
                await visit(reader, host, profile);
                for (const text of ['Available properties', 'Sold properties', 'Public Marketplace listings', revisedTitle, manualTitle]) await absent(reader, text);
                await checkPrivate(reader);
            }
            console.log('PASS: disabled professional writes, public property/avatar denial, retained privacy, sold consent revocation and owner withdrawal on both hosts');
            return;
        }

        await visit(member, city, '/account/properties/new?transaction=rent&property_type=apartment');
        const propertyEditor = member.locator('[data-property-editor][data-property-editor-ready="true"]');
        await propertyEditor.waitFor({ timeout: 8000 });
        check(await propertyEditor.getByLabel('Monthly rent').isVisible(), 'Rental price label is unavailable');
        check(await propertyEditor.locator('[data-property-detail="available_on"]').isVisible(), 'Rental availability is hidden');
        check(!(await propertyEditor.locator('[data-property-detail="acreage"]').isVisible()), 'Apartment editor shows acreage');
        await member.screenshot({ path: 'test-results/property-editor-brandon.png' });
        await propertyEditor.locator('select[name="transaction"]').selectOption('sale');
        await propertyEditor.locator('select[name="property_type"]').selectOption('vacant-land');
        await propertyEditor.locator('[data-property-price-label]').filter({ hasText: /^Price$/ }).waitFor({ timeout: 8000 });
        check(await propertyEditor.locator('[data-property-detail="acreage"]').isVisible(), 'Vacant land editor lacks acreage');
        check(!(await propertyEditor.locator('[data-property-detail="bedrooms"]').isVisible()), 'Vacant land editor shows bedrooms');
        check(!(await propertyEditor.locator('[data-property-detail="available_on"]').isVisible()), 'Sale editor shows rental availability');
        await noOverflow(member);

        const admin = await newPage(1440);
        await login(admin, 'browser-admin@example.test', 'browser-qa-admin-password-only');
        await visit(member, city, '/account/agent-profile');
        check(await member.locator('.section-links a').count() === 0, 'Redundant agent profile shortcuts');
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
        await visible(member, 'Waiting for review.');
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
        const avatarFile = avatar.locator('input[type=file]');
        const avatarPreview = avatar.getByRole('img', { name: 'Selected profile picture preview' });
        await avatarFile.setInputFiles('database/professional-browser-avatar.png');
        await decoded(avatarPreview);
        check((await avatarPreview.getAttribute('src')).startsWith('blob:'), 'Profile picture preview was not local');
        await avatar.getByRole('button', { name: 'Clear selection' }).click();
        check(await avatarFile.evaluate(input => input.files.length === 0), 'Profile picture clear did not reset the file input');
        check(!await avatarPreview.isVisible(), 'Cleared profile picture preview stayed visible');
        await avatarFile.setInputFiles('database/professional-browser-avatar.png');
        await decoded(avatarPreview);
        await submit(member, avatar, 'Update picture', '/account/settings/avatar');
        await member.locator('img[alt="Current profile picture"]').waitFor();

        // Ordinary owner removal, through the labeled keyboard-accessible
        // control and existing native confirmation. No direct media requests.
        const picture = member.locator('#profile-picture .member-profile-avatar');
        const removePicture = member.locator('#profile-picture').getByRole('button', { name: 'Remove picture', exact: true });
        await decoded(picture.getByRole('img', { name: 'Current profile picture' }));
        for (const host of [main, city]) {
            await visit(reader, host, profile);
            await decoded(reader.locator('.member-profile-identity .member-profile-avatar img'));
        }
        await avatar.getByRole('button', { name: 'Update picture', exact: true }).focus();
        await member.keyboard.press('Tab');
        check(await removePicture.evaluate(button => document.activeElement === button), 'Remove picture is not reachable by Tab from Update picture');
        const removal = member.waitForResponse(r => r.request().method() === 'POST' && new URL(r.url()).pathname === '/account/settings/avatar/remove');
        const confirmation = member.waitForEvent('dialog');
        const activate = member.keyboard.press('Enter');
        const dialog = await confirmation;
        const prompt = { type: dialog.type(), message: dialog.message() };
        await dialog.accept();
        await activate;
        assert.deepEqual(prompt, { type: 'confirm', message: 'Remove your profile picture?' });
        const removed = await removal;
        check(removed.status() === 302 || removed.status() === 303, 'Avatar removal form rejected');
        await visible(member, 'Profile picture removed.');
        await picture.locator('svg').waitFor();
        assert.equal(await picture.locator('img').count(), 0, 'Removed picture still rendered in settings');
        await visit(member, city, '/account/settings');
        await picture.locator('svg').waitFor();
        assert.equal(await picture.locator('img').count(), 0, 'Removed picture returned after reload');
        assert.equal(await removePicture.count(), 0, 'Remove picture control remains after removal');
        for (const host of [main, city]) {
            await visit(reader, host, profile);
            const publicAvatar = reader.locator('.member-profile-identity .member-profile-avatar');
            await publicAvatar.locator('svg').waitFor();
            assert.equal(await publicAvatar.locator('img').count(), 0, 'Removed picture still rendered on member profile');
        }

        // Restore the original disposable fixture using the same upload UI.
        await avatar.locator('input[type=file]').setInputFiles('database/professional-browser-avatar.png');
        await submit(member, avatar, 'Update picture', '/account/settings/avatar');
        await visible(member, 'Profile picture updated.');
        await visit(member, city, '/account/settings');
        await decoded(picture.getByRole('img', { name: 'Current profile picture' }));
        await removePicture.waitFor();
        for (const host of [main, city]) {
            await visit(reader, host, profile);
            await decoded(reader.locator('.member-profile-identity .member-profile-avatar img'));
        }
        console.log('PASS: ordinary avatar removal by keyboard, labeled confirmation, default picture after reload and both-host profile fallback, restored by owner reupload');
        const settings = member.locator('form[action="/account/settings/public-profile"]');
        await settings.locator('[name=biography]').fill('Synthetic Manitoba community profile.');
        await submit(member, settings, 'Save public profile', '/account/settings/public-profile');
        await noOverflow(member);
        // Two normal uploads, with distinguishable dimensions, through the
        // owner editor. Preview and reorder before submission, then reorder
        // persisted photos using the existing retained-photo controls.
        const initial = await editPhotos(member, ids.active);
        await initial.locator('[data-listing-photos]').setInputFiles([photoFile('landscape'), photoFile('portrait')]);
        const previews = initial.locator('[data-photo-preview] figure');
        assert.equal(await previews.count(), 2);
        assert.deepEqual(await decoded(previews.nth(0).locator('img')), [640, 360]);
        assert.deepEqual(await decoded(previews.nth(1).locator('img')), [360, 640]);
        await previews.nth(1).getByRole('button', { name: 'Make photo 2 the cover' }).click();
        assert.deepEqual(await decoded(previews.nth(0).locator('img')), [360, 640]);
        await submit(member, initial, 'Save private draft', property(ids.active));
        await status(member, city, ids.active, 'draft');
        const firstOrder = await galleryIds(member, property(ids.active) + '/media', 2);
        assert.deepEqual(await decoded(gallery(member).locator('[data-gallery-item] img').first()), [360, 640]);
        const retained = await editPhotos(member, ids.active);
        await retained.locator('[data-existing-photo="' + firstOrder[1] + '"] [data-existing-cover]').click();
        await submit(member, retained, 'Save private draft', property(ids.active));
        await status(member, city, ids.active, 'draft');
        const photoOrder = [firstOrder[1], firstOrder[0]];
        assert.deepEqual(await galleryIds(member, property(ids.active) + '/media', 2), photoOrder);
        assert.deepEqual(await decoded(gallery(member).locator('[data-gallery-item] img').first()), [640, 360]);
        for (const id of photoOrder) {
            await deny(reader, main, privatePhoto(ids.active, id));
            for (const host of [main, city]) await deny(reader, host, publicPhoto(ids.active, id) + '?size=full');
        }

        // Exercise one additional supported format on the existing sold
        // fixture while it is still an ordinary editable advertisement.
        // Keep the separate PNG scenarios and their observed IDs unchanged.
        const jpegEditor = await editPhotos(member, ids.sold);
        await jpegEditor.locator('[data-listing-photos]').setInputFiles('database/professional-browser-property.jpg');
        const jpegPreview = jpegEditor.locator('[data-photo-preview] figure');
        assert.equal(await jpegPreview.count(), 1, 'Expected one JPEG preview');
        assert.deepEqual(await decoded(jpegPreview.locator('img')), [320, 240]);
        await submit(member, jpegEditor, 'Save private draft', property(ids.sold));
        await status(member, city, ids.sold, 'draft');
        const [jpegPhoto] = await galleryIds(member, property(ids.sold) + '/media', 1);
        assert.deepEqual(await decoded(gallery(member).locator('[data-gallery-item] img')), [320, 240]);

        // A separate ordinary WebP upload preserves the existing PNG and
        // JPEG gallery cardinality, order and later lifecycle assertions.
        const webpEditor = await editPhotos(member, ids.webp);
        await webpEditor.locator('[data-listing-photos]').setInputFiles('database/professional-browser-property.webp');
        const webpPreview = webpEditor.locator('[data-photo-preview] figure');
        assert.equal(await webpPreview.count(), 1, 'Expected one WebP preview');
        assert.deepEqual(await decoded(webpPreview.locator('img')), [400, 300]);
        await submit(member, webpEditor, 'Save private draft', property(ids.webp));
        await status(member, city, ids.webp, 'draft');
        const [webpPhoto] = await galleryIds(member, property(ids.webp) + '/media', 1);
        assert.deepEqual(await decoded(gallery(member).locator('[data-gallery-item] img')), [400, 300]);

        for (const id of [ids.active, ids.sold, ids.webp]) {
            await visit(member, city, property(id));
            await attest(member, id, 'publish', 'Submit advertisement');
            await member.locator('[data-status=published]').waitFor();
        }
        await visit(member, city, property(ids.active));
        await member.getByText('Renew advertisement', { exact: true }).first().click();
        await attest(member, ids.active, 'renew', 'Renew advertisement');
        await member.locator('[data-status=published]').waitFor();

        // Use the real preference controls and composer, on disposable users only.
        const detail = publicProperty(ids.active);
        await visit(reader, city, detail);
        await absent(reader, 'Message advertiser');
        await reader.screenshot({ path: 'test-results/property-detail-brandon.png' });
        await visit(member, city, '/account/settings');
        const directPreferences = member.locator('form[action="/account/messages/preferences"]');
        await directPreferences.locator('[name=member_messages]').selectOption('1');
        await submit(member, directPreferences, 'Save messaging preferences', '/account/messages/preferences');
        await visible(member, 'Direct messaging preferences saved.');
        check(await directPreferences.locator('[name=member_messages]').inputValue() === '1', 'Advertiser member-message opt-in did not persist');
        const readerViewport = reader.viewportSize();
        await reader.setViewportSize({ width: 390, height: 900 });
        for (const host of [main, city]) {
            // Guest pages do not bootstrap the host-only reader session.
            await visit(reader, host, '/account/settings');
            check(await reader.locator('#direct-messaging-preferences').count() === 1, 'Verified reader session or member preferences missing on ' + host);
            await visit(reader, host, detail);
            check(await reader.getByRole('link', { name: 'Message advertiser', exact: true }).isVisible(),
                'Opted-in property advertiser link missing for signed-in reader on ' + host);
        }
        await reader.getByRole('link', { name: 'Message advertiser', exact: true }).click();
        await reader.waitForURL(url => url.origin === city && url.pathname === detail + '/message');
        await reader.getByRole('heading', { name: 'Message advertiser', exact: true }).waitFor();
        await checkPrivate(reader);
        await absent(reader, 'professional-browser@example.test');
        await noOverflow(reader);
        const inquiryForm = reader.locator('form').filter({ has: reader.getByRole('textbox', { name: 'Message', exact: true }) });
        const action = await inquiryForm.getAttribute('action');
        check(new URL(action, reader.url()).pathname === detail + '/message', 'Property compose form posts to the wrong listing');
        const inquiryText = 'Synthetic inquiry: is this house still available?';
        await inquiryForm.getByRole('textbox', { name: 'Message', exact: true }).fill(inquiryText);
        await submit(reader, inquiryForm, 'Send message', detail + '/message');
        await reader.waitForURL(url => url.origin === city && /^\/account\/messages\/[0-9]+$/.test(url.pathname));
        await visible(reader, inquiryText);
        const inquiryPath = new URL(reader.url()).pathname;
        await visit(member, main, inquiryPath);
        await visible(member, inquiryText);
        await visit(member, city, '/account/settings');
        await directPreferences.locator('[name=member_messages]').selectOption('0');
        await submit(member, directPreferences, 'Save messaging preferences', '/account/messages/preferences');
        await visible(member, 'Direct messaging preferences saved.');
        check(await directPreferences.locator('[name=member_messages]').inputValue() === '0', 'Advertiser opt-out did not persist');
        await visit(reader, city, detail);
        await absent(reader, 'Message advertiser');
        await deny(reader, city, detail + '/message');
        await visit(reader, city, inquiryPath);
        await visible(reader, inquiryText);
        await reader.setViewportSize(readerViewport);
        console.log('PASS: property inquiry through real preference and composer on both portals, mobile no overflow, private data not shown, and opt-out preserves history');

        // Normal browse cards and gallery images must render the saved JPEG
        // via the existing image pipeline on both portals. No direct requests
        // to photo endpoints or new denial probes.
        for (const host of [main, city]) {
            await visit(reader, host, '/real-estate?q=' + encodeURIComponent(soldTitle));
            const jpegCard = reader.locator('.property-result-card').filter({ has: reader.getByRole('link', { name: soldTitle, exact: true }) });
            assert.equal(await jpegCard.count(), 1, 'Expected one JPEG listing card');
            const thumbnail = jpegCard.locator('.property-result-image img');
            assert.deepEqual(await decoded(thumbnail), [320, 240]);
            check((await thumbnail.getAttribute('src')).endsWith(publicPhoto(ids.sold, jpegPhoto)), 'JPEG card uses the wrong saved photo');
            if (host === main) await reader.screenshot({ path: 'test-results/property-search-manitoba.png' });
            await jpegCard.getByRole('link', { name: soldTitle, exact: true }).click();
            await reader.waitForURL(url => url.origin === host && url.pathname === publicProperty(ids.sold));
            await reader.getByRole('heading', { name: soldTitle, exact: true }).waitFor();
            assert.deepEqual(await galleryIds(reader, publicProperty(ids.sold) + '/photo', 1), [jpegPhoto]);
            assert.deepEqual(await decoded(gallery(reader).locator('[data-gallery-item] img')), [320, 240]);
            await checkPrivate(reader);
        }
        console.log('PASS: ordinary JPEG owner upload, decoded preview and saved private gallery, matching rendered browse thumbnail and gallery on both hosts');

        // Verify ordinary browse and detail rendering of the exact saved
        // WebP photo using the existing portal UI, not direct media requests.
        for (const host of [main, city]) {
            await visit(reader, host, '/real-estate?q=' + encodeURIComponent(webpTitle));
            const webpCard = reader.locator('.property-result-card').filter({ has: reader.getByRole('link', { name: webpTitle, exact: true }) });
            assert.equal(await webpCard.count(), 1, 'Expected one WebP listing card');
            const thumbnail = webpCard.locator('.property-result-image img');
            assert.deepEqual(await decoded(thumbnail), [400, 300]);
            check((await thumbnail.getAttribute('src')).endsWith(publicPhoto(ids.webp, webpPhoto)), 'WebP card uses the wrong saved photo');
            await webpCard.getByRole('link', { name: webpTitle, exact: true }).click();
            await reader.waitForURL(url => url.origin === host && url.pathname === publicProperty(ids.webp));
            await reader.getByRole('heading', { name: webpTitle, exact: true }).waitFor();
            assert.deepEqual(await galleryIds(reader, publicProperty(ids.webp) + '/photo', 1), [webpPhoto]);
            assert.deepEqual(await decoded(gallery(reader).locator('[data-gallery-item] img')), [400, 300]);
            await checkPrivate(reader);
        }
        console.log('PASS: ordinary WebP owner upload, decoded preview and saved private gallery, matching rendered browse thumbnail and gallery on both hosts');

        // Each portal and both viewport widths exercise the same real browser links.
        for (const host of [main, city]) {
            for (const width of [390, 1440]) {
                await reader.setViewportSize({ width, height: 900 });
                await visit(reader, host, profile);
                await reader.getByRole('heading', { name: 'Verified real estate agent' }).waitFor();
                await reader.getByRole('heading', { name: 'Available properties' }).waitFor();
                if (host === main && width === 1440) await reader.screenshot({ path: 'test-results/property-agent-manitoba.png' });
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
                await publicGallery(reader, host, photoOrder);
                await checkPrivate(reader);
                await noOverflow(reader);
                await reader.getByRole('link', { name: 'View agent profile' }).click();
                await reader.waitForURL(url => url.origin === host && url.pathname === profile);
            }
        }
        // Public child pages do not initiate SSO. Establish the reader's local
        // verified session through the normal protected report-history page.
        await visit(reader, city, '/account/settings');
        await visit(reader, city, publicProperty(ids.active));
        check(await reader.locator('.section-links a').count() === 0, 'Redundant public property shortcuts');
        await reader.locator('#property-safety').scrollIntoViewIfNeeded();
        await noOverflow(reader);
        await reader.getByRole('link', { name: 'Report a property concern' }).click();
        await reader.waitForURL(city + '/account/report/property/' + ids.active);
        const report = reader.locator('form[action="/account/report/property/' + ids.active + '"]');
        await report.locator('[name=reason]').selectOption('misleading');
        await report.locator('[name=explanation]').fill('Synthetic property concern for independent review.');
        // Use the real rendered submit button, without assuming its label.
        await submit(reader, report, (await report.locator('button[type=submit], button:not([type])').first().innerText()).trim(), '/account/report/property/' + ids.active);
        await reader.waitForURL(url => url.pathname === publicProperty(ids.active));
        await visit(admin, main, '/admin/content-reports?status=pending&type=property');
        const reportReview = admin.locator('article').filter({ hasText: 'Synthetic property concern for independent review.' });
        await reportReview.getByRole('heading', { name: activeTitle, exact: true }).waitFor();
        await reportReview.getByText('Synthetic house with a garden and bright rooms.', { exact: true }).waitFor();
        const originalReport = await reportReview.locator('h2').innerText();
        // Keep this report pending while the synthetic policy is changed.
        // Existing rules require resolution before renewal; do not bypass them.

        // Change only the synthetic moderation setting using the real admin
        // forms. Existing automatic publications remain visible until retired.
        await visit(admin, main, '/admin/publication-policy');
        const policy = admin.locator('form[action="/admin/publication-policy"]');
        await policy.locator('select[name="policy[properties]"]').selectOption('manual');
        await policy.locator('[name=confirm_policy]').check();
        await submit(admin, policy, 'Save moderation policy', '/admin/publication-policy');
        await visit(admin, main, '/admin/publication-policy');
        assert.equal(await admin.locator('select[name="policy[properties]"]').inputValue(), 'manual');

        await visit(admin, main, '/admin/content-reports?status=pending&type=property');
        await reportReview.getByRole('heading', { name: originalReport, exact: true }).waitFor();
        await reportReview.getByRole('heading', { name: activeTitle, exact: true }).waitFor();
        await reportReview.getByText('Synthetic house with a garden and bright rooms.', { exact: true }).waitFor();
        await reportReview.locator('.member-listing-status[data-status="pending"]').filter({ hasText: /^Pending$/ }).waitFor();
        await reportReview.getByText('Misleading content', { exact: true }).waitFor();
        await checkPrivate(admin);
        const reportForm = reportReview.locator('form').filter({ has: admin.locator('[name=moderation_action]') });
        await submit(admin, reportForm, 'Mark reviewed', await reportForm.getAttribute('action'));
        await visit(admin, main, '/admin/content-reports?status=resolved&type=property');
        await reportReview.getByRole('heading', { name: originalReport, exact: true }).waitFor();
        await reportReview.locator('.member-listing-status[data-status="resolved"]').filter({ hasText: /^Resolved$/ }).waitFor();
        await reportReview.getByText('Misleading content', { exact: true }).waitFor();

        // The previously automatically approved advertisement must now follow
        // manual moderation when the owner renews with fresh declarations.
        await status(member, city, ids.active, 'published');
        await member.locator('summary').filter({ hasText: 'Renew advertisement' }).click();
        await attest(member, ids.active, 'renew', 'Renew advertisement');
        await visible(member, 'Renewal submitted for manual approval.');
        await status(member, city, ids.active, 'submitted');
        assert.deepEqual(await galleryIds(member, property(ids.active) + '/media', 2), photoOrder);
        for (const host of [main, city]) {
            await deny(reader, host, publicProperty(ids.active));
            await visit(reader, host, profile);
            await absent(reader, activeTitle);
        }
        await approveProperty(admin, ids.active, activeTitle);
        await status(member, city, ids.active, 'published');
        for (const host of [main, city]) {
            await visit(reader, host, publicProperty(ids.active));
            await reader.getByRole('heading', { name: activeTitle, exact: true }).waitFor();
            await publicGallery(reader, host, photoOrder);
            await checkPrivate(reader);
            await visit(reader, host, profile);
            await reader.getByRole('link', { name: activeTitle, exact: true }).waitFor();
        }
        await visit(admin, main, '/admin/content-reports?status=resolved&type=property');
        await reportReview.getByRole('heading', { name: originalReport, exact: true }).waitFor();
        await reportReview.getByRole('heading', { name: activeTitle, exact: true }).waitFor();
        await reportReview.getByText('Synthetic house with a garden and bright rooms.', { exact: true }).waitFor();
        console.log('PASS: existing pending report preserved through synthetic moderation change, independent resolution, manual renewal offline until approval and republished galleries on both hosts');

        // The historical owner fixture was approved by the real writer at a
        // controlled test clock 61 days ago. Verify normal browse and owner
        // discovery now, then renew using the already-selected manual policy.
        const expiryBrowse = '/real-estate?q=' + encodeURIComponent(expiredTitle);
        for (const host of [main, city]) {
            await visit(reader, host, expiryBrowse);
            await reader.getByRole('heading', { name: 'No properties match these filters' }).waitFor();
            assert.equal(await reader.locator('.property-result-card').count(), 0, 'Expired or pending advertisement appeared in browse results');
            await deny(reader, host, publicProperty(ids.expired));
            await visit(member, host, '/account/properties?status=published');
            const expiredCard = member.locator('.seller-listing-card').filter({ has: member.getByRole('heading', { name: expiredTitle, exact: true }) });
            await expiredCard.getByText(/^Expired on /).waitFor();
            await expiredCard.getByRole('link', { name: 'Manage', exact: true }).click();
            await member.waitForURL(url => url.origin === host && url.pathname === property(ids.expired));
            await member.getByRole('heading', { name: expiredTitle, exact: true }).waitFor();
            await member.getByText(/^Expired on /).waitFor();
        }
        await member.locator('summary').filter({ hasText: 'Renew advertisement' }).click();
        await attest(member, ids.expired, 'renew', 'Renew advertisement', 'owner');
        await visible(member, 'Renewal submitted for manual approval.');
        await status(member, city, ids.expired, 'submitted');
        for (const host of [main, city]) {
            await visit(reader, host, expiryBrowse);
            await reader.getByRole('heading', { name: 'No properties match these filters' }).waitFor();
            assert.equal(await reader.locator('.property-result-card').count(), 0, 'Expired or pending advertisement appeared in browse results');
            await deny(reader, host, publicProperty(ids.expired));
        }
        await approveProperty(admin, ids.expired, expiredTitle);
        await status(member, city, ids.expired, 'published');
        await member.getByText(/^Publication expires /).waitFor();
        for (const host of [main, city]) {
            await visit(reader, host, expiryBrowse);
            const renewedCard = reader.locator('.property-result-card').filter({ has: reader.getByRole('link', { name: expiredTitle, exact: true }) });
            assert.equal(await renewedCard.count(), 1, 'Expected exactly one renewed listing card');
            await renewedCard.getByRole('link', { name: expiredTitle, exact: true }).click();
            await reader.waitForURL(url => url.origin === host && url.pathname === publicProperty(ids.expired));
            await reader.getByRole('heading', { name: expiredTitle, exact: true }).waitFor();
            await checkPrivate(reader);
        }
        console.log('PASS: expired synthetic owner advertisement absent from browse on both hosts, discoverable in owner workspace, renewed under manual moderation and restored only after independent approval');

        // Remove a sole photo from a different draft before manual approval.
        const emptyEditor = await editPhotos(member, ids.manual);
        await emptyEditor.locator('[data-listing-photos]').setInputFiles(photoFile('landscape'));
        await decoded(emptyEditor.locator('[data-photo-preview] img'));
        await submit(member, emptyEditor, 'Save private draft', property(ids.manual));
        await status(member, city, ids.manual, 'draft');
        const [emptyPhoto] = await galleryIds(member, property(ids.manual) + '/media', 1);
        const removeOnly = await editPhotos(member, ids.manual);
        await removeOnly.locator('[data-existing-photo="' + emptyPhoto + '"] input[name="keep_photos[]"]').uncheck();
        await submit(member, removeOnly, 'Save private draft', property(ids.manual));
        await status(member, city, ids.manual, 'draft');
        assert.equal(await gallery(member).count(), 0, 'Empty private gallery rendered');
        await deny(member, city, privatePhoto(ids.manual, emptyPhoto));
        await attest(member, ids.manual, 'publish', 'Submit advertisement');
        await status(member, city, ids.manual, 'submitted');
        await hiddenOnBoth(reader, ids.manual);
        await deny(reader, city, property(ids.manual));
        await deny(member, main, '/admin/properties/' + ids.manual, [403, 404]);
        await approveProperty(admin, ids.manual, manualTitle);
        await status(member, city, ids.manual, 'published');
        for (const host of [main, city]) {
            await visit(reader, host, publicProperty(ids.manual));
            await reader.getByRole('heading', { name: manualTitle, exact: true }).waitFor();
            assert.equal(await gallery(reader).count(), 0, 'Empty public gallery rendered');
            await deny(reader, host, publicPhoto(ids.manual, emptyPhoto));
            await checkPrivate(reader);
            await visit(reader, host, '/real-estate?q=' + encodeURIComponent(manualTitle));
            const card = reader.locator('.property-result-card').filter({ has: reader.getByRole('link', { name: manualTitle, exact: true }) });
            await card.locator('.property-result-image svg').waitFor();
            assert.equal(await card.locator('.property-result-image img').count(), 0, 'Empty card has a broken image');
        }
        await deleteAdvertisement(member, city, ids.manual);
        await hiddenOnBoth(reader, ids.manual);
        await visit(reader, city, profile);
        await absent(reader, manualTitle);

        // Reopening a reported (now resolved) publication retires its exact
        // approved snapshot. Edit and resubmit through the private draft UI.
        await status(member, city, ids.active, 'published');
        await member.locator('summary').filter({ hasText: 'Edit advertisement' }).click();
        const reopen = member.locator('form[action="' + property(ids.active) + '/reopen"]');
        await reopen.locator('[name=confirm_reopen]').check();
        await submit(member, reopen, 'Return to draft and edit', property(ids.active) + '/reopen');
        await member.waitForURL(city + property(ids.active) + '/edit');
        await hiddenOnBoth(reader, ids.active);
        const editor = member.locator('form[action="' + property(ids.active) + '"]');
        await editor.locator('[name=title]').fill(revisedTitle);
        await editor.locator('[name=description]').fill('Revised synthetic property description with an updated garden.');
        await editor.locator('[data-listing-photos][data-photo-ready=true]').waitFor();
        await editor.locator('[data-existing-photo="' + photoOrder[0] + '"] input[name="keep_photos[]"]').uncheck();
        await noOverflow(member);
        await submit(member, editor, 'Save private draft', property(ids.active));
        await status(member, city, ids.active, 'draft');
        await member.getByRole('heading', { name: revisedTitle, exact: true }).waitFor();
        assert.deepEqual(await galleryIds(member, property(ids.active) + '/media', 1), [photoOrder[1]]);
        await deny(member, city, privatePhoto(ids.active, photoOrder[0]));
        await attest(member, ids.active, 'publish', 'Submit advertisement');
        await status(member, city, ids.active, 'submitted');
        await hiddenOnBoth(reader, ids.active);
        await approveProperty(admin, ids.active, revisedTitle);
        await status(member, city, ids.active, 'published');
        for (const host of [main, city]) {
            await visit(reader, host, publicProperty(ids.active));
            await reader.getByRole('heading', { name: revisedTitle, exact: true }).waitFor();
            await publicGallery(reader, host, [photoOrder[1]]);
            await deny(reader, host, publicPhoto(ids.active, photoOrder[0]));
            await deny(reader, host, publicPhoto(ids.active, photoOrder[0]) + '?size=full');
            await absent(reader, activeTitle);
            await checkPrivate(reader);
            await visit(reader, host, profile);
            await reader.getByRole('link', { name: revisedTitle, exact: true }).waitFor();
            await absent(reader, activeTitle);
        }
        await visit(admin, main, '/admin/content-reports?status=resolved&type=property');
        const historical = admin.locator('article').filter({ hasText: 'Synthetic property concern for independent review.' });
        await historical.getByRole('heading', { name: activeTitle, exact: true }).waitFor();
        check(!(await historical.innerText()).includes(revisedTitle), 'Historical report silently substituted new copy');

        await visit(member, city, property(ids.sold));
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

        // Re-consent via the real owner UI, then leave consent populated for
        // the disabled phase, where the owner must still be able to revoke it.
        await status(member, city, ids.sold, 'sold');
        const restoreConsent = member.locator('form[action="' + property(ids.sold) + '/sold-visibility"]');
        await restoreConsent.locator('[name=authority_confirmed]').check();
        await submit(member, restoreConsent, 'Show in sold portfolio', property(ids.sold) + '/sold-visibility');
        await visit(reader, city, profile);
        await visible(reader, 'Detached house · Brandon');
        await absent(reader, soldTitle);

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
        // Pass only observed synthetic photo IDs between phases, not storage paths.
        fs.writeFileSync(photoReceipt, JSON.stringify({ retained: photoOrder[1], removed: photoOrder[0], empty: emptyPhoto }));
        console.log('PASS: property photo preview, cover and retained reorder, approved galleries and lightbox, removal, empty-card fallback and private photo denial');
        // Keep the live synthetic listing in the database for the disabled phase.
        // No deletion, archive, external delivery or production interaction.
        console.log('PASS: professional lifecycle including manual moderation, owner edit/republication, historical report evidence, withdrawal and sold consent');
    } catch (error) {
        if (lastPage) await lastPage.screenshot({ path: 'test-results/professional-' + (disabled ? 'disabled' : 'enabled') + '-failure.png', fullPage: true }).catch(() => {});
        throw error;
    } finally {
        for (const context of contexts) await context.close();
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
