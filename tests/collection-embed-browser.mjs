import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
const execFileAsync = promisify(execFile);
const renderShortcode = async (query, origin) => {
    const { stdout } = await execFileAsync('php', [
        'tests/fixtures/collection-embed/render.php',
        query,
        origin,
    ]);
    return JSON.parse(stdout.replace(/^<!--theme-->/, ''));
};
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium, expect } from '@playwright/test';
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const build = path.join(root, '.cache/collection-embed-browser');
const output = path.join(root, 'output/collection-embed');
await mkdir(build, { recursive: true });
await mkdir(output, { recursive: true });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/collection-embed/entry.tsx'),
            output: {
                path: build,
                filename: 'harness.js',
                chunkFilename: '[name].js',
                publicPath: '/',
            },
            resolve: {
                extensions: ['.tsx', '.ts', '.js'],
                alias: {
                    '@wordpress/api-fetch': path.join(
                        root,
                        'tests/fixtures/collection-embed/api.ts',
                    ),
                },
            },
            module: {
                rules: [
                    {
                        test: /\.tsx?$/,
                        exclude: /node_modules/,
                        use: path.join(root, 'tests/fixtures/highlights/ts-loader.cjs'),
                    },
                    { test: /\.css$/, type: 'asset/source' },
                    { test: /pdf\.worker\.min\.mjs$/, type: 'asset/resource' },
                ],
            },
        },
        (error, stats) =>
            error || stats.hasErrors()
                ? reject(error || new Error(stats.toString({ all: false, errors: true })))
                : resolve(),
    ),
);
const html =
    '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/index.css"><style>body{margin:0;background:#f8fafc;font-family:system-ui}main{max-width:1120px;margin:32px auto;padding:16px}@media(min-width:900px){main.offset-column{margin-left:180px}}@media(max-width:600px){main{margin:0;padding:12px}}</style></head><body><main><div id="embed" class="free-library-embedded-collection free-library-app-scope"><p>Collection preview</p><a href="/library/">Open Library</a></div></main><script src="/harness.js"></script></body></html>';
const server = createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname === '/') {
            let document = html;
            if (
                url.searchParams.has('server') ||
                url.searchParams.has('item') ||
                url.searchParams.has('latecss')
            ) {
                const rendered = await renderShortcode(
                    url.search.slice(1),
                    `http://${request.headers.host}`,
                );
                document = html.replace(/<div id="embed".*?<\/div>/, rendered.html);
                if (rendered.cacheProtected)
                    response.setHeader('Cache-Control', 'private, no-store');
                if (url.searchParams.has('latecss')) {
                    document = document
                        .replace(
                            '<link id="free-library-react-css" rel="stylesheet" href="/index.css">',
                            '',
                        )
                        .replace(
                            '<script src="/harness.js">',
                            rendered.footer + '<script src="/harness.js">',
                        );
                }
            }
            response.setHeader('Content-Type', 'text/html');
            response.end(document);
            return;
        }
        if (url.pathname.endsWith('.svg')) {
            const video = url.pathname === '/video.svg';
            response.setHeader('Content-Type', 'image/svg+xml');
            response.end(
                `<svg xmlns="http://www.w3.org/2000/svg" width="${video ? 640 : 240}" height="${video ? 360 : 320}"><rect width="100%" height="100%" fill="${video ? '#496b75' : '#183f56'}"/><text x="24" y="65" fill="white" font-size="${video ? 30 : 22}" font-family="serif">${video ? 'Conversations' : 'Freedom of Belief'}</text><circle cx="${video ? 320 : 120}" cy="${video ? 190 : 210}" r="50" fill="none" stroke="#d4b983" stroke-width="3"/></svg>`,
            );
            return;
        }
        if (url.pathname === '/missing-cover.png') {
            response.writeHead(404);
            response.end();
            return;
        }
        const file =
            url.pathname === '/index.css'
                ? path.join(root, 'free-library/build/index.css')
                : path.join(build, path.basename(url.pathname));
        response.setHeader(
            'Content-Type',
            url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript',
        );
        response.end(await readFile(file));
    } catch {
        response.writeHead(404);
        response.end();
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;
if (process.env.COLLECTION_EMBED_REVIEW) {
    console.log('Collection/item embed review fixture: ' + origin);
    await new Promise(() => {});
}
const browser = await chromium.launch({ headless: true, ignoreDefaultArgs: ['--hide-scrollbars'] });
const errors = [];
const results = [];
const page = await browser.newPage({
    viewport: { width: 1440, height: 1000 },
    reducedMotion: 'reduce',
});
page.setDefaultTimeout(10000);
page.on('pageerror', (error) => errors.push(error.message));
const embed = page.locator('#embed');
const capture = async (name) => {
    await page.screenshot({ path: path.join(output, `${name}.png`), timeout: 15000 });
    results.push(name);
};
try {
    await page.goto(origin);
    await embed.locator('.fl-item-card').first().waitFor();
    assert.equal(await embed.locator('.fl-item-card').count(), 5);
    assert.equal(await embed.locator('a[href*="undefined"]').count(), 0);
    assert.equal(
        await embed.locator('.fl-item-card').first().locator('h3 a').getAttribute('href'),
        origin + '/library/item/resource-1/',
    );
    await embed.locator('.fl-item-card').nth(2).locator('img').waitFor({ state: 'detached' });
    const cardHeights = await embed
        .locator('.fl-item-card')
        .evaluateAll((cards) => cards.map((card) => card.getBoundingClientRect().height));
    assert.ok(
        Math.max(...cardHeights) - Math.min(...cardHeights) <= 1,
        'Grid cards share a uniform height.',
    );
    await capture('desktop-grid');
    for (const width of [768, 390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        assert.equal(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
            true,
        );
        await capture(`${width}-grid`);
    }
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(origin + '/?narrow=1');
    await embed.locator('.fl-item-card').first().waitFor();
    assert.equal(
        await embed
            .locator('.fl-collection-grid')
            .evaluate((el) => getComputedStyle(el).gridTemplateColumns.split(' ').length),
        1,
    );
    await capture('narrow-desktop');
    await page.goto(origin + '/?display=carousel&width=90vw&editorial=1&offset=1');
    await embed.locator('.fl-item-card').first().waitFor();
    for (const width of [1440, 768, 390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        await page.waitForFunction(() => {
            const box = document.querySelector('#embed').getBoundingClientRect();
            const viewport = document.documentElement.clientWidth;
            return (
                Math.abs(box.width - viewport * 0.9) < 1 && Math.abs(box.left - viewport * 0.05) < 1
            );
        });
        const box = await embed.boundingBox();
        assert.ok(box.x > 0 && box.x + box.width < width);
        assert.equal(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
            true,
        );
        await capture(`${width}-wide-carousel`);
    }
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(origin + '/?display=carousel&width=90vw&editorial=1');
    const track = embed.locator('.fl-collection-track');
    await track.waitFor();
    const carouselCards = await track.locator('.fl-item-card').evaluateAll((cards) =>
        cards.map((card) => ({
            height: card.getBoundingClientRect().height,
            footerBottom: card.querySelector('.fl-embed-card-link').getBoundingClientRect().bottom,
        })),
    );
    for (const property of ['height', 'footerBottom']) {
        const values = carouselCards.map((card) => card[property]);
        assert.ok(
            Math.max(...values) - Math.min(...values) <= 1,
            'Carousel card heights and resource links align.',
        );
    }
    const scrollbarThumbColor = () =>
        track.evaluate((el) => getComputedStyle(el, '::-webkit-scrollbar-thumb').backgroundColor);
    const caretColor = () => track.evaluate((el) => getComputedStyle(el).caretColor);
    await page.mouse.move(0, 0);
    assert.equal(await scrollbarThumbColor(), 'rgba(0, 0, 0, 0)');
    const restingHeight = await track.evaluate((el) => el.offsetHeight);
    await track.hover();
    assert.equal(await scrollbarThumbColor(), 'rgb(148, 163, 184)');
    assert.equal(
        await caretColor(),
        await track.evaluate((el) => getComputedStyle(el).color),
        'The hover cue repaints the Chromium scrollbar thumb.',
    );
    assert.equal(await track.evaluate((el) => el.offsetHeight), restingHeight);
    await capture('wide-carousel-hover');
    await page.mouse.move(0, 0);
    assert.equal(await scrollbarThumbColor(), 'rgba(0, 0, 0, 0)');
    await track.focus();
    assert.equal(await scrollbarThumbColor(), 'rgb(148, 163, 184)');
    assert.equal(
        await caretColor(),
        await track.evaluate((el) => getComputedStyle(el).color),
        'Keyboard focus repaints the Chromium scrollbar thumb.',
    );
    await page.keyboard.press('ArrowRight');
    await page.waitForFunction(
        () =>
            document.querySelector('#embed').shadowRoot.querySelector('.fl-collection-track')
                .scrollLeft > 20,
    );
    assert.equal(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        true,
    );
    await page.goto(origin + '/?creator=1');
    // Each row's embed button is named for its collection (LIB-R-651); its tooltip keeps the generic title.
    await page.locator('button[title="Embed Collection"]').first().click();
    const dialog = page.getByRole('dialog', { name: 'Embed Collection', exact: true });
    assert.equal(
        await dialog.getByLabel('Shortcode', { exact: true }).inputValue(),
        '[free_library_collection id="1"]',
    );
    await dialog.getByLabel('Layout', { exact: true }).selectOption('carousel');
    await dialog.getByLabel('Width', { exact: true }).selectOption('90vw');
    await dialog.getByLabel('Show collection title and description', { exact: true }).uncheck();
    await dialog.getByRole('button', { name: 'Copy shortcode', exact: true }).click();
    assert.deepEqual(await page.evaluate(() => window.__embedFixture.copied), [
        '[free_library_collection id="1" display="carousel" width="90vw" show_header="false"]',
    ]);
    await dialog.getByLabel('Maximum resources', { exact: true }).fill('3');
    await dialog.getByLabel('Selected resource IDs', { exact: true }).fill('5, 1, 3, 3');
    await expect(dialog.getByLabel('Shortcode', { exact: true })).toHaveValue(
        '[free_library_collection id="1" display="carousel" width="90vw" show_header="false" limit="3" item_ids="5,1,3"]',
    );
    await dialog.getByRole('button', { name: 'Copy shortcode', exact: true }).click();
    await dialog.getByLabel('Maximum resources', { exact: true }).fill('0');
    await expect(
        dialog.getByRole('button', { name: 'Copy shortcode', exact: true }),
    ).toBeDisabled();
    await expect(dialog.getByLabel('Shortcode', { exact: true })).toHaveValue('');
    await dialog.getByLabel('Maximum resources', { exact: true }).fill('3');
    while (await page.getByRole('button', { name: 'Dismiss notification', exact: true }).count())
        await page
            .getByRole('button', { name: 'Dismiss notification', exact: true })
            .first()
            .click();
    await capture('shortcode-creator-desktop');
    await page.setViewportSize({ width: 390, height: 844 });
    const dialogBox = await dialog.boundingBox();
    assert.ok(dialogBox.x >= 0 && dialogBox.x + dialogBox.width <= 390);
    await dialog.evaluate((el) => {
        el.scrollTop = 0;
    });
    await capture('shortcode-creator-mobile');
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'detached' });
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(origin + '/?display=carousel');
    await embed.locator('.fl-item-card').first().waitFor();
    const cover = await embed.locator('.fl-item-card-cover').first().boundingBox();
    await page.mouse.move(cover.x + cover.width - 24, cover.y + 70);
    await page.mouse.down();
    await page.mouse.move(cover.x + 24, cover.y + 70, { steps: 8 });
    await page.mouse.up();
    assert.equal(new URL(page.url()).pathname, '/', 'Dragging a cover must not navigate.');
    await page.waitForFunction(
        () =>
            document.querySelector('#embed').shadowRoot.querySelector('.fl-collection-track')
                .scrollLeft > 20,
    );
    await capture('mixed-carousel');
    await page.goto(origin + '/?display=carousel&view=compact');
    await embed.locator('.fl-collection-entry').first().waitFor();
    await embed.getByRole('button', { name: 'Next collection items', exact: true }).click();
    await page.waitForFunction(
        () =>
            document.querySelector('#embed').shadowRoot.querySelector('.fl-collection-track')
                .scrollLeft > 20,
    );
    await embed.getByRole('button', { name: 'Previous collection items', exact: true }).click();
    await page.waitForFunction(
        () =>
            document.querySelector('#embed').shadowRoot.querySelector('.fl-collection-track')
                .scrollLeft <= 2,
    );
    await embed.getByRole('button', { name: 'Actions for Freedom of Belief', exact: true }).click();
    const menu = embed.getByRole('dialog', { name: 'Item actions', exact: true });
    await menu.getByRole('button', { name: 'Copy Link', exact: true }).click();
    assert.deepEqual(await page.evaluate(() => window.__embedFixture.copied), [
        origin + '/library/item/resource-1/',
    ]);
    await embed.getByRole('button', { name: 'Actions for Freedom of Belief', exact: true }).click();
    await menu.waitFor();
    assert.equal(
        await menu.getByRole('link', { name: 'Read', exact: true }).getAttribute('href'),
        origin + '/library/reader/11',
    );
    await capture('compact-actions');
    await page.keyboard.press('Escape');
    assert.equal(
        await embed
            .getByRole('button', { name: 'Actions for Freedom of Belief', exact: true })
            .evaluate((el) => el.getRootNode().activeElement === el),
        true,
    );
    for (const width of [390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        await embed
            .getByRole('button', { name: 'Actions for Freedom of Belief', exact: true })
            .click();
        await menu.waitFor();
        const box = await menu.boundingBox();
        assert.ok(box.x >= 0 && box.x + box.width <= width && box.y + box.height <= 844);
        await capture(`${width}-compact-actions`);
        await page.keyboard.press('Escape');
    }
    await page.goto(origin + '/?large=1&token=1');
    await embed.locator('.fl-item-card').nth(100).waitFor();
    assert.equal(
        await embed.locator('.fl-item-card').count(),
        101,
        'Every authorized member across batches; denied ID 50 is omitted.',
    );
    const requests = await page.evaluate(() => window.__embedFixture.requests);
    assert.equal(requests.filter((r) => r.path.startsWith('items?')).length, 2);
    assert.ok(
        requests
            .filter((r) => r.path.startsWith('items?'))
            .every(
                (r) =>
                    r.headers['X-Free-Library-Collection-Share-Token'] ===
                        'synthetic-collection-only' && !r.headers['X-Free-Library-Share-Token'],
            ),
    );
    assert.equal(
        await embed.locator('.fl-item-card').last().locator('h3 a').getAttribute('href'),
        origin + '/library/item/resource-102/',
    );
    for (const display of ['list', 'carousel']) {
        await page.goto(
            origin + `/?large=1&token=1&limit=3&item_ids=102,50,3,999&display=${display}`,
        );
        await embed.locator('.fl-item-card').first().waitFor();
        await expect(embed.locator('.fl-item-card')).toHaveCount(2);
        const previewRequests = await page.evaluate(() =>
            window.__embedFixture.requests.filter((r) => r.path.startsWith('items?')),
        );
        assert.equal(previewRequests.length, 1);
        assert.equal(
            new URL(previewRequests[0].path, origin).searchParams.get('include'),
            '3,50,102',
        );
        assert.ok(
            (
                await embed
                    .getByRole('link', { name: 'View all', exact: true })
                    .getAttribute('href')
            ).startsWith(origin + '/library/collection/ideas/#'),
        );
        assert.equal(
            await embed.locator('.fl-item-card').first().locator('h3 a').getAttribute('href'),
            origin + '/library/item/resource-3/',
        );
        await capture(`bounded-${display}`);
        await page.setViewportSize({ width: 320, height: 844 });
        assert.equal(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
            true,
        );
        await capture(`320-bounded-${display}`);
        await page.setViewportSize({ width: 1440, height: 1000 });
    }
    await page.goto(origin + '/?large=1&limit=2&item_ids=102,50,3,999');
    await expect(embed.locator('.fl-item-card')).toHaveCount(1);
    assert.equal(
        await embed.locator('.fl-item-card').first().locator('h3 a').getAttribute('href'),
        origin + '/library/item/resource-3/',
    );
    for (const params of [
        'limit=0',
        'limit=101',
        'limit=1.5',
        'item_ids=1,,2',
        'item_ids=0',
        'item_ids=1e3',
    ]) {
        await page.goto(origin + '/?' + params);
        await embed
            .getByRole('alert')
            .filter({ hasText: 'The collection preview settings are invalid.' })
            .waitFor();
        assert.equal((await page.evaluate(() => window.__embedFixture.requests)).length, 0);
    }
    await page.goto(origin + '/?item_ids=999');
    await embed.getByText('No items match this preview.', { exact: true }).waitFor();
    assert.equal(
        (
            await page.evaluate(() =>
                window.__embedFixture.requests.filter((r) => r.path.startsWith('items?')),
            )
        ).length,
        0,
    );
    await page.goto(origin + '/?children=1&limit=1&item_ids=999');
    await embed.getByRole('link', { name: 'Conversations', exact: true }).waitFor();
    assert.equal(
        await embed
            .getByText('No items are available in this collection.', { exact: true })
            .count(),
        0,
    );
    await capture('subcollections');
    await page.goto(origin + '/?fail=1');
    await embed.getByRole('button', { name: 'Try again', exact: true }).click();
    await embed.locator('.fl-item-card').first().waitFor();
    await page.goto(origin + '/?denied=1');
    await embed.getByText('This collection is not available to you.', { exact: true }).waitFor();
    assert.equal(await embed.locator('.fl-item-card').count(), 0);
    await page.goto(origin + '/?empty=1');
    await embed.getByText('No items are available in this collection.', { exact: true }).waitFor();
    await page.route('**/index.css', (route) => route.abort());
    await page.goto(origin);
    await expect(page.getByRole('alert')).toHaveText(
        'The Library could not be loaded. Reload this page to try again.',
    );
    await capture('stylesheet-failure');

    // The fixture executes the real PHP shortcode and read wrapper before serving HTML.
    const noJs = await browser.newContext({
        javaScriptEnabled: false,
        viewport: { width: 320, height: 844 },
    });
    const staticPage = await noJs.newPage();
    const response = await staticPage.goto(origin + '/?server=1&limit=2&item_ids=5,3,1');
    assert.equal(response.headers()['cache-control'], 'private, no-store');
    const serverLinks = staticPage.locator('.free-library-public-fallback li a');
    await expect(serverLinks).toHaveCount(2);
    const expectedLinks = [
        origin + '/library/item/resource-1/',
        origin + '/library/item/resource-3/',
    ];
    assert.deepEqual(
        await serverLinks.evaluateAll((links) => links.map((link) => link.href)),
        expectedLinks,
    );
    await staticPage.keyboard.press('Tab');
    await expect(serverLinks.first()).toBeFocused();
    assert.equal(
        await staticPage.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        true,
    );
    await staticPage.screenshot({ path: path.join(output, '320-public-no-js.png') });
    await staticPage.setViewportSize({ width: 1280, height: 900 });
    await staticPage.screenshot({ path: path.join(output, 'desktop-public-no-js.png') });
    for (const scope of [
        'member',
        'protected',
        'private_catalogue',
        'token',
        'children',
        'denied',
        'fail',
        'large',
        'late',
    ]) {
        const rendered = await renderShortcode(`server=1&${scope}=1`, origin);
        assert.ok(!rendered.html.includes('<ul>'), scope + ' retains the neutral fallback');
    }
    assert.ok(
        (await renderShortcode('server=1&early=1&late=1', origin)).html.includes('<ul>'),
        'Early protection admits a later render.',
    );
    await staticPage.goto(origin + '/?server=1&hostile=1&show_header=false');
    await expect(staticPage.locator('.free-library-public-fallback h3')).toHaveCount(0);
    await expect(staticPage.locator('.free-library-public-fallback script')).toHaveCount(0);
    await expect(staticPage.locator('.free-library-public-fallback li a')).toHaveCount(0);
    await expect(staticPage.locator('.free-library-public-fallback li').first()).toHaveText(
        '<script>alert("test")</script>',
    );
    await noJs.close();
    await page.unroute('**/index.css');
    await page.goto(origin + '/?server=1&limit=2&item_ids=5,3,1');
    await expect(embed.locator('.free-library-public-fallback')).toHaveCount(0);
    await expect(embed.locator('.fl-item-card')).toHaveCount(2);
    await expect(embed.locator('.fl-item-card').first()).toBeVisible();
    await expect(embed.locator('.free-library-public-fallback')).not.toBeVisible();
    assert.deepEqual(
        await embed
            .locator('.fl-item-card h3 a')
            .evaluateAll((links) => links.map((link) => link.href)),
        expectedLinks,
    );
    await page.route('**/index.css', (route) => route.abort());
    await page.goto(origin + '/?server=1&limit=2');
    await expect(embed.getByRole('alert')).toBeVisible();
    await expect(embed.locator('.free-library-public-fallback')).toHaveCount(0);
    await capture('public-stylesheet-failure');
    assert.deepEqual(errors, []);
    await writeFile(
        path.join(output, 'results.json'),
        JSON.stringify(
            {
                screenshots: results,
                checks: [
                    'public noscript browsing and React-only normal rendering',
                    'no-JavaScript narrow keyboard use',
                    'protected and late-render neutral fallbacks',
                    'escaped titles and rejected unsafe links',
                    'stylesheet failure shows an explicit reload notice',
                    'bounded selection and order',
                    'invalid selection fails closed',
                    'creator validation',
                    'selection before limit',
                    'no unauthorized refill',
                    'initial summary data',
                    'order',
                    '102 members',
                    'denied omission',
                    'collection credential separation',
                    'responsive host width',
                    '90 percent viewport and offset column',
                    'hover and focus scrollbar without layout shift',
                    'shortcode creator and clipboard',
                    'image failure',
                    'pointer copy',
                    'reader link',
                    'carousel controls',
                    'escape focus',
                    'mobile popover',
                    'children',
                    'retry',
                    'denied',
                    'empty',
                    'stylesheet fallback',
                ],
                errors,
            },
            null,
            2,
        ),
    );
    console.log('Collection embed browser checks passed. Evidence: ' + output);
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
