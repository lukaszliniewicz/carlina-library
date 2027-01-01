import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium, expect } from '@playwright/test';
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const build = path.join(root, '.cache/catalogue-facets-browser');
const output = path.join(root, 'output/catalogue-facets');
await mkdir(build, { recursive: true });
await mkdir(output, { recursive: true });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/catalogue-facets/entry.tsx'),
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
                        'tests/fixtures/catalogue-facets/api.ts',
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
    '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/index.css"><style>body{margin:0;background:#f8fafc;font-family:system-ui}main{max-width:1120px;margin:32px auto;padding:16px}@media(max-width:600px){main{margin:0;padding:12px}}</style></head><body><main id="app" class="free-library-app-scope"></main><script src="/harness.js"></script></body></html>';
const server = createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname === '/' || url.pathname === '/recommendations') {
            response.setHeader('Content-Type', 'text/html');
            response.end(html);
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
const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({
    viewport: { width: 1440, height: 1000 },
    reducedMotion: 'reduce',
});
page.setDefaultTimeout(10000);
const errors = [];
page.on('pageerror', (error) => errors.push(error.message));
const panel = page.locator('#free-library-catalogue-filters');
const ready = () =>
    panel
        .getByText('Available for your current search and filters.', { exact: true })
        .waitFor({ state: 'attached' });
// The address holds the choices, and the page follows it a moment after a click: wait for both.
const address = (holds) => page.waitForURL((url) => holds(url.searchParams));
const capture = (name) => page.screenshot({ path: path.join(output, `${name}.png`) });
try {
    await page.goto(origin + '/?type=video&category=missing&available_in=de');
    await ready();
    assert.equal(
        await panel
            .getByRole('button', { name: 'Video', exact: true })
            .getAttribute('aria-pressed'),
        'true',
    );
    assert.equal(await panel.getByRole('button', { name: 'Private-only resource' }).count(), 0);
    assert.equal(await panel.getByLabel('Resource language').inputValue(), 'de');
    await panel.getByRole('button', { name: '1 selected' }).click();
    await expect(page.getByRole('checkbox', { name: 'missing' })).toBeChecked();
    await panel.getByRole('button', { name: '1 selected' }).click();
    await expect(page.getByRole('checkbox', { name: 'missing' })).toHaveCount(0);
    await capture('desktop-selected-unavailable');
    await panel.getByRole('button', { name: 'Clear Filters', exact: true }).click();
    await address((params) => params.size === 0);
    await ready();
    await page.goBack();
    await address((params) => params.get('category') === 'missing');
    await expect(panel.getByLabel('Resource language')).toHaveValue('de');
    await ready();
    await page.goForward();
    await address((params) => params.size === 0);
    await ready();
    await panel.getByRole('button', { name: 'All Categories' }).click();
    await page.getByRole('button', { name: 'Ideas', exact: true }).click();
    await page.getByRole('checkbox', { name: 'History' }).click();
    await page.waitForURL((url) => url.searchParams.get('category') === 'history');
    await ready();
    await expect(page.getByRole('checkbox', { name: 'History' })).toBeChecked();
    await panel.getByRole('button', { name: '1 selected' }).click();
    await ready();
    await address((params) => params.get('category') === 'history');
    // Two people: one of those with most works, one found by name.
    const person = (name) => panel.getByRole('checkbox', { name });
    const chosen = (authors) =>
        page.waitForURL((url) => url.searchParams.get('authors') === authors);
    // The address holds the choice, and the box follows it: click and wait for the address.
    await person(/^Ann Example/).click();
    await chosen('1');
    await expect(person(/^Hana Vzor/)).toHaveCount(0);
    await panel.getByLabel('Find an author').fill('nora');
    await expect(person(/^Ann Example/)).toHaveCount(0);
    await person(/^Nora Esempio/).click();
    await chosen('1,14');
    await panel.getByLabel('Find an author').fill('');
    await expect(person(/^Nora Esempio/)).toBeChecked();
    await expect(person(/^Ann Example/)).toBeChecked();
    await ready();
    await capture('desktop-authors');
    // Somebody who is no longer chosen, and not among the first five, leaves the list.
    await person(/^Nora Esempio/).click();
    await chosen('1');
    await expect(person(/^Nora Esempio/)).toHaveCount(0);
    await person(/^Ann Example/).click();
    await chosen(null);
    await ready();
    await panel.getByRole('button', { name: 'Book', exact: true }).click();
    await expect(panel.getByRole('button', { name: 'Book', exact: true })).toHaveAttribute(
        'aria-pressed',
        'true',
    );
    await ready();
    const search = page.getByPlaceholder('Search library…');
    await search.fill('none');
    await ready();
    assert.equal(
        await panel.getByRole('button', { name: 'Book', exact: true }).getAttribute('aria-pressed'),
        'true',
    );
    await search.fill('old');
    await page.waitForFunction(() =>
        window.facetFixture.requests.some(
            (path) => path.includes('items/facets?') && path.includes('search=old'),
        ),
    );
    await search.fill('new');
    await ready();
    await page.waitForTimeout(1000); // The superseded response deliberately arrives last.
    assert.equal(await panel.getByRole('button', { name: 'Video', exact: true }).count(), 0);
    const requests = await page.evaluate(() => window.facetFixture.requests);
    const facet = new URL(requests.filter((p) => p.startsWith('items/facets?')).at(-1), origin);
    const list = new URL(requests.filter((p) => p.startsWith('items?')).at(-1), origin);
    for (const [key, value] of facet.searchParams) assert.equal(list.searchParams.get(key), value);
    await page.evaluate(() => {
        window.facetFixture.fail = true;
    });
    await search.fill('failure');
    await panel.getByText(/Filter availability could not be loaded/).waitFor();
    assert.equal(
        await panel.getByRole('button', { name: 'Book', exact: true }).getAttribute('aria-pressed'),
        'true',
    );
    await capture('availability-failure');
    await page.evaluate(() => {
        window.facetFixture.fail = false;
    });
    await panel.getByRole('button', { name: 'Retry', exact: true }).click();
    await ready();
    const trigger = page.getByRole('button', { name: /^Filters/ });
    const drawer = page.getByRole('dialog', { name: 'Catalogue filters' });
    // The drawer takes the focus a frame after it opens; a key pressed before that would miss.
    const openDrawer = async () => {
        await trigger.click();
        await expect(
            drawer.getByRole('button', { name: 'Close modal', exact: true }),
        ).toBeFocused();
    };
    for (const width of [390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        await openDrawer();
        await drawer.waitFor();
        await ready();
        assert.equal(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
            true,
        );
        assert.equal(await drawer.evaluate((el) => el.scrollWidth <= el.clientWidth), true);
        await capture(`${width}-filters`);
        // Both ends of the drawer trap focus, including across its shadow root.
        await drawer.getByRole('button', { name: 'Close modal', exact: true }).focus();
        await page.keyboard.press('Shift+Tab');
        await expect(drawer.getByRole('button', { name: 'Show results' })).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(
            drawer.getByRole('button', { name: 'Close modal', exact: true }),
        ).toBeFocused();
        await panel.getByRole('button', { name: '1 selected' }).click();
        const categories = page.getByRole('dialog', { name: 'Categories' });
        await categories.waitFor();
        // A category selected elsewhere opens its ancestors (LIB-R-041), so History is
        // already visible under Ideas; a branch the member closes stays closed until reopened.
        const ideas = categories.getByRole('button', { name: 'Ideas', exact: true });
        const history = categories.getByRole('checkbox', { name: 'History' });
        await expect(ideas).toHaveAttribute('aria-expanded', 'true');
        await expect(history).toBeChecked();
        await ideas.click();
        await expect(history).toHaveCount(0);
        await ideas.click();
        await expect(history).toBeChecked();
        assert.equal(await page.getByRole('dialog').count(), 2);
        await page.keyboard.press('Escape');
        await categories.waitFor({ state: 'hidden' });
        assert.equal(await page.getByRole('dialog').count(), 1);
        await drawer.waitFor();
        await page.keyboard.press('Escape');
        await drawer.waitFor({ state: 'hidden' });
        await expect(trigger).toBeFocused();
        assert.equal(await page.evaluate(() => document.body.style.overflow), '');
    }
    await openDrawer();
    await ready();
    await panel.getByRole('button', { name: 'Book', exact: true }).press('Space');
    await ready();
    await address((params) => !params.has('type'));
    await expect(panel.getByRole('button', { name: 'All', exact: true })).toHaveAttribute(
        'aria-pressed',
        'true',
    );
    // Resize an open drawer: close/unlock it and move focus to the desktop sidebar.
    await page.setViewportSize({ width: 1440, height: 1000 });
    await drawer.waitFor({ state: 'hidden' });
    await expect(page.getByRole('complementary', { name: 'Catalogue filters' })).toBeFocused();
    assert.equal(await page.evaluate(() => document.body.style.overflow), '');
    await page.setViewportSize({ width: 768, height: 900 });
    await expect(trigger).toBeFocused();
    await openDrawer();
    await ready();
    await drawer.getByRole('button', { name: 'Show results' }).click();
    await expect(trigger).toBeFocused();
    // Recommendations participate in the same reset and survive URL navigation.
    await openDrawer();
    await panel.getByRole('checkbox', { name: 'Recommendations' }).click();
    await expect(panel.getByRole('checkbox', { name: 'Recommendations' })).toBeChecked();
    await panel.getByRole('button', { name: 'Clear Filters', exact: true }).click();
    await expect(panel.getByRole('checkbox', { name: 'Recommendations' })).not.toBeChecked();
    await address((params) => !params.has('include_recommendations'));
    await page.keyboard.press('Escape');
    await page.setViewportSize({ width: 1440, height: 1000 });
    await search.fill('long');
    await ready();
    await page
        .getByRole('link', { name: 'Collected essays on freedom of belief', exact: true })
        .waitFor();
    await capture('desktop-long-labels');
    await page.getByRole('link', { name: '2', exact: true }).click();
    await expect(page.getByRole('link', { name: '2', exact: true })).toHaveAttribute(
        'aria-current',
        'page',
    );
    await address((params) => params.get('q') === 'long');
    await panel
        .getByRole('button', {
            name: 'Records of international interfaith collaboration and religious freedom',
            exact: true,
        })
        .click();
    await expect(
        panel.getByRole('button', {
            name: 'Records of international interfaith collaboration and religious freedom',
            exact: true,
        }),
    ).toHaveAttribute('aria-pressed', 'true');
    await address((params) => !params.has('fl_page'));
    await panel.getByRole('button', { name: 'Clear Filters', exact: true }).click();
    await ready();
    await page.setViewportSize({ width: 320, height: 740 });
    await openDrawer();
    await ready();
    await panel.getByRole('button', { name: 'All Categories' }).click();
    const longCategories = page.getByRole('dialog', { name: 'Categories' });
    await longCategories
        .getByRole('checkbox', {
            name: 'IntergenerationalCorrespondenceAndReligiousFreedomArchives',
        })
        .waitFor();
    await capture('320-long-labels');
    assert.equal(await drawer.evaluate((el) => el.scrollWidth <= el.clientWidth), true);
    await page.keyboard.press('Escape');
    await longCategories.waitFor({ state: 'hidden' });
    await page.keyboard.press('Escape');
    await drawer.waitFor({ state: 'hidden' });
    await search.fill('none');
    await openDrawer();
    await ready();
    await panel.getByRole('button', { name: 'All Categories' }).click();
    await expect(
        page
            .getByRole('dialog', { name: 'Categories' })
            .getByText('No categories available for these filters.'),
    ).toBeVisible();
    await capture('320-empty');
    await page.setViewportSize({ width: 1440, height: 1100 });
    await page.goto(origin + '/?q=many&type=event');
    await ready();
    await expect(panel.getByRole('button', { name: 'Event', exact: true })).toHaveAttribute(
        'aria-pressed',
        'true',
    );
    await expect(panel.getByRole('button', { name: 'Course', exact: true })).toHaveCount(0);
    await capture('desktop-many-types-collapsed');
    await page.setViewportSize({ width: 1024, height: 1000 });
    assert.equal(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        true,
    );
    await capture('1024-many-types');
    await page.setViewportSize({ width: 1440, height: 1100 });
    await panel.getByRole('button', { name: 'Show all 10 types' }).click();
    await expect(panel.getByRole('button', { name: 'Course', exact: true })).toBeVisible();
    await capture('desktop-many-types-expanded');
    await panel.getByRole('button', { name: 'Show fewer types' }).focus();
    await page.keyboard.press('Enter');
    await expect(panel.getByRole('button', { name: 'Show all 10 types' })).toBeFocused();
    await expect(panel.getByRole('button', { name: 'Event', exact: true })).toHaveAttribute(
        'aria-pressed',
        'true',
    );
    // Sidebar and main content column start on the same horizontal line.
    const panelBox = await panel.boundingBox();
    const mainBox = await page.locator('.fl-catalogue-main').boundingBox();
    assert.ok(panelBox && mainBox && Math.abs(panelBox.y - mainBox.y) < 2);
    await page.setViewportSize({ width: 390, height: 900 });
    await openDrawer();
    await ready();
    await expect(panel.getByRole('button', { name: 'Course', exact: true })).toHaveCount(0);
    await panel.getByRole('button', { name: 'Show all 10 types' }).click();
    await expect(panel.getByRole('button', { name: 'Course', exact: true })).toBeVisible();
    await capture('390-many-types');
    await page.goto(origin + '/recommendations?type=book');
    await openDrawer();
    await ready();
    assert.equal(await panel.getByRole('checkbox', { name: 'Recommendations' }).count(), 0);
    await panel.getByRole('button', { name: 'Clear Filters', exact: true }).click();
    await ready();
    const recommendationRequests = await page.evaluate(() =>
        window.facetFixture.requests.filter(
            (path) => path.startsWith('items?') || path.startsWith('items/facets?'),
        ),
    );
    assert.equal(
        recommendationRequests.every(
            (path) => new URL(path, origin).searchParams.get('is_recommendation') === '1',
        ),
        true,
    );
    await page.keyboard.press('Escape');
    // Restore the host's prior scroll setting, including a nonempty inline value.
    await page.evaluate(() => {
        document.body.style.overflow = 'scroll';
    });
    await openDrawer();
    await drawer.waitFor();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    assert.equal(await page.evaluate(() => document.body.style.overflow), 'scroll');
    assert.deepEqual(errors, []);
    await writeFile(
        path.join(output, 'results.json'),
        JSON.stringify(
            {
                passed: true,
                cases: [
                    'selected zero/missing values',
                    'private-only exclusion',
                    'atomic reset',
                    'back/forward',
                    'inline category keyboard/disclosure',
                    'list/facet parity',
                    'superseded response',
                    'failure/retry',
                    '390/320 containment',
                    'keyboard removal',
                    'drawer focus trap/escape/restore',
                    'responsive resize focus/unlock',
                    'recommendation reset',
                    'long and missing labels',
                    'empty availability',
                ],
                errors,
            },
            null,
            2,
        ),
    );
    console.log('Catalogue facet browser checks passed.');
} catch (error) {
    await capture('failure-debug');
    console.error(
        page.url(),
        await page.getByRole('checkbox').evaluateAll((nodes) =>
            nodes.map((n) => ({
                label: n.parentElement.textContent,
                checked: n.checked,
                disabled: n.disabled,
            })),
        ),
    );
    throw error;
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
