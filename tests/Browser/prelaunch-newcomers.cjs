const { chromium } = require('playwright');
const fs = require('node:fs');

(async () => {
    const browser = await chromium.launch({ headless: true });
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    fs.mkdirSync('test-results', { recursive: true });
    try {
        for (const width of [320, 390, 1440]) {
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
                    await page.goto(host);
                    check(await page.locator('.home-explore-link[href="/move-to-manitoba"]').count() === 0, 'Newcomer card should not occupy the homepage feature grid');
                    const footerLink = page.locator('footer.site-footer').getByRole('link', { name: 'Move to Manitoba', exact: true });
                    check(await footerLink.count() === 1 && await footerLink.isVisible(), 'Missing newcomer footer link');
                    await assertLayout('Homepage');
                    await tap(footerLink, 'Newcomer footer link');
                    check(await page.getByRole('heading', { name: 'Move to Manitoba', exact: true }).isVisible(), 'Missing newcomer hub');
                    await assertLayout('Newcomer hub');
                    const search = page.locator('form[action="/move-to-manitoba"]');
                    const searchDisclosure = page.locator('details').filter({ has: search }).last();
                    if (await searchDisclosure.count() && !(await searchDisclosure.evaluate(el => el.open))) await searchDisclosure.locator(':scope > summary').click();
                    await search.locator('input[name="q"]').fill('India');
                    await tap(search.getByRole('button', { name: 'Search countries' }), 'Country search');
                    check(await page.locator('a[href="/move-to-manitoba/countries/india"]').isVisible(), 'Country search did not return India');
                    check(await page.locator('a[href="/move-to-manitoba/countries/germany"]').count() === 0, 'Country search failed to filter results');
                    await tap(page.locator('a[href="/move-to-manitoba/countries/india"]'), 'Country link');
                    check(await page.getByRole('heading', { name: 'Moving from India', exact: true }).isVisible(), 'Country page missing');
                    check(await page.getByRole('heading', { name: 'Canadian mission directory' }).isVisible(), 'Missing official contacts');
                    await assertLayout('Country guide');
                    check(await page.getByRole('heading', { name: 'Source-linked research notes' }).isVisible(), 'Missing independently dated research notes');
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
                    await page.goto(host + '/move-to-manitoba/pathways/skilled-worker-overseas');
                    check(await page.getByRole('heading', { name: 'Research this pathway' }).isVisible(), 'Structured pathway guide missing');
                    check(await page.getByRole('heading', { name: '1. Check the provincial pathway' }).isVisible(), 'Ordered research stage missing');
                    await assertLayout('Pathway guide');
                    await page.goto(host + '/move-to-manitoba/country-directory?q=Thailand');
                    check(await page.locator('[data-country-code="TH"]').isVisible(), 'Worldwide directory search missing result');
                    await assertLayout('Worldwide country results');
                    await tap(page.locator('[data-country-code="TH"] a'), 'Worldwide directory result');
                    check(await page.getByText('No country-specific guide has been reviewed', { exact: false }).isVisible(), 'Unresearched country warning missing');
                    await assertLayout('Worldwide directory fallback');
                    await page.goto(host + '/move-to-manitoba/countries/colombia');
                    check(await page.getByRole('heading', { name: 'Moving from Colombia' }).isVisible(), 'Expanded country page missing');
                    await assertLayout('Expanded country guide');
                    await page.goto(host + '/move-to-manitoba/prepare');
                    await tap(page.getByRole('link', { name: 'Open planning checklist' }), 'Preparation checklist');
                    await assertLayout('Preparation checklist');
                    const boxes = page.locator('.newcomer-checklist input[type="checkbox"]');
                    check(await boxes.count() >= 10, 'Planning checklist missing tasks');
                    await tap(boxes.first(), 'Planning checkbox');
                    check(await boxes.first().isChecked(), 'Native planning checkbox did not toggle');
                    await page.emulateMedia({ media: 'print' });
                    check(!await page.locator('.site-header').isVisible() && !await page.locator('.site-footer').isVisible(), 'Print layout includes portal chrome');
                    check(await page.locator('.checklist-print-url').first().isVisible(), 'Printed checklist missing official URL');
                    await page.emulateMedia({ media: 'screen' });
                    await page.goto(host + '/move-to-manitoba/settle');
                    await assertLayout('Settlement guide');
                    const researchDetails = page.locator('[data-newcomer-research-details]');
                    check(await researchDetails.count() === 1, 'Long research section not grouped');
                    check(!await researchDetails.evaluate(el => el.open), 'Long research section should start collapsed');
                    await tap(researchDetails.locator('summary'), 'Research disclosure');
                    check(await researchDetails.evaluate(el => el.open), 'Research disclosure did not open without JavaScript');
                    check(await researchDetails.locator('a[href="https://www.edu.gov.mb.ca/k12/finance/temprespolicy.html"]').isVisible(), 'Official school source inaccessible');
                    await assertLayout('Expanded settlement research');
                    await page.goto(host + '/move-to-manitoba/checklists/settle');
                    await assertLayout('Settlement checklist');
                    console.log('PASS: private newcomer navigation, filters, checklists and no-JS layout: ' + host + ' ' + width);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
