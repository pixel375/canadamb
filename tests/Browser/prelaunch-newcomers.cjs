const { chromium } = require('playwright');
const fs = require('node:fs');

(async () => {
    const browser = await chromium.launch({ headless: true });
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    fs.mkdirSync('test-results', { recursive: true });
    try {
        for (const width of [320, 390, 1024, 1440]) {
            for (const host of ['http://canadamb.localhost:8002', 'http://brandonmb.localhost:8002']) {
                const context = await browser.newContext({ viewport: { width, height: 900 }, javaScriptEnabled: false });
                try {
                    const page = await context.newPage();
                    // A real user can scroll a visible target away from the fixed tab bar.
                    // Use centered scrolling, then verify the target actually receives the click.
                    const tap = async (target, label) => {
                        await target.evaluate(el => el.scrollIntoView({ block: 'center', inline: 'nearest', behavior: 'instant' }));
                        const hit = await target.evaluate(el => {
                            // A wrapped inline link has several real line rectangles.
                            // Its union bounding box can include whitespace outside the link.
                            const candidates = [...el.getClientRects()].filter(r => r.width > 0 && r.height > 0).map(r => {
                                const x = r.left + r.width / 2;
                                const y = r.top + r.height / 2;
                                const node = document.elementFromPoint(x, y);
                                return { x, y, reachable: !!node && (node === el || el.contains(node)), interceptedBy: node?.outerHTML.slice(0, 180) };
                            });
                            return candidates.find(point => point.reachable) || { reachable: false, candidates };
                        });
                        check(hit.reachable, label + ' obstructed at ' + width + ' on ' + host + ': ' + JSON.stringify(hit));
                        check(await target.isVisible() && await target.isEnabled(), label + ' is not actionable');
                        const navigates = await target.evaluate(el => el.matches('a[href]') ||
                            (el.form && (el.type === 'submit' || el.type === 'image')));
                        if (navigates) {
                            await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.mouse.click(hit.x, hit.y)]);
                        } else {
                            await page.mouse.click(hit.x, hit.y);
                        }
                    };
                    const assertLayout = async (label) => {
                        const layout = await page.evaluate(() => ({
                            viewport: innerWidth, scrollWidth: document.documentElement.scrollWidth,
                            offenders: [...document.querySelectorAll('main *')]
                                .filter(el => el.getBoundingClientRect().right > innerWidth + 1)
                                .slice(0, 12).map(el => ({ tag: el.tagName, class: String(el.className).slice(0, 120), text: (el.textContent || '').trim().slice(0, 100), right: el.getBoundingClientRect().right, whiteSpace: getComputedStyle(el).whiteSpace }))
                        }));
                        if (layout.scrollWidth > layout.viewport + 1) {
                            await page.screenshot({ path: 'test-results/newcomer-overflow-' + (host.includes('brandon') ? 'brandon' : 'province') + '-' + width + '.png', fullPage: true });
                        }
                        check(layout.scrollWidth <= layout.viewport + 1,
                            label + ' overflows at ' + width + ' on ' + host + ': ' + JSON.stringify(layout));
                        check(new URL(page.url()).origin === host, label + ' unexpectedly switched domains');
                    };
                    const newsScope = host.includes('brandon') ? '' : '?location=winnipeg';
                    await page.goto(host + '/' + newsScope);
                    const explore = page.locator('.home-explore-links');
                    const order = ['Marketplace', 'Real Estate', 'Discussions', 'Events', 'Businesses', 'Jobs', 'News', 'Communities'];
                    for (const columns of width === 320 ? [2, 1] : [2]) {
                        const shortcuts = await explore.evaluate((grid, columns) => {
                            const previousColumns = grid.style.gridTemplateColumns;
                            // Check the same DOM order when the grid has a single column.
                            if (columns === 1) grid.style.gridTemplateColumns = 'minmax(0, 1fr)';
                            const positions = [...grid.querySelectorAll('.home-explore-link')].map(link => {
                                const { left, top } = link.getBoundingClientRect();
                                return { name: link.querySelector('strong').textContent.trim(), left, top };
                            });
                            grid.style.gridTemplateColumns = previousColumns;
                            return positions;
                        }, columns);
                        check(shortcuts.map(link => link.name).join('|') === order.join('|'), 'Explore shortcut order is wrong');
                        check(shortcuts.slice(1).every((link, offset) => {
                            const previous = shortcuts[offset];
                            return (offset + 1) % columns === 0 ? link.top > previous.top : link.top === previous.top && link.left > previous.left;
                        }), 'Explore shortcuts are out of visual order in the ' + columns + '-column grid');
                    }
                    const newsShortcut = explore.getByRole('link', { name: /^News/ });
                    check(await newsShortcut.getAttribute('href') === '/news' + newsScope, 'Homepage News shortcut lost its scope');
                    await assertLayout('Homepage with the News shortcut');
                    await tap(newsShortcut, 'Explore News shortcut');
                    check(new URL(page.url()).pathname === '/news' && new URL(page.url()).search === newsScope, 'News shortcut did not open scoped News');
                    await assertLayout('News shortcut destination');
                    await page.goto(host);
                    check(await page.locator('.home-explore-link[href="/move-to-manitoba"]').count() === 0, 'Newcomer card should not occupy the homepage feature grid');
                    const footerLink = page.locator('footer.site-footer').getByRole('link', { name: 'Move to Manitoba', exact: true });
                    check(await footerLink.count() === 1 && await footerLink.isVisible(), 'Missing newcomer footer link');
                    await assertLayout('Homepage');
                    if (width >= 1024) {
                        const primaryLink = page.getByRole('navigation', { name: 'Primary navigation' })
                            .getByRole('link', { name: 'Move to Manitoba', exact: true });
                        await tap(primaryLink, 'Newcomer primary navigation link');
                    } else {
                        await tap(footerLink, 'Newcomer footer link');
                    }
                    check(await page.getByRole('heading', { name: 'Move to Manitoba', exact: true }).isVisible(), 'Missing newcomer hub');
                    await assertLayout('Newcomer hub');
                    const navigation = page.getByRole('navigation', { name: 'Move to Manitoba guide' });
                    check(await navigation.getByRole('link').count() === 4, 'Expected four guide pages');
                    check(await page.locator('img[src="/images/manitoba.webp"]').evaluate(el => el.naturalWidth > 0), 'Manitoba photo did not load');
                    for (const [label, title, slug, officialResource] of [
                        ['Communities and housing', 'Communities and housing', 'communities-and-housing', 'Manitoba Residential Tenancies Branch'],
                        ['Work and transportation', 'Work and transportation', 'work-and-transportation', 'Manitoba Public Insurance for new residents'],
                        ['Daily life', 'Daily life and newcomer resources', 'daily-life', 'Manitoba forecasts (Environment Canada)'],
                    ]) {
                        const link = navigation.getByRole('link', { name: label, exact: true });
                        await tap(link, label);
                        check(new URL(page.url()).pathname === '/move-to-manitoba/' + slug, 'Guide page path is wrong: ' + label);
                        check(await page.getByRole('heading', { name: title, exact: true }).isVisible(), 'Guide page missing: ' + label);
                        check(await link.getAttribute('aria-current') === 'page', 'Guide navigation did not identify current page: ' + label);
                        check(await page.getByRole('link', { name: officialResource, exact: true }).isVisible(), 'Missing official resource: ' + label);
                        if (slug === 'communities-and-housing') {
                            check(await page.locator('img[src="/images/brandon.webp"]').evaluate(el => el.naturalWidth > 0), 'Brandon photo did not load');
                        }
                        await assertLayout(label);
                    }
                    await tap(navigation.getByRole('link', { name: 'Overview', exact: true }), 'Guide overview');
                    await tap(page.getByRole('link', { name: 'Browse newcomer discussions' }), 'Discussion link');
                    check(await page.getByRole('heading', { name: 'Newcomer discussions', exact: true }).isVisible(), 'Dedicated discussions missing');
                    check(await page.getByText('Community experiences, not official immigration advice.').isVisible(), 'Community safety notice missing');
                    const composer = page.locator('.discussion-intro-actions a[href^="/community/new?"]').first();
                    check((await composer.getAttribute('href')).includes('category=newcomers'), 'Composer category not preset');
                    check((await composer.getAttribute('href')).includes('location=') === !host.includes('brandon'), 'Composer location scope incorrect');
                    const discussionSearch = page.locator('form[action="/move-to-manitoba/discussions"]');
                    const discussionSearchDisclosure = page.locator('details').filter({ has: discussionSearch }).last();
                    if (await discussionSearchDisclosure.count() && !(await discussionSearchDisclosure.evaluate(el => el.open))) await discussionSearchDisclosure.locator(':scope > summary').click();
                    await discussionSearch.locator('input[name="q"]').fill('newcomer fixture not present');
                    await discussionSearch.locator('select[name="topics"]').selectOption('unanswered');
                    await discussionSearch.locator('select[name="country"]').selectOption('IN');
                    await discussionSearch.locator('select[name="subject"]').selectOption('housing');
                    await tap(discussionSearch.getByRole('button', { name: 'Search', exact: true }), 'Discussion search');
                    check(new URL(page.url()).searchParams.get('topics') === 'unanswered', 'Topic filter not submitted');
                    check(new URL(page.url()).searchParams.get('country') === 'IN' && new URL(page.url()).searchParams.get('subject') === 'housing', 'Newcomer search shortcuts not submitted');
                    check(await page.getByRole('heading', { name: 'No matching newcomer discussions yet' }).isVisible(), 'Missing filtered empty state');
                    await assertLayout('Newcomer discussions');
                    await page.screenshot({ path: 'test-results/newcomers-' + (host.includes('brandon') ? 'brandon' : 'province') + '-' + width + '.png', fullPage: true, animations: 'disabled' });
                    const response = await page.goto(host + '/move-to-manitoba/countries/india');
                    check(response.request().redirectedFrom() !== null, 'Retired country guide did not redirect');
                    check(new URL(page.url()).pathname === '/move-to-manitoba', 'Retired country guide did not reach overview');
                    await assertLayout('Redirected guide overview');
                    await page.goto(host + '/move-to-manitoba/checklists/settle');
                    check(new URL(page.url()).pathname === '/move-to-manitoba/daily-life', 'Retired settlement checklist did not reach daily life');
                    await assertLayout('Redirected daily life guide');
                    console.log('PASS: private guide pages, legacy links, discussions and no-JS layout: ' + host + ' ' + width);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
