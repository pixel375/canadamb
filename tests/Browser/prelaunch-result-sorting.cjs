const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const base = 'http://canadamb.localhost:8003';
const branch = 'http://brandonmb.localhost:8003';
const cases = [
    ['/marketplace', 'q=fixture&category=cars&condition=good', 'price_asc'],
    ['/real-estate', 'q=fixture&transaction=sale&bedrooms=2', 'price_desc'],
    ['/jobs', 'q=fixture&type=full-time&pay_unit=hour', 'pay-high'],
    ['/businesses', 'q=fixture&category=retail', 'name-desc'],
    ['/community', 'q=fixture&category=general&topics=open', 'replies'],
];

async function checkSort(page, origin, path, query, sort) {
    const request = origin + path + '?' + query + '&page=2';
    assert.ok((await page.goto(request))?.ok(), request);
    const field = page.locator('form.browse-results-sort select[name="sort"]');
    assert.ok(await field.isVisible() && await field.evaluate(el => !el.closest('details')),
        'Sort is not directly accessible on ' + request);
    await Promise.all([
        page.waitForURL(url => url.pathname === path && url.searchParams.get('sort') === sort),
        field.selectOption(sort),
    ]);
    const applied = new URL(page.url()).searchParams;
    assert.ok(!applied.has('page') && [...new URLSearchParams(query)].every(([key, value]) => applied.get(key) === value),
        'Sorting lost active filters or kept the old page on ' + request);
    assert.equal(await field.inputValue(), sort);
    assert.equal(await page.locator('details.browse-sidebar[open], details.search-disclosure[open], details.more-filters[open]').count(), 0);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        'Sort overflows the results page on ' + request);
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        for (const origin of [base, branch]) {
            const page = await browser.newPage({ serviceWorkers: 'block' });
            try {
                const scoped = origin === base ? [
                    ['/marketplace', 'view=all&location=elkhorn&radius=50', 'nearest'],
                    ['/events', 'location=elkhorn&radius=50&period=week', 'nearest'],
                ] : [];
                for (const width of [320, 1440]) {
                    await page.setViewportSize({ width, height: 900 });
                    for (const args of [...cases, ...scoped]) await checkSort(page, origin, ...args);
                    console.log('PASS: accessible result sorting preserves filters at ' + width + 'px on ' + origin);
                }
            } finally {
                await page.context().close();
            }
        }
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
