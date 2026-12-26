const { chromium } = require('playwright');
const fs = require('node:fs');

(async () => {
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await context.newPage();
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    const hosts = ['http://canadamb.localhost:8000', 'http://brandonmb.localhost:8000'];
    try {
        fs.mkdirSync('test-results', { recursive: true });
        for (const host of hosts) {
            await page.setViewportSize({ width: 390, height: 900 });
            await page.goto(host);
            if (host === hosts[0]) {
                for (const width of [390, 1440]) {
                    await page.setViewportSize({ width, height: 900 });
                    const portal = page.locator('.home-portal-directory .home-portal-link').filter({ hasText: 'BrandonMB' });
                    check(await portal.getAttribute('href') === hosts[1] + '/', 'Homepage dedicated portal card must link directly to BrandonMB');
                    await portal.click();
                    await page.waitForURL(hosts[1] + '/');
                    await page.goto(host);
                }
                await page.setViewportSize({ width: 390, height: 900 });
            }
            await page.waitForFunction(async () => {
                if (!navigator.serviceWorker) return false;
                const registration = await navigator.serviceWorker.getRegistration('/');
                return registration?.active?.state === 'activated';
            }, null, { timeout: 15000 });
            const manifest = await page.evaluate(async () => {
                const link = document.querySelector('link[rel="manifest"]');
                return (await fetch(link.href)).json();
            });
            check(manifest.display === 'standalone' && manifest.scope === '/' && manifest.id === '/', 'Invalid standalone manifest: ' + host);
            check(manifest.icons.some(icon => icon.sizes === '512x512'), 'Missing large launcher icon');
            check(await page.locator('#pwa-install').isVisible(), 'App installation guidance missing');
            if (await page.locator('#pwa-install-button').innerText() === 'App installation help') {
                await page.locator('#pwa-install-button').click();
                check(await page.locator('#pwa-install-help').isVisible(), 'Installation help did not open');
            }
            console.log('PASS: per-domain standalone manifest and active network-only service worker: ' + host);

            // Exercise real light/dark/system choices and PWA chrome on both
            // origins. The second page shares only this browser context.
            const otherTab = await context.newPage();
            try {
                await otherTab.goto(host);
                await page.setViewportSize({ width: 320, height: 844 });
                await page.goto(host);
                for (const scheme of ['dark', 'light']) {
                    await page.evaluate(value => {
                        const choice = document.getElementById('theme-choice-mobile');
                        choice.value = value;
                        choice.dispatchEvent(new Event('change', { bubbles: true }));
                    }, scheme);
                    await otherTab.waitForFunction(value => document.documentElement.dataset.theme === value && document.getElementById('theme-choice')?.value === value, scheme);
                    check(await otherTab.locator('#theme-choice').inputValue() === scheme, 'Second-tab appearance selector did not update');
                    for (const width of [320, 1440]) {
                        await page.setViewportSize({ width, height: 844 });
                        for (const route of ['/', '/marketplace?view=all', '/community', '/jobs', '/businesses', '/events', '/news']) {
                            const response = await page.goto(host + route);
                            check(response?.ok(), 'Theme route unavailable: ' + host + route + ' HTTP ' + response?.status());
                            await page.waitForFunction(value => document.documentElement.dataset.theme === value && getComputedStyle(document.documentElement).colorScheme === value, scheme);
                            check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Theme layout overflow: ' + host + route + ' ' + width + ' ' + scheme);
                            // Check effective palette tokens from the loaded page, not just preset data.
                            if (route === '/' && width === 320) {
                                const failures = await page.evaluate(() => {
                                    const styles = getComputedStyle(document.documentElement);
                                    const luminance = token => {
                                        const hex = styles.getPropertyValue('--' + token).trim();
                                        if (!/^#[0-9a-f]{6}$/i.test(hex)) return NaN;
                                        const rgb = hex.slice(1).match(/../g).map(x => parseInt(x, 16) / 255)
                                            .map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4);
                                        return rgb[0] * .2126 + rgb[1] * .7152 + rgb[2] * .0722;
                                    };
                                    return [['text', 'page'], ['text', 'card'], ['muted', 'page'], ['muted', 'card'],
                                        ['muted', 'soft'], ['link', 'header'], ['link', 'soft'], ['button-text', 'button']]
                                        .filter(pair => {
                                            const values = pair.map(luminance);
                                            return !((Math.max(...values) + .05) / (Math.min(...values) + .05) >= 4.5);
                                        });
                                });
                                check(failures.length === 0, 'Effective theme contrast failed: ' + host + ' ' + scheme + ' ' + JSON.stringify(failures));
                            }
                            const meta = page.locator('meta[name="theme-color"]');
                            check((await meta.getAttribute('content')).toLowerCase() === (await meta.getAttribute('data-' + scheme + '-color')).toLowerCase(), 'PWA theme colour mismatch');
                        }
                    }
                }
                await page.evaluate(() => {
                    const choice = document.getElementById('theme-choice');
                    choice.value = 'system';
                    choice.dispatchEvent(new Event('change', { bubbles: true }));
                });
                await otherTab.waitForFunction(() => !document.documentElement.dataset.theme);
                for (const colorScheme of ['dark', 'light']) {
                    await page.emulateMedia({ colorScheme });
                    await page.waitForFunction(value => getComputedStyle(document.documentElement).colorScheme === value, colorScheme);
                    await page.waitForFunction(value => {
                        const meta = document.querySelector('meta[name="theme-color"]');
                        return meta.content.toLowerCase() === meta.getAttribute('data-' + value + '-color').toLowerCase();
                    }, colorScheme);
                }
                await page.emulateMedia({ colorScheme: null });
            } finally {
                await otherTab.close();
            }
            console.log('PASS: both appearance modes, same-origin tab synchronization, system colour scheme and responsive public modules: ' + host);

            for (const width of [320, 390, 768, 1024, 1280, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                await page.goto(host);
                const overflow = await page.evaluate(() => ({
                    width: document.documentElement.scrollWidth,
                    viewport: innerWidth,
                    elements: [...document.querySelectorAll('body *')].filter(el => {
                        const r = el.getBoundingClientRect();
                        return r.width && r.right > innerWidth + 1 && getComputedStyle(el).position !== 'fixed';
                    }).slice(0, 12).map(el => ({ tag: el.tagName, class: String(el.className).slice(0, 120), right: Math.round(el.getBoundingClientRect().right) })),
                }));
                check(overflow.width <= overflow.viewport,
                    'Horizontal overflow at ' + host + ' ' + width + ': ' + JSON.stringify(overflow));
                // The homepage search switches between genuine server-side GET routes.
                // Each mode has an independent form; switching requires no JavaScript.
                const homeSearch = page.locator('.home-unified-search');
                const homeDisclosure = page.locator('details.home-search-disclosure');
                check(await homeDisclosure.isVisible() && !(await homeDisclosure.evaluate(el => el.open)), 'Homepage search must start collapsed: ' + host + ' ' + width);
                check(await homeSearch.locator('form.home-search-form:visible').count() === 0, 'Collapsed homepage search exposed a form');
                await homeDisclosure.locator(':scope > summary').click();
                check(await homeSearch.isVisible(), 'Homepage local search missing: ' + host + ' ' + width);
                const propertySearch = await homeSearch.locator('input[value="real-estate"]').count() === 1;
                check(await homeSearch.locator('input[name="home-search-mode"]').count() === (propertySearch ? 7 : 6),
                    'Enabled search modes are missing: ' + host);
                check(await homeSearch.locator('form.home-search-form:visible').count() === 1,
                    'Only the selected search form should be visible');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    'Homepage search overflows viewport at ' + width);
                if (width === 390 || width === 1440) {
                    for (const [mode, action] of [
                        ['marketplace', '/marketplace'], ['businesses', '/businesses'],
                        ['community', '/community'], ['jobs', '/jobs'], ['news', '/news'], ['events', '/events'], ...(propertySearch ? [['real-estate', '/real-estate']] : [])
                    ]) {
                        await homeSearch.locator('label.home-search-mode').filter({ has: page.locator('input[value="' + mode + '"]') }).click();
                        const active = homeSearch.locator('form.home-search-form:visible');
                        check(await active.count() === 1 && await active.getAttribute('action') === action,
                            'Search mode did not activate real ' + mode + ' GET form at ' + width);
                        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                            'Search mode change overflows at ' + width + ': ' + mode);
                    }
                    await homeSearch.locator('label.home-search-mode').filter({
                        has: page.locator('input[value="marketplace"]')
                    }).click();
                }
                await homeDisclosure.locator(':scope > summary').click();
                check(!(await homeDisclosure.evaluate(el => el.open)), 'Homepage search failed to close');
                check(await page.getByRole('heading', { name: /Around (Manitoba|Brandon)/ }).isVisible(),
                    'Homepage community activity heading missing at ' + host + ' ' + width);
                check(await page.locator('.home-community-card').count() === 3,
                    'All enabled homepage community modules must show helpful cards even with no published posts');
                check(await page.locator('.home-community-card-footer a').count() === 3,
                    'Home community cards must have working discovery links');
                if (width <= 390) {
                    const cards = await page.locator('.home-community-card').evaluateAll(nodes =>
                        nodes.map(node => ({ width: node.getBoundingClientRect().width, left: node.getBoundingClientRect().left, right: node.getBoundingClientRect().right })));
                    check(cards.every(rect => rect.left >= 0 && rect.right <= width + 1 && rect.width >= width - 52),
                        'Mobile community cards are cramped/overflowing: ' + JSON.stringify(cards));
                }
                if (width < 1024) {
                    const hamburger = page.locator('#site-menu-open');
                    check(await hamburger.isVisible(), 'Tablet/mobile hamburger hidden: ' + width);
                    check(await hamburger.getAttribute('aria-expanded') === 'false', 'Closed drawer incorrectly announced as expanded');
                    await hamburger.focus();
                    await page.keyboard.press('Enter');
                    check(await hamburger.getAttribute('aria-expanded') === 'true', 'Open drawer not announced as expanded');
                    check(await page.locator('#site-menu-close').evaluate(node => node === document.activeElement), 'Initial drawer focus is not on close control');
                    check(await page.locator('#site-drawer').evaluate(node => node.open),
                        'Tablet/mobile drawer did not open: ' + width);
                    const mobileClock = page.locator('.drawer-local-context [data-manitoba-clock]');
                    check(await mobileClock.isVisible(), 'Manitoba clock missing in mobile drawer at ' + width);
                    check(await mobileClock.evaluate(clock => Number.isFinite(Date.parse(clock.dateTime))), 'Clock datetime is invalid');
                    check(await page.locator('.site-drawer-search input[name="q"]').isVisible(),
                        'Drawer has no Marketplace quick search at ' + width);
                    check(await page.locator('.site-drawer-post').isVisible(),
                        'Drawer has no clear Post a listing action at ' + width);
                    const drawerLayout = await page.evaluate(() => {
                        const dialog = document.getElementById('site-drawer');
                        const nav = dialog.querySelector('.site-drawer-nav');
                        return { dialogWidth: dialog.getBoundingClientRect().width,
                            viewport: innerWidth, overflow: getComputedStyle(nav).overflowY,
                            navHeight: nav.getBoundingClientRect().height };
                    });
                    check(drawerLayout.dialogWidth <= drawerLayout.viewport &&
                        drawerLayout.overflow === 'auto' && drawerLayout.navHeight > 0,
                        'Drawer is clipped or no longer scrolls as one menu: ' + JSON.stringify(drawerLayout));
                    await page.keyboard.press('Escape');
                    check(!(await page.locator('#site-drawer').evaluate(node => node.open)),
                        'Escape failed to close drawer: ' + width);
                    await page.waitForFunction(() => {
                        const opener = document.getElementById('site-menu-open');
                        return opener.getAttribute('aria-expanded') === 'false' && document.activeElement === opener;
                    });
                } else {
                    const desktopClock = page.locator('.local-context-bar [data-manitoba-clock]');
                    check(await desktopClock.isVisible(), 'Desktop local clock missing at ' + width);
                    // Compare the label and its own timestamp in one browser evaluation.
                    // Separate wall-clock reads can straddle the minute update boundary.
                    await page.waitForFunction(() => {
                        const clock = document.querySelector('.local-context-bar [data-manitoba-clock]');
                        if (!clock) return false;
                        const timestamp = Date.parse(clock.dateTime);
                        const age = Date.now() - timestamp;
                        if (!Number.isFinite(timestamp) || age < -1000 || age > 65000) return false;
                        const expected = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/Winnipeg', hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date(timestamp));
                        return clock.innerText.trim().toLowerCase() === expected.toLowerCase();
                    }, null, { timeout: 5000 }).catch(error => {
                        throw new Error('Desktop local clock is stale or has the wrong Manitoba time: ' + error.message);
                    });
                    const groups = page.locator('.desktop-nav-group');
                    check(await groups.count() === 2, 'Expected Businesses and Discussions desktop menus');
                    check(await page.locator('.navigation a.desktop-real-estate').isVisible(),
                        'Real Estate missing in primary desktop navigation');
                    const top = await page.evaluate(() => {
                        const actions = document.querySelector('.masthead .header-actions').getBoundingClientRect();
                        const brand = document.querySelector('.masthead .brand').getBoundingClientRect();
                        const search = document.querySelector('.header-search').getBoundingClientRect();
                        return { brandRight: brand.right, actionsLeft: actions.left, searchWidth: search.width,
                            actionsRight: actions.right, viewport: innerWidth };
                    });
                    check(top.brandRight <= top.actionsLeft && top.actionsRight <= top.viewport + 1,
                        'Masthead action controls overlap or extend past desktop viewport: ' + JSON.stringify(top));
                    if (width >= 1280) check(top.searchWidth >= 225,
                        'Desktop search is still too narrow: ' + JSON.stringify(top));
                    await groups.first().locator('summary').click();
                    check(await groups.first().evaluate(node => node.open), 'Business dropdown failed to open');
                    const layout = await page.evaluate(() => {
                        const nav = document.querySelector('.navigation nav');
                        const popup = document.querySelector('.desktop-nav-group[open] .desktop-nav-submenu');
                        const rect = popup.getBoundingClientRect();
                        return {
                            overflow: getComputedStyle(nav).overflowX,
                            viewport: innerWidth,
                            left: rect.left,
                            right: rect.right,
                            clip: rect.bottom > nav.getBoundingClientRect().bottom,
                        };
                    });
                    check(layout.overflow === 'visible', 'Desktop submenu clipped in scrolling nav');
                    check(layout.clip && layout.left >= 0 && layout.right <= layout.viewport,
                        'Desktop dropdown clipped/offscreen at ' + width);
                    await groups.nth(1).locator('summary').click();
                    check(!(await groups.first().evaluate(node => node.open)),
                        'Opening Discussions did not close Businesses');
                    await page.keyboard.press('Escape');
                    check(!(await groups.nth(1).evaluate(node => node.open)),
                        'Escape did not dismiss desktop dropdown');
                }
                if (width === 390 || width === 1440) {
                    await page.screenshot({
                        path: 'test-results/' + (host.includes('brandon') ? 'brandon' : 'province') + '-' + width + '.png',
                        fullPage: true,
                        animations: 'disabled',
                    });
                }
                await page.goto(host + '/marketplace');
                check(await page.getByRole('heading', { name: 'What are you looking for?' }).isVisible(),
                    'Category-first Marketplace missing at ' + host + ' ' + width);
                check(await page.locator('.market-category-card').count() >= 6,
                    'Main Marketplace categories are missing');
                check(await page.locator('.market-category-card').getByText('Real Estate', { exact: true }).isVisible(),
                    'Gated Real Estate category is not discoverable');
                check(await page.locator('.market-category-card .market-category-icon svg').count() >= 6,
                    'Marketplace category artwork is not using the shared vector icon set');
                check(await page.locator('.market-category-parent').count() >= 4,
                    'Main category cards must expose direct subcategory navigation');
                check(await page.locator('.market-compact-category').count() >= 2, 'Single-leaf categories should be compact');
                check(await page.locator('.market-category-children a').count() >= 16,
                    'Marketplace subcategory quick links are missing');
                check(await page.locator('.market-category-children a[href^="/marketplace?category=cars"]').isVisible(),
                    'Cars subcategory is not directly accessible from category chooser');
                check(await page.getByText('Coming later').isVisible(),
                    'Real Estate is missing its launch status');
                check(await page.locator('.market-category-card[href^="/real-estate"]').count() === 1,
                    'Dedicated Real Estate category is not linked');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    'Marketplace horizontal overflow at ' + host + ' ' + width);
                if (width <= 390) {
                    const categoryColumns = await page.locator('.market-category-parent').first().evaluate(node => ({
                        card: node.getBoundingClientRect().width,
                        viewport: innerWidth,
                        links: [...node.querySelectorAll('.market-category-children a')].length,
                    }));
                    check(categoryColumns.card >= width - 40 && categoryColumns.links >= 4,
                        'Mobile category hierarchy is cramped or incomplete: ' + JSON.stringify(categoryColumns));
                }
                if (width === 390 || width === 1440) {
                    await page.screenshot({
                        path: 'test-results/' + (host.includes('brandon') ? 'brandon' : 'province') +
                            '-marketplace-' + width + '.png',
                        fullPage: true,
                        animations: 'disabled',
                    });
                }
                await page.goto(host + '/real-estate');
                check(await page.getByRole('heading', { name: 'Real Estate' }).isVisible(),
                    'Dedicated Real Estate section is missing at ' + host + ' ' + width);
                check(await page.getByText('Property listings are being prepared').isVisible(),
                    'Real Estate public-availability status missing');
                check(await page.locator('form[action="/real-estate"] select[name="transaction"]').count() === 1,
                    'Real Estate sale/rent filters missing');
                const estateOverflow = await page.evaluate(() => ({
                    width: innerWidth,
                    scrollWidth: document.documentElement.scrollWidth,
                    offenders: [...document.querySelectorAll('body *')]
                        .filter(el => el.getBoundingClientRect().right > innerWidth + 1)
                        .slice(0, 5)
                        .map(el => ({ tag: el.tagName, class: String(el.className).slice(0, 110) }))
                }));
                check(estateOverflow.scrollWidth <= estateOverflow.width,
                    'Real Estate horizontal overflow at ' + host + ' ' + width + ': ' + JSON.stringify(estateOverflow.offenders));
                if (width === 390 || width === 1440) {
                    await page.screenshot({
                        path: 'test-results/' + (host.includes('brandon') ? 'brandon' : 'province') +
                            '-real-estate-' + width + '.png',
                        fullPage: true, animations: 'disabled',
                    });
                }
                await page.goto(host + '/marketplace');
                await page.locator('.market-parent-copy a[href="/marketplace?group=vehicles"]').click();
                check(await page.getByRole('heading', { name: 'Vehicles & Motors' }).isVisible(),
                    'Main category does not open subcategories');
                await page.locator('a[href="/marketplace?category=cars"]').click();
                check(new URL(page.url()).searchParams.get('category') === 'cars',
                    'Subcategory did not preserve legacy listing URL');
                if (width === 390) {
                    const categoryForm = page.locator('form.filter-bar[action="/marketplace"]');
                    const checkActiveFilters = async () => {
                        const details = page.locator('details.search-disclosure').filter({ has: categoryForm });
                        check(await details.evaluate(el => !el.open), 'Marketplace filters should start collapsed');
                        await details.locator(':scope > summary').click();
                    };
                    await checkActiveFilters();
                    const mileage = categoryForm.locator('input[name="mileage_max"]');
                    await mileage.waitFor({ state: 'visible' });
                    await mileage.fill('80000');
                    await categoryForm.locator('input[name="year_min"]').fill('2015');
                    await categoryForm.getByRole('button', { name: 'Search', exact: true }).click();
                    await page.waitForURL(url => url.searchParams.get('mileage_max') === '80000');
                    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Vehicle detail filters overflow mobile');
                    await checkActiveFilters();
                    await categoryForm.locator('select[name="category"]').selectOption('furniture');
                    check(await mileage.isDisabled(), 'Unrelated category must disable mileage filter');
                    await categoryForm.getByRole('button', { name: 'Search', exact: true }).click();
                    await page.waitForURL(url => url.searchParams.get('category') === 'furniture');
                    check(!new URL(page.url()).searchParams.has('mileage_max'), 'Unrelated vehicle filter was submitted');
                    await checkActiveFilters();
                    await categoryForm.locator('select[name="category"]').selectOption('gaming');
                    const platform = categoryForm.locator('input[name="platform"]');
                    await platform.waitFor({ state: 'visible' });
                    await platform.fill('PlayStation');
                    const advanced = categoryForm.locator('.more-filters');
                    check(!(await advanced.evaluate(el => el.open)), 'Marketplace advanced filters should be secondary');
                    await advanced.locator('summary').click();
                    await categoryForm.locator('select[name="condition"]').selectOption('good');
                    await categoryForm.getByRole('button', { name: 'Search', exact: true }).click();
                    await page.waitForURL(url => url.searchParams.get('platform') === 'PlayStation' && url.searchParams.get('condition') === 'good');
                    await checkActiveFilters();
                    check(!(await advanced.evaluate(el => el.open)), 'Advanced filters opened after applying a filter');
                    await advanced.locator('summary').click();
                    check(await categoryForm.locator('select[name="condition"]').inputValue() === 'good', 'Applied condition was not retained');
                    check(await categoryForm.locator('select[name="condition"]').isVisible(), 'Applied advanced filter cannot be reopened');
                    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Gaming filters overflow mobile');
                }
                if (width === 320 || width === 390 || width === 1440) {
                    for (const [path, primary, advancedField] of [
                        ['/jobs', 'q', 'sort'], ['/businesses', 'q', 'sort'], ['/news', 'q', 'period']
                    ]) {
                        await page.goto(host + path);
                        const form = page.locator('form.filter-bar[action="' + path + '"]');
                        const sidebar = page.locator('.browse-sidebar').filter({ has: form });
                        if (!(await sidebar.evaluate(el => el.open))) {
                            await sidebar.locator(':scope > summary').click();
                        }
                        check(await form.locator('[name="' + primary + '"]').isVisible(), 'Primary filter hidden: ' + path);
                        const more = form.locator('.more-filters');
                        check(!(await more.evaluate(el => el.open)), 'Advanced filters initially expanded: ' + path);
                        check(await more.locator('[name="' + advancedField + '"]').count() === 1, 'Advanced control missing: ' + path);
                        await more.locator('summary').click();
                        check(await more.locator('[name="' + advancedField + '"]').isVisible(), 'Advanced field inaccessible: ' + path);
                        if (path === '/jobs') {
                            if (host === hosts[1]) {
                                const nearby = form.getByRole('link', { name: 'Browse within 50 km on CanadaMB' });
                                check(await nearby.isVisible(), 'Local job radius link missing');
                                const target = new URL(await nearby.getAttribute('href'), host);
                                check(target.origin === hosts[0] && target.pathname === '/jobs' && target.searchParams.get('radius') === '50' && target.searchParams.get('location') === 'Brandon', 'Invalid local job radius link');
                                check(await nearby.evaluate(el => el.scrollWidth <= el.clientWidth + 1), 'Local job radius link overflows its own track');
                                check(await form.locator('[name="radius"]').count() === 0, 'Local jobs must not expose network radius filtering');
                            } else {
                                const radius = form.getByRole('combobox', { name: 'Search radius' });
                                check(await radius.isVisible(), 'Network job radius control missing');
                                check(await radius.isDisabled(), 'Radius must be disabled without a selected community');
                            }
                        }
                        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Expanded filters overflow: ' + host + path + ' ' + width);
                    }
                    await page.goto(host + '/jobs?sort=deadline');
                    const activeJobs = page.locator('form.filter-bar[action="/jobs"]');
                    const activeJobSidebar = page.locator('details.browse-sidebar');
                    check(!(await activeJobSidebar.evaluate(el => el.open)), 'Active job sort opened the filter panel');
                    await activeJobSidebar.locator(':scope > summary').click();
                    const activeJobAdvanced = activeJobs.locator('.more-filters');
                    check(!(await activeJobAdvanced.evaluate(el => el.open)), 'Active job sort opened advanced filters');
                    await activeJobAdvanced.locator(':scope > summary').click();
                    check(await activeJobs.locator('select[name="sort"]').isVisible(), 'Active job sort could not be reopened');
                    check(await activeJobs.locator('select[name="sort"]').inputValue() === 'deadline', 'Active job sort was not retained');
                    await page.goto(host + '/news?period=7');
                    check(!(await page.locator('form.filter-bar[action="/news"] .more-filters').evaluate(el => el.open)), 'Active advanced filters should start closed');
                    if (width === 390) {
                        // Use an isolated DOM-only fixture with real site JS; no request or data mutation.
                        await page.evaluate(() => {
                            const form = document.createElement('form');
                            form.id = 'validation-disclosure-fixture';
                            form.innerHTML = '<details><summary>Outer</summary><details><summary>Inner</summary><label id="fixture-label" for="fixture-input">Required example</label><input id="fixture-input" name="example" required></details></details>';
                            document.querySelector('main').append(form);
                        });
                        const fixture = page.locator('#validation-disclosure-fixture');
                        await fixture.locator('label .required-marker').waitFor({ state: 'attached' });
                        const field = fixture.locator('input');
                        await field.evaluate(input => input.reportValidity());
                        check(await fixture.locator('details[open]').count() === 2, 'Invalid field did not reveal nested disclosures');
                        check(await field.getAttribute('aria-invalid') === 'true', 'Revealed field missing invalid state');
                        const described = await field.getAttribute('aria-describedby');
                        check(!!described && await fixture.locator('[id="' + described + '"]').count() === 1, 'Native error description missing');
                        await field.fill('Valid');
                        check(await field.getAttribute('aria-invalid') === null, 'Corrected field retained invalid state');
                        await field.fill('');
                        await field.evaluate(input => {
                            input.reportValidity();
                            input.value = 'Restored value';
                            window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true }));
                        });
                        await fixture.locator('.native-field-error').waitFor({ state: 'detached' });
                        check(await field.getAttribute('aria-invalid') === null, 'Restored valid field retained native error');
                        check(await field.inputValue() === 'Restored value', 'Restoration modified the input');
                        await field.fill('');
                        await field.evaluate(input => {
                            input.reportValidity();
                            input.defaultValue = 'Default value';
                            input.form.reset();
                        });
                        await fixture.locator('.native-field-error').waitFor({ state: 'detached' });
                        check(await field.getAttribute('aria-invalid') === null && await field.inputValue() === 'Default value', 'Form reset retained invalid feedback');
                        await field.fill('');
                        await field.evaluate(input => { input.reportValidity(); input.required = false; });
                        await fixture.locator('.native-field-error').waitFor({ state: 'detached' });
                        check(await field.getAttribute('aria-invalid') === null, 'Optional field retained native error');
                        await field.evaluate(input => { input.required = true; input.reportValidity(); });
                        await fixture.locator('.native-field-error').waitFor({ state: 'attached' });
                        await field.evaluate(input => { input.closest('details').querySelector('input').disabled = true; });
                        await fixture.locator('.native-field-error').waitFor({ state: 'detached' });
                        check(await field.getAttribute('aria-invalid') === null, 'Disabled field retained native invalid state');
                        check(await field.getAttribute('aria-describedby') === null, 'Disabled field retained obsolete error description');
                        await field.evaluate(input => { input.disabled = false; input.reportValidity(); });
                        await fixture.locator('.native-field-error').waitFor({ state: 'attached' });
                        await field.evaluate(input => input.remove());
                        await fixture.locator('.native-field-error').waitFor({ state: 'detached' });
                        await fixture.locator('label .required-marker').waitFor({ state: 'detached' });
                        await fixture.evaluate(form => form.remove());
                        // Required radio groups must follow their owning form,
                        // including external fields and disabled fieldsets.
                        await page.evaluate(() => {
                            const wrapper = document.createElement('div');
                            wrapper.id = 'radio-marker-fixture';
                            wrapper.innerHTML = '<form id="radio-owner-a"><fieldset><label id="radio-required-label">Required<input id="radio-required" type="radio" name="choice" value="a" required></label></fieldset><label id="radio-peer-label">Peer<input type="radio" name="choice" value="b"></label></form><label id="radio-external-label">External<input form="radio-owner-a" type="radio" name="choice" value="c"></label><form id="radio-owner-b"><label id="radio-unrelated-label">Other form<input type="radio" name="choice" value="d"></label></form>';
                            document.querySelector('main').append(wrapper);
                        });
                        const radioFixture = page.locator('#radio-marker-fixture');
                        for (const label of ['#radio-required-label', '#radio-peer-label', '#radio-external-label']) {
                            await radioFixture.locator(label + ' .required-marker').waitFor({ state: 'attached' });
                        }
                        check(await radioFixture.locator('#radio-unrelated-label .required-marker').count() === 0, 'Radio marker leaked between forms');
                        await radioFixture.locator('fieldset').evaluate(fieldset => { fieldset.disabled = true; });
                        await radioFixture.locator('.required-marker').first().waitFor({ state: 'detached' });
                        check(await radioFixture.locator('.required-marker').count() === 0, 'Disabled required radio still marked its group');
                        await radioFixture.locator('fieldset').evaluate(fieldset => { fieldset.disabled = false; });
                        await radioFixture.locator('#radio-external-label .required-marker').waitFor({ state: 'attached' });
                        await radioFixture.locator('#radio-required').evaluate(input => { input.required = false; });
                        await radioFixture.locator('#radio-peer-label .required-marker').waitFor({ state: 'detached' });
                        check(await radioFixture.locator('.required-marker').count() === 0, 'Optional radio group retained markers');
                        await radioFixture.evaluate(wrapper => wrapper.remove());
                    }
                }
                // Discussion hub and its vertical, expandable events calendar
                // must remain usable at the same six responsive widths.
                await page.goto(host + '/community');
                check(await page.getByRole('heading', { name: 'Discussions', exact: true }).isVisible(),
                    'Discussions hub missing at ' + host + ' ' + width);
                check(await page.locator('.discussion-hub').isVisible(),
                    'Responsive discussion layout is missing');
                check(await page.locator('.discussion-events').isVisible(),
                    'Events timeline is not integrated into Discussions');
                check(await page.locator('.discussion-empty-actions a[href="/community/new"]').count() > 0,
                    'Empty discussions have no useful first-post action');
                check(await page.locator('#forum-topic option').count() >= 6,
                    'Discussion topics are missing their browse categories');
                check(await page.locator('a[href="/community/new?type=event"]').count() > 0,
                    'No event-request entry point from Discussions');
                check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                    'Discussions overflow at ' + host + ' ' + width);
                if (width === 390 || width === 1440) {
                    await page.screenshot({
                        path: 'test-results/' + (host.includes('brandon') ? 'brandon' : 'province') +
                            '-discussions-' + width + '.png',
                        fullPage: true,
                        animations: 'disabled',
                    });
                }
                if (host.includes('canadamb') && width === 390) {
                    await page.goto(host + '/marketplace?location=brandon');
                    check(await page.getByRole('heading', { name: 'What are you looking for?' }).isVisible(),
                        'Location-only visit did not open the category chooser');
                    await page.locator('.market-parent-copy a[href="/marketplace?group=vehicles&location=brandon"]').click();
                    await page.locator('a[href="/marketplace?category=cars&location=brandon"]').click();
                    check(new URL(page.url()).searchParams.get('location') === 'brandon',
                        'Location was lost while selecting a subcategory');
                }
            }
        }
        console.log('PASS: desktop menus, Marketplace, Real Estate and Discussions/Events on both hosts at six widths');
    } catch (error) {
        try { await page.screenshot({ path: 'test-results/prelaunch-nav-failure.png', fullPage: true }); } catch {}
        console.error(error?.stack || error);
        process.exitCode = 1;
    } finally {
        await context.close();
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
