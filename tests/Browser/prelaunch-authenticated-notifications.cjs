const { chromium } = require('playwright');
const fs = require('node:fs');

(async () => {
    const browser = await chromium.launch({ headless: true });
    // Network interception tests must bypass service workers. The separate
    // prelaunch-navigation suite still exercises real service-worker behavior.
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, serviceWorkers: 'block' });
    const host = 'http://canadamb.localhost:8000';
    const check = (condition, message) => { if (!condition) throw new Error(message); };
    try {
        fs.mkdirSync('test-results', { recursive: true });
        // Normal central sign-in against a disposable local SQLite account.
        // No test authentication endpoints are shipped to production.
        await page.goto(host + '/login');
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            const remember = page.getByRole('checkbox', { name: 'Keep me signed in' });
            check(await remember.isChecked(), 'Remember preference must remain checked by default');
            const aligned = await remember.evaluate(input => {
                const a = input.getBoundingClientRect();
                const b = input.closest('label').querySelector('span').getBoundingClientRect();
                return b.left - a.right >= 0 && b.left - a.right <= 12
                    && Math.abs((a.top + a.height / 2) - (b.top + b.height / 2)) <= 4;
            });
            check(aligned, 'Remember checkbox is visually separated from its label at width ' + width);
            await page.getByText('Keep me signed in', { exact: true }).click();
            check(!(await remember.isChecked()), 'Clicking remember label must toggle checkbox off');
            await page.getByText('Keep me signed in', { exact: true }).click();
            check(await remember.isChecked(), 'Clicking remember label must toggle checkbox on');
        }
        await page.locator('label .required-marker').first().waitFor({ state: 'visible' });
        check(await page.locator('label .required-marker').count() >= 2, 'Required login fields not marked');
        await page.getByRole('button', { name: 'Sign in' }).click();
        check(await page.locator('input[name="email"]').getAttribute('aria-invalid') === 'true', 'Missing email not visibly marked invalid');
        const emailError = await page.locator('input[name="email"]').getAttribute('aria-describedby');
        const nativeErrorId = emailError?.split(/\s+/).find(id => id.startsWith('native-validation-error-'));
        check(Boolean(nativeErrorId), 'Missing email error not associated with input');
        check(await page.locator('#' + nativeErrorId).isVisible(), 'Native email error not visible');
        await page.getByLabel('Email').fill('browser-notifications@example.test');
        check(await page.locator('#' + nativeErrorId).count() === 0, 'Corrected email retained native error');
        check(await page.locator('input[name="email"]').getAttribute('aria-invalid') === null, 'Corrected email retained invalid state');
        const loginPassword = page.locator('input[name="password"]');
        check(await loginPassword.evaluate(input => [...input.labels].some(label => label.textContent.trim().startsWith('Password'))), 'Password field lacks its associated label');
        check(await page.getByRole('button', { name: 'Show password', exact: true }).isVisible(), 'Password reveal action lacks accessible name');
        await loginPassword.fill('incorrect-browser-password');
        await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'Sign in' }).click()]);
        check(new URL(page.url()).pathname === '/login', 'Incorrect credentials left the sign-in form');
        check(await page.locator('.notice-error').isVisible(), 'Incorrect credentials did not show a sign-in error');
        check(await loginPassword.inputValue() === '', 'The rejected password remained in the form');
        await loginPassword.fill('browser-qa-password-only');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await page.waitForURL(url => !url.pathname.startsWith('/login'));
        const rememberCookie = (await page.context().cookies(host)).find(cookie => cookie.name.startsWith('remember_web_'));
        check(rememberCookie && rememberCookie.httpOnly && rememberCookie.sameSite === 'Lax'
            && rememberCookie.expires > Date.now() / 1000 + 29 * 86400
            && rememberCookie.expires < Date.now() / 1000 + 31 * 86400, 'Default persistent login cookie missing or incorrectly scoped');
        await page.context().clearCookies();
        await page.context().addCookies([rememberCookie]);
        await page.goto(host + '/account/profile');
        check(new URL(page.url()).pathname === '/account/profile', 'Remembered login failed after session cookie loss');
        console.log('PASS: persistent login restores a fresh session with a host-only 30-day remember cookie');

        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(host + '/account/notifications');
            check(await page.getByRole('heading', { name: 'Notifications', exact: true }).isVisible(),
                'Signed-in notifications hub missing: ' + width);
            check(await page.locator('.notification-feed-item.is-unread').count() === 1,
                'Unread notification count incorrect: ' + width);
            check(await page.locator('.activity-overview').count() === 0, 'Old notification summary cards remain');
            check(await page.locator('.notification-source-filter, .notification-page-read').count() === 0, 'Redundant notification filters or bulk read remain');
            check(await page.locator('.notification-settings > summary').count() === 0 || await page.locator('.notification-settings > summary.compact-icon').count() === 1, 'Settings should be an icon');
            check(await page.locator('.activity-panel .item-row').filter({ hasText: 'Community garden neighbours' }).count() > 0,
                'Recent approved discussion reply missing: ' + width);
            check(!(await page.getByText('Private unpublished reply that browser QA must never show.').count()),
                'Private pending content leaked to notification hub');
            const notificationOverflow = () => page.evaluate(() => {
                if (document.documentElement.scrollWidth <= innerWidth) return [];
                return [...document.querySelectorAll('main *')].filter(el => {
                    const rect = el.getBoundingClientRect();
                    return rect.width > 0 && rect.right > innerWidth + 1;
                }).slice(0, 10).map(el => ({ tag: el.tagName, class: typeof el.className === 'string' ? el.className : '', right: Math.round(el.getBoundingClientRect().right) }));
            });
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                'Authenticated notifications hub overflows at ' + width + ' ' + JSON.stringify(await notificationOverflow()));
            const preferences = page.locator('.notification-settings');
            if (await preferences.count()) {
                await preferences.locator(':scope > summary').click();
                check(await preferences.evaluate(el => el.open), 'Notification preferences did not expand');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    'Expanded notification preferences overflow at ' + width + ' ' + JSON.stringify(await notificationOverflow()));
                await preferences.locator(':scope > summary').click();
            }
            if (width === 390 || width === 1440) {
                await page.screenshot({
                    path: 'test-results/auth-notifications-hub-' + width + '.png',
                    fullPage: true, animations: 'disabled'
                });
            }

            await page.goto(host + '/account/community-notifications');
            check(await page.getByRole('heading', { name: 'Discussion notifications' }).isVisible(),
                'Full discussion notifications page missing at ' + width);
            check(await page.locator('.discussion-notification-row').count() === 2,
                'Pending replies visible or approved replies missing at ' + width);
            check(await page.locator('.discussion-notification-row.is-unread').count() === 1,
                'Read/unread notification styling incorrect at ' + width);
            check(await page.locator('form[action="/account/community-notifications/read-all"]').count() === 0,
                'Bulk read control still visible at ' + width);
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                'Full discussion notifications overflow at ' + width);
            if (width === 390 || width === 1440) {
                await page.screenshot({
                    path: 'test-results/auth-discussion-notifications-' + width + '.png',
                    fullPage: true, animations: 'disabled'
                });
            }

            await page.goto(host + '/account/community-notifications?view=unread');
            check(await page.locator('.discussion-notification-row').count() === 1,
                'Unread-only filter did not remove read notifications at ' + width);
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                'Unread notifications overflow at ' + width);

            await page.goto(host + '/account/followed-discussions');
            check(await page.getByRole('heading', { name: 'Following discussions' }).isVisible(),
                'Following discussions page missing at ' + width);
            check(await page.getByRole('link', { name: 'Community garden neighbours' }).isVisible(),
                'Followed approved thread missing at ' + width);
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                'Following discussions overflow at ' + width);
            if (width === 390 || width === 1440) {
                await page.screenshot({
                    path: 'test-results/auth-followed-discussions-' + width + '.png',
                    fullPage: true, animations: 'disabled'
                });
            }
        }

        await page.setViewportSize({ width: 390, height: 900 });
        await page.goto(host + '/account/community-notifications?view=read');
        check(await page.locator('.discussion-notification-row').count() === 1, 'Read history did not isolate read notification');
        await page.getByText('Manage selected notifications', { exact: true }).click();
        const notificationSelection = page.locator('#notification-selection');
        const selectedNotice = page.locator('input[form="notification-selection"][name="notifications[]"]').first();
        await selectedNotice.check();
        await notificationSelection.locator('select[name="action"]').selectOption('unread');
        const confirmation = notificationSelection.locator('input[type="checkbox"][required]');
        if (await confirmation.count()) await confirmation.check();
        await notificationSelection.locator('button[type="submit"], button:not([type])').click();
        await page.goto(host + '/account/community-notifications?view=unread');
        check(await page.locator('.discussion-notification-row.is-unread').count() === 2, 'Selected read notification did not become unread');
        console.log('PASS: selected read history action through mobile browser');

        // Opening a notification is an explicit POST, not a mutation caused
        // by a prefetch or a GET to a public reply permalink.
        await page.goto(host + '/account/notifications?view=unread');
        const notice = page.locator('.notification-feed-item.is-unread').first();
        const noticeTitle = await notice.locator('.notification-feed-copy strong').innerText();
        await notice.locator('.notification-feed-row').click();
        await page.waitForURL(url => url.origin === host && /^\/community\/\d+$/.test(url.pathname) && url.hash.startsWith('#reply-'));
        check(await page.getByRole('heading', { name: noticeTitle, exact: true }).isVisible(), 'Notification did not open its approved discussion on Manitoba');
        const mirroredPath = new URL(page.url()).pathname;
        const local = await browser.newPage();
        const localResponse = await local.goto('http://brandonmb.localhost:8000' + mirroredPath);
        check(localResponse?.ok() && new URL(local.url()).hostname === 'brandonmb.localhost', 'Local discussion redirected away');
        check(await local.getByRole('heading', { name: noticeTitle, exact: true }).isVisible(), 'Mirrored local discussion missing');
        await local.close();
        await page.goto(host + '/account/community-notifications?view=unread');
        check(await page.locator('.discussion-notification-row.is-unread').count() === 1, 'Opening notification did not acknowledge exactly one');
        await page.goto(host + '/account/community-notifications?view=read');
        await page.getByRole('button', { name: 'Mark unread', exact: true }).click();
        await page.goto(host + '/account/community-notifications?view=unread');
        check(await page.locator('.discussion-notification-row.is-unread').count() === 2, 'Read-state restore failed');
        console.log('PASS: notification opens on current portal, mirrored discussion renders on both domains, one notification acknowledged');

        await page.goto(host + '/account/followed-discussions');
        const followingForm = page.locator('form[action="/account/followed-discussions"]');
        await followingForm.locator('xpath=..').locator(':scope > summary').click();
        await followingForm.locator('input[name="q"]').fill('garden');
        await followingForm.getByRole('button', { name: 'Search followed discussions' }).click();
        await page.waitForURL(url => url.pathname === '/account/followed-discussions' && url.searchParams.get('q') === 'garden');
        check(await page.getByRole('link', { name: 'Community garden neighbours' }).isVisible(), 'Follow search lost matching discussion');
        check(await followingForm.locator('xpath=..').evaluate(el => !el.open), 'Applied follow search should remain collapsed');
        await followingForm.locator('xpath=..').locator(':scope > summary').click();
        check(await page.locator('.saved-navigation [aria-current="page"]').count() === 1, 'Following navigation current state missing');
        await followingForm.locator('input[name="q"]').fill('zzmissingfollow');
        await followingForm.getByRole('button', { name: 'Search followed discussions' }).click();
        await page.getByRole('heading', { name: 'No followed discussions match these filters' }).waitFor();
        await page.getByRole('link', { name: 'View all followed discussions', exact: true }).click();
        check(await followingForm.locator('xpath=..').evaluate(el => !el.open), 'Cleared following search should be collapsed');
        console.log('PASS: followed discussion search and empty state');

        // Cross-section search uses real GET navigation and preserves the
        // location despite Jobs using a community name rather than a slug.
        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(host + '/marketplace?q=community%20garden&location=brandon');
            const nav = page.getByRole('navigation', { name: 'Search other sections' });
            check(await nav.isVisible(), 'Search navigation missing at ' + width);
            check(await nav.locator('[aria-current="page"]').innerText() === 'Marketplace',
                'Marketplace search tab not active');
            const jobs = nav.getByRole('link', { name: 'Jobs', exact: true });
            const jobUrl = new URL(await jobs.getAttribute('href'), host);
            check(jobUrl.searchParams.get('q') === 'community garden' &&
                jobUrl.searchParams.get('location') === 'Brandon',
                'Search keyword or community lost when switching to Jobs');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                'Search results navigation overflows at ' + width);
            await jobs.click();
            await page.waitForURL(url => url.pathname === '/jobs');
            check(await nav.locator('[aria-current="page"]').innerText() === 'Jobs',
                'Jobs search tab not active');
            const discussionUrl = new URL(await nav.getByRole('link', { name: 'Discussions', exact: true }).getAttribute('href'), host);
            check(discussionUrl.searchParams.get('q') === 'community garden' &&
                discussionUrl.searchParams.get('location') === 'brandon',
                'Jobs-to-discussions search lost the original community slug');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                'Jobs search results navigation overflows at ' + width);
        }
        await page.goto(host + '/marketplace');
        check(await page.getByRole('navigation', { name: 'Search other sections' }).count() === 0,
            'Search navigation should not appear on category discovery');
        console.log('PASS: cross-section search query and community retention at five widths');
        const missing = 'zzcanadambnoresults2026zz';
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            for (const [section, location, emptyTitle] of [
                ['marketplace', 'brandon', 'No listings match your search'],
                ['businesses', 'brandon', 'No matching businesses.'],
                ['community', 'brandon', 'No discussions match these filters'],
                ['jobs', 'Brandon', 'No active jobs match these filters.'],
            ]) {
                await page.goto(host + '/' + section + '?' + new URLSearchParams({ q: missing, location }));
                check(await page.getByRole('heading', { name: emptyTitle, exact: true }).isVisible(),
                    'Missing useful empty search state: ' + section + ' at ' + width);
                const clear = new URL(await page.getByRole('link', { name: 'Clear search filters', exact: true }).getAttribute('href'), host);
                const wide = new URL(await page.getByRole('link', { name: 'Search all Manitoba', exact: true }).getAttribute('href'), host);
                check(clear.searchParams.get('location') === location && !clear.searchParams.has('q'),
                    'Reset lost community or retained query: ' + section);
                if (section === 'businesses' || section === 'jobs') {
                    const sidebar = page.locator('.browse-sidebar');
                    check(!(await sidebar.evaluate(el => el.open)), 'Search should start collapsed: ' + section);
                    await sidebar.locator(':scope > summary').click();
                    const reset = sidebar.getByRole('link', { name: 'Reset filters', exact: true });
                    check(await reset.isVisible(), 'Sidebar reset missing: ' + section);
                    check(new URL(await reset.getAttribute('href'), host).href === clear.href, 'Sidebar reset differs from empty-state recovery: ' + section);
                    await reset.click();
                    await page.waitForURL(url => url.pathname === '/' + section && !url.searchParams.has('q'));
                    check(new URL(page.url()).searchParams.get('location') === location, 'Sidebar reset lost community: ' + section);
                    check(await reset.count() === 0, 'Location-only search should not offer a no-op reset: ' + section);
                }
                check(wide.searchParams.get('location') === '' && wide.searchParams.get('q') === missing,
                    'Broader search lost query or retained location: ' + section);
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    'Empty search page overflows: ' + section + ' at ' + width);
            }
        }
        console.log('PASS: four scoped empty-result recovery paths on mobile and desktop');
        await page.setViewportSize({ width: 1440, height: 900 });
        for (const [section, location] of [
            ['', 'brandon'], ['marketplace', 'brandon'], ['businesses', 'brandon'],
            ['community', 'brandon'], ['jobs', 'Brandon'], ['news', 'brandon'],
            ['events', 'brandon'], ['business-updates', 'brandon'], ['real-estate', 'brandon'],
        ]) {
            await page.goto(host + '/' + section + '?' + new URLSearchParams({ location }));
            const nav = page.getByRole('navigation', { name: 'Primary navigation' });
            const home = new URL(await nav.getByRole('link', { name: 'Home', exact: true }).getAttribute('href'), host);
            const market = new URL(await nav.getByRole('link', { name: 'Marketplace', exact: true }).getAttribute('href'), host);
            check(home.searchParams.get('location') === 'brandon' &&
                market.searchParams.get('location') === 'brandon',
                'Primary navigation lost browsing location on ' + section);
            const mobile = page.locator('.mobile-tab-bar a').first();
            check(new URL(await mobile.getAttribute('href'), host).searchParams.get('location') === 'brandon',
                'Mobile navigation lost community on ' + section);
        }
        await page.goto(host + '/');
        check(!(new URL(await page.getByRole('navigation', { name: 'Primary navigation' }).getByRole('link', { name: 'Marketplace', exact: true }).getAttribute('href'), host)).searchParams.has('location'),
            'All Manitoba browsing unexpectedly retained a location');
        console.log('PASS: explicit community scope survives nine public browse sections and clears at provincial home');
        await page.goto(host + '/community?q=NEIGHBOURS%20garden');
        check(await page.getByRole('link', { name: 'Community garden neighbours', exact: true }).isVisible(),
            'Reversed, mixed-case discussion keywords did not match');
        await page.goto(host + '/community?q=garden%20zzcanadambnoresults2026zz');
        check(await page.getByRole('link', { name: 'Community garden neighbours', exact: true }).count() === 0,
            'Discussion search should require all words');
        console.log('PASS: discussion keywords are case insensitive, unordered and conjunctive');
        for (const width of [1024, 1200, 1280, 1440, 1920]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(host + '/?location=brandon');
            const primary = page.getByRole('navigation', { name: 'Primary navigation' });
            const businesses = primary.locator('summary').filter({ hasText: 'Businesses' });
            const discussions = primary.locator('summary').filter({ hasText: 'Discussions' });
            const account = page.locator('.header-account-menu > summary');
            const search = page.locator('.masthead > .header-search');
            check(await search.isVisible(), 'Desktop quick search unavailable at ' + width);
            check(await page.locator('.header-post').isVisible(), 'Post listing action unavailable at ' + width);
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                'Desktop header overflows at ' + width);
            await businesses.click();
            const directory = primary.getByRole('link', { name: 'Directory', exact: true });
            check(await directory.isVisible(), 'Directory submenu missing at ' + width);
            check(await directory.evaluate(el => {
                const r = el.getBoundingClientRect();
                const hit = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);
                return r.left >= 0 && r.right <= innerWidth && el.contains(hit);
            }), 'Directory submenu clipped or covered at ' + width);
            await discussions.click();
            check(!(await businesses.locator('..').evaluate(el => el.open)),
                'Business dropdown remained open when switching groups at ' + width);
            check(await primary.getByRole('link', { name: 'Events calendar', exact: true }).isVisible(),
                'Events dropdown unavailable at ' + width);
            await page.keyboard.press('Escape');
            check(!(await discussions.locator('..').evaluate(el => el.open)),
                'Escape did not dismiss discussions menu at ' + width);
            check(await discussions.evaluate(el => document.activeElement === el),
                'Escape did not restore summary focus at ' + width);
            await account.click();
            check(await page.locator('.header-account-dropdown').isVisible(),
                'Account menu unavailable at ' + width);
            const profile = page.locator('.header-account-dropdown').getByRole('link', { name: 'My profile' });
            check(await profile.evaluate(el => {
                const r = el.getBoundingClientRect();
                return r.left >= 0 && r.right <= innerWidth &&
                    el.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2));
            }), 'Account menu clipped or covered by navigation at ' + width);
            await page.keyboard.press('Escape');
            check(!(await account.locator('..').evaluate(el => el.open)), 'Account menu did not close');
            if (width === 1024 || width === 1440) {
                await page.screenshot({ path: 'test-results/desktop-header-' + width + '.png', animations: 'disabled' });
            }
        }
        console.log('PASS: desktop header and unclipped exclusive dropdowns at five widths');
        for (const width of [390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            for (const route of ['/marketplace?view=all', '/businesses', '/jobs', '/events', '/real-estate']) {
                const response = await page.goto(host + route);
                check(response && response.ok(), 'Browse workspace request failed: ' + route);
                const sidebar = page.locator('.browse-workspace > details.browse-sidebar');
                const results = page.locator('.browse-workspace > .browse-results-column');
                check(await sidebar.isVisible() && await results.isVisible(), 'Browse workspace missing: ' + route);
                check(!(await sidebar.evaluate(el => el.open)), 'Browse filters should start collapsed: ' + route);
                if (width >= 1024) {
                    await sidebar.locator(':scope > summary').click();
                    await sidebar.locator('form').waitFor({ state: 'visible' });
                    const bounds = await page.evaluate(() => {
                        const sidebar = document.querySelector('.browse-sidebar').getBoundingClientRect();
                        const results = document.querySelector('.browse-results-column').getBoundingClientRect();
                        return { sidebarRight: sidebar.right, sidebarTop: sidebar.top,
                            resultsLeft: results.left, resultsTop: results.top, resultsWidth: results.width };
                    });
                    check(bounds.sidebarRight < bounds.resultsLeft &&
                        Math.abs(bounds.sidebarTop - bounds.resultsTop) < 5 && bounds.resultsWidth >= 600,
                        'Desktop browse filters are not beside a usable results column: ' + route);
                } else {
                    check(!(await sidebar.evaluate(el => el.open)), 'Unfiltered mobile sidebar should start collapsed: ' + route);
                    await sidebar.locator(':scope > summary').click();
                    check(await sidebar.locator('form').isVisible(), 'Mobile filter disclosure failed: ' + route);
                }
                if (route === '/jobs' || route === '/businesses') {
                    const advanced = sidebar.locator('.more-filters');
                    const field = advanced.locator(route === '/jobs' ? 'input[name="employer"]' : 'select[name="contact"]');
                    check(await advanced.count() === 1 && !(await advanced.evaluate(el => el.open)),
                        'Advanced filters should start closed: ' + route);
                    check(!(await field.isVisible()), 'Advanced field visible while collapsed: ' + route);
                    await advanced.locator(':scope > summary').click();
                    check(await field.isVisible(), 'More filters failed to reveal field: ' + route);
                    await advanced.locator(':scope > summary').click();
                    check(!(await field.isVisible()), 'More filters failed to collapse: ' + route);
                }
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    'Browse workspace overflow: ' + route + ' at ' + width);
            }
        }
        await page.goto(host + '/marketplace');
        check(await page.locator('.browse-workspace').count() === 0,
            'Marketplace category discovery should remain full width');
        console.log('PASS: desktop filter sidebars and mobile disclosure behavior across six browse pages');
        for (const width of [390, 1280]) {
            await page.setViewportSize({width, height: 900});
            for (const route of ['/marketplace?view=all&q=fixture', '/businesses?q=fixture', '/jobs?q=fixture', '/real-estate?q=fixture']) {
                const response = await page.goto(host + route);
                check(response && response.ok(), 'Filtered browse request failed: ' + route);
                const sidebar = page.locator('.browse-workspace > details.browse-sidebar');
                check(!(await sidebar.evaluate(el => el.open)), 'Applied search opened the filter panel: ' + route);
                check(await sidebar.locator('summary').first().textContent().then(value => value.includes('active filter')), 'Active filter count missing: ' + route);
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Filtered browse overflow: ' + route + ' at ' + width);
            }
        }
        console.log('PASS: active search filters remain visible on mobile and desktop');

        // Filter chips work without resetting unrelated search criteria, and
        // dependent criteria cannot accidentally submit an invalid combination.
        await page.goto(host + '/jobs?location=Brandon&radius=50&sort=nearest&q=fixture');
        const jobSidebar = page.locator('details.browse-sidebar');
        await jobSidebar.locator(':scope > summary').click();
        const jobFilters = jobSidebar.locator('form');
        await jobFilters.locator('.more-filters > summary').click();
        const jobLocation = jobFilters.locator('select[name="location"]');
        const jobRadius = jobFilters.locator('select[name="radius"]');
        const jobSort = page.locator('form.browse-results-sort select[name="sort"]');
        check(await jobSort.isVisible() && await jobSort.inputValue() === 'nearest', 'Applied distance ordering is unavailable');
        await page.waitForFunction(() => !document.querySelector('.browse-sidebar select[name="radius"]').disabled);
        await jobLocation.selectOption('');
        check(await jobRadius.isDisabled() && await jobRadius.inputValue() === '', 'All Manitoba retained an invalid distance');
        check(await jobFilters.locator('input[type="hidden"][name="sort"]').isDisabled(),
            'Changing to All Manitoba retained distance sorting in the search form');
        await jobLocation.selectOption('Brandon');
        await jobRadius.selectOption('50');
        const payUnit = jobFilters.locator('select[name="pay_unit"]');
        const minPay = jobFilters.locator('input[name="minimum_pay"]');
        await payUnit.selectOption('hour');
        await minPay.fill('0');
        await payUnit.selectOption('');
        check(await minPay.inputValue() === '0', 'Changing the pay period discarded the minimum pay filter');
        check(await payUnit.evaluate(el => el.required && !el.checkValidity()), 'Minimum pay does not require a pay period');

        await page.getByRole('navigation', {name: 'Remove search filters'}).getByRole('link', {name: 'Remove Distance: 50 km'}).click();
        let chipUrl = new URL(page.url());
        check(chipUrl.searchParams.get('location') === 'Brandon' && chipUrl.searchParams.get('q') === 'fixture'
            && !chipUrl.searchParams.has('radius') && !chipUrl.searchParams.has('sort'), 'Distance chip discarded unrelated criteria or retained nearest sort');
        for (const route of ['/businesses', '/events', '/community', '/business-updates', '/real-estate']) {
            await page.goto(host + route + '?location=brandon&q=fixture');
            const chip = page.getByRole('navigation', {name: 'Remove search filters'}).getByRole('link', {name: 'Remove Keywords: fixture'});
            await chip.click();
            chipUrl = new URL(page.url());
            check(chipUrl.pathname === route && chipUrl.searchParams.get('location') === 'brandon'
                && !chipUrl.searchParams.has('q'), 'Filter chip lost scope on ' + route);
        }
        console.log('PASS: individual filter removal and dependent job/radius controls');


        for (const width of [320, 390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            const directoryResponse = await page.goto(host + '/businesses?location=brandon');
            check(directoryResponse.ok(), 'Business category discovery failed');
            check(await page.locator('.business-category-tile').count() === 8, 'Expected all business categories');
            const service = page.locator('.business-category-tile').filter({ hasText: 'Professional & local services' });
            await service.click();
            const url = new URL(page.url());
            check(url.searchParams.get('category') === 'services' && url.searchParams.get('location') === 'brandon',
                'Business category link lost its community');
            check(await page.locator('.business-category-tile').count() === 0, 'Selected category should hide the category grid');
            check(await page.locator('details.search-disclosure').evaluate(el => !el.open), 'Business filters should stay collapsed');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Business category overflow at ' + width);
            const updatesResponse = await page.goto(host + '/business-updates?location=brandon&type=promotion&q=test');
            check(updatesResponse.ok(), 'Filtered business activity failed');
            check(await page.locator('select[name="type"]').inputValue() === 'promotion', 'Business update filter lost its type');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Business activity overflow at ' + width);
        }
        console.log('PASS: business category discovery and activity filters at four widths');

        for (const width of [320, 390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            let response = await page.goto(host + '/community?location=brandon&sort=replies');
            check(response.ok(), 'Scoped discussions failed');
            const topic = page.locator('#forum-topic');
            check(await topic.inputValue() === '', 'All topics should be selected by default');
            check(await page.locator('.discussion-filter-chip').count() === 0, 'Redundant topic chips remain');
            check(!(await page.locator('.discussion-feed details.search-disclosure').evaluate(el => el.open)), 'Discussion search should stay collapsed');
            check(await page.locator('select[name="sort"]').inputValue() === 'replies', 'Discussion sort lost');
            await topic.selectOption('help');
            await page.waitForURL(url => url.searchParams.get('category') === 'help');
            check(await topic.inputValue() === 'help', 'Selected topic was not retained');
            check(new URL(page.url()).searchParams.get('location') === 'brandon' && new URL(page.url()).searchParams.get('sort') === 'replies', 'Topic selection lost scope or sort');
            check(!(await page.locator('.discussion-feed details.search-disclosure').evaluate(el => el.open)), 'Topic selection expanded discussion filters');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Discussion overflow at ' + width);
            response = await page.goto(host + '/community/new?location=brandon&category=help');
            check(response.ok(), 'Discussion composer failed');
            check(await page.locator('select[name="location_id"] option:checked').innerText() === 'Brandon', 'Composer lost community');
            check(await page.locator('select[name="category"]').inputValue() === 'help', 'Composer lost category');
            await page.locator('textarea[name="body"]').fill('A local discussion test.');
            check((await page.locator('[data-character-feedback]').innerText()).includes('24 / 5000'), 'Character counter did not update');
            const bodyField = page.locator('textarea[name="body"]');
            await bodyField.evaluate(el => {
                el.value = 'Restored draft';
                window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
            });
            check((await page.locator('[data-character-feedback]').innerText()).includes('14 / 5000'), 'Restored draft character counter is stale');
            await bodyField.evaluate(el => el.form.reset());
            await page.locator('[data-character-feedback]').filter({ hasText: '0 / 5000' }).waitFor({ state: 'attached' });
            check(await bodyField.inputValue() === '', 'Discussion reset retained draft');
            const counterId = await page.locator('[data-character-feedback]').getAttribute('id');
            check(!!counterId && (await bodyField.getAttribute('aria-describedby') || '').split(/\s+/).includes(counterId), 'Character counter is not associated with its input');
            if (width < 768) {
                check(await bodyField.evaluate(el => parseFloat(getComputedStyle(el).fontSize)) >= 16, 'Mobile textarea text is too small');
                check(await page.locator('input[name="title"]').evaluate(el => parseFloat(getComputedStyle(el).fontSize)) >= 16, 'Mobile title text is too small');
                check(await page.locator('select[name="category"]').evaluate(el => parseFloat(getComputedStyle(el).fontSize)) >= 16, 'Mobile select text is too small');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Mobile composer overflow');
            }
            response = await page.goto(host + '/account/discussions');
            check(response.ok(), 'Private discussion dashboard failed (HTTP ' + response.status() + ')');
            check(await page.locator('.seller-status-tile').count() === 5, 'Discussion statuses missing');
            check(await page.locator('.community-workspace-navigation [aria-current="page"]').count() === 1, 'Discussion workspace current page missing');
            check(await page.locator('.owner-search-disclosure').evaluate(el => !el.open), 'Default discussion filters should be closed');
            const discussionStatuses = page.locator('.owner-status-navigation');
            check(await discussionStatuses.isVisible(), 'Discussion statuses hidden with search collapsed');
            const discussionStatusLink = discussionStatuses.locator('a').nth(1);
            const discussionStatus = new URL(await discussionStatusLink.getAttribute('href'), host).searchParams.get('status');
            check(!!discussionStatus, 'Discussion status link has no status');
            await discussionStatusLink.click();
            await page.waitForURL(url => url.searchParams.get('status') === discussionStatus);
            check(await discussionStatuses.locator('[aria-current="page"]').count() === 1, 'Discussion status selection not marked');
            check(await page.locator('.owner-search-disclosure').evaluate(el => !el.open), 'Status alone should not expand discussion search');
            await page.goto(host + '/account/discussions?q=zzmissingdiscussion');
            check(await page.locator('.owner-search-disclosure').evaluate(el => !el.open), 'Applied discussion filters should stay collapsed');
            const ownDiscussionSort = page.locator('form.browse-results-sort select[name="sort"]');
            await Promise.all([
                page.waitForURL(url => url.searchParams.get('sort') === 'oldest'),
                ownDiscussionSort.selectOption('oldest'),
            ]);
            check(new URL(page.url()).searchParams.get('q') === 'zzmissingdiscussion', 'Sorting discarded the discussion search');
            check(await page.getByRole('heading', { name: 'No discussions match these filters.' }).isVisible(), 'Discussion search empty state missing');
            response = await page.goto(host + '/account/events');
            check(response.ok(), 'Private event dashboard failed');
            check(await page.locator('.seller-status-tile').count() === 6, 'Event statuses missing');
            check(await page.locator('.owner-status-navigation').isVisible(), 'Event status navigation hidden');
            await page.goto(host + '/account/events?sort=upcoming');
            check(await page.locator('.owner-search-disclosure').evaluate(el => !el.open), 'Event sorting should stay outside collapsed filters');
            check(await page.locator('form.browse-results-sort select[name="sort"]').inputValue() === 'upcoming', 'Event date sort lost');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Event dashboard overflow at ' + width);
        }
        await page.goto(host + '/events/new?location=brandon');
        const schedule = page.locator('[data-event-schedule]');
        if (await schedule.locator('[name=starts_at]').count()) {
            const starts = schedule.locator('[name=starts_at]');
            const ends = schedule.locator('[name=ends_at]');
            await starts.fill('2027-01-10T10:00');
            await ends.fill('2027-01-10T10:00');
            check(await ends.evaluate(el => el.validity.customError), 'Legacy timed event allows an equal start/end');
            await ends.fill('2027-01-10T11:00');
            check(await ends.evaluate(el => el.validity.valid), 'Corrected legacy event duration is invalid');
        }
        console.log('PASS: discussion and event discovery, scoped composer and private dashboards at four widths');

        for (const width of [320, 390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            let response = await page.goto(host + '/?location=brandon');
            check(response.ok(), 'Scoped home failed');
            const searchDisclosure = page.locator('details.home-search-disclosure');
            check(!(await searchDisclosure.evaluate(el => el.open)), 'Scoped homepage search starts expanded');
            await searchDisclosure.locator(':scope > summary').click();
            const propertySearch = await page.locator('.home-search-mode input[value="real-estate"]').count() === 1;
            for (const mode of ['marketplace', 'businesses', 'jobs', 'community', 'events', ...(propertySearch ? ['real-estate'] : [])]) {
                await page.locator('.home-search-mode').filter({ has: page.locator('input[value="' + mode + '"]') }).click();
                const form = page.locator('[data-home-search-section="' + mode + '"]');
                check(await form.isVisible(), 'Homepage search mode not visible: ' + mode);
                check(await form.locator('input[name="location"]').inputValue() === (mode === 'jobs' ? 'Brandon' : 'brandon'), 'Home search lost community');
                const radius = form.locator('select[name="radius"]');
                const supportsRadius = mode !== 'community';
                check(await radius.count() === (supportsRadius ? 1 : 0), 'Home radius controls incorrect: ' + mode);
                if (supportsRadius) await radius.selectOption('50');
            }
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Homepage overflow at ' + width);
            response = await page.goto(host + '/news?location=brandon&period=7&category=municipal');
            check(response.ok(), 'News filters failed');
            check(await page.getByText('News feature coming soon.', { exact: true }).isVisible(), 'News coming-soon state was not shown');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'News overflow at ' + width);
        }
        console.log('PASS: homepage search modes and the scoped News coming-soon page at four widths');
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto(host + '/account/settings');
        const homepagePreferences = page.locator('#homepage-preferences');
        for (const label of ['Business updates', 'Events', 'Jobs']) {
            await homepagePreferences.getByRole('checkbox', { name: label, exact: true }).uncheck();
        }
        await homepagePreferences.getByRole('button', { name: 'Save preferences', exact: true }).click();
        await page.getByText('Homepage preferences saved.', { exact: true }).waitFor();
        await page.goto(host + '/');
        check(await page.locator('#business-title').count() === 0, 'Hidden Business updates card still appears');
        check(await page.locator('.home-explore-link[href^="/businesses"]').isVisible(), 'Business directory Explore link was removed');
        const localHost = 'http://brandonmb.localhost:8000';
        await page.goto(localHost + '/account/settings');
        await page.waitForURL(localHost + '/account/settings');
        for (const origin of [host, localHost]) {
            await page.goto(origin + '/');
            for (const width of [1280, 390]) {
                await page.setViewportSize({ width, height: 900 });
                for (const grid of ['.home-community-grid', '.home-content-grid']) {
                    const fillsRow = await page.locator(grid).evaluate(row => {
                        return row.children.length === 1 && Math.abs(row.firstElementChild.getBoundingClientRect().width - row.getBoundingClientRect().width) < 2;
                    });
                    check(fillsRow, grid + ' leaves an empty column at ' + width + ' on ' + origin);
                }
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Customized homepage overflows at ' + width);
            }
        }
        await page.setViewportSize({ width: 1280, height: 900 });
        await page.goto(host + '/account/settings');
        await homepagePreferences.getByRole('button', { name: 'Reset to defaults', exact: true }).click();
        await page.getByText('Homepage preferences saved.', { exact: true }).waitFor();
        await page.goto(host + '/');
        check(await page.locator('#business-title').isVisible(), 'Homepage reset did not restore Business updates');


        const checkSectionLinks = async () => {
            check(await page.locator('.section-links a').count() === 0, 'Redundant same-page section shortcuts');
        };
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            const profileResponse = await page.goto(host + '/account/profile');
            check(profileResponse?.ok(), 'Account profile request failed');
            const dashboard = page.locator('.account-shortcuts');
            check(await dashboard.getByRole('link', { name: /My listings/ }).isVisible(), 'Dashboard missing listings');
            check(await dashboard.getByRole('link', { name: /Saved jobs/ }).isVisible(), 'Dashboard missing saved jobs');
            check(await dashboard.getByRole('link', { name: /Notifications/ }).isVisible(), 'Dashboard missing notifications');
            check(await dashboard.locator('.account-shortcut-group').count() >= 3, 'Dashboard shortcuts are not organized');
            check(await dashboard.locator('.account-shortcut-copy small').count() === 0, 'Dashboard repeats shortcut labels in descriptions');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Account dashboard overflow');
            const editorResponse = await page.goto(host + '/marketplace/new?location=brandon');
            check(editorResponse?.ok(), 'Listing editor request failed');
            check(await page.locator('.listing-editor-section').count() === 4, 'Listing editor missing sections');
            await checkSectionLinks(5);
            const title = page.locator('input[name="title"]');
            await title.fill('Unsaved section navigation fixture');
            await page.locator('#listing-photos-heading').scrollIntoViewIfNeeded();
            check(await title.inputValue() === 'Unsaved section navigation fixture', 'Section navigation lost unsaved listing values');
            await title.fill('');
            check(await page.locator('select[name="location_id"] option:checked').innerText() === 'Brandon', 'New listing lost browsing community');
            const input = page.locator('[data-listing-photos][data-photo-ready="true"]');
            await input.waitFor();
            const file = { name: 'sample.png', mimeType: 'image/png',
                buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==', 'base64') };
            await input.setInputFiles([file]);
            check(await page.locator('[data-photo-preview] img').count() === 1, 'Local photo preview missing');
            check(await page.locator('[data-photo-preview]').isVisible(), 'Local photo preview hidden');
            await input.setInputFiles([{ ...file, name: 'second.png' }]);
            check(await input.evaluate(el => el.files.length === 2), 'Additional picker selection replaced previous photo');
            await input.setInputFiles([{ name: 'invalid.txt', mimeType: 'text/plain', buffer: Buffer.from('invalid') }]);
            check(await input.evaluate(el => el.files.length === 2 && el.validity.valid), 'Invalid selection discarded valid photos');
            check((await page.locator('[data-photo-feedback]').textContent()).includes('skipped'), 'Invalid photo feedback missing');
            await page.getByRole('button', { name: 'Move new photo 1 later', exact: true }).click();
            check(await input.evaluate(el => el.files[0].name) === 'second.png', 'Moving a new photo later did not update upload order');
            await page.getByRole('button', { name: 'Move new photo 2 earlier', exact: true }).click();
            check(await input.evaluate(el => el.files[0].name) === 'sample.png', 'Moving a new photo earlier did not update upload order');
            const makeCover = page.getByRole('button', { name: 'Make photo 2 the cover' });
            await makeCover.focus();
            await page.keyboard.press('Enter');
            check(await input.evaluate(el => el.files[0].name) === 'second.png', 'Cover photo order did not reach the file input');
            const removeFirst = page.getByRole('button', { name: 'Remove photo 1' });
            check(await removeFirst.evaluate(el => el === document.activeElement), 'Cover reorder lost keyboard focus');
            await page.getByRole('button', { name: 'Remove photo 2' }).focus();
            await page.keyboard.press('Enter');
            check(await input.evaluate(el => el.files.length) === 1, 'Photo removal did not update submitted files');
            check(await page.locator('[data-photo-preview] img').count() === 1, 'Photo removal did not update previews');
            check(await removeFirst.evaluate(el => el === document.activeElement), 'Photo removal lost keyboard focus');
            await page.keyboard.press('Enter');
            check(await input.evaluate(el => el.files.length === 0 && el === document.activeElement), 'Removing final photo must restore focus to file picker');
            await input.setInputFiles(Array.from({ length: 6 }, (_, i) => ({ ...file, name: 'listing-' + i + '.png' })));
            check(await input.evaluate(el => el.files.length === 5 && el.validity.valid), 'Six photos must retain only five');
            check((await page.locator('[data-photo-feedback]').textContent()).includes('limit reached'), 'Photo limit feedback missing');
            await title.fill('Keep this text while clearing photos');
            await page.getByRole('button', { name: 'Clear selected photos', exact: true }).click();
            check(await input.evaluate(el => el.files.length === 0 && el.validity.valid), 'Clearing photo input did not reset validation');
            check(await title.inputValue() === 'Keep this text while clearing photos', 'Photo reset erased an unrelated field');
            check(await page.locator('[data-new-photos-selected]').inputValue() === '0', 'Photo recovery flag was not reset');
            await title.fill('');
            if (width === 390) {
                // A highly compressible PNG fits the byte cap but exceeds the pixel cap.
                await input.evaluate(async el => {
                    const canvas = document.createElement('canvas');
                    canvas.width = 4001; canvas.height = 4001;
                    const blob = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'));
                    const transfer = new DataTransfer();
                    transfer.items.add(new File([blob], 'oversized.png', { type: 'image/png' }));
                    el.files = transfer.files;
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                });
                await page.waitForFunction(() => document.querySelector('[data-listing-photos]').validationMessage.includes('16 megapixels'));
                check(await page.locator('[data-photo-preview] .photo-too-large').count() === 1, 'Oversized image is not identified');
                check(await page.locator('[data-new-photos-selected]').inputValue() === '1', 'Photo recovery flag did not reflect selected files');
                await page.getByRole('button', { name: 'Clear selected photos', exact: true }).click();
                check(await input.evaluate(el => el.files.length === 0 && el.validity.valid), 'Removing oversized photo retained invalid state');
            }
            // A browser may restore or clear file controls without change.
            await input.setInputFiles([file, file, file, file, file, file]);
            await input.evaluate(el => {
                el.value = '';
                window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
            });
            await page.waitForFunction(() => document.querySelector('[data-listing-photos]').validity.valid);
            check(await page.locator('[data-photo-preview] img').count() === 0, 'Restored empty input retained stale previews');
            await input.setInputFiles([file]);
            await input.evaluate(el => el.form.reset());
            await page.locator('[data-photo-preview]').waitFor({ state: 'hidden' });
            check(await input.evaluate(el => el.files.length === 0 && el.validity.valid), 'Native reset retained stale photo state');
            check(await page.locator('[data-photo-preview] img').count() === 0, 'Native reset retained preview images');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Listing editor overflow');
        }
        console.log('PASS: account dashboard and listing editor photo preview at three widths');

        for (const width of [320, 390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            let response = await page.goto(host + '/real-estate?location=brandon&transaction=rent&q=garage');
            check(response.ok(), 'Scoped property browser failed');
            check(await page.locator('.property-type-card').count() === 13, 'Property categories missing');
            await page.locator('.property-type-card').filter({ hasText: 'Townhouses' }).click();
            const url = new URL(page.url());
            check(url.searchParams.get('property_type') === 'townhouse' && url.searchParams.get('transaction') === 'rent' &&
                url.searchParams.get('q') === 'garage' && url.searchParams.get('location') === 'brandon', 'Property category lost filters');
            check(await page.locator('.property-type-card[aria-current="page"]').count() === 1, 'Property selected category incorrect');
            await page.getByRole('link', { name: 'Prepare a private property draft' }).click();
            check(await page.locator('.listing-editor-section').count() === 4, 'Private property editor missing sections');
            await checkSectionLinks(5);
            await page.locator('#property-private-heading').scrollIntoViewIfNeeded();
            check(await page.locator('select[name="location_id"] option:checked').innerText() === 'Brandon', 'Property draft lost community');
            check(await page.locator('select[name="transaction"]').inputValue() === 'rent', 'Property draft lost rental selection');
            const input = page.locator('[data-listing-photos][data-photo-ready="true"]');
            await input.waitFor();
            const file = { name: 'property.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==', 'base64') };
            await input.setInputFiles(Array.from({ length: 6 }, (_, i) => ({ ...file, name: 'property-' + i + '.png' })));
            check(await input.evaluate(el => el.files.length === 6 && el.validity.valid), 'Property draft should allow six images');
            check(await page.locator('[data-photo-preview] img').count() === 6, 'Property photo preview must be initialized');
            await input.setInputFiles([{ ...file, name: 'property-extra.png' }]);
            check(await input.evaluate(el => el.files.length === 6 && el.validity.valid), 'Property draft must preserve six images and reject extra');
            check((await page.locator('[data-photo-feedback]').textContent()).includes('limit reached'), 'Property photo limit feedback missing');
            await input.setInputFiles([]);
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Property editor overflow at ' + width);
            response = await page.goto(host + '/account/properties');
            check(response.ok(), 'Private property dashboard failed');
            check(await page.locator('.seller-status-tile').count() === 5, 'Private property statuses missing');
            check(await page.locator('.owner-status-navigation').isVisible(), 'Private property status navigation hidden');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Property dashboard overflow at ' + width);
            const draftCard = page.locator('.seller-listing-card').filter({ hasText: 'Browser QA private property gallery' });
            await draftCard.getByRole('link', { name: 'Open draft', exact: true }).click();
            const propertyId = new URL(page.url()).pathname.split('/').at(-1);
            const gallery = page.locator('[data-listing-gallery]');
            const firstPhoto = gallery.locator('[data-gallery-item]').first();
            const secondPhoto = gallery.locator('[data-gallery-item]').nth(1);
            check(await gallery.locator('[data-gallery-item]').count() === 2, 'Private property gallery is incomplete');
            check(await firstPhoto.locator('img').getAttribute('loading') !== 'lazy', 'Property cover must not be lazy loaded');
            check(await secondPhoto.locator('img').getAttribute('loading') === 'lazy'
                && await secondPhoto.locator('img').getAttribute('decoding') === 'async',
                'Secondary property thumbnail must be lazy and asynchronously decoded');
            const dialog = gallery.locator('[data-gallery-dialog]');
            const counter = dialog.locator('[data-gallery-counter]');
            const preview = dialog.locator('[data-gallery-preview]');
            const firstSrc = await firstPhoto.getAttribute('href');
            const secondSrc = await secondPhoto.getAttribute('href');
            check(firstSrc.endsWith('?size=full') && secondSrc.endsWith('?size=full'), 'Property gallery full-resolution fallback missing');
            await gallery.and(page.locator('[data-gallery-ready="true"]')).waitFor({ state: 'attached' });
            await firstPhoto.focus();
            await page.keyboard.press('Enter');
            await dialog.waitFor({ state: 'visible' });
            const galleryClose = dialog.getByRole('button', { name: 'Close photo viewer' });
            check(await galleryClose.evaluate(el => el === document.activeElement), 'Gallery opening lost keyboard focus');
            check(await counter.textContent() === '1 of 2', 'Gallery initial counter incorrect');
            await page.waitForFunction(() => { const img = document.querySelector('[data-gallery-preview]'); return img.complete && img.naturalWidth === 320; });
            await page.keyboard.press('ArrowRight');
            check(await counter.textContent() === '2 of 2', 'Gallery keyboard next failed');
            const photoChoices = dialog.getByRole('group', { name: 'Choose photo' });
            check(await photoChoices.getByRole('button', { name: 'Show photo 2 of 2' }).getAttribute('aria-current') === 'true', 'Gallery thumbnail did not follow keyboard navigation');
            check(await photoChoices.getByRole('button', { name: 'Show photo 1 of 2' }).isVisible(), 'Gallery photo shortcuts are not accessible');
            await page.waitForFunction(() => { const img = document.querySelector('[data-gallery-preview]'); return img.complete && img.naturalWidth === 200; });
            await photoChoices.getByRole('button', { name: 'Show photo 1 of 2' }).click();
            check(await counter.textContent() === '1 of 2', 'Gallery thumbnail did not select photo');
            check(await photoChoices.getByRole('button', { name: 'Show photo 1 of 2' }).getAttribute('aria-current') === 'true', 'Active thumbnail not marked');
            if (width <= 580) check(await dialog.evaluate(el => el.getBoundingClientRect().width >= innerWidth - 2), 'Mobile gallery is not full width');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Private gallery overflows at ' + width);
            await page.keyboard.press('Escape');
            await dialog.waitFor({ state: 'hidden' });
            check(await firstPhoto.evaluate(el => el === document.activeElement), 'Gallery did not restore focus');
            const photoId = firstSrc.split('/').at(-1).split('?')[0];
            const privateResponse = await page.request.get(host + firstSrc);
            check(privateResponse.ok() && privateResponse.headers()['content-type'].includes('image/webp')
                && privateResponse.headers()['cache-control'].includes('no-store'), 'Private full property photo response is invalid');
            check((await page.request.get(host + '/real-estate/' + propertyId)).status() === 404, 'Private draft reachable on public detail route');
            check((await page.request.get(host + '/real-estate/' + propertyId + '/photo/' + photoId + '?size=full')).status() === 404, 'Private draft photo reachable on public route');

            if (width === 1440) {
                // Isolate the simulated clock and stalled private image request
                // from the rest of the authenticated browser suite.
                const photoContext = await browser.newContext({
                    storageState: await page.context().storageState(),
                    viewport: { width: 1440, height: 900 },
                    serviceWorkers: 'block',
                });
                try {
                    const photoPage = await photoContext.newPage();
                    await photoPage.clock.install();
                    await photoPage.goto(page.url());
                    const links = photoPage.locator('[data-gallery-item]');
                    const photoDialog = photoPage.locator('[data-gallery-dialog]');
                    const photoPreview = photoDialog.locator('[data-gallery-preview]');
                    const photoStatus = photoDialog.locator('.photo-viewer-status');
                    const fullUrl = await links.first().evaluate(el => el.href);
                    const matchesFull = url => url.href === fullUrl;
                    let releasePhoto;
                    const stalledPhoto = route => new Promise(resolve => {
                        releasePhoto = resolve;
                    }).then(() => route.abort().catch(() => {}));
                    await photoPage.route(matchesFull, stalledPhoto);
                    try {
                        await Promise.all([
                            photoPage.waitForRequest(request => matchesFull(new URL(request.url()))),
                            links.first().click(),
                        ]);
                        await photoStatus.filter({ hasText: 'Loading photo' }).waitFor({ state: 'visible' });
                        await photoPage.clock.fastForward(21000);
                        await photoStatus.filter({ hasText: 'Could not load photo' }).waitFor({ state: 'visible' });
                        check(await photoPreview.getAttribute('src') === null, 'Timed-out image still has a source');
                        check(!(await photoPreview.isVisible()), 'Timed-out image remains visible');
                    } finally {
                        releasePhoto?.();
                        await photoPage.unroute(matchesFull, stalledPhoto);
                    }
                    await photoPage.keyboard.press('Escape');
                    await photoDialog.waitFor({ state: 'hidden' });
                    await links.first().click();
                    await photoPage.waitForFunction(() => {
                        const image = document.querySelector('[data-gallery-preview]');
                        return !image.hidden && image.complete && image.naturalWidth === 320;
                    });
                    await photoPage.keyboard.press('ArrowRight');
                    await photoPage.waitForFunction(() => {
                        const image = document.querySelector('[data-gallery-preview]');
                        return !image.hidden && image.complete && image.naturalWidth === 200;
                    });
                    await photoPage.clock.fastForward(21000);
                    check(await photoPreview.isVisible() && !(await photoStatus.isVisible()), 'Expired image timer affected a successful photo');
                    await photoPage.keyboard.press('Escape');
                    await photoDialog.waitFor({ state: 'hidden' });
                    check(await links.first().evaluate(el => el === document.activeElement), 'Photo timeout recovery lost focus restoration');
                    console.log('PASS: stalled full photo timeout, reopen, next image and focus restoration');
                } finally {
                    await photoContext.close();
                }
            }
            await page.goto(host + '/account/properties');
            await page.getByRole('link', { name: 'Archived history' }).click();
            await page.getByRole('heading', { name: 'Archived property history' }).waitFor();
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Property archive overflow at ' + width);
        }
        console.log('PASS: real estate discovery, private property workspace, private gallery keyboard/focus/media gates and upload limits at four widths');


        await page.goto(host + '/account/settings');
        check(await page.locator('body[data-activity-counts="/account/activity-counts"]').count() === 1,
            'Verified account missing activity count endpoint');
        const activitySetting = page.locator('#activity-refresh-setting');
        await activitySetting.uncheck();
        check(await page.evaluate(() => localStorage.getItem('canadamb-activity-refresh')) === 'off',
            'Activity preference was not saved');
        await page.locator('#theme-choice-settings').selectOption('dark');
        check(await page.evaluate(() => document.documentElement.dataset.theme) === 'dark',
            'Settings appearance did not update the page');
        check(await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--validation-danger').trim()) === '#ff9299', 'Dark theme validation colour missing');
        await page.reload();
        check(!(await activitySetting.isChecked()), 'Activity preference did not persist');
        check(await page.locator('#theme-choice-settings').inputValue() === 'dark',
            'Appearance preference did not persist');
        await activitySetting.check();
        await page.locator('#theme-choice-settings').selectOption('light');
        check(await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--validation-danger').trim()) === '#a12d36', 'Light theme validation colour missing');
        await page.locator('#theme-choice-settings').selectOption('system');
        console.log('PASS: account device preferences persist and activity polling is restricted to verified pages');

        // An isolated page with the existing authenticated session and no real
        // activity traffic. Advance the browser clock without waiting 45s.
        const pollingContext = await browser.newContext({
            storageState: await page.context().storageState(),
            viewport: { width: 1440, height: 900 },
            serviceWorkers: 'block',
        });
        const pollingPage = await pollingContext.newPage();
        let activityRequests = 0;
        try {
            await pollingPage.clock.install();
            await pollingPage.addInitScript(() => {
                window.qaActivityHidden = false;
                Object.defineProperty(document, 'hidden', { configurable: true, get: () => window.qaActivityHidden });
            });
            await pollingPage.route('**/account/activity-counts', async route => {
                activityRequests++;
                await route.fulfill({ status: 503, contentType: 'application/json', body: '{}' });
            });
            await pollingPage.goto(host + '/account/settings');
            const toggleVisibility = () => pollingPage.evaluate(() => {
                for (let i = 0; i < 4; i++) {
                    window.qaActivityHidden = true;
                    document.dispatchEvent(new Event('visibilitychange'));
                    window.qaActivityHidden = false;
                    document.dispatchEvent(new Event('visibilitychange'));
                }
            });
            await toggleVisibility();
            await pollingPage.clock.runFor(100);
            check(activityRequests === 0, 'Rapid tab switching triggered an immediate activity request');
            const first = pollingPage.waitForResponse(response => response.url().endsWith('/account/activity-counts'));
            await pollingPage.clock.fastForward(45000);
            await first;
            // Allow the fetch rejection path to finish and schedule its backoff.
            await pollingPage.clock.runFor(100);
            check(activityRequests === 1, 'Scheduled activity refresh did not run exactly once');
            await toggleVisibility();
            await pollingPage.clock.runFor(100);
            check(activityRequests === 1, 'Tab switching bypassed activity failure backoff');
            await pollingPage.evaluate(() => {
                window.qaActivityHidden = true;
                document.dispatchEvent(new Event('visibilitychange'));
            });
            await pollingPage.clock.fastForward(95000);
            check(activityRequests === 1, 'Hidden activity page sent a request');
            const second = pollingPage.waitForResponse(response => response.url().endsWith('/account/activity-counts'));
            await pollingPage.evaluate(() => {
                window.qaActivityHidden = false;
                document.dispatchEvent(new Event('visibilitychange'));
            });
            await pollingPage.clock.runFor(100);
            await second;
            check(activityRequests === 2, 'Overdue activity refresh did not resume once visible');
            await pollingPage.clock.runFor(100);
            await pollingPage.evaluate(() => {
                window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true }));
                // Simulate a preference changed elsewhere while this page was suspended.
                localStorage.setItem('canadamb-activity-refresh', 'off');
                document.dispatchEvent(new Event('visibilitychange'));
            });
            await pollingPage.clock.fastForward(185000);
            check(activityRequests === 2, 'Suspended activity page resumed before pageshow');
            await pollingPage.evaluate(() => {
                window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
            });
            await pollingPage.clock.runFor(100);
            check(!(await pollingPage.locator('#activity-refresh-setting').isChecked()), 'Restored page ignored persisted activity opt-out');
            check(activityRequests === 2, 'Restored opted-out page sent an activity request');
            const third = pollingPage.waitForResponse(response => response.url().endsWith('/account/activity-counts'));
            await pollingPage.evaluate(() => {
                localStorage.clear();
                window.dispatchEvent(new StorageEvent('storage', { key: null, storageArea: localStorage }));
            });
            await pollingPage.clock.runFor(100);
            await third;
            check(activityRequests === 3, 'Cleared preference did not restore default activity polling');
            check(await pollingPage.locator('#activity-refresh-setting').isChecked(), 'Cleared preference left checkbox stale');
            await pollingContext.clearCookies({ name: 'canadamb_community' });
            await pollingPage.unroute('**/account/activity-counts');
            await pollingPage.route('**/account/activity-counts', route => route.fulfill({
                status: 200, contentType: 'application/json', body: JSON.stringify({ messages: 41, notifications: 42 }),
            }));
            await pollingPage.goto(host + '/account/settings?browse=brandon');
            const sidebarBadge = '#site-drawer a[href="/account/messages?browse=brandon"] .nav-count';
            const activityRefresh = pollingPage.waitForResponse(response => response.url().endsWith('/account/activity-counts'));
            await pollingPage.clock.fastForward(45000);
            await activityRefresh;
            await pollingPage.waitForFunction(selector => document.querySelector(selector)?.textContent === '41', sidebarBadge);
            for (const navigation of ['.site-header', '#site-drawer', '.mobile-tab-bar']) {
                for (const [section, count] of [['messages', '41'], ['notifications', '42']]) {
                    check(await pollingPage.locator(navigation + ' a[href="/account/' + section + '?browse=brandon"] .nav-count').textContent() === count,
                        'Scoped activity badge did not refresh in ' + navigation);
                }
            }
        } finally {
            await pollingContext.close();
        }
        console.log('PASS: activity polling respects visibility, deadlines and failure backoff');








        console.log('PASS: authenticated notification hub, unread filters and followed conversations at five widths');

        const adminPage = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        await adminPage.goto(host + '/login');
        await adminPage.getByLabel('Email').fill('browser-admin@example.test');
        await adminPage.locator('input[name="password"]').fill('browser-qa-admin-password-only');
        await adminPage.getByRole('button', { name: 'Sign in' }).click();
        await adminPage.waitForURL(url => !url.pathname.startsWith('/login'));
        for (const width of [320, 390, 768, 1024, 1440]) {
            await adminPage.setViewportSize({ width, height: 900 });
            for (const path of ['/admin', '/admin/moderation?status=pending', '/admin/community?status=pending',
                '/admin/jobs?status=pending', '/admin/communities', '/admin/business-review', '/admin/business-ownership', '/admin/news', '/admin/audit', '/admin/readiness', '/admin/commercial', '/admin/local-context', '/admin/publication-policy', '/admin/theme', '/admin/settings']) {
                const response = await adminPage.goto(host + path);
                check(response.ok(), 'Admin page failed: ' + path + ' at ' + width);
                check(await adminPage.locator('.admin-shell').isVisible(), 'Admin layout missing: ' + path);
                const overflow = await adminPage.evaluate(() => {
                    if (document.documentElement.scrollWidth <= innerWidth) return [];
                    return [...document.querySelectorAll('main *')].filter(el => {
                        const rect = el.getBoundingClientRect();
                        return rect.width > 0 && rect.right > innerWidth + 1;
                    }).slice(0, 10).map(el => ({tag: el.tagName, class: typeof el.className === 'string' ? el.className : '', width: Math.round(el.getBoundingClientRect().width), right: Math.round(el.getBoundingClientRect().right)}));
                });
                check(await adminPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    'Admin page overflow: ' + path + ' at ' + width + ' ' + JSON.stringify(overflow));
                check(await adminPage.locator('.admin-nav-group').count() >= 5, 'Grouped admin navigation is missing');
                check(await adminPage.locator('.admin-nav a[aria-current="page"]').count() === 1, 'Admin current section is ambiguous');
                if (path === '/admin/local-context') {
                    check(await adminPage.locator('input[name="weather_api_key"]').getAttribute('type') === 'password', 'Weather key must be hidden');
                    check(await adminPage.locator('input[name="weather_api_key"]').inputValue() === '', 'Weather key must never be redisplayed');
                }
                if (path === '/admin/publication-policy') {
                    for (const key of ['listings', 'discussions', 'replies']) {
                        check(await adminPage.locator('select[name="policy[' + key + ']"]').inputValue() === 'manual', 'Default policy must require review');
                    }
                }
                if (path.includes('?status=pending')) {
                    check(await adminPage.locator('.admin-queue-filters').evaluate(el => el.open), 'Applied review queue filters hidden: ' + path);
                }
                if (path === '/admin') {
                    check(await adminPage.locator('.section-links a').count() === 0, 'Redundant admin overview shortcuts');
                    check(await adminPage.locator('#admin-queues').isVisible(), 'Moderation dashboard missing');
                    check(await adminPage.locator('.admin-inbox-history, .admin-dashboard-shortcuts').count() === 0, 'Management navigation is duplicated');
                    check(await adminPage.locator('.admin-inbox-row').count() > 0, 'Unified review records missing');
                    if (width === 1440) {
                        const navSearch = adminPage.locator('#admin-section-search');
                        const openBefore = await adminPage.locator('.admin-nav-group').evaluateAll(groups => groups.map(group => group.open));
                        await navSearch.fill('media inventory');
                        check(await adminPage.locator('.admin-nav a[href="/admin/media-inventory"]').isVisible(), 'Admin search did not open matching navigation group');
                        await navSearch.fill('zzzz-nonexistent');
                        check(await adminPage.locator('[data-admin-search-empty]').isVisible(), 'Missing admin navigation empty result');
                        await navSearch.fill('');
                        const openAfter = await adminPage.locator('.admin-nav-group').evaluateAll(groups => groups.map(group => group.open));
                        check(JSON.stringify(openBefore) === JSON.stringify(openAfter), 'Admin navigation search did not restore group state');
                    }
                    check((await adminPage.locator('#admin-review-type option[value="discussions"]').innerText()).includes('(1)'), 'Pending discussion count incorrect');
                    const discussionRecord = adminPage.locator('.admin-inbox-row[id^="review-discussions-"]').first();
                    check(await discussionRecord.isVisible(), 'Pending discussion absent from the inbox');
                    await discussionRecord.locator('.admin-inbox-detail > summary').click();
                    check(await discussionRecord.getByRole('button', { name: 'Approve', exact: true }).isVisible(), 'Discussion cannot be reviewed in the inbox');
                    await discussionRecord.locator('.admin-inbox-detail > summary').click();
                    if (width === 1440) {
                        await adminPage.locator('#admin-review-type').selectOption('discussions');
                        await adminPage.waitForURL(url => url.searchParams.get('review_type') === 'discussions');
                        check(await adminPage.locator('.admin-inbox-row').count() === 1, 'Inbox type filter did not isolate the discussion');
                        await adminPage.locator('#admin-review-type').selectOption('');
                        await adminPage.waitForURL(url => !url.searchParams.get('review_type'));
                    }
                    if (width === 390 || width === 1440) {
                        await adminPage.screenshot({ path: 'test-results/admin-overview-' + width + '.png', fullPage: true });
                    }
                }
            }
        }
        await adminPage.setViewportSize({ width: 390, height: 900 });
        await adminPage.goto(host + '/admin/communities');
        const adminFilters = adminPage.locator('.compact-search-disclosure').filter({ has: adminPage.locator('form[action="/admin/communities"]') });
        if (await adminFilters.count()) await adminFilters.locator(':scope > summary').click();
        await adminPage.locator('form[action="/admin/communities"] input[name="q"]').fill('Brandon');
        await adminPage.getByRole('button', { name: 'Filter portals' }).click();
        await adminPage.waitForURL(url => url.searchParams.get('q') === 'Brandon');
        check(await adminPage.locator('[data-admin-portal]').count() === 1, 'Community search did not isolate Brandon');
        check(!(await adminFilters.evaluate(el => el.open)), 'Admin portal search should stay collapsed');
        check((await adminFilters.locator(':scope > summary').innerText()).includes('1 active filter'), 'Admin portal search filter count missing');
        await adminFilters.locator(':scope > summary').click();
        check(await adminFilters.locator('input[name="q"]').inputValue() === 'Brandon', 'Admin portal search did not retain the query');
        await adminPage.locator('[data-admin-portal] h2').getByRole('link').click();
        check(await adminPage.getByRole('heading', { name: 'Community appearance and utilities' }).isVisible(), 'Local experience settings missing');
        const experienceForm = adminPage.locator('form[action$="/experience"]');
        await experienceForm.locator('select[name="clock_format"]').selectOption('24');
        await experienceForm.getByRole('button', { name: 'Save community experience' }).click();
        await adminPage.waitForLoadState('domcontentloaded');
        check(await experienceForm.locator('select[name="clock_format"]').inputValue() === '24', 'Local clock format did not persist');
        await experienceForm.locator('select[name="clock_format"]').selectOption('inherit');
        await experienceForm.getByRole('button', { name: 'Save community experience' }).click();
        await adminPage.waitForLoadState('domcontentloaded');
        check(await experienceForm.locator('select[name="clock_format"]').inputValue() === 'inherit', 'Local clock inheritance was not restored');
        console.log('PASS: responsive portal directory and local experience save and reset');
        await adminPage.goto(host + '/admin/moderation?status=pending&q=selected+browser+moderation');
        check(await adminPage.locator('#listing-batch-review, input[form="listing-batch-review"]').count() === 0, 'Redundant bulk moderation controls remain');
        const individualCards = adminPage.locator('article.admin-review-card');
        check(await individualCards.count() === 2, 'Expected two independently reviewable fixture listings');
        for (let i = 0; i < 2; i++) {
            await individualCards.first().getByRole('button', { name: 'Reject', exact: true }).click();
            await adminPage.getByText('Moderation action saved.', { exact: true }).waitFor();
        }
        await adminPage.goto(host + '/admin/moderation?status=rejected&q=selected+browser+moderation');
        check(await adminPage.locator('article.admin-review-card').count() === 2, 'Individual listing moderation did not persist');
        console.log('PASS: compact individual Marketplace moderation through mobile forms');
        await adminPage.goto(host + '/admin/community?status=pending&q=local+garden');
        check(await adminPage.getByText('Pending local garden discussion for moderation', { exact: true }).count() === 1,
            'Pending review search did not find the seeded discussion');
        check(await adminPage.getByText('Community garden neighbours', { exact: true }).count() === 0,
            'Approved topic leaked into the pending review filter');
        await adminPage.goto(host + '/admin/commercial');
        await adminPage.locator('input[name="prices[home-banner]"]').fill('20.50');
        await adminPage.getByRole('button', { name: 'Save rate card' }).click();
        check(await adminPage.locator('input[name="prices[home-banner]"]').inputValue() === '20.50', 'Proposed rate not persisted');
        await adminPage.locator('select[name="placement"]').selectOption('home-banner');
        await adminPage.locator('input[name="weeks"]').fill('3');
        await adminPage.getByRole('button', { name: 'Preview placement' }).click();
        check((await adminPage.locator('.commercial-estimate').innerText()).includes('CAD $61.50'), 'Campaign estimate incorrect');
        check(await adminPage.locator('.commercial-sponsored-label').count() === 3, 'Sponsored previews missing');
        await adminPage.setViewportSize({ width: 390, height: 900 });
        await adminPage.goto(host + '/admin/settings');
        const revisions = adminPage.locator('#configuration-revision-history');
        check(!(await revisions.evaluate(el => el.open)), 'Configuration history should start collapsed');
        await revisions.locator(':scope > summary').click();
        check(await adminPage.locator('form[action="/admin/settings/publish"]').count() === 0, 'Settings should not require a separate publish');
        check(await adminPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Configuration history overflows mobile');
        check(await adminPage.locator('#configuration-revision-history').getByText('Currently published', { exact: true }).count() === 1, 'Published configuration history must identify exactly one current revision');
        await adminPage.goto(host + '/admin/commercial');
        check(await adminPage.locator('input[name="prices[home-banner]"]').inputValue() === '20.50', 'Saved rate missing after returning from settings');
        check(await adminPage.locator('fieldset.commercial-product').filter({ has: adminPage.locator('input[name="prices[home-banner]"]') }).getByText('CAD $20.50', { exact: true }).count() === 1, 'Internal published rate did not update on save');
        await adminPage.close();
        console.log('PASS: private commercial planning, immediate rate persistence and campaign estimate; mobile configuration history');
        console.log('PASS: admin overview, moderation and audit layouts at five widths, with filtered pending review');

        await page.setViewportSize({ width: 390, height: 900 });
        await page.goto(host + '/account/settings');
        await page.locator('summary').filter({ hasText: /^Change password$/ }).click();
        const current = page.locator('input[name="current_password"]');
        await current.fill('incorrect-browser-qa-password');
        check((await page.locator('input[name="password"]').getAttribute('aria-describedby') || '').split(/\s+/).includes('account-password-rules'), 'New password rules not associated');
        await page.locator('input[name="password"]').fill('New-browser-qa-42');
        await page.locator('input[name="password_confirmation"]').fill('New-browser-qa-42');
        await page.getByRole('button', { name: 'Change password and sign out' }).click();
        const passwordError = page.locator('[data-validation-field="current_password"]');
        const jump = passwordError.getByRole('button', { name: /^Go to field:/ });
        await jump.waitFor();
        check(await current.getAttribute('aria-invalid') === 'true', 'Rejected current password is not associated with its field');
        await jump.click();
        check(await current.evaluate(control => document.activeElement === control), 'Error summary did not focus the rejected field');
        check((await current.getAttribute('aria-describedby') || '').split(/\s+/).includes(await passwordError.getAttribute('id')), 'Field is missing its server error association');
        await current.evaluate(el => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
        await page.waitForTimeout(50);
        check(await current.getAttribute('aria-invalid') === 'true', 'Restoring unchanged rejected password erased server feedback');
        check((await current.getAttribute('aria-describedby') || '').split(/\s+/).includes(await passwordError.getAttribute('id')), 'Restoration erased server error association');
        await current.evaluate(el => {
            el.value = 'browser-qa-password-only';
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        });
        await page.waitForFunction(() => document.querySelector('input[name="current_password"]').getAttribute('aria-invalid') !== 'true');
        check(await current.inputValue() === 'browser-qa-password-only', 'Restoration modified password value');
        console.log('PASS: error summary navigation focuses the rejected password field and retains validation association');
        const toggle = page.locator('[data-password-toggle][aria-controls="password-field-current_password"]');
        check(await toggle.getAttribute('aria-label') === 'Show current password', 'Password visibility action is not field-specific');
        await toggle.focus();
        await page.keyboard.press('Enter');
        check(await current.getAttribute('type') === 'text', 'Password visibility keyboard toggle failed');
        check(await toggle.getAttribute('aria-label') === 'Hide current password', 'Hide action is not announced correctly');
        await page.keyboard.press('Space');
        check(await current.getAttribute('type') === 'password', 'Password hide toggle failed');
        await toggle.click();
        await page.evaluate(() => window.dispatchEvent(new Event('pagehide')));
        check(await current.getAttribute('type') === 'password', 'Password remained exposed on page exit');
        check(await toggle.getAttribute('aria-label') === 'Show current password', 'Page exit did not restore visibility label');
        await page.locator('input[name="password"]').fill('New-browser-qa-42');
        await page.locator('input[name="password_confirmation"]').fill('New-browser-qa-42');
        await page.getByRole('button', { name: 'Change password and sign out' }).click();
        await page.waitForURL(url => url.pathname === '/login');
        check(await page.getByText('Password changed. Sign in again with your new password.').isVisible(), 'Password change confirmation missing');
        await page.getByLabel('Email').fill('browser-notifications@example.test');
        await page.locator('input[name="password"]').fill('New-browser-qa-42');
        await page.getByRole('button', { name: 'Sign in' }).click();
        await page.waitForURL(url => url.pathname !== '/login');
        check((await page.goto(host + '/account/settings')).ok(), 'New password did not restore access');
        const revokedContext = await browser.newContext();
        await revokedContext.addCookies([rememberCookie]);
        const revokedPage = await revokedContext.newPage();
        await revokedPage.goto(host + '/account/profile');
        check(new URL(revokedPage.url()).pathname === '/login', 'Password change failed to revoke the earlier remember cookie');
        await revokedContext.close();
        console.log('PASS: password visibility, password change, remembered-token revocation and fresh sign-in');

        for (const width of [320, 390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            check((await page.goto(host + '/account/saved?q=oak&sort=price-low')).ok(), 'Saved listings search failed');
            check(await page.locator('.saved-listing-card').count() === 1, 'Saved listing not found');
            const savedFilters = page.locator('.saved-search-disclosure');
            check(await savedFilters.evaluate(el => !el.open), 'Saved listing filters should stay collapsed');
            check(await savedFilters.locator('summary').textContent().then(value => value.includes('1 active filter')), 'Saved listing filter count incorrect');
            check(await page.locator('form.browse-results-sort select[name="sort"]').inputValue() === 'price-low', 'Saved listing sort lost');
            check(await page.locator('.saved-navigation [aria-current="page"]').count() === 1, 'Saved navigation state missing');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Saved listings overflow');
            check((await page.goto(host + '/account/saved-jobs')).ok(), 'Saved jobs failed');
            check(await savedFilters.evaluate(el => !el.open), 'Unfiltered saved jobs should be collapsed');
            const savedJobSort = page.locator('form.browse-results-sort select[name="sort"]');
            check(await savedJobSort.isVisible(), 'Job sort missing with filters collapsed');
            await Promise.all([
                page.waitForURL(url => url.searchParams.get('sort') === 'closing'),
                savedJobSort.selectOption('closing'),
            ]);
            check(await savedFilters.evaluate(el => !el.open), 'Applied saved jobs filters should stay collapsed');
            check(await savedJobSort.inputValue() === 'closing', 'Saved jobs sort lost');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Saved jobs overflow');
            check((await page.goto(host + '/account/messages?q=BOOKSHELF+OAK')).ok(), 'Conversation search failed');
            check(await page.locator('.message-thread').count() === 1, 'Multiword conversation search failed');
            await page.locator('.message-thread').click();
            check(await page.getByText('The oak bookshelf is still available.', { exact: true }).isVisible(), 'Conversation missing message');
            check(await page.getByText('Search this conversation', { exact: true }).count() === 0, 'Chat history search should be removed');
            check(await page.locator('[data-chat-jump], .site-footer').count() === 0, 'Chat jump or footer remains');
            check(await page.getByRole('link', { name: 'Back to messages' }).isVisible(), 'Compact chat back link missing');
            const inboxBack = new URL(await page.getByRole('link', { name: 'Back to messages' }).getAttribute('href'), host);
            check(inboxBack.searchParams.get('q') === 'BOOKSHELF OAK', 'Conversation lost inbox search context');
            await page.locator('textarea[name="body"][data-character-count-ready="true"]').waitFor({ state: 'visible' });
            await page.evaluate(async () => { await document.fonts.ready; await new Promise(resolve => requestAnimationFrame(resolve)); });
            const chatFit = await page.evaluate(() => {
                const history = document.querySelector('[data-chat-history]');
                const composer = document.querySelector('.chat-composer');
                return { historyHeight: history.clientHeight, overflow: getComputedStyle(history).overflowY,
                    composerBottom: composer.getBoundingClientRect().bottom, viewport: innerHeight,
                    rootHeight: document.documentElement.scrollHeight, bodyHeight: document.body.getBoundingClientRect().height,
                    headerHeight: document.querySelector('.site-header')?.getBoundingClientRect().height };
            });
            check(chatFit.historyHeight > 0 && chatFit.overflow === 'auto'
                && chatFit.composerBottom <= chatFit.viewport + 2 && chatFit.rootHeight <= chatFit.viewport + 2,
                'Chat composer or history does not fit at ' + width + ': ' + JSON.stringify(chatFit));
            await page.locator('textarea[name="body"][data-character-count-ready="true"]').waitFor({ state: 'visible' });
            await page.locator('textarea[name="body"]').fill('Thanks for confirming.');
            await page.locator('[data-character-feedback]').filter({ hasText: '22 / 2000' }).waitFor({ state: 'attached' });
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Conversation overflow at ' + width);
        }
        // Stable cursor loading must not replace the composer or jump the visible history.
        await page.setViewportSize({ width: 390, height: 844 });
        const history = page.locator('[data-chat-history]');
        const older = history.locator('[data-chat-older]');
        check(await history.locator('article[data-message-id]').count() === 30, 'Initial chat history is not bounded');
        check(await page.locator('textarea[name="body"]').getAttribute('aria-describedby') === 'chat-reply-count', 'Chat count is not associated with composer');
        await history.evaluate(el => { el.scrollTop = el.scrollHeight; });
        await page.waitForFunction(() => {
            const el = document.querySelector('[data-chat-history]');
            return el.scrollHeight - el.scrollTop - el.clientHeight < 3;
        });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await page.setViewportSize({ width: 390, height: 500 });
        await page.waitForFunction(() => {
            const el = document.querySelector('[data-chat-history]');
            return el.scrollHeight - el.scrollTop - el.clientHeight < 3;
        });
        check(await page.locator('textarea[name="body"]').inputValue() === 'Thanks for confirming.', 'Keyboard-sized viewport discarded draft');
        await history.evaluate(el => { el.scrollTop = 0; });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        await page.setViewportSize({ width: 390, height: 844 });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        check(await history.evaluate(el => el.scrollTop < 3), 'Viewport resize jumped a reader away from older messages');
        await older.scrollIntoViewIfNeeded();
        const olderUrl = await older.evaluate(el => el.href);
        let historyRequestIntercepted = false;
        const failHistoryRequest = route => { historyRequestIntercepted = true; return route.abort(); };
        await page.route(url => url.href === olderUrl, failHistoryRequest);
        await older.click();
        await page.locator('[data-chat-older-status]').filter({ hasText: 'Could not load older messages' }).waitFor({ state: 'visible' });
        check(await history.locator('article[data-message-id]').count() === 30, 'Failed history request altered messages');
        check(await page.locator('textarea[name="body"]').inputValue() === 'Thanks for confirming.', 'Failed history request discarded draft');
        check(historyRequestIntercepted, 'History failure was not injected into the network request');
        await page.unrouteAll({ behavior: 'wait' });
        await older.scrollIntoViewIfNeeded();
        const anchor = history.locator('article[data-message-id]').first();
        const anchorId = await anchor.getAttribute('data-message-id');
        const anchorTop = (await anchor.boundingBox()).y;
        const chatUrl = page.url();
        await older.click();
        await history.getByText('History fixture 001', { exact: true }).waitFor({ state: 'attached' });
        check(page.url() === chatUrl, 'Incremental history replaced the current page');
        await page.locator('[data-chat-older-status]').filter({ hasText: 'Beginning of conversation' }).waitFor({ state: 'visible' });
        check(!(await older.isVisible()), 'Exhausted history link remains visible');
        check(await history.locator('article[data-message-id]').count() === 35, 'Older history missing or duplicated');
        const newTop = (await history.locator('article[data-message-id="' + anchorId + '"]').boundingBox()).y;
        check(Math.abs(newTop - anchorTop) < 50, 'Loading history displaced the visible anchor');
        check(await page.locator('textarea[name="body"]').inputValue() === 'Thanks for confirming.', 'History loading discarded draft');
        console.log('PASS: incremental chat history, scroll anchor and unsent draft');

        // Use a separate authenticated context and intercepted sync responses so
        // the fake clock cannot mark real fixture messages read or affect drafts.
        const chatPollingContext = await browser.newContext({
            storageState: await page.context().storageState(),
            viewport: { width: 1440, height: 900 },
            serviceWorkers: 'block',
        });
        try {
            const chatPollingPage = await chatPollingContext.newPage();
            await chatPollingPage.clock.install();
            await chatPollingPage.addInitScript(() => {
                window.qaChatHidden = false;
                Object.defineProperty(document, 'hidden', { configurable: true, get: () => window.qaChatHidden });
            });
            await chatPollingPage.goto(chatUrl);
            const syncPath = await chatPollingPage.locator('[data-chat-sync]').getAttribute('data-chat-sync');
            const syncUrl = new URL(syncPath, chatUrl).href;
            let chatRequests = 0;
            await chatPollingPage.route(url => url.href === syncUrl, async route => {
                chatRequests++;
                await route.fulfill({ status: 503, contentType: 'application/json', body: '{}' });
            });
            const draft = chatPollingPage.locator('textarea[name="body"]');
            await draft.fill('Draft survives refresh failures');
            const toggleChatVisibility = () => chatPollingPage.evaluate(() => {
                for (let i = 0; i < 4; i++) {
                    window.qaChatHidden = true;
                    document.dispatchEvent(new Event('visibilitychange'));
                    window.qaChatHidden = false;
                    document.dispatchEvent(new Event('visibilitychange'));
                }
            });
            await toggleChatVisibility();
            await chatPollingPage.clock.runFor(100);
            check(chatRequests === 0, 'Rapid tab switching triggered premature chat sync');
            const firstChatSync = chatPollingPage.waitForResponse(response => response.url() === syncUrl);
            await chatPollingPage.clock.fastForward(15000);
            await firstChatSync;
            await chatPollingPage.locator('[data-chat-status]').filter({ hasText: 'Could not refresh messages' }).waitFor();
            await chatPollingPage.clock.runFor(100);
            check(chatRequests === 1, 'Scheduled chat sync did not run exactly once');
            await toggleChatVisibility();
            await chatPollingPage.clock.runFor(100);
            check(chatRequests === 1, 'Tab switching bypassed chat failure backoff');
            await chatPollingPage.evaluate(() => {
                window.qaChatHidden = true;
                document.dispatchEvent(new Event('visibilitychange'));
                window.dispatchEvent(new PageTransitionEvent('pagehide', { persisted: true }));
            });
            await chatPollingPage.clock.fastForward(35000);
            check(chatRequests === 1, 'Hidden chat sent a sync request');
            await chatPollingPage.evaluate(() => {
                window.qaChatHidden = false;
                document.dispatchEvent(new Event('visibilitychange'));
            });
            await chatPollingPage.clock.runFor(100);
            check(chatRequests === 1, 'Suspended chat synced before pageshow');
            const resumedChatSync = chatPollingPage.waitForResponse(response => response.url() === syncUrl);
            await chatPollingPage.evaluate(() => {
                window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
            });
            await chatPollingPage.clock.runFor(100);
            await resumedChatSync;
            check(chatRequests === 2, 'Overdue chat sync did not resume exactly once');
            check(await draft.inputValue() === 'Draft survives refresh failures', 'Chat polling discarded the draft');

            // Hold an older-history request past its deadline. The same link
            // must remain usable after a timeout, without losing the composer.
            const historyLink = chatPollingPage.locator('[data-chat-older]');
            const historyUrl = await historyLink.evaluate(el => el.href);
            const historyMatches = url => url.href === historyUrl;
            const historyCount = await chatPollingPage.locator('article[data-message-id]').count();
            let releaseHistory;
            const stalledHistory = route => new Promise(resolve => {
                releaseHistory = resolve;
            }).then(() => route.abort().catch(() => {}));
            await chatPollingPage.route(historyMatches, stalledHistory);
            try {
                await Promise.all([
                    chatPollingPage.waitForRequest(request => historyMatches(new URL(request.url()))),
                    historyLink.click(),
                ]);
                check(await historyLink.getAttribute('aria-busy') === 'true', 'Pending history request was not marked busy');
                await chatPollingPage.clock.fastForward(16000);
                await chatPollingPage.locator('[data-chat-older-status]').filter({ hasText: 'Could not load older messages' }).waitFor();
                check(await historyLink.getAttribute('aria-busy') === null, 'Timed-out history request remained busy');
                check(await chatPollingPage.locator('article[data-message-id]').count() === historyCount, 'History timeout altered messages');
                check(await draft.inputValue() === 'Draft survives refresh failures', 'History timeout discarded the draft');
            } finally {
                releaseHistory?.();
                await chatPollingPage.unroute(historyMatches, stalledHistory);
            }
            await historyLink.click();
            await chatPollingPage.locator('[data-chat-older-status]').filter({ hasText: 'Beginning of conversation' }).waitFor();
            check(await chatPollingPage.locator('article[data-message-id]').count() === 35, 'History retry lost or duplicated messages');
            check(await draft.inputValue() === 'Draft survives refresh failures', 'History retry discarded the draft');
            console.log('PASS: older chat history timeout and retry preserve messages and draft');
        } finally {
            await chatPollingContext.close();
        }
        console.log('PASS: chat polling respects deadlines, failure backoff and page restoration');
        await page.locator('.chat-actions summary').click();
        await page.keyboard.press('Escape');
        check(!(await page.locator('.chat-actions').evaluate(el => el.open)), 'Escape did not dismiss chat options');
        check(await page.locator('textarea[name="body"]').inputValue() === 'Thanks for confirming.', 'Closing options discarded the draft');
        await page.locator('.chat-actions summary').click();
        await page.getByRole('button', { name: 'Block member', exact: true }).click();
        check(await page.getByText('New messages are blocked for this conversation.').isVisible(), 'Blocked chat state missing');
        await page.goto(host + '/account/blocked-members');
        await page.locator('.blocked-member-row summary').click();
        await page.getByRole('button', { name: 'Confirm unblock' }).click();
        check(await page.getByText('You have not blocked any members.').isVisible(), 'Unblock did not remove member');
        console.log('PASS: saved listing and job navigation, messaging search, responsive chat and block management');

        await page.setViewportSize({ width: 390, height: 900 });
        await page.goto(host + '/account/listings');
        const ownerListingStatuses = page.locator('.owner-status-navigation');
        check(await ownerListingStatuses.isVisible(), 'Listing status navigation hidden with search collapsed');
        check(await page.locator('.owner-search-disclosure').evaluate(el => !el.open), 'Default seller search expanded');
        const ownerPending = ownerListingStatuses.locator('a').filter({ hasText: 'Pending' });
        await ownerPending.click();
        await page.waitForURL(url => url.searchParams.get('status') === 'pending');
        check(await page.locator('.owner-search-disclosure').evaluate(el => !el.open), 'Status alone expanded seller search');
        await page.goto(host + '/account/listings?q=expired+selection+fixture');
        check(await page.locator('#listing-batch-status, input[form="listing-batch-status"]').count() === 0, 'Redundant seller bulk controls');
        check(await page.getByRole('button', { name: 'Renew for 7 days', exact: true }).count() === 1, 'Individual renewal control is missing');
        await page.goto(host + '/account/listings?q=private+photo+editor');
        const sellerFilters = page.locator('.owner-search-disclosure form[action="/account/listings"][method="get"]');
        check(await sellerFilters.locator('xpath=..').evaluate(el => !el.open), 'Seller filters should be collapsed');
        await sellerFilters.locator('xpath=..').locator(':scope > summary').click();
        const sellerAdvanced = sellerFilters.locator('.more-filters');
        check(!(await sellerAdvanced.evaluate(el => el.open)), 'Seller advanced filters should start collapsed');
        await sellerAdvanced.locator(':scope > summary').click();
        check(await sellerAdvanced.locator('input[name="reference"]').isVisible(), 'Seller reference filter not accessible');
        await sellerAdvanced.locator(':scope > summary').click();
        check(!(await sellerAdvanced.locator('input[name="reference"]').isVisible()), 'Seller reference filter did not collapse');
        await sellerFilters.locator('select[name="category"]').selectOption('furniture');
        await sellerFilters.getByRole('button', { name: 'Search', exact: true }).click();
        await page.waitForURL(url => url.searchParams.get('category') === 'furniture');
        const sellerSort = page.locator('form.browse-results-sort select[name="sort"]');
        await Promise.all([
            page.waitForURL(url => url.searchParams.get('category') === 'furniture' && url.searchParams.get('sort') === 'price-high'),
            sellerSort.selectOption('price-high'),
        ]);
        check(new URL(page.url()).searchParams.get('q') === 'private photo editor', 'Seller sorting lost the search terms');
        check(await sellerFilters.locator('xpath=..').evaluate(el => !el.open), 'Applied seller filters should stay collapsed');
        check(await page.locator('.seller-listing-card').count() === 1, 'Seller category search did not isolate the owned listing');
        const sellerCard = page.locator('.seller-listing-card');
        check(await sellerCard.evaluate(el => document.getElementById(el.getAttribute('aria-labelledby'))?.textContent === el.querySelector('h2').textContent), 'Seller card missing accessible listing context');
        for (const width of [320, 390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Seller inventory overflows at ' + width);
        }
        await page.setViewportSize({ width: 390, height: 900 });
        await page.getByRole('link', { name: 'Edit', exact: true }).click();
        const existing = page.locator('[data-existing-photo]');
        check(await existing.count() === 2, 'Existing photos missing from editor');
        const firstId = await existing.first().getAttribute('data-existing-photo');
        const secondId = await existing.nth(1).getAttribute('data-existing-photo');
        // Restored checkbox values must update the retained count and controls.
        await existing.nth(1).getByRole('checkbox', { name: 'Keep photo' }).evaluate(el => {
            el.checked = false;
            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
        });
        check(await existing.nth(1).locator('[data-existing-caption]').textContent() === 'Will be removed', 'Restored checkbox did not refresh removal caption');
        check(await existing.nth(1).locator('[data-existing-cover]').isDisabled(), 'Restored unchecked photo can still be made cover');
        await existing.nth(1).getByRole('checkbox', { name: 'Keep photo' }).evaluate(el => el.form.reset());
        await page.waitForFunction(() => [...document.querySelectorAll('[data-existing-photo] input')].every(el => el.checked)
            && document.querySelectorAll('.photo-will-remove').length === 0);
        check(await existing.nth(1).locator('[data-existing-cover]').isEnabled(), 'Reset did not restore existing photo controls');
        const existingCover = existing.nth(1).getByRole('button', { name: 'Make existing photo 2 the cover' });
        await existingCover.focus();
        await page.keyboard.press('Enter');
        check(await existing.first().getAttribute('data-existing-photo') === secondId, 'Existing cover did not move first');
        check(await existing.first().getByRole('checkbox', { name: 'Keep photo' }).evaluate(el => el === document.activeElement), 'Existing cover reorder lost focus');
        await existing.first().getByRole('checkbox', { name: 'Keep photo' }).evaluate(el => el.form.reset());
        await page.waitForFunction(id => document.querySelector('[data-existing-photo]').dataset.existingPhoto === id, firstId);
        check(await existing.first().locator('[data-existing-caption]').textContent() === 'Cover photo', 'Reset did not restore original cover');
        await existing.first().locator('[data-existing-later]').click();
        check(await existing.first().getAttribute('data-existing-photo') === secondId, 'Move later did not update existing photo order');
        await existing.nth(1).getByRole('checkbox', { name: 'Keep photo' }).uncheck();
        await page.locator('[data-listing-photos]').setInputFiles({ name: 'undo.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==', 'base64') });
        await page.getByRole('button', { name: 'Undo photo changes', exact: true }).click();
        check(await existing.first().getAttribute('data-existing-photo') === firstId && await existing.nth(1).getByRole('checkbox', { name: 'Keep photo' }).isChecked(), 'Undo did not restore saved photo order and selection');
        check(await page.locator('[data-listing-photos]').evaluate(el => el.files.length === 0), 'Undo retained new files');
        await existing.nth(1).locator('[data-existing-cover]').click();
        check(await existing.first().getAttribute('data-existing-photo') === secondId, 'Cover reorder after reset failed');
        await existing.nth(1).getByRole('checkbox', { name: 'Keep photo' }).uncheck();
        await page.getByRole('button', { name: 'Save changes' }).click();
        await page.waitForURL(url => url.pathname === '/account/listings');
        await page.goto(host + '/account/listings?q=private+photo+editor');
        await page.getByRole('link', { name: 'Edit', exact: true }).click();
        check(await existing.count() === 1 && await existing.first().getAttribute('data-existing-photo') === secondId, 'Saved photo removal or cover selection failed');
        console.log('PASS: existing listing photo cover and removal persisted through real form submission');
        for (const width of [320, 390, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            for (const path of ['/safety', '/privacy-overview', '/policies', '/contact?topic=news']) {
                check((await page.goto(host + path)).ok(), 'Help page unavailable: ' + path);
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Help page overflow: ' + path + ' at ' + width + 'px');
            }
            check(await page.locator('select[name="topic"]').inputValue() === 'news', 'Contact topic not retained');
        }
        console.log('PASS: help, safety, privacy and contact pages at four widths');
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(host + '/account/businesses');
            await page.getByRole('link', { name: 'Team', exact: true }).click();
            check(await page.getByRole('heading', { name: 'Browser QA Team team' }).isVisible(), 'Business team page missing');
            const workspace = page.getByRole('navigation', { name: 'Manage business' });
            check(await workspace.getByRole('link', { name: 'Team', exact: true }).getAttribute('aria-current') === 'page', 'Business workspace did not mark team');
            check(await workspace.getByRole('link', { name: 'Profile', exact: true }).isVisible(), 'Business profile shortcut missing');
            check(await workspace.getByRole('link', { name: 'Updates', exact: true }).isVisible(), 'Business updates shortcut missing');
            check(await workspace.getByRole('link', { name: 'Jobs', exact: true }).isVisible(), 'Business jobs shortcut missing');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Business team overflow');
            await page.getByLabel('Account email').fill('team-qa@example.test');
            await page.getByRole('checkbox', { name: /confirmed this account holder/ }).check();
            await page.getByRole('button', { name: 'Grant access' }).click();
            await page.getByText('Browser QA Teammate', { exact: true }).waitFor();
            const row = page.locator('.business-team-row').filter({ hasText: 'Browser QA Teammate' });
            await row.locator('summary').click();
            await row.locator('select[name="role"]').selectOption('manager');
            await row.getByRole('button', { name: 'Save role' }).click();
            check((await row.innerText()).includes('Manager'), 'Team role change failed');
            await row.locator('summary').click();
            await row.getByRole('button', { name: 'Confirm remove member' }).click();
            check(await row.count() === 0, 'Team removal failed');
            await page.goto(host + '/account/businesses');
            await page.getByRole('link', { name: 'Manage jobs' }).click();
            check(await page.locator('.owner-status-navigation').isVisible(), 'Job statuses hidden');
            check(await page.getByRole('navigation', { name: 'Manage business' }).getByRole('link', { name: 'Jobs', exact: true }).getAttribute('aria-current') === 'page', 'Business workspace did not mark jobs');
            await page.getByRole('link', { name: 'Reuse posting' }).click();
            check(await page.locator('input[name="title"]').inputValue() === 'Browser QA technician', 'Reusable posting did not retain title');
            check(await page.locator('input[name="closing_on"]').inputValue() === '', 'Reuse must require new closing date');
            const pay = page.locator('[data-job-pay]');
            await pay.locator('[name=pay_unit]').selectOption('hour');
            await pay.locator('[name=pay_min]').fill('30');
            await pay.locator('[name=pay_max]').fill('20');
            check(await pay.locator('[name=pay_max]').evaluate(el => el.validity.rangeUnderflow), 'Job max pay can be below min pay');
            await pay.locator('[name=pay_min]').fill('10');
            check(await pay.locator('[name=pay_max]').evaluate(el => el.validity.valid), 'Corrected job interval is still invalid');
            const applyUrl = page.locator('[name=apply_url]');
            await applyUrl.fill('http://example.test/application');
            check(await applyUrl.evaluate(el => el.validity.patternMismatch), 'Non-HTTPS application URL is accepted');
            await applyUrl.fill('https://example.test/application');
            check(await applyUrl.evaluate(el => el.validity.valid), 'HTTPS application URL is invalid');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Reuse posting overflow');
        }
        console.log('PASS: owner team grants, role changes and removals, reusable job forms at two widths');
        await page.goto(host + '/account/businesses');
        await page.getByRole('link', { name: 'Manage jobs' }).click();
        const managedJob = page.locator('.seller-listing-card').filter({ has: page.getByRole('heading', { name: 'Browser QA technician', exact: true }) });
        const deleteJob = managedJob.getByRole('button', { name: 'Delete job', exact: true });
        const deleteDialog = page.getByRole('dialog', { name: 'Delete job?', exact: true });
        check(await page.locator('[data-review-selection], input[name="jobs[]"], input[name="confirm_withdraw"]').count() === 0,
            'Bulk job management controls are still present');
        for (const width of [390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await deleteJob.focus();
            await deleteJob.press('Enter');
            await deleteDialog.waitFor();
            check(await deleteDialog.evaluate(dialog => {
                const rect = dialog.getBoundingClientRect();
                return dialog.open && rect.left >= 0 && rect.right <= innerWidth;
            }), 'Job deletion dialog overflows at ' + width);
            await deleteDialog.getByRole('button', { name: 'Cancel', exact: true }).click();
            await deleteDialog.waitFor({ state: 'hidden' });
            check(await deleteJob.evaluate(el => el === document.activeElement), 'Cancel did not restore focus to Delete job');
        }
        await deleteJob.click();
        await deleteDialog.getByRole('button', { name: 'Delete', exact: true }).click();
        await page.getByText('Job deleted.', { exact: true }).waitFor();
        check(await managedJob.locator('[data-status="withdrawn"]').innerText() === 'Deleted', 'Deleted job did not retain its history');
        console.log('PASS: individual job deletion, keyboard confirmation, cancellation, and history on mobile and desktop');
        await page.setViewportSize({ width: 390, height: 900 });
        await page.goto(host + '/account/businesses');
        await page.getByRole('link', { name: 'Manage profile' }).click();
        check(await page.getByRole('link', { name: 'Advertising requests' }).count() === 0, 'Deferred advertising link appears for an ordinary owner');
        const deferredWorkspace = new URL(page.url());
        deferredWorkspace.pathname += '/advertising';
        deferredWorkspace.search = '';
        check((await page.request.get(deferredWorkspace.toString(), { maxRedirects: 0 })).status() === 404, 'Deferred workspace accepts direct access');
        const token = await page.locator('input[name="_token"]').first().inputValue();
        check((await page.request.post(deferredWorkspace.toString(), { maxRedirects: 0, form: { _token: token } })).status() === 404, 'Ordinary owner can submit a deferred campaign');
        console.log('PASS: ordinary business owner has no advertising link and cannot open or submit a private campaign');
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto(host + '/account/data-export');
            check(await page.getByRole('heading', { name: 'Download my data' }).isVisible(), 'Account export unavailable');
            check(await page.locator('input[name="current_password"]').isVisible(), 'Export password confirmation unavailable');
            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Account export overflow');
        }
        console.log('PASS: private account export interface at three widths');
        await require('./member-push-controls.cjs')(browser, host, check);





    } catch (error) {
        try {
            await page.screenshot({ path: 'test-results/auth-qa-failure.png', fullPage: true });
        } catch {}
        console.error(error?.stack || error);
        process.exitCode = 1;
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
