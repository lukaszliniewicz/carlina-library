import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium } from '@playwright/test';

const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const output = path.join(root, 'output/highlights');
const build = path.join(root, '.cache/highlights-browser');
await mkdir(output, { recursive: true, mode: 0o700 });
await mkdir(build, { recursive: true, mode: 0o700 });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/highlights/entry.tsx'),
            output: {
                path: build,
                filename: 'harness.js',
                chunkFilename: '[name].js',
                publicPath: '/',
            },
            resolve: {
                extensions: ['.tsx', '.ts', '.js'],
                alias: {
                    '@wordpress/api-fetch': path.join(root, 'tests/fixtures/highlights/api.ts'),
                },
            },
            module: {
                rules: [
                    {
                        test: /\.tsx?$/,
                        exclude: /node_modules/,
                        use: path.join(root, 'tests/fixtures/highlights/ts-loader.cjs'),
                    },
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
    '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/index.css"><style>body{margin:0;background:#f8fafc;font-family:system-ui,sans-serif}.preview-shell{max-width:1120px;margin:auto;padding:28px 20px}@media(max-width:600px){.preview-shell{padding:20px 12px}}@media(prefers-color-scheme:dark){body{background:#101820}}.free-library-library-workspace-host.preview-shell{padding:0;max-width:none}.free-library-library-workspace-host>#app{height:100%;min-height:0}</style></head><body><main id="free-library-app-root" class="free-library-app-scope preview-shell"><div id="app"></div></main><script src="/harness.js"></script></body></html>';
const server = createServer(async (request, response) => {
    try {
        const pathname = new URL(request.url, 'http://localhost').pathname;
        if (pathname === '/') {
            response.setHeader('Content-Type', 'text/html');
            response.end(html);
            return;
        }
        const file =
            pathname === '/index.css'
                ? path.join(root, 'free-library/build/index.css')
                : path.join(build, path.basename(pathname));
        response.setHeader(
            'Content-Type',
            pathname.endsWith('.css') ? 'text/css' : 'application/javascript',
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
const results = [];
const errors = [];
const capture = async (page, name) => {
    await page.screenshot({
        path: path.join(output, `${name}.png`),
        fullPage: false,
        animations: 'disabled',
    });
    const metrics = await page.evaluate(() => ({
        viewport: innerWidth,
        documentWidth: document.documentElement.scrollWidth,
        trackWidth: document.querySelector('.fl-highlights-track')?.clientWidth,
        scrollWidth: document.querySelector('.fl-highlights-track')?.scrollWidth,
    }));
    assert.ok(
        metrics.documentWidth <= metrics.viewport + 1,
        `${name} page overflows: ${JSON.stringify(metrics)}`,
    );
    results.push({ name, ...metrics });
};
try {
    const page = await browser.newPage({
        viewport: { width: 1280, height: 1050 },
        reducedMotion: 'reduce',
    });
    page.setDefaultTimeout(8000);
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(origin);
    await page.locator('.fl-highlights-track > li').first().waitFor();
    assert.equal(await page.locator('.fl-highlights-track > li').count(), 5);
    assert.equal(
        await page
            .locator('.fl-highlights')
            .getByRole('link', { name: 'Read', exact: true })
            .count(),
        1,
        'Exercise a real reading action, not only metadata cards.',
    );
    const editIntro = page.getByRole('button', {
        name: 'Edit catalogue introduction',
        exact: true,
    });
    await editIntro.click();
    const introDialog = page.getByRole('dialog', {
        name: 'Edit catalogue introduction',
        exact: true,
    });
    await introDialog.getByLabel('Catalogue heading', { exact: true }).fill('Community Library');
    await introDialog
        .getByLabel('Catalogue description', { exact: true })
        .fill('A shared place for books and ideas.');
    await introDialog.getByRole('button', { name: 'Save catalogue presentation' }).click();
    await page.getByRole('heading', { name: 'Community Library', exact: true }).waitFor();
    assert.equal(await introDialog.count(), 0);
    await editIntro.click();
    await introDialog.getByLabel('Catalogue heading', { exact: true }).fill('Unsaved heading');
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Keep editing', exact: true }).click();
    assert.equal(
        await introDialog.getByLabel('Catalogue heading', { exact: true }).inputValue(),
        'Unsaved heading',
    );
    await page.keyboard.press('Escape');
    await page.getByRole('button', { name: 'Discard', exact: true }).click();
    await introDialog.waitFor({ state: 'hidden' });
    await capture(page, 'initial-desktop');
    const actions = page.locator('.fl-highlights-track').getByRole('button', {
        name: 'Actions for Freedom of Belief in Everyday Life',
        exact: true,
    });
    await actions.click();
    await page.getByRole('dialog', { name: 'Item actions' }).waitFor();
    assert.equal(
        await page
            .getByRole('dialog', { name: 'Item actions' })
            .getByRole('link', { name: 'Read', exact: true })
            .count(),
        0,
    );
    await page.keyboard.press('Escape');
    assert.equal(
        await actions.evaluate((el) => el === document.activeElement),
        true,
        'Escape returns focus to the menu trigger',
    );
    await page.addStyleTag({ content: '.preview-shell{max-width:1920px}' });
    for (const [width, columns] of [
        [1573, 4],
        [1920, 5],
    ]) {
        await page.setViewportSize({ width, height: 1000 });
        await page.waitForFunction((expected) => {
            const track = document.querySelector('.fl-highlights-track');
            const card = track.firstElementChild;
            return (
                Math.round((track.clientWidth + 16) / (card.getBoundingClientRect().width + 16)) ===
                expected
            );
        }, columns);
        await capture(page, `${width}-columns`);
    }
    await page.emulateMedia({ colorScheme: 'dark' });
    await page.evaluate(() => window.scrollTo(0, 600));
    await page.waitForFunction(
        () =>
            Math.abs(
                document.querySelector('.fl-catalogue-sidebar').getBoundingClientRect().top - 16,
            ) < 2,
    );
    await capture(page, 'sticky-dark-wide');
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.emulateMedia({ colorScheme: 'light' });
    await page.setViewportSize({ width: 1280, height: 1050 });

    const geometry = await page.locator('.fl-highlights-track').evaluate((el) => ({
        width: el.clientWidth,
        scrollWidth: el.scrollWidth,
        heights: Array.from(el.querySelectorAll('.fl-item-card')).map(
            (card) => card.getBoundingClientRect().height,
        ),
    }));
    assert.ok(
        geometry.scrollWidth > geometry.width,
        'The carousel must not squeeze all selections into the visible row.',
    );
    assert.ok(
        Math.max(...geometry.heights) - Math.min(...geometry.heights) <= 1,
        'Carousel card heights must align despite long titles.',
    );
    assert.equal(
        await page.getByRole('button', { name: 'Previous highlights', exact: true }).isDisabled(),
        true,
    );
    await page.getByRole('button', { name: 'Next highlights', exact: true }).click();
    await page.waitForFunction(
        () => document.querySelector('.fl-highlights-track').scrollLeft > 10,
    );
    await page.getByRole('button', { name: 'Previous highlights', exact: true }).click();
    await page.waitForFunction(() => document.querySelector('.fl-highlights-track').scrollLeft < 2);
    await capture(page, 'desktop-carousel');
    for (const width of [768, 390, 320]) {
        await page.setViewportSize({ width, height: 1000 });
        const overflow = await page
            .locator('.fl-highlights-track .fl-item-card')
            .evaluateAll((cards) => cards.some((card) => card.scrollWidth > card.clientWidth + 1));
        assert.equal(overflow, false, `Card actions must fit at ${width}px.`);
        await capture(page, `${width}-carousel`);
    }
    await page
        .getByRole('group', { name: 'Highlights view' })
        .getByRole('button', { name: 'Cards', exact: true })
        .click();
    await page.locator('.fl-highlights-cards').waitFor();
    await capture(page, '320-cards');
    await page.getByRole('button', { name: 'Highlights', exact: true }).click();
    assert.equal(await page.locator('#fl-highlights-content').isVisible(), false);
    await capture(page, '320-collapsed');
    await page.reload();
    await page.getByRole('button', { name: 'Highlights', exact: true }).waitFor();
    assert.equal(await page.locator('#fl-highlights-content').isVisible(), false);
    await page.getByRole('button', { name: 'Highlights', exact: true }).click();
    await page.getByRole('button', { name: 'Carousel', exact: true }).click();
    await page.getByRole('button', { name: 'Manage highlights', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Manage highlights', exact: true });
    await dialog.getByRole('heading', { name: 'Selected highlights', exact: true }).waitFor();
    await dialog.getByRole('button', { name: 'Close modal', exact: true }).focus();
    await page.keyboard.press('Shift+Tab');
    assert.equal(
        await dialog
            .getByRole('button', { name: 'Done', exact: true })
            .evaluate((el) => el.getRootNode().activeElement === el),
        true,
        'Focus wraps backwards inside the manager.',
    );
    await page.keyboard.press('Tab');
    assert.equal(
        await dialog
            .getByRole('button', { name: 'Close modal', exact: true })
            .evaluate((el) => el.getRootNode().activeElement === el),
        true,
        'Focus wraps forwards inside the manager.',
    );
    const mobileBounds = await dialog.boundingBox();
    assert.ok(
        mobileBounds &&
            mobileBounds.x === 0 &&
            mobileBounds.y === 0 &&
            mobileBounds.width === 320 &&
            mobileBounds.height === 1000,
        `Mobile settings must fill the viewport: ${JSON.stringify(mobileBounds)}`,
    );
    const dialogGeometry = await dialog.evaluate((el) => ({
        width: el.clientWidth,
        content: el.scrollWidth,
    }));
    assert.ok(
        dialogGeometry.content <= dialogGeometry.width + 1,
        'The mobile manager must not overflow horizontally.',
    );
    await dialog
        .getByRole('searchbox', { name: 'Search items to highlight', exact: true })
        .fill('New Perspectives');
    await dialog.getByRole('list', { name: 'Search results', exact: true }).waitFor();
    await dialog
        .getByRole('button', {
            name: 'Highlight item: New Perspectives on Religious Freedom',
            exact: true,
        })
        .click();
    await page.waitForFunction(() => window.__highlightsFixture.selected[0] === 6);
    await dialog
        .getByRole('list', { name: 'Selected highlights', exact: true })
        .getByRole('button', {
            name: 'Remove highlight: New Perspectives on Religious Freedom',
            exact: true,
        })
        .waitFor();
    while (await page.getByRole('button', { name: 'Dismiss notification', exact: true }).count()) {
        await page
            .getByRole('button', { name: 'Dismiss notification', exact: true })
            .first()
            .click();
    }
    await dialog.locator('.free-library-modal-scroll').evaluate((el) => {
        el.scrollTop = 0;
    });
    await capture(page, '320-manager');
    const selectedRow = dialog
        .getByRole('list', { name: 'Selected highlights', exact: true })
        .locator('li')
        .first();
    await selectedRow.scrollIntoViewIfNeeded();
    const rowGeometry = await selectedRow.evaluate((el) => ({
        titleWidth: el.querySelector('p').getBoundingClientRect().width,
        rowWidth: el.clientWidth,
        contentWidth: el.scrollWidth,
    }));
    assert.ok(
        rowGeometry.titleWidth >= 100,
        `Mobile selected titles need readable width: ${JSON.stringify(rowGeometry)}`,
    );
    assert.ok(
        rowGeometry.contentWidth <= rowGeometry.rowWidth + 1,
        'Selected rows must fit the mobile manager.',
    );
    await capture(page, '320-manager-selection');
    const stickyHeader = await dialog.locator('.free-library-modal-header').boundingBox();
    const dialogBounds = await dialog.boundingBox();
    assert.ok(
        stickyHeader && dialogBounds && stickyHeader.y >= dialogBounds.y - 1,
        'The manager heading stays visible while scrolling.',
    );
    results.push({ name: 'mobile-manager-geometry', ...rowGeometry });
    await page.setViewportSize({ width: 1280, height: 1050 });
    await dialog.locator('.free-library-modal-scroll').evaluate((el) => {
        el.scrollTop = 0;
    });
    await capture(page, 'desktop-manager');
    await page.evaluate(() => {
        window.__highlightsFixture.failNext = true;
    });
    await dialog
        .getByRole('list', { name: 'Selected highlights', exact: true })
        .getByRole('button', {
            name: 'Remove highlight: New Perspectives on Religious Freedom',
            exact: true,
        })
        .click();
    await page
        .getByText(
            'The change could not be confirmed. Review the highlights before trying again.',
            { exact: true },
        )
        .first()
        .waitFor();
    assert.equal(
        await page.evaluate(() => window.__highlightsFixture.selected.includes(6)),
        true,
        'A failed remove must not silently change the selection.',
    );
    await dialog
        .getByRole('list', { name: 'Selected highlights', exact: true })
        .getByRole('button', {
            name: 'Remove highlight: New Perspectives on Religious Freedom',
            exact: true,
        })
        .click();
    await page.waitForFunction(() => !window.__highlightsFixture.selected.includes(6));
    await dialog
        .getByRole('button', {
            name: 'Highlight item: New Perspectives on Religious Freedom',
            exact: true,
        })
        .waitFor();
    await dialog.getByLabel('Maximum displayed', { exact: true }).fill('3');
    await dialog.getByRole('button', { name: 'Save display settings', exact: true }).click();
    await page.waitForFunction(() => window.__highlightsFixture.settings.limit === 3);
    await dialog.getByLabel('Maximum displayed', { exact: true }).fill('4');
    await dialog.getByRole('button', { name: 'Done', exact: true }).click();
    await dialog.getByRole('button', { name: 'Keep editing', exact: true }).waitFor();
    assert.equal(
        await page.evaluate(() => window.__highlightsFixture.settings.limit),
        3,
        'Unsaved display settings are not applied.',
    );
    await dialog.getByRole('button', { name: 'Keep editing', exact: true }).click();
    assert.equal(
        await dialog
            .getByLabel('Show highlights on the home page')
            .evaluate((el) => el.getRootNode().activeElement === el),
        true,
        'Keep editing restores focus to settings.',
    );
    await dialog.getByRole('button', { name: 'Done', exact: true }).click();
    await dialog.getByRole('button', { name: 'Discard display changes', exact: true }).click();
    await page.waitForFunction(
        () => document.querySelectorAll('.fl-highlights-track > li').length === 3,
    );
    await page
        .locator('.fl-highlight-item')
        .first()
        .getByRole('button', {
            name: 'Remove highlight: Freedom of Belief in Everyday Life',
            exact: true,
        })
        .first()
        .click();
    await page.waitForFunction(() => !window.__highlightsFixture.selected.includes(1));
    await page
        .getByRole('button', {
            name: 'Actions for Freedom of Belief in Everyday Life',
            exact: true,
        })
        .last()
        .click();
    await page
        .getByRole('button', {
            name: 'Highlight item: Freedom of Belief in Everyday Life',
            exact: true,
        })
        .last()
        .waitFor();
    await page
        .locator('.fl-highlights h3 a')
        .filter({ hasText: 'Freedom of Belief in Everyday Life' })
        .waitFor({ state: 'detached' });
    await page.getByPlaceholder('Search library…').fill('Listening');
    await page.waitForFunction(() => !document.querySelector('.fl-highlights'));
    results.push({
        name: 'interactions',
        checks: [
            'next/previous',
            'cards',
            'collapse persistence',
            'search-add',
            'limit',
            'catalogue search separation',
        ],
    });
    await page.close();
    const reader = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
    reader.on('pageerror', (error) => errors.push(error.message));
    await reader.goto(`${origin}/?role=reader`);
    assert.equal(
        await reader
            .getByRole('button', { name: 'Edit catalogue introduction', exact: true })
            .count(),
        0,
    );
    await reader.locator('.fl-highlights-track > li').first().waitFor();
    assert.equal(
        await reader.getByRole('button', { name: 'Manage highlights', exact: true }).count(),
        0,
    );
    assert.equal(await reader.getByRole('button', { name: /^Remove highlight:/ }).count(), 0);
    await capture(reader, 'reader-desktop');
    await reader.goto(`${origin}/?role=reader&enabled=0`);
    await reader.getByRole('heading', { name: 'Carlina Library', exact: true }).waitFor();
    await reader.waitForTimeout(100);
    assert.equal(await reader.locator('.fl-highlights').count(), 0);
    assert.equal(
        await reader.evaluate(
            () =>
                window.__highlightsFixture.requests.filter((request) =>
                    request.path.startsWith('highlights'),
                ).length,
        ),
        0,
    );
    await reader.goto(`${origin}/?role=reader&empty=1`);
    await reader.waitForTimeout(150);
    assert.equal(await reader.locator('.fl-highlights').count(), 0);
    results.push({
        name: 'reader-permissions',
        checks: [
            'no management actions',
            'disabled makes no highlights request',
            'empty has no blank shelf',
        ],
    });
    const stale = await browser.newPage({ viewport: { width: 390, height: 844 } });
    stale.on('pageerror', (error) => errors.push(error.message));
    await stale.goto(`${origin}/?unavailable=1`);
    await stale.getByRole('button', { name: 'Manage highlights', exact: true }).click();
    const staleDialog = stale.getByRole('dialog', { name: 'Manage highlights', exact: true });
    await staleDialog
        .getByText('Not currently available. You can remove this selection.', { exact: true })
        .waitFor();
    await staleDialog
        .getByRole('button', { name: 'Remove highlight: Unavailable selection', exact: true })
        .click();
    await staleDialog
        .getByText('Unavailable selection', { exact: true })
        .waitFor({ state: 'detached' });
    assert.equal(
        await stale.evaluate(() => window.__highlightsFixture.selected.includes(999)),
        false,
    );
    await stale.close();
    results.push({
        name: 'stale-selection',
        checks: ['metadata-free placeholder', 'removable stale membership'],
    });
    const workspace = await browser.newPage({
        viewport: { width: 1573, height: 897 },
        colorScheme: 'dark',
    });
    workspace.on('pageerror', (error) => errors.push(error.message));
    await workspace.goto(`${origin}/?workspace&slow`);
    await workspace
        .getByRole('status')
        .filter({ hasText: 'Loading library...' })
        .waitFor({ state: 'attached' });
    await workspace.locator('[aria-busy="true"] .fl-skeleton').first().waitFor();
    await capture(workspace, 'workspace-loading-dark');
    await workspace.getByRole('heading', { name: 'My Books', exact: true }).waitFor();
    const workspaceMain = workspace.locator('main main');
    const workspaceGeometry = await workspaceMain.evaluate((el) => ({
        height: el.clientHeight,
        scrollHeight: el.scrollHeight,
        bottom: el.getBoundingClientRect().bottom,
    }));
    assert.ok(
        workspaceGeometry.height > 200 && workspaceGeometry.scrollHeight > workspaceGeometry.height,
        `workspace needs bounded scrolling: ${JSON.stringify(workspaceGeometry)}`,
    );
    await workspaceMain.hover();
    await workspace.mouse.wheel(0, 650);
    await workspace.waitForFunction(() => document.querySelector('main main').scrollTop > 100);
    await capture(workspace, 'workspace-scrolled-dark');
    await workspace
        .getByRole('navigation', { name: 'Library sections' })
        .getByRole('button', { name: 'Settings', exact: true })
        .click();
    await workspace
        .getByRole('heading', { name: 'Library Profile Settings', exact: true })
        .waitFor();
    const fill = await workspace.locator('.fl-appearance').evaluate((el) => ({
        bottom: el.getBoundingClientRect().bottom,
        color: getComputedStyle(el).backgroundColor,
    }));
    assert.ok(fill.bottom >= 896 && fill.color !== 'rgb(255, 255, 255)', JSON.stringify(fill));
    await capture(workspace, 'workspace-settings-dark');
    await workspace.setViewportSize({ width: 390, height: 844 });
    await capture(workspace, 'workspace-settings-mobile-dark');
    await workspace.close();
    const filters = await browser.newPage({
        viewport: { width: 1573, height: 897 },
        colorScheme: 'dark',
    });
    filters.on('pageerror', (error) => errors.push(error.message));
    await filters.goto(`${origin}/?layout&filters`);
    await filters.locator('.fl-highlights-track > li').first().waitFor();
    const categoryTrigger = filters.getByRole('button', { name: 'All Categories', exact: true });
    await categoryTrigger.scrollIntoViewIfNeeded();
    await filters.waitForTimeout(200);
    await categoryTrigger.click();
    const categories = filters.getByRole('dialog', { name: 'Categories', exact: true });
    await categories.getByRole('button', { name: 'Religion and belief', exact: true }).click();
    await categories
        .getByRole('checkbox', {
            name: 'Liberal religious traditions and communities',
            exact: true,
        })
        .click();
    await filters.getByRole('button', { name: '1 selected', exact: true }).waitFor();
    if (!(await categories.isVisible()))
        await filters.getByRole('button', { name: '1 selected', exact: true }).click();
    assert.ok((await categories.boundingBox()).width >= 350);
    await filters
        .getByText('Checking available filters...', { exact: true })
        .waitFor({ state: 'hidden' });
    await capture(filters, 'category-popover-dark');
    await filters.keyboard.press('Escape');
    await categories.waitFor({ state: 'detached' });
    assert.equal(
        await filters
            .getByRole('button', { name: '1 selected', exact: true })
            .evaluate((el) => el === document.activeElement),
        true,
    );
    await filters.setViewportSize({ width: 390, height: 844 });
    await capture(filters, 'filters-mobile-dark');
    await filters.close();
    const itemPage = await browser.newPage({
        viewport: { width: 1573, height: 897 },
        colorScheme: 'dark',
    });
    // This UI fixture retains mocked mutations; item reads now cross the fetch protocol.
    let nextItemFailure = null;
    await itemPage.route(`${origin}/api/items/slug/**`, async (route) => {
        assert.equal(route.request().method(), 'GET');
        assert.equal(route.request().headers()['x-wp-nonce'], 'synthetic-only');
        if (nextItemFailure) {
            const failure = nextItemFailure;
            nextItemFailure = null;
            return route.fulfill({
                status: failure.data.status,
                contentType: 'application/json',
                body: JSON.stringify(failure),
            });
        }
        const slug = decodeURIComponent(new URL(route.request().url()).pathname.split('/').at(-1));
        const item = await itemPage.evaluate((value) => window.__highlightsReadItem(value), slug);
        await route.fulfill({
            status: item ? 200 : 404,
            contentType: 'application/json',
            body: JSON.stringify(item ?? { code: 'rest_item_not_found', data: { status: 404 } }),
        });
    });
    await itemPage.route(`${origin}/api/comments**`, async (route) => {
        assert.equal(route.request().method(), 'GET');
        assert.equal(route.request().headers()['x-wp-nonce'], 'synthetic-only');
        await route.fulfill({ status: 200, contentType: 'application/json', body: '[]' });
    });
    itemPage.on('pageerror', (error) => errors.push(error.message));
    await itemPage.goto(`${origin}/?item`);
    await itemPage
        .getByRole('heading', { name: 'Freedom of Belief in Everyday Life', exact: true })
        .waitFor();
    await itemPage.getByRole('radio', { name: 'Comment', exact: true }).waitFor();
    const itemMenu = itemPage.getByRole('button', {
        name: 'Actions for Freedom of Belief in Everyday Life',
        exact: true,
    });
    await itemMenu.click();
    const management = itemPage.getByRole('dialog', { name: 'Item actions', exact: true });
    await capture(itemPage, 'item-management-dark');
    await management.getByRole('link', { name: 'Edit Item', exact: true }).waitFor();
    assert.equal(await management.getByRole('button', { name: 'Save', exact: true }).count(), 0);
    await management.getByRole('button', { name: 'Delete', exact: true }).click();
    await itemPage.getByRole('button', { name: 'Cancel', exact: true }).click();
    assert.equal(
        await itemPage
            .getByRole('heading', { name: 'Freedom of Belief in Everyday Life', exact: true })
            .count(),
        1,
    );
    await itemMenu.click();
    await management.getByRole('button', { name: 'Embed', exact: true }).click();
    await itemPage.getByRole('dialog').waitFor();
    await itemPage.keyboard.press('Escape');
    const details = await itemPage.locator('.fl-metadata-fields').evaluate((el) => ({
        divider: getComputedStyle(el.firstElementChild).borderRightColor,
        outer: getComputedStyle(el.parentElement).borderColor,
    }));
    assert.equal(details.divider, details.outer);
    const radioOffset = await itemPage
        .getByRole('radio', { name: 'Comment', exact: true })
        .evaluate((el) => {
            const radio = el.getBoundingClientRect();
            const label = el.closest('label').getBoundingClientRect();
            return Math.abs(radio.y + radio.height / 2 - label.y - label.height / 2);
        });
    assert.ok(radioOffset <= 1, 'Comment radio stays centered with its label');
    await capture(itemPage, 'item-page-dark');
    const itemStyles = await itemPage.locator('.fl-item-page').evaluate((el) => ({
        background: getComputedStyle(el).backgroundColor,
        canvas: getComputedStyle(el).getPropertyValue('--iarf-appearance-canvas').trim(),
    }));
    assert.ok(itemStyles.background !== 'rgb(255, 255, 255)');
    await itemPage.setViewportSize({ width: 390, height: 844 });
    await capture(itemPage, 'item-page-mobile-dark');
    await itemPage.getByRole('button', { name: 'Share', exact: true }).click();
    await itemPage.getByRole('dialog').waitFor();
    await itemPage.evaluate(() => window.__highlightsNavigate('/item/item-2'));
    await itemPage
        .getByRole('heading', { name: 'Listening Across Differences', exact: true })
        .waitFor();
    assert.equal(
        await itemPage.getByRole('dialog').count(),
        0,
        'item dialogs close when the read owner changes',
    );
    await itemPage.evaluate(() => window.__highlightsNavigate('/item/item-1'));
    await itemPage
        .getByRole('heading', { name: 'Freedom of Belief in Everyday Life', exact: true })
        .waitFor();
    assert.equal(
        await itemPage.getByRole('dialog').count(),
        0,
        'returning to the item never replays old dialog intent',
    );
    await itemPage.getByRole('button', { name: 'Citation', exact: true }).click();
    const citation = itemPage.getByRole('dialog', { name: 'Cite This Resource', exact: true });
    await citation.waitFor();
    await citation.getByText('APA 7th Edition', { exact: true }).waitFor();
    await citation.getByRole('button', { name: 'Close', exact: true }).click();
    await citation.waitFor({ state: 'detached' });
    nextItemFailure = {
        code: 'db_error',
        message: 'Synthetic private diagnostic',
        data: { status: 500 },
    };
    await itemPage.evaluate(() => window.__highlightsNavigate('/item/item-2'));
    await itemPage.getByRole('alert').filter({ hasText: 'Error loading item.' }).waitFor();
    assert.equal(await itemPage.getByText('Synthetic private diagnostic').count(), 0);
    assert.equal(
        await itemPage
            .getByRole('heading', { name: 'Freedom of Belief in Everyday Life', exact: true })
            .count(),
        0,
    );
    await capture(itemPage, 'item-read-error-mobile-dark');
    await itemPage.getByRole('button', { name: 'Try again', exact: true }).click();
    await itemPage
        .getByRole('heading', { name: 'Listening Across Differences', exact: true })
        .waitFor();
    nextItemFailure = { code: 'rest_cookie_invalid_nonce', data: { status: 403 } };
    await itemPage.evaluate(() => window.__highlightsNavigate('/item/item-1'));
    await itemPage
        .getByRole('alert')
        .filter({ hasText: 'Your session could not be verified.' })
        .waitFor();
    assert.equal(await itemPage.getByRole('button', { name: 'Try again', exact: true }).count(), 0);
    await itemPage.setViewportSize({ width: 320, height: 844 });
    await capture(itemPage, 'item-session-error-320-dark');
    await itemPage.getByRole('button', { name: 'Reload library', exact: true }).click();
    await itemPage
        .getByRole('heading', { name: 'Freedom of Belief in Everyday Life', exact: true })
        .waitFor();
    await itemPage.close();
    results.push({
        name: 'annotation-followup',
        checks: [
            'workspace scroll',
            'full-height dark loading/settings',
            'mobile workspace',
            'category popover selection and Escape focus',
        ],
    });
    assert.deepEqual(errors, []);
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
    await writeFile(
        path.join(output, 'results.json'),
        JSON.stringify({ results, errors }, null, 2),
    );
}
console.log(JSON.stringify({ passed: true, results, errors }, null, 2));
