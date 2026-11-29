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
                    const card = page.locator('.home-explore-link[href="/move-to-manitoba"]');
                    check(await card.count() === 1 && await card.isVisible(), 'Missing newcomer homepage card');
                    await assertLayout('Homepage');
                    await card.click();
                    check(await page.getByRole('heading', { name: 'Move to Manitoba', exact: true }).isVisible(), 'Missing newcomer hub');
                    await assertLayout('Newcomer hub');
                    const search = page.locator('form[action="/move-to-manitoba"]');
                    await search.locator('input[name="q"]').fill('India');
                    await search.getByRole('button', { name: 'Search countries' }).click();
                    check(await page.locator('a[href="/move-to-manitoba/countries/india"]').isVisible(), 'Country search did not return India');
                    check(await page.locator('a[href="/move-to-manitoba/countries/germany"]').count() === 0, 'Country search failed to filter results');
                    await page.locator('a[href="/move-to-manitoba/countries/india"]').click();
                    check(await page.getByRole('heading', { name: 'Moving from India', exact: true }).isVisible(), 'Country page missing');
                    check(await page.getByRole('heading', { name: 'Canadian mission directory' }).isVisible(), 'Missing official contacts');
                    await assertLayout('Country guide');
                    await page.getByRole('link', { name: 'Browse newcomer discussions' }).click();
                    check(await page.getByRole('heading', { name: 'Newcomer discussions', exact: true }).isVisible(), 'Dedicated discussions missing');
                    check(await page.getByText('Community experiences, not official immigration advice.').isVisible(), 'Community safety notice missing');
                    const composer = page.locator('.discussion-intro-actions a[href^="/community/new?"]').first();
                    check((await composer.getAttribute('href')).includes('category=newcomers'), 'Composer category not preset');
                    check((await composer.getAttribute('href')).includes('location=') === !host.includes('brandon'), 'Composer location scope incorrect');
                    const discussionSearch = page.locator('form[action="/move-to-manitoba/discussions"]');
                    await discussionSearch.locator('input[name="q"]').fill('newcomer fixture not present');
                    await discussionSearch.locator('select[name="topics"]').selectOption('unanswered');
                    await discussionSearch.getByRole('button', { name: 'Search', exact: true }).click();
                    check(new URL(page.url()).searchParams.get('topics') === 'unanswered', 'Topic filter not submitted');
                    check(await page.getByRole('heading', { name: 'No matching newcomer discussions yet' }).isVisible(), 'Missing filtered empty state');
                    await assertLayout('Newcomer discussions');
                    await page.screenshot({ path: 'test-results/newcomers-' + (host.includes('brandon') ? 'brandon' : 'province') + '-' + width + '.png', fullPage: true, animations: 'disabled' });
                    console.log('PASS: private newcomer navigation, filters and no-JS layout: ' + host + ' ' + width);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
