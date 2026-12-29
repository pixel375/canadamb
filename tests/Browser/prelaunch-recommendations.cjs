const { chromium } = require('playwright');
const fs = require('node:fs');

(async () => {
    const ids = JSON.parse(fs.readFileSync('test-results/recommendation-fixtures.json', 'utf8'));
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ serviceWorkers: 'block' });
    const page = await context.newPage();
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    const checkShortTitleSpacing = async (card, pageLabel) => {
        check(await card.locator('.listing-content').evaluate(content => {
            const title = content.querySelector('h3');
            const titleBox = title.getBoundingClientRect();
            const price = content.querySelector('.listing-price').getBoundingClientRect();
            const gap = price.top - titleBox.bottom;
            return titleBox.height <= parseFloat(getComputedStyle(title).lineHeight) + 1
                && gap >= 0 && gap <= 2;
        }), 'Short card title reserves space above the price on ' + pageLabel);
    };
    const section = (heading) => page.locator('.listing-detail-recommendations .listing-suggestions').filter({
        has: page.getByRole('heading', { name: heading, exact: true }),
    });
    const geometry = async (panel) => panel.locator('.listing-grid').evaluate(grid => {
        const cards = [...grid.querySelectorAll(':scope > .listing-card')];
        const rect = cards[0].getBoundingClientRect();
        const image = cards[0].querySelector('.listing-image').getBoundingClientRect();
        return { grid: grid.getBoundingClientRect().width, width: rect.width, height: image.height,
            widths: cards.map(card => card.getBoundingClientRect().width),
            columns: getComputedStyle(grid).gridTemplateColumns.split(' ').length };
    });
    try {
        for (const host of ['http://canadamb.localhost:8000', 'http://brandonmb.localhost:8000']) {
            for (const width of [320, 390, 768, 1024, 1280, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                const columns = width <= 760 ? 2 : width <= 1050 ? 3 : 4;
                const go = async id => {
                    const response = await page.goto(host + '/marketplace/' + id);
                    check(response?.ok(), 'Listing failed at ' + host + ' ' + width);
                    check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'Horizontal overflow at ' + host + ' ' + width);
                };
                if (width === 390 || width === 1440) {
                    for (const path of ['/', '/marketplace?q=QA+Console']) {
                        const response = await page.goto(host + path);
                        check(response?.ok(), 'Card fixture page failed at ' + host + path);
                        const card = page.locator('.listing-card').filter({
                            has: page.getByRole('heading', { name: 'QA Console', exact: true }),
                        });
                        check(await card.isVisible(), 'Short card fixture missing at ' + host + path);
                        await checkShortTitleSpacing(card, host + path + ' at ' + width);
                    }
                }
                await go(ids.single);
                const details = page.getByRole('region', { name: 'Details', exact: true });
                check(await details.isVisible(), 'Details card is missing');
                check(await details.evaluate(section =>
                    section.previousElementSibling?.matches('p.prose-text')
                        && section.previousElementSibling.previousElementSibling?.id === 'listing-description',
                ), 'Listing specifications must follow the description');
                check(await details.getByText('QA console maker', { exact: true }).isVisible()
                    && await details.getByText('QA portable platform', { exact: true }).isVisible(), 'Category specifications are missing');
                check(await details.getByText('Good', { exact: true }).isVisible(), 'The condition is missing from Details');
                const gallery = page.locator('[data-listing-gallery]');
                const photos = gallery.locator('[data-gallery-item]');
                check(await photos.count() === 2, 'Expected two real gallery images');
                const cover = photos.first().locator('img');
                const thumbnail = photos.nth(1).locator('img');
                check(await cover.getAttribute('loading') !== 'lazy'
                    && await cover.getAttribute('src') === await photos.first().getAttribute('href'),
                    'Cover must keep its normal full-resolution eager request');
                check(await thumbnail.getAttribute('loading') === 'lazy'
                    && await thumbnail.getAttribute('decoding') === 'async'
                    && (await thumbnail.getAttribute('src')).includes('/thumbnail/')
                    && (await photos.nth(1).getAttribute('href')).includes('/photo/'),
                    'Secondary photo must use a lazy asynchronously decoded thumbnail with original link');
                const sparse = section('Similar listings');
                check(await sparse.locator('.listing-card').count() === 1, 'Expected a real single similar listing');
                check(await sparse.locator('.listing-image img').count() === 0, 'Expected no-photo placeholder');
                const summary = await sparse.locator('.listing-content').evaluate(content => ({
                    tags: [...content.children].map(element => element.tagName),
                    title: content.querySelector('h3').textContent.trim(),
                    price: content.querySelector('.listing-price').textContent.trim(),
                    meta: content.querySelector('.listing-meta').textContent.replace(/\s+/g, ' ').trim(),
                }));
                check(summary.tags.join() === 'H3,P,P' && summary.title === 'QA Console'
                    && summary.price === '$10' && /^Brandon · .+ ago$/.test(summary.meta), 'Card does not show title, price and location with age in order');
                await checkShortTitleSpacing(sparse.locator('.listing-card'), host + '/marketplace/' + ids.single + ' at ' + width);
                check(!(await sparse.textContent()).includes('QA hidden card brand'), 'Card leaked a category specification');
                const one = await geometry(sparse);
                check(one.columns === columns && one.width <= one.grid / columns + 1, 'Sparse card stretched at ' + host + ' ' + width);
                check(one.height <= one.width * .76 + 2, 'Sparse placeholder grew too tall');
                if (width === 390 || width === 1440) {
                    await sparse.screenshot({ path: 'test-results/recommendation-' + (host.includes('brandon') ? 'brandon' : 'network') + '-' + width + '.png', animations: 'disabled' });
                }
                await go(ids.multiple);
                const full = section('Similar listings');
                check(await full.locator('.listing-card').count() === 4, 'Expected four similar listings');
                check(await full.locator('.listing-image img').count() >= 1, 'Expected a real photo card');
                const longTitle = full.locator('.listing-card-title').filter({ hasText: 'WWWW' });
                check(await longTitle.evaluate(title => {
                    const lineHeight = parseFloat(getComputedStyle(title).lineHeight);
                    return Math.abs(title.getBoundingClientRect().height - lineHeight * 2) <= 1
                        && title.scrollHeight > title.clientHeight;
                }), 'Long card name was not clamped to two lines');
                check(await full.locator('.listing-meta').evaluateAll(lines => lines.every(line =>
                    [...line.children].every(element => Math.abs(element.getBoundingClientRect().top - line.firstElementChild.getBoundingClientRect().top) < 1),
                )), 'Location and age wrapped on a card');
                check(await full.locator('.listing-card').evaluateAll(cards => cards.every(card => {
                    const row = card.getBoundingClientRect();
                    return cards.every(other => {
                        const box = other.getBoundingClientRect();
                        return Math.abs(row.top - box.top) > 1 || Math.abs(row.height - box.height) <= 1;
                    });
                })), 'Cards in the same row have different heights');
                const many = await geometry(full);
                check(many.columns === columns && Math.abs(one.width - many.width) <= 1
                    && many.widths.every(w => Math.abs(w - one.width) <= 1), 'Recommendation dimensions changed with item count at ' + host + ' ' + width);
                await go(ids.nearby);
                check(await page.getByRole('region', { name: 'Details', exact: true }).count() === 0, 'Empty Details card should remain hidden');
                check(await section('Similar listings').count() === 0, 'Empty similar section should remain hidden');
                const nearby = section('Recently listed nearby');
                check(await nearby.locator('.listing-card').count() >= 2, 'Expected populated nearby section');
                const before = await geometry(nearby);
                await nearby.locator('.listing-grid').evaluate(grid => [...grid.children].slice(1).forEach(card => card.remove()));
                const after = await geometry(nearby);
                check(before.columns === columns && after.columns === columns && Math.abs(before.width - after.width) <= 1
                    && Math.abs(one.width - after.width) <= 1, 'Single nearby recommendation stretched at ' + host + ' ' + width);
            }
        }
        console.log('PASS: listing Details, compact cards, photos and recommendation layouts at six widths on both portals');
    } catch (error) {
        await page.screenshot({ path: 'test-results/recommendations-failure.png', fullPage: true }).catch(() => {});
        throw error;
    } finally {
        await context.close();
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
