const { chromium } = require('playwright');
const fs = require('node:fs');
const host = 'http://canadamb.localhost:8001';
const check = (value, message) => { if (!value) throw new Error(message); };
const password = 'New-browser-qa-42';

(async () => {
    fs.mkdirSync('test-results', { recursive: true });
    const browser = await chromium.launch({ headless: true });
    // This suite injects request failures; the separate local-utilities suite tests real workers.
    const page = await browser.newPage({ viewport: { width: 390, height: 844 }, serviceWorkers: 'block' });
    const admin = await browser.newPage({ viewport: { width: 1440, height: 900 } });
    const visit = async (p, path) => {
        const response = await p.goto(host + path);
        check(response?.ok(), path + ': HTTP ' + response?.status());
    };
    const login = async (p, email, secret) => {
        await visit(p, '/login');
        await p.getByLabel('Email').fill(email);
        await p.locator('input[name="password"]').fill(secret);
        await p.getByRole('button', { name: 'Sign in', exact: true }).click();
        await p.waitForURL(url => !url.pathname.startsWith('/login'));
    };
    const submit = async (p, button, path) => {
        await Promise.all([p.waitForURL(url => url.pathname === path, { waitUntil: 'load' }), button.click()]);
        await p.waitForLoadState('load');
    };
    try {
        await login(page, 'browser-notifications@example.test', password);
        await visit(page, '/jobs?q=technician');
        await page.getByText('Save this job search', { exact: true }).click();
        await page.locator('form[action="/account/job-searches"] input[name="name"]').fill('Mobile QA search');
        await submit(page, page.getByRole('button', { name: 'Save search', exact: true }), '/account/job-searches');
        const saved = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Mobile QA search' }) });
        check(await saved.locator('.saved-filter-summary').textContent().then(value => value.includes('technician')), 'Saved job filter summary missing');
        await saved.getByRole('link', { name: 'View matches', exact: true }).click();
        check(await page.getByLabel('Current saved search').isVisible(), 'Job search match context missing');
        await page.getByRole('link', { name: 'Job searches and alerts', exact: true }).click();
        await saved.getByText('Search and alert preferences', { exact: true }).click();
        await saved.locator('select[name="alerts"]').selectOption('0');
        await saved.getByRole('button', { name: 'Save preferences' }).click();
        await page.getByText('Alerts paused', { exact: true }).waitFor();
        await saved.getByRole('link', { name: 'Edit filters', exact: true }).click();
        await page.locator('form[action^="/account/job-searches/"] input[name="q"]').fill('mechanic');
        await submit(page, page.getByRole('button', { name: 'Save filters', exact: true }), '/account/job-searches');
        await saved.getByRole('link', { name: 'Open original search' }).click();
        await page.waitForURL(url => url.pathname === '/jobs' && url.searchParams.get('q') === 'mechanic');
        console.log('PASS: save job search, pause alerts and revise filters');

        await visit(page, '/marketplace?q=oak');
        await page.getByText('Save this Marketplace search', { exact: true }).click();
        await page.locator('form[action="/account/marketplace-searches"] input[name="name"]').fill('Mobile Marketplace search');
        await submit(page, page.getByRole('button', { name: 'Save search', exact: true }), '/account/marketplace-searches');
        const marketSearch = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Mobile Marketplace search' }) });
        check(await marketSearch.locator('.saved-filter-summary').textContent().then(value => value.includes('oak')), 'Marketplace filter summary missing');
        await marketSearch.getByText('Rename search', { exact: true }).click();
        await marketSearch.locator('input[name="name"]').fill('Oak furniture search');
        await marketSearch.getByRole('button', { name: 'Save name' }).click();
        await page.getByRole('heading', { name: 'Oak furniture search' }).waitFor();
        await page.getByRole('link', { name: 'Run search', exact: true }).click();
        await page.waitForURL(url => url.pathname === '/marketplace' && url.searchParams.get('q') === 'oak');
        await visit(page, '/account/marketplace-searches');
        await page.locator('article').filter({ has: page.getByRole('heading', { name: 'Oak furniture search' }) }).getByRole('link', { name: 'Edit filters' }).click();
        await page.locator('form[action^="/account/marketplace-searches/"] input[name="max_price"]').fill('75');
        await submit(page, page.getByRole('button', { name: 'Save filters', exact: true }), '/account/marketplace-searches');
        await page.getByRole('link', { name: 'Run search', exact: true }).click();
        await page.waitForURL(url => url.pathname === '/marketplace' && Number(url.searchParams.get('max_price')) === 75);
        console.log('PASS: saved Marketplace search, rename, revise and run');

        await visit(page, '/account/notifications');
        await page.locator('.notification-settings > summary').click();
        await page.locator('select[name="discussion_replies"]').selectOption('0');
        await page.locator('select[name="job_summary"]').selectOption('0');
        await page.getByRole('button', { name: 'Save notification preferences' }).click();
        await page.getByText('Job alert summaries are hidden by your preferences.').waitFor();
        check(await page.locator('select[name="discussion_replies"]').inputValue() === '0', 'Preference was not retained');
        console.log('PASS: account-wide notification settings');

        await visit(page, '/account/privacy-requests');
        check(await page.locator('.section-links a').count() === 0, 'Redundant privacy shortcuts');
        await page.locator('#privacy-history').scrollIntoViewIfNeeded();
        const intake = page.locator('form[method="post"][action="/account/privacy-requests"]');
        await intake.locator('select[name="kind"]').selectOption('data-review');
        await intake.locator('input[name="confirm_request"]').check();
        await intake.locator('input[name="current_password"]').fill(password);
        await intake.getByRole('button', { name: 'Submit private request' }).click();
        await page.getByRole('heading', { name: 'Data review', exact: true }).waitFor();
        await login(admin, 'browser-admin@example.test', 'browser-qa-admin-password-only');
        await visit(admin, '/admin/privacy-requests');
        await admin.getByRole('heading', { name: 'Data review', exact: true }).waitFor();
        const review = admin.locator('article').filter({ has: admin.getByRole('heading', { name: 'Data review', exact: true }) });
        await review.locator('textarea[name="note"]').fill('Disposable QA review progress only.');
        await review.locator('input[name="current_password"]').fill('browser-qa-admin-password-only');
        await review.getByRole('button', { name: 'Record review progress' }).click();
        await visit(page, '/account/privacy-requests');
        const request = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Data review', exact: true }) });
        await request.getByText('Withdraw request', { exact: true }).click();
        await request.locator('input[name="current_password"]').fill(password);
        await request.getByRole('button', { name: 'Confirm withdrawal' }).click();
        await page.getByText(/Reference #.*Withdrawn/).waitFor();
        console.log('PASS: private request intake, admin review and member withdrawal');

        await visit(page, '/account/businesses');
        check(await page.locator('.business-account-navigation a[aria-current="page"]').count() === 1, 'Business navigation current page missing');
        check(await page.locator('.section-links a[href^="#"]').count() === 0, 'Redundant same-page business account shortcuts');
        check(await page.locator('.business-account-navigation a').evaluateAll(links => links.every(link => !new URL(link.href).hash)), 'Business account navigation should lead to separate pages');
        const business = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Browser QA Team' }) });
        check(await business.getByRole('link', { name: 'Manage updates', exact: true }).count() === 1, 'Business update management shortcut missing');
        const jobLink = business.getByRole('link', { name: 'Manage jobs' });
        if (await jobLink.count()) {
            const jobsPath = await jobLink.getAttribute('href');
            await visit(page, jobsPath);
            await page.locator('.job-posting-editor > summary').click();
            const pay = page.locator('[data-job-pay]');
            const period = pay.locator('[name="pay_unit"]');
            const minimum = pay.locator('[name="pay_min"]');
            const maximum = pay.locator('[name="pay_max"]');
            check(await pay.locator(':required').count() === 0, 'Undisclosed pay should be optional');
            await minimum.evaluate(el => {
                el.value = '25';
                window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
            });
            check(await pay.locator(':required').count() === 3, 'Restored partial pay did not require all fields');
            await minimum.evaluate(el => el.form.reset());
            await page.waitForFunction(() => document.querySelector('[data-job-pay]').querySelectorAll(':required').length === 0);
            check(await minimum.inputValue() === '', 'Pay reset did not clear the value');
            await minimum.fill('25');
            check(await pay.locator(':required').count() === 3, 'Partial pay must require all three fields');
            await period.selectOption('hour');
            await maximum.fill('25');
            check(await minimum.evaluate(el => el.validity.valid) && await maximum.evaluate(el => el.validity.valid), 'Fixed pay range is invalid');
            await minimum.fill('');
            await maximum.fill('');
            await period.selectOption('');
            check(await pay.locator(':required').count() === 0, 'Clearing pay should restore optional fields');
            await visit(page, '/account/businesses');
        }
        await business.getByRole('link', { name: 'Manage profile' }).click();
        await page.locator('select[name="business_inquiries"]').selectOption('1');
        await page.locator('select[name="job_inquiries"]').selectOption('0');
        await page.getByRole('button', { name: 'Save inquiry preferences' }).click();
        check(await page.locator('select[name="business_inquiries"]').inputValue() === '1', 'Business opt-in not persisted');
        await page.getByRole('link', { name: 'Manage branches and contact verification' }).click();
        await page.locator('#change-history').scrollIntoViewIfNeeded();
        const branch = page.locator('form').filter({ has: page.getByRole('button', { name: 'Request new branch' }) });
        await branch.locator('select[name="location_id"]').selectOption({ label: 'Brandon' });
        await branch.locator('input[name="address"]').fill('991 QA Branch Avenue');
        await branch.getByRole('button', { name: 'Request new branch' }).click();
        await page.getByText('991 QA Branch Avenue · Pending', { exact: true }).waitFor();
        await visit(page, '/account/businesses');
        await business.getByRole('link', { name: 'Team', exact: true }).click();
        await page.locator('#team-requests').scrollIntoViewIfNeeded();
        await page.getByRole('button', { name: 'Send access request' }).waitFor();
        check(await page.getByRole('button', { name: 'Grant access' }).count() === 0, 'Legacy direct grant shown');
        console.log('PASS: business inquiry opt-in, branch review request and staged invitation form');

        await visit(page, '/account/businesses');
        await business.getByRole('link', { name: 'Manage profile' }).click();
        const mediaPath = new URL(page.url()).pathname + '/media';
        await visit(page, mediaPath);
        await page.locator('#media-history').scrollIntoViewIfNeeded();
        const upload = page.locator('form').filter({ has: page.getByRole('button', { name: 'Submit image', exact: true }) });
        await upload.locator('select[name="kind"]').selectOption('gallery');
        const png = await page.evaluate(() => { const canvas = document.createElement('canvas'); canvas.width = 240; canvas.height = 180; const ctx = canvas.getContext('2d'); ctx.fillStyle = '#46805c'; ctx.fillRect(0, 0, 240, 180); return canvas.toDataURL('image/png').split(',')[1]; });
        await upload.locator('input[name="photo"]').setInputFiles({ name: 'qa-gallery.png', mimeType: 'image/png', buffer: Buffer.from(png, 'base64') });
        await upload.locator('input[name="rights"]').check();
        await upload.getByRole('button', { name: 'Submit image', exact: true }).click();
        const mediaCard = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Gallery', exact: true }) });
        await mediaCard.getByText('Pending', { exact: true }).waitFor();
        const privateImage = await mediaCard.locator('img').getAttribute('src');
        const mediaId = privateImage.split('/').pop();
        // The filter button is initially hidden inside a collapsed details.
        // Find the disclosure by its DOM input, not a hidden accessible role.
        const mediaFilters = page.locator('details.saved-search-disclosure').filter({ has: page.locator('input[name="reference"]') });
        await mediaFilters.locator('summary').click();
        const filter = mediaFilters.locator('form');
        await filter.locator('select[name="kind"]').selectOption('gallery');
        await filter.locator('input[name="reference"]').fill(mediaId);
        await filter.getByRole('button', { name: 'Filter images', exact: true }).click();
        await page.waitForURL(url => url.searchParams.get('reference') === mediaId);
        await mediaCard.getByText('Pending', { exact: true }).waitFor();
        check(await mediaCard.locator('input[name="return_filters[kind]"]').inputValue() === 'gallery', 'Media history filter context missing from withdrawal');
        const publicImage = '/businesses/browser-qa-team/media/' + mediaId;
        check((await page.request.get(host + publicImage)).status() === 404, 'Pending business image was public');
        await visit(admin, '/admin/business-media');
        const reviewCard = admin.locator('article').filter({ has: admin.getByRole('heading', { name: 'Browser QA Team · Gallery' }) });
        await reviewCard.locator('textarea[name="note"]').fill('Disposable browser QA image rights and content reviewed.');
        await reviewCard.locator('input[name="confirm"]').check();
        const approvalPath = '/admin/business-media/' + mediaId;
        const [approval] = await Promise.all([
            admin.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname === approvalPath),
            reviewCard.getByRole('button', { name: 'Approve', exact: true }).click(),
        ]);
        check([302, 303].includes(approval.status()), 'Media approval HTTP ' + approval.status());
        await admin.waitForLoadState('load');
        await admin.getByText('Media decision recorded.', { exact: true }).waitFor({ timeout: 10000 }).catch(async () => {
            // On disposable fixtures, distinguish a redirect to validation from
            // a missing flash message. Do not treat either as successful approval.
            const errors = await admin.locator('[role="alert"]').count();
            throw new Error('Media approval redirect without success receipt; alert count: ' + errors + '; path: ' + new URL(admin.url()).pathname);
        });
        await visit(admin, '/admin/business-media?status=approved');
        await admin.locator('article').filter({ has: admin.getByRole('heading', { name: 'Browser QA Team · Gallery' }) }).waitFor();
        await visit(page, '/businesses/browser-qa-team');
        check(await page.locator('.section-links a').count() === 0, 'Redundant business profile shortcuts');
        await page.locator('#business-photos').scrollIntoViewIfNeeded();
        const photoGallery = page.locator('[data-listing-gallery][data-gallery-ready="true"]');
        await photoGallery.waitFor();
        check((await page.request.get(host + publicImage)).ok(), 'Approved business image not public');
        const galleryLink = photoGallery.locator('[data-gallery-item]').first();
        const originalHref = await galleryLink.getAttribute('href');
        // The first gallery image already uses the full-size URL. A unique
        // fixture URL prevents Chromium reusing its decoded image in memory.
        const failureUrl = new URL(originalHref, page.url());
        failureUrl.searchParams.set('qa_failure', '1');
        let failedPhotoRequests = 0;
        const failPhoto = route => {
            failedPhotoRequests++;
            return route.fulfill({ status: 503, headers: { 'Cache-Control': 'no-store' }, body: 'Temporarily unavailable' });
        };
        await page.route(failureUrl.href, failPhoto);
        await galleryLink.evaluate((link, url) => { link.href = url; }, failureUrl.href);
        await galleryLink.click();
        const photoDialog = photoGallery.locator('[data-gallery-dialog]');
        await photoDialog.waitFor({ state: 'visible' });
        await photoDialog.getByText('Could not load photo. Reopen to retry.', { exact: true }).waitFor();
        check(failedPhotoRequests === 1, 'Simulated full-image failure was not intercepted exactly once');
        check(await photoDialog.locator('[data-gallery-preview]').isHidden(), 'Failed image remained visible');
        await page.keyboard.press('Escape');
        await photoDialog.waitFor({ state: 'hidden' });
        await page.unroute(failureUrl.href, failPhoto);
        // Retry the same image URL, now served by the actual disposable backend.
        await galleryLink.click();
        await photoDialog.locator('[data-gallery-preview]').waitFor({ state: 'visible' });
        check(await photoDialog.locator('.photo-viewer-status').isHidden(), 'Loaded image retained error status');
        check(await photoDialog.locator('[data-gallery-preview]').evaluate(image => image.complete && image.naturalWidth > 0), 'Retry did not decode a real image');
        await page.keyboard.press('Escape');
        await galleryLink.evaluate((link, href) => { link.setAttribute('href', href); }, originalHref);
        await visit(page, mediaPath);
        await mediaCard.getByRole('button', { name: 'Withdraw image' }).click();
        await mediaCard.getByText('Withdrawn', { exact: true }).waitFor();
        check((await page.request.get(host + publicImage)).status() === 404, 'Withdrawn business image remained public');
        console.log('PASS: staged business photo upload, private pending state, independent approval, gallery and withdrawal');

        await visit(page, '/account/messages?q=oak');
        await page.locator('.message-thread').click();
        const conversation = new URL(page.url()).pathname;
        check(await page.locator('input[name="photo"]').count() === 1, 'Photo input missing');
        check(await page.locator('.chat-file-icon').count() >= 1, 'Compact attachment control missing');
        await page.setViewportSize({ width: 320, height: 360 });
        await page.waitForFunction(() => document.body.classList.contains('chat-short-viewport'));
        check(await page.locator('[data-chat-send]').evaluate(el => {
            const r = el.getBoundingClientRect();
            return r.bottom <= innerHeight + 1 && r.top >= 0 && el.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
        }), 'Send button obstructed with attachment picker in keyboard-sized viewport');
        await page.setViewportSize({ width: 390, height: 844 });
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.locator('.chat-actions summary').click();
            for (const name of ['Archive and mark read', 'Block member']) {
                const button = page.getByRole('button', { name, exact: true });
                check(await button.evaluate(el => {
                    const r = el.getBoundingClientRect();
                    return el.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
                }), name + ' obstructed at ' + width);
            }
            await page.locator('.chat-actions summary').click();
        }
        await page.setViewportSize({ width: 390, height: 844 });
        await page.locator('.chat-actions summary').click();
        await page.getByRole('button', { name: 'Archive and mark read' }).click();
        await visit(page, '/account/messages?view=archived');
        await page.locator('.message-thread').filter({ hasText: 'oak bookshelf' }).click();
        await page.locator('.chat-actions summary').click();
        await page.getByRole('button', { name: 'Restore conversation' }).click();
        await visit(page, '/account/messages?sort=recent');
        const inboxSearch = page.locator('.inbox-search');
        check(await inboxSearch.evaluate(el => !el.open), 'Default inbox search should begin collapsed');
        check(await page.getByRole('link', { name: 'Clear search', exact: true }).count() === 0, 'Default sort should not offer a no-op reset');
        await visit(page, '/account/messages?view=archived&q=zz-no-conversation-fixture');
        check(await inboxSearch.evaluate(el => !el.open), 'Filtered archive search should remain collapsed');
        check(await page.getByRole('heading', { name: 'No conversations match your search.' }).isVisible(), 'Filtered empty inbox guidance missing');
        await page.getByRole('link', { name: 'Reset search filters', exact: true }).click();
        await page.waitForURL(url => url.searchParams.get('view') === 'archived' && !url.searchParams.has('q'));
        check(await inboxSearch.evaluate(el => !el.open), 'Unfiltered archive search should be collapsed');
        await visit(page, '/account/messages?q=oak');
        check(await inboxSearch.evaluate(el => !el.open), 'Active inbox search should begin collapsed');
        check(await inboxSearch.locator('summary').textContent().then(value => value.includes('1 active filter')), 'Inbox active filter count missing');
        check(await inboxSearch.locator('input[name="q"]').inputValue() === 'oak', 'Inbox search term not retained');
        await inboxSearch.locator('summary').click();
        check(await inboxSearch.locator('input[name="q"]').isVisible(), 'Active inbox filters cannot be opened');
        await inboxSearch.locator('summary').click();
        check(await inboxSearch.evaluate(el => !el.open), 'Active inbox filters cannot be collapsed manually');
        check(await page.locator('form[action="/account/messages/read-all"]').count() === 0, 'Bulk message read remains');
        check(await page.locator('input[form="conversation-batch"]').count() === 0, 'Batch controls remain in inbox');
        page.once('dialog', dialog => dialog.accept());
        await page.getByRole('button', { name: 'Archive conversation', exact: true }).click();
        await page.waitForURL(url => url.searchParams.get('view') === 'archived');
        page.once('dialog', dialog => dialog.accept());
        await page.getByRole('button', { name: 'Restore conversation', exact: true }).click();
        await page.waitForURL(url => !url.searchParams.has('view'));
        await visit(page, conversation);
        check(await page.locator('input[name="photo"]').count() === 1, 'Photo input missing');
        check(await page.locator('.chat-file-icon').count() >= 1, 'Compact photo control missing');
        await page.locator('input[name="photo"]').setInputFiles({ name: 'fixture.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64') });
        check(await page.locator('[data-chat-selected-file]').isVisible(), 'Selected attachment missing');
        check(await page.locator('textarea[name="body"]').evaluate(el => !el.required), 'Attachment-only message not allowed');
        await page.locator('[data-chat-clear-file]').click();
        const attachment = page.locator('input[name="photo"]');
        await attachment.setInputFiles({ name: 'restored.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64') });
        await attachment.evaluate(el => {
            el.value = '';
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        });
        await page.locator('[data-chat-selected-file]').waitFor({ state: 'hidden' });
        check(await page.locator('textarea[name="body"]').evaluate(el => el.required), 'Restored empty attachment did not require message');
        // Create a real fixture photo, then reopen with its preview delayed.
        const photoBytes = await page.evaluate(() => {
            const canvas = document.createElement('canvas');
            canvas.width = 640; canvas.height = 480;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#46805c'; ctx.fillRect(0, 0, 640, 480);
            return canvas.toDataURL('image/png').split(',')[1];
        });
        await attachment.setInputFiles({ name: 'chat-scroll-fixture.png', mimeType: 'image/png', buffer: Buffer.from(photoBytes, 'base64') });
        await page.locator('textarea[name="body"]').fill('Delayed preview fixture');
        await page.locator('[data-chat-send]').click();
        const attached = page.locator('article[data-message-id]').filter({ hasText: 'Delayed preview fixture' }).locator('.chat-photo img');
        await attached.waitFor({ state: 'attached' });
        const previewPath = new URL(await attached.getAttribute('src'), host);
        let releasePreview;
        const heldPreview = new Promise(resolve => { releasePreview = resolve; });
        const delayed = async route => { await heldPreview; await route.continue(); };
        const isPreview = url => url.pathname === previewPath.pathname && url.searchParams.get('preview') === '1';
        await page.route(isPreview, delayed);
        try {
            await page.goto(host + conversation, { waitUntil: 'domcontentloaded' });
            await page.locator('textarea[name="body"][data-character-count-ready="true"]').waitFor();
            await page.waitForFunction(() => {
                const history = document.querySelector('[data-chat-history]');
                return history.scrollHeight - history.scrollTop - history.clientHeight < 3;
            });
            const before = await attached.boundingBox();
            check(before && before.height > 50, 'Photo preview reserved no space before loading');
            releasePreview();
            await attached.evaluate(image => image.decode());
            const after = await attached.boundingBox();
            check(Math.abs(after.height - before.height) < 2, 'Photo decoding shifted the chat layout');
            check(await page.locator('[data-chat-history]').evaluate(history => history.scrollHeight - history.scrollTop - history.clientHeight < 3), 'Late photo pushed the conversation away from its latest message');
        } finally {
            releasePreview();
            await page.unroute(isPreview, delayed);
        }
        await attached.click();
        const realPhotoViewer = page.locator('[data-chat-photo-dialog]');
        await realPhotoViewer.locator('[data-chat-photo-preview]').waitFor({state: 'visible'});
        check(await realPhotoViewer.evaluate(el => {
            const r = el.getBoundingClientRect();
            return Math.abs(r.x + r.width / 2 - innerWidth / 2) < 3 &&
                Math.abs(r.y + r.height / 2 - innerHeight / 2) < 3 &&
                r.left >= 0 && r.top >= 0 && r.right <= innerWidth + 1 && r.bottom <= innerHeight + 1;
        }), 'Actual uploaded chat photo viewer not centered');
        await realPhotoViewer.getByRole('button', {name: 'Close photo'}).click();
        console.log('PASS: delayed photo stays anchored and uploaded photo viewer is centered');
        console.log('PASS: compact inbox archive/restoration and attachment-only composer');

        // A confirmed native-user send replaces the current history entry.
        await visit(page, '/account/messages');
        await visit(page, conversation);
        await page.locator('textarea[name="body"][data-character-count-ready="true"]').fill('Back navigation fixture');
        await page.locator('input[name="photo"]').setInputFiles({name: 'back-history.png', mimeType: 'image/png', buffer: Buffer.from(photoBytes, 'base64')});
        await page.evaluate(() => document.addEventListener('submit', event => event.preventDefault(), {once: true}));
        await page.locator('[data-chat-send]').click();
        check(await page.locator('.chat-composer').getAttribute('aria-busy') === null, 'Canceled real submission left composer locked');
        check(await page.locator('textarea[name="body"]').inputValue() === 'Back navigation fixture', 'Canceled real submission cleared draft');
        await Promise.all([page.waitForNavigation({waitUntil: 'load'}), page.locator('[data-chat-send]').click()]);
        await page.locator('article[data-message-id]').filter({hasText: 'Back navigation fixture'}).waitFor();
        await page.goBack({waitUntil: 'domcontentloaded'});
        check(new URL(page.url()).pathname === '/account/messages', 'Sent message created an extra conversation history entry');
        await page.goForward({waitUntil: 'domcontentloaded'});
        await page.locator('textarea[name="body"][data-character-count-ready="true"]').waitFor();
        check(await page.locator('textarea[name="body"]').inputValue() === '', 'Sent message restored into composer');
        check(await page.locator('input[name="photo"]').evaluate(input => input.files.length) === 0, 'Sent photo restored into composer');
        check(!(await page.locator('[data-chat-selected-file]').isVisible()), 'Sent attachment preview restored');
        await page.locator('textarea[name="body"]').fill('Invalid upload draft');
        await page.locator('input[name="photo"]').setInputFiles({name: 'invalid.png', mimeType: 'image/png', buffer: Buffer.from('not a photo')});
        await page.locator('[data-chat-send]').click();
        await page.locator('[data-chat-submission-status]').waitFor({state: 'visible'});
        check(new URL(page.url()).pathname === new URL(host + conversation).pathname, 'Invalid photo navigated away from conversation');
        check(await page.locator('textarea[name="body"]').inputValue() === 'Invalid upload draft', 'Invalid upload lost draft');
        await page.locator('[data-chat-clear-file]').click();
        await page.locator('textarea[name="body"]').fill('');
        console.log('PASS: real canceled send, confirmed message/photo history replacement and inline failed upload');
        
        // Synthetic submit events exercise the real composer lock without
        // posting messages or mutating the submission receipt.
        const recoveryContext = await browser.newContext({ viewport: { width: 390, height: 844 }, storageState: await page.context().storageState(), serviceWorkers: 'block' });
        try {
            const recovery = await recoveryContext.newPage();
            await recovery.clock.install();
            await visit(recovery, conversation);
            const composer = recovery.locator('.chat-composer');
            const draft = composer.locator('textarea[name="body"]');
            const token = composer.locator('input[name="submission"]');
            const originalToken = await token.inputValue();
            await draft.fill('Unsent recovery fixture');
            await composer.evaluate(form => {
                document.addEventListener('submit', event => event.preventDefault(), { once: true });
                form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            });
            await recovery.clock.runFor(100);
            check(await composer.getAttribute('aria-busy') === null, 'Canceled submission left composer locked');
            const accepted = await composer.evaluate(form => {
                const first = form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                const duplicate = form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                return first && !duplicate;
            });
            check(accepted && await composer.getAttribute('aria-busy') === 'true', 'In-flight duplicate submission not prevented');
            await recovery.clock.fastForward(31000);
            await composer.locator('[data-chat-submission-status]').filter({ hasText: 'Sending could not be confirmed' }).waitFor({ state: 'visible' });
            check(await composer.getAttribute('aria-busy') === null, 'Stalled submission left composer locked');
            check(await draft.inputValue() === 'Unsent recovery fixture' && await token.inputValue() === originalToken, 'Recovery lost draft or changed deduplication token');
            check(await composer.evaluate(form => form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))), 'Deliberate retry remained locked');
            await recovery.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
            check(await composer.getAttribute('aria-busy') === null, 'History restoration left composer locked');
            check(await draft.inputValue() === 'Unsent recovery fixture' && await token.inputValue() === originalToken, 'History restoration modified draft or token');
            const file = composer.locator('input[name="photo"]');
            await file.setInputFiles({name: 'unsent-recovery.png', mimeType: 'image/png', buffer: Buffer.from(photoBytes, 'base64')});
            let attempts = 0;
            await recovery.route(url => url.pathname === new URL(host + conversation).pathname, route => {
                if (route.request().method() !== 'POST') return route.continue();
                attempts++;
                return route.fulfill({status: 422, contentType: 'application/json', body: JSON.stringify({
                    errors: { submission: ['Check the conversation before sending again.'] },
                    submission: 'replacement-token-from-server',
                })});
            });
            await composer.locator('[data-chat-send]').click();
            await composer.locator('[data-chat-submission-status]').filter({hasText: 'Check the conversation before sending again.'}).waitFor();
            check(await draft.inputValue() === 'Unsent recovery fixture', 'Token renewal lost the draft');
            check(await token.inputValue() === 'replacement-token-from-server', 'The renewed token was not installed');
            check(await file.evaluate(input => input.files[0]?.name) === 'unsent-recovery.png', 'Token renewal lost the selected file');
            check(attempts === 1, 'Expired submission was automatically replayed');
        } finally {
            await recoveryContext.close();
        }
        console.log('PASS: canceled and stalled message submission recovery with unchanged signed token and draft');




        await visit(page, '/account/followed-discussions');
        await page.getByRole('link', { name: 'Community garden neighbours', exact: true }).click();
        await page.locator('#reply-composer textarea').fill('Draft preserved while choosing a comment.');
        const threadPath = new URL(page.url()).pathname;
        const firstReply = page.locator('[data-reply-to]').first();
        const parentId = await firstReply.getAttribute('data-reply-to');
        await firstReply.click();
        check(new URL(page.url()).pathname === threadPath, 'Reply selection changed thread');
        check(await page.locator('#reply-composer input[name="parent_reply_id"]').inputValue() === parentId, 'Parent reply selection missing');
        check(await page.locator('#reply-composer textarea').inputValue() === 'Draft preserved while choosing a comment.', 'Reply selection discarded draft');
        check(await page.locator('[data-reply-selection]').isVisible(), 'Selected parent preview hidden');
        await page.locator('[data-reply-cancel]').click();
        check(await page.locator('#reply-composer input[name="parent_reply_id"]').inputValue() === '', 'Cancel retained parent');
        check(!(await page.locator('[data-reply-selection]').isVisible()), 'Cancelled preview still visible');
        check(await page.locator('#reply-composer textarea').inputValue() === 'Draft preserved while choosing a comment.', 'Cancel discarded draft');
        console.log('PASS: mobile comment reply selection and cancellation preserve draft');

        await visit(page, '/events/new');
        check(new URL(page.url()).pathname === '/community/new', 'Legacy event link did not use the discussion composer');
        await page.locator('input[name="title"]').fill('Recurring browser QA event');
        check(await page.locator('.section-links a').count() === 0, 'Redundant event shortcuts');
        await page.locator('#event-schedule-heading').scrollIntoViewIfNeeded();
        check(await page.locator('input[name="title"]').inputValue() === 'Recurring browser QA event', 'Event shortcut lost draft');
        await page.locator('select[name="category"]').selectOption({ index: 1 });
        await page.locator('select[name="location_id"]').selectOption({ label: 'Brandon' });
        await page.locator('input[name="venue"]').fill('QA community hall');
        await page.locator('input[name="organizer"]').fill('QA organizers');
        const date = new Date(Date.now() + 7 * 86400000).toISOString().slice(0, 10);
        await page.locator('input[name="starts_at"]').fill(date + 'T10:00');
        await page.locator('input[name="ends_at"]').fill(date + 'T11:00');
        check(await page.locator('select[name="occurrences"]').isDisabled(), 'One-time event should not require an occurrence count');
        await page.locator('select[name="repeat"]').evaluate(el => {
            el.value = 'weekly';
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        });
        check(await page.locator('select[name="occurrences"]').isEnabled(), 'Restored weekly event retained disabled occurrence count');
        await page.locator('select[name="repeat"]').evaluate(el => {
            el.value = 'none';
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        });
        check(await page.locator('select[name="occurrences"]').isDisabled(), 'Restored one-time event retained enabled occurrence count');
        await page.locator('select[name="repeat"]').selectOption('weekly');
        check(await page.locator('select[name="occurrences"]').isEnabled(), 'Repeating event count should be enabled');
        await page.locator('select[name="occurrences"]').selectOption('2');
        await page.locator('textarea[name="body"]').fill('A disposable recurring event for browser verification.');
        const [eventResponse] = await Promise.all([
            page.waitForResponse(response => response.request().method() === 'POST' && new URL(response.url()).pathname === '/events'),
            page.getByRole('button', { name: 'Submit event', exact: true }).click(),
        ]);
        check(eventResponse.status() === 302, 'Event submission HTTP ' + eventResponse.status() + ' (' + eventResponse.url() + ', service worker: ' + eventResponse.fromServiceWorker() + '), body: ' + (await eventResponse.text().catch(() => '')).slice(0, 300));
        await page.waitForLoadState('load');
        check(new URL(page.url()).pathname === '/account/events', 'Event submission did not redirect to account events: ' + (await page.locator('body').innerText()).slice(0, 2500));
        check(await page.getByRole('heading', { name: 'Recurring browser QA event', exact: true }).count() === 2, 'Expected two event submissions');
        const events = page.locator('article').filter({ has: page.getByRole('heading', { name: 'Recurring browser QA event', exact: true }) });
        await events.first().getByRole('link', { name: 'Reuse event details' }).click();
        check(await page.locator('input[name="title"]').inputValue() === 'Recurring browser QA event', 'Reused title missing');
        check(await page.locator('input[name="starts_at"]').inputValue() === '', 'Reused event copied dates');
        await visit(page, '/account/events');
        await page.locator('details').filter({ has: page.locator('#event-batch-edit') }).locator('summary').click();
        for (const input of await events.locator('input[form="event-batch-edit"][name="events[]"]').all()) await input.check();
        const batchValue = page.locator('[data-event-batch-value]');
        const batchLabel = page.locator('label').filter({ has: batchValue });
        await page.locator('#event-batch-edit select[name="field"]').evaluate(el => {
            el.value = 'event_url';
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        });
        check(await batchValue.evaluate(input => input.type === 'url' && !input.required && input.maxLength === 1024), 'Restored batch URL rules are stale');
        await page.locator('#event-batch-edit select[name="field"]').selectOption('title');
        await page.locator('#event-batch-edit select[name="field"]').selectOption('event_url');
        await batchLabel.locator('.required-marker').waitFor({ state: 'detached' });
        check(await page.locator('[data-event-batch-value]').getAttribute('type') === 'url', 'Event URL uses URL input');
        check(await page.locator('[data-event-batch-value]').evaluate(input => !input.required && input.maxLength === 1024), 'Event URL may be cleared');
        await page.locator('#event-batch-edit select[name="field"]').selectOption('title');
        check(await page.locator('[data-event-batch-value]').evaluate(input => input.required && input.maxLength === 140), 'Title validation is field-specific');
        await batchLabel.locator('.required-marker').waitFor({ state: 'visible' });
        await batchValue.evaluate(input => input.reportValidity());
        check(await batchValue.getAttribute('aria-invalid') === 'true', 'Invalid required field has accessible error state');
        await batchValue.fill('Valid title');
        check(await batchValue.getAttribute('aria-invalid') === null, 'Corrected native validation clears error state');
        await batchValue.fill('');
        await page.locator('#event-batch-edit select[name="field"]').selectOption('venue');
        check(await page.locator('[data-event-batch-value]').evaluate(input => input.required && input.maxLength === 180), 'Venue validation is field-specific');
        await page.locator('#event-batch-edit input[name="value"]').fill('Revised QA hall');
        await page.locator('#event-batch-edit input[name="confirm_update"]').check();
        await submit(page, page.locator('#event-batch-edit').getByRole('button', { name: 'Update selected events' }), '/account/events');
        await events.getByText('Revised QA hall', { exact: true }).nth(1).waitFor();
        await page.locator('details').filter({ has: page.locator('#event-batch-shift') }).locator('summary').click();
        for (const input of await events.locator('input[form="event-batch-shift"][name="events[]"]').all()) await input.check();
        await page.locator('#event-batch-shift input[name="days"]').fill('1');
        await page.locator('#event-batch-shift input[name="confirm_shift"]').check();
        await submit(page, page.locator('#event-batch-shift').getByRole('button', { name: 'Reschedule selected events' }), '/account/events');
        await page.getByText('2 selected events rescheduled for review.', { exact: true }).waitFor();
        await page.locator('details').filter({ has: page.locator('#event-batch-cancel') }).locator('summary').click();
        for (const input of await events.locator('input[form="event-batch-cancel"][name="events[]"]').all()) await input.check();
        await page.locator('#event-batch-cancel input[name="confirm_cancel"]').check();
        await submit(page, page.locator('#event-batch-cancel').getByRole('button', { name: 'Cancel selected events' }), '/account/events');
        await events.locator('[data-status="withdrawn"]').nth(1).waitFor();
        check(await events.locator('[data-status="withdrawn"]').count() === 2, 'Expected both selected submissions withdrawn');
        console.log('PASS: recurring event form, reuse and selected withdrawal');
        await visit(page, '/account/data-export');
        check(await page.locator('select[name="section"] option[value="conversation-metadata"]').count() === 1, 'Conversation metadata export missing');

        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            for (const [name, path] of [['searches', '/account/job-searches'], ['market-searches', '/account/marketplace-searches'], ['export', '/account/data-export'], ['notifications', '/account/notifications'], ['privacy', '/account/privacy-requests'], ['events', '/account/events'], ['chat', conversation]]) {
                await visit(page, path);
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), name + ' overflows at ' + width);
                await page.screenshot({ path: 'test-results/staged-' + name + '-' + width + '.png', fullPage: true });
            }
        }
        await visit(admin, '/admin/readiness');
        await admin.getByRole('heading', { name: 'Staged feature inventory' }).waitFor();
        check(await admin.getByText('Configuration mismatch', { exact: true }).count() === 0, 'Staged schema mismatch');
        await visit(admin, '/admin/news');
        console.log('PASS: responsive staged views and admin readiness');

        // Isolate the intercepted synthetic response from other workflows and service workers.
        const pollContext = await browser.newContext({ viewport: { width: 390, height: 844 }, storageState: await page.context().storageState(), serviceWorkers: 'block' });
        const pollPage = await pollContext.newPage();
        try {
            // Inject one controlled polling response, without writing synthetic messages to the database.
            // The server's real archive-version/participant checks are covered by ExtendedMessagingTest.
            await pollPage.clock.install({ time: new Date() });
            await visit(pollPage, conversation + '?browse=elkhorn');
            await pollPage.locator('textarea[name="body"][data-character-count-ready="true"]').waitFor({ state: 'visible' });
            await pollPage.locator('textarea[name="body"]').fill('Draft retained during refresh');
            const panel = pollPage.locator('[data-chat-sync]');
            const nextMessageId = Number(await panel.getAttribute('data-chat-cursor')) + 1;
            const syncPath = conversation + '/sync';
            // Hold the first request indefinitely at the network boundary.
            // Advance the browser clock, not wall time; verify the actual
            // AbortController releases the pending state for another refresh.
            let releaseStall;
            const stalled = route => new Promise(resolve => {
                releaseStall = resolve;
            }).then(() => route.abort().catch(() => {}));
            const isSync = url => url.pathname === syncPath;
            await pollPage.route(isSync, stalled);
            try {
                const firstSync = pollPage.waitForRequest(request => isSync(new URL(request.url())));
                await pollPage.clock.fastForward(15000);
                await firstSync;
                await pollPage.clock.fastForward(16000);
                await panel.getByText('Could not refresh messages. Retrying automatically.', { exact: true }).waitFor();
                check(await pollPage.locator('textarea[name="body"]').inputValue() === 'Draft retained during refresh', 'Timed-out refresh discarded draft');
            } finally {
                releaseStall?.();
                await pollPage.unroute(isSync, stalled);
            }
            let injected = false;
            const fakePoll = async route => {
                if (injected) return route.abort();
                injected = true;
                const response = await route.fetch();
                const payload = await response.json();
                payload.archive = null;
                payload.messages = [{ id: nextMessageId, own: false, sender: 'Browser QA sender', body: 'Controlled polling fixture',
                    created_at: '2026-12-02T12:00:00Z', time_label: 'Just now', has_attachment: true, has_document: false }];
                await route.fulfill({ response, json: payload });
            };
            await pollPage.route(url => url.pathname === syncPath, fakePoll);
            await pollPage.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
            await pollPage.clock.runFor(100);
            check(!injected, 'Visibility change bypassed the chat retry deadline');
            await pollPage.clock.fastForward(30000);
            const received = pollPage.locator('article[data-message-id="' + nextMessageId + '"]');
            await received.getByText('Controlled polling fixture', { exact: true }).waitFor({ state: 'attached' });
            check(injected, 'Chat polling response was not exercised');
            check(await pollPage.locator('textarea[name="body"]').inputValue() === 'Draft retained during refresh', 'Polling discarded unsent draft');
            await pollPage.locator('.chat-actions summary').click();
            check(await pollPage.getByRole('button', { name: 'Archive and mark read', exact: true }).isDisabled(), 'Archive remained available with an unacknowledged new message');
            check(await pollPage.locator('[data-chat-archive-note]').textContent() === 'Review the latest messages before changing archive status.', 'Archive explanation missing');
            const photoLink = received.getByRole('link', { name: 'View photo attachment' });
            check(await photoLink.count() === 1, 'Polled photo link missing');
            const photoPath = conversation + '/attachments/' + nextMessageId;
            check(await photoLink.getAttribute('href') === photoPath + '?inline=1', 'Polled photo inline link missing');
            await pollPage.route(url => url.pathname === photoPath, route => route.fulfill({ status: 200, contentType: 'image/png', body: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=', 'base64') }));
            await pollPage.locator('.chat-actions summary').click();
            await photoLink.click();
            const lightbox = pollPage.locator('[data-chat-photo-dialog]');
            check(await lightbox.evaluate(el => el.open), 'Polled photo did not open lightbox');
            await lightbox.locator('[data-chat-photo-preview]').waitFor({state: 'visible'});
            for (const size of [{width: 390, height: 844}, {width: 320, height: 360}, {width: 1440, height: 900}]) {
                await pollPage.setViewportSize(size);
                check(await lightbox.evaluate(el => {
                    const r = el.getBoundingClientRect();
                    return Math.abs(r.x + r.width / 2 - innerWidth / 2) < 3 &&
                        Math.abs(r.y + r.height / 2 - innerHeight / 2) < 3 &&
                        r.left >= 0 && r.top >= 0 && r.right <= innerWidth + 1 && r.bottom <= innerHeight + 1;
                }), 'Chat photo viewer not centered within viewport ' + JSON.stringify(size));
            }
            await pollPage.setViewportSize({width: 390, height: 844});
            check(new URL(await lightbox.locator('[data-chat-photo-preview]').getAttribute('src')).searchParams.get('inline') === '1', 'Lightbox did not load original');
            check(new URL(await lightbox.locator('[data-chat-photo-download]').getAttribute('href')).search === '', 'Download should retain attachment disposition');
            await lightbox.getByRole('button', { name: 'Close photo' }).click();
            check(!(await lightbox.evaluate(el => el.open)), 'Photo lightbox did not close');
            check(await photoLink.evaluate(el => el === document.activeElement), 'Photo focus not restored');
            if (await panel.getAttribute('data-chat-reportable') === '1') {
                check((await received.getByRole('link', { name: 'Report photo', exact: true }).getAttribute('href')) === '/account/report/message-photo/' + nextMessageId + '?browse=elkhorn', 'Polled report link lost browsing scope');
            }
            await pollPage.unroute(url => url.pathname === syncPath, fakePoll);
            console.log('PASS: live chat refresh retains draft and blocks stale archive actions');
        } finally {
            await pollContext.close();
        }
    } catch (error) {
        await page.screenshot({ path: 'test-results/staged-qa-failure.png', fullPage: true }).catch(() => {});
        throw error;
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
