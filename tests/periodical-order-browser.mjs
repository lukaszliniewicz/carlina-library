import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium } from '@playwright/test';
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const build = path.join(root, '.cache/periodical-order-browser');
const output = path.join(root, 'output/periodical-order');
await mkdir(build, { recursive: true });
await mkdir(output, { recursive: true });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/periodical-order/entry.tsx'),
            output: { path: build, filename: 'harness.js', publicPath: '/' },
            resolve: { extensions: ['.tsx', '.ts', '.js'] },
            module: {
                rules: [
                    {
                        test: /\.tsx?$/,
                        exclude: /node_modules/,
                        use: path.join(root, 'tests/fixtures/periodical-order/ts-loader.cjs'),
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
let savedTerm,
    failPage = false,
    failReorder = false;
const requests = [],
    writes = [];
let manualItems = Array.from({ length: 102 }, (_, index) => ({
    id: index + 1,
    parent_id: 1000,
    terms: { type: [{ name: 'Issue', slug: 'periodical-issue' }] },
    capabilities: { edit: true },
    title: `Manual issue ${index + 1}`,
    date_display: '2024',
    menu_order: index + 1,
}));
const server = createServer(async (req, res) => {
    const url = new URL(req.url, 'http://localhost');
    try {
        if (url.pathname.startsWith('/api/')) {
            res.setHeader('Content-Type', 'application/json');
            if (req.method === 'PUT' || req.method === 'POST') {
                let body = '';
                for await (const chunk of req) body += chunk;
                const data = JSON.parse(body);
                writes.push({ path: url.pathname, data });
                if (url.pathname.includes('/terms/'))
                    savedTerm = { id: 1, slug: 'periodical', ...data };
                if (url.pathname.endsWith('/reorder')) {
                    assert.equal(data.parent_id, 1000);
                    manualItems = data.items.map((item) => {
                        const current = manualItems.find((old) => old.id === item.id);
                        assert.ok(current);
                        assert.equal(item.expected_menu_order, current.menu_order);
                        return { ...current, menu_order: item.menu_order };
                    });
                    if (failReorder) {
                        res.writeHead(500);
                        res.end(
                            JSON.stringify({ code: 'item_reorder_failed', data: { status: 500 } }),
                        );
                    } else
                        res.end(
                            JSON.stringify({
                                message: 'Order saved.',
                                items: manualItems.map(({ id, parent_id, menu_order }) => ({
                                    id,
                                    parent_id,
                                    menu_order,
                                })),
                            }),
                        );
                    return;
                }
                res.end('{}');
                return;
            }
            const page = Number(url.searchParams.get('page'));
            requests.push({ page, orderby: url.searchParams.get('orderby') });
            if (failPage && page === 2) {
                res.writeHead(503);
                res.end('{"message":"Synthetic failure"}');
                return;
            }
            res.setHeader('X-WP-TotalPages', '2');
            res.setHeader('X-WP-Total', '102');
            res.end(JSON.stringify(manualItems.slice((page - 1) * 100, page * 100)));
            return;
        }
        if (url.pathname === '/harness.js') {
            res.setHeader('Content-Type', 'application/javascript');
            res.end(await readFile(path.join(build, 'harness.js')));
            return;
        }
        if (url.pathname === '/style.css') {
            res.setHeader('Content-Type', 'text/css');
            res.end(
                await readFile(
                    process.env.FL_PERIODICAL_CSS ||
                        path.join(root, 'free-library/build/index.css'),
                ),
            );
            return;
        }
        res.setHeader('Content-Type', 'text/html');
        res.end(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><style>body{margin:0;background:#f8fafc;font-family:system-ui}main{max-width:1120px;margin:auto;padding:24px 16px}</style></head><body><main class="free-library-app-scope"><div id="app"></div></main><script src="/harness.js"></script></body></html>',
        );
    } catch (error) {
        res.writeHead(500);
        res.end(String(error));
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;
const browser = await chromium.launch({ headless: true });
const errors = [];
try {
    const page = await browser.newPage({ viewport: { width: 1280, height: 950 } });
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(origin);
    const archive = page.getByRole('region', { name: 'Issue archive', exact: true });
    const order = page.getByLabel('Issue order', { exact: true });
    const titles = () => archive.locator('h4').allTextContents();
    await order.waitFor();
    assert.deepEqual(await titles(), [
        '2025 · 1/2',
        '2024 · No. 10',
        '2024 · No. 2',
        '2023 · III–IV',
        'Undated special',
    ]);
    await order.selectOption('oldest');
    assert.deepEqual(await titles(), [
        '2023 · III–IV',
        '2024 · No. 2',
        '2024 · No. 10',
        '2025 · 1/2',
        'Undated special',
    ]);
    await order.selectOption('manual');
    assert.deepEqual(await titles(), [
        '2024 · No. 2',
        '2023 · III–IV',
        '2024 · No. 10',
        '2025 · 1/2',
        'Undated special',
    ]);
    await order.selectOption('default');
    for (const width of [1280, 390, 320]) {
        await page.setViewportSize({ width, height: 950 });
        assert.ok(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
            `No page overflow at ${width}`,
        );
        await page.screenshot({ path: path.join(output, `archive-${width}.png`) });
    }
    await page.setViewportSize({ width: 1280, height: 950 });
    await page.getByRole('button', { name: 'Configure periodical type' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Sort Children By', { exact: true }).selectOption('chronology');
    await dialog.getByLabel('Sorting Order', { exact: true }).selectOption('asc');
    await dialog.getByLabel('Issue number from', { exact: true }).selectOption('sort_issue');
    await dialog.getByRole('group', { name: 'Year and issue sorting' }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: path.join(output, 'settings-desktop.png') });
    await page.setViewportSize({ width: 390, height: 950 });
    await dialog.getByRole('group', { name: 'Year and issue sorting' }).scrollIntoViewIfNeeded();
    assert.ok(
        await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth + 1),
        'Settings fit mobile dialog',
    );
    await page.screenshot({ path: path.join(output, 'settings-mobile.png') });
    await dialog.getByRole('button', { name: 'Save Changes', exact: true }).click();
    await dialog.waitFor({ state: 'hidden' });
    assert.equal(savedTerm.type_config.child_sort_field, 'chronology');
    assert.equal(savedTerm.type_config.child_sort_issue_field, 'sort_issue');
    assert.equal(savedTerm.type_config.child_sort_year_field, 'date');
    await page.waitForFunction(
        () => document.querySelector('section h4')?.textContent === '2023 · III–IV',
    );
    assert.deepEqual(await titles(), [
        '2023 · III–IV',
        '2024 · No. 10',
        '2024 · No. 2',
        '2025 · 1/2',
        'Undated special',
    ]);
    await page.getByRole('button', { name: 'Configure periodical type' }).click();
    assert.equal(
        await dialog.getByLabel('Issue number from', { exact: true }).inputValue(),
        'sort_issue',
    );
    await dialog.getByRole('button', { name: 'Close modal', exact: true }).first().click();
    const editor = page.getByRole('region', { name: 'Manual issue editor' });
    assert.equal(await editor.getByRole('link', { name: 'Edit', exact: true }).count(), 102);
    assert.deepEqual(requests.slice(0, 2), [
        { page: 1, orderby: 'menu_order' },
        { page: 2, orderby: 'menu_order' },
    ]);
    // Exercise the real keyboard drag-and-drop interaction and saved payload.
    const moveFirstDown = async () => {
        const handle = editor.locator('[aria-roledescription="sortable"]').first();
        await handle.focus();
        await page.keyboard.press('Space');
        await page.waitForFunction(() =>
            document.querySelector('[aria-roledescription="sortable"][aria-pressed="true"]'),
        );
        await page.evaluate(
            () =>
                new Promise((resolve) =>
                    requestAnimationFrame(() => requestAnimationFrame(resolve)),
                ),
        );
        await page.keyboard.press('ArrowDown');
        await page.waitForFunction(() => {
            const row = document
                .querySelector('[aria-roledescription="sortable"][aria-pressed="true"]')
                ?.closest('[style]');
            return row && Math.abs(new DOMMatrixReadOnly(row.style.transform).m42) > 1;
        });
        await page.evaluate(
            () =>
                new Promise((resolve) =>
                    requestAnimationFrame(() => requestAnimationFrame(resolve)),
                ),
        );
        await page.keyboard.press('Space');
    };
    const saved = page.waitForResponse((response) =>
        new URL(response.url()).pathname.endsWith('/items/reorder'),
    );
    await moveFirstDown();
    await saved;
    assert.equal(writes.filter((write) => write.path.endsWith('/reorder')).length, 1);
    assert.equal(writes.at(-1).data.items.length, 102);
    assert.equal(await editor.locator('span.font-bold').first().textContent(), 'Manual issue 2');
    await editor.getByText('Saving new order...', { exact: true }).waitFor({ state: 'hidden' });
    failReorder = true;
    const failed = page.waitForResponse((response) =>
        new URL(response.url()).pathname.endsWith('/items/reorder'),
    );
    await moveFirstDown();
    await failed;
    await editor
        .getByText(
            'The order could not be confirmed. Reload and review the saved order before changing it again.',
            { exact: true },
        )
        .waitFor();
    assert.equal(
        await editor.locator('span.font-bold').first().textContent(),
        'Manual issue 1',
        'An unconfirmed save keeps the proposed order',
    );
    assert.equal(
        await editor.locator('[aria-roledescription="sortable"]').first().isDisabled(),
        true,
    );
    assert.equal(requests.length, 2, 'A command acknowledgement or failure must not refetch');
    const beforeReview = writes.length;
    await editor.getByRole('button', { name: 'Reload and review', exact: true }).click();
    await editor
        .getByText(
            'The order could not be confirmed. Reload and review the saved order before changing it again.',
            { exact: true },
        )
        .waitFor({ state: 'hidden' });
    assert.equal(await editor.locator('span.font-bold').first().textContent(), 'Manual issue 1');
    assert.equal(writes.length, beforeReview, 'Review reload never repeats a command');
    assert.equal(requests.length, 4, 'Review loads both current native pages');
    // A touch drag must retain pointer ownership on the scrollable mobile archive.
    failReorder = false;
    const touchPage = await browser.newPage({
        viewport: { width: 390, height: 950 },
        hasTouch: true,
        isMobile: true,
    });
    touchPage.setDefaultTimeout(10000);
    touchPage.on('pageerror', (error) => errors.push(error.message));
    await touchPage.goto(origin);
    const touchEditor = touchPage.getByRole('region', { name: 'Manual issue editor' });
    const touchHandle = touchEditor.getByRole('button', {
        name: 'Move Manual issue 2',
        exact: true,
    });
    await touchHandle.scrollIntoViewIfNeeded();
    const touchTarget = touchEditor.getByRole('button', {
        name: 'Move Manual issue 1',
        exact: true,
    });
    const from = await touchHandle.boundingBox(),
        to = await touchTarget.boundingBox();
    assert.ok(from && to);
    const beforeTouch = writes.length;
    const cdp = await touchPage.context().newCDPSession(touchPage);
    const x = from.x + from.width / 2,
        start = from.y + from.height / 2,
        end = to.y + to.height / 2;
    await cdp.send('Input.dispatchTouchEvent', {
        type: 'touchStart',
        touchPoints: [{ x, y: start, id: 1 }],
    });
    await touchPage.waitForFunction(() =>
        document.querySelector('[aria-roledescription="sortable"][aria-pressed="true"]'),
    );
    await touchPage.evaluate(
        () => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))),
    );
    for (let step = 1; step <= 8; step++)
        await cdp.send('Input.dispatchTouchEvent', {
            type: 'touchMove',
            touchPoints: [{ x, y: start + ((end - start) * step) / 8, id: 1 }],
        });
    await touchPage.waitForFunction(() =>
        document
            .querySelector('[id^="DndLiveRegion"]')
            ?.textContent?.includes('was moved over droppable area 1.'),
    );
    await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    await touchEditor.getByText('Reading order saved.', { exact: true }).waitFor();
    assert.equal(writes.length, beforeTouch + 1);
    assert.equal(
        await touchEditor.locator('span.font-bold').first().textContent(),
        'Manual issue 2',
    );
    await touchPage.screenshot({ path: path.join(output, 'touch-order-mobile.png') });
    await cdp.detach();
    await touchPage.close();
    failPage = true;
    await page.reload();
    await editor.getByRole('alert').waitFor();
    assert.equal(
        await editor.getByRole('link', { name: 'Edit', exact: true }).count(),
        0,
        'A failed later page never exposes a partial reorder list',
    );
    assert.deepEqual(errors, []);
    console.log(
        'Periodical browser checks passed: chronology, reader choices, custom settings save/reopen, responsive archive/settings, 102-issue native order acknowledgement, retained uncertain proposal/review, mobile touch ownership and failed-page refusal.',
    );
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
