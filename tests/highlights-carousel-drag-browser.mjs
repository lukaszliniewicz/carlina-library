import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium } from '@playwright/test';

// Focused real-browser proof for desktop click-hold-drag on the highlights
// carousel: ordinary anchor clicks pass, a drag scrolls with parked
// snap/smooth behavior, the drag's own click is suppressed, the next click
// works, arrow controls are unaffected, and RTL drag follows the modern
// negative scrollLeft model. Read-only: no highlight mutations, no settings
// saves, no catalogue writes.
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const output = path.join(root, 'output/highlights-drag');
const build = path.join(root, '.cache/highlights-drag-browser');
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
    '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/index.css"><style>body{margin:0;background:#f8fafc;font-family:system-ui,sans-serif}.preview-shell{max-width:1120px;margin:auto;padding:28px 20px}@media(max-width:600px){.preview-shell{padding:20px 12px}}</style></head><body><main class="free-library-app-scope preview-shell"><div id="app"></div></main><script src="/harness.js"></script></body></html>';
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
const trackState = (page) =>
    page.locator('.fl-highlights-track').evaluate((el) => ({
        clientWidth: el.clientWidth,
        scrollWidth: el.scrollWidth,
        scrollLeft: el.scrollLeft,
        snap: getComputedStyle(el).scrollSnapType,
        behavior: getComputedStyle(el).scrollBehavior,
        draggable: el.classList.contains('is-draggable'),
        dragging: el.classList.contains('is-carousel-dragging'),
    }));
try {
    const page = await browser.newPage({ viewport: { width: 1280, height: 1050 } });
    page.setDefaultTimeout(8000);
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(origin);
    await page.locator('.fl-highlights-track > li').first().waitFor();
    const baseline = await trackState(page);
    assert.equal(baseline.draggable, true, 'The carousel track carries the drag affordance class.');
    assert.ok(
        baseline.scrollWidth > baseline.clientWidth + 50,
        `The carousel must overflow for dragging: ${JSON.stringify(baseline)}`,
    );
    assert.equal(baseline.scrollLeft, 0);
    assert.ok(baseline.snap.includes('mandatory'), `Rest snap comes from CSS: ${baseline.snap}`);
    results.push({ name: 'baseline', ...baseline });

    // Anchor-level and document-level click recorders: the anchor proves the
    // click reached its target unprevented; the document proves nothing leaked.
    await page.evaluate(() => {
        window.__anchorClicks = [];
        window.__docClicks = [];
        document.querySelector('.fl-highlights h3 a').addEventListener('click', (event) => {
            window.__anchorClicks.push({ prevented: event.defaultPrevented, detail: event.detail });
        });
        document.addEventListener('click', (event) => {
            window.__docClicks.push(event.defaultPrevented);
        });
    });

    // Ordinary click first: real user click with no drag movement.
    await page.locator('.fl-highlights h3 a').first().click();
    let clicks = await page.evaluate(() => ({
        anchor: window.__anchorClicks,
        doc: window.__docClicks,
    }));
    assert.deepEqual(
        clicks.anchor,
        [{ prevented: false, detail: 1 }],
        'An ordinary anchor click reaches its target unprevented.',
    );
    // The document listener must still see the click (nothing stopped it in
    // capture). Its prevented flag is the router Link's own in-memory
    // navigation handling, which runs after the anchor target phase.
    assert.equal(clicks.doc.length, 1, 'The ordinary click bubbles to the document.');
    results.push({ name: 'ordinary-click', ...clicks });

    // LTR drag: press, move left in steps, read state mid-drag, release.
    await page.locator('.fl-highlights-track').scrollIntoViewIfNeeded();
    const box = await page.locator('.fl-highlights-track').boundingBox();
    const startX = box.x + box.width * 0.65;
    const y = box.y + box.height / 2;
    await page.mouse.move(startX, y);
    await page.mouse.down();
    await page.mouse.move(startX - 70, y, { steps: 7 });
    const mid = await trackState(page);
    assert.ok(mid.scrollLeft > 30, `Mid-drag scroll follows the pointer: ${JSON.stringify(mid)}`);
    assert.equal(mid.dragging, true, 'The dragging class is present only mid-drag.');
    assert.equal(mid.snap, 'none', 'Snap is parked while the pointer owns the scroll position.');
    await page.mouse.move(startX - 320, y, { steps: 10 });
    await page.mouse.up();
    await page.waitForTimeout(400);
    const afterDrag = await trackState(page);
    assert.equal(afterDrag.dragging, false, 'The dragging class is removed on release.');
    assert.ok(
        afterDrag.snap.includes('mandatory'),
        `CSS snap resumes after release: ${afterDrag.snap}`,
    );
    assert.ok(
        afterDrag.scrollLeft > 150,
        `The drag scrolled forward past snap settle: ${JSON.stringify(afterDrag)}`,
    );
    clicks = await page.evaluate(() => ({
        anchor: window.__anchorClicks,
        doc: window.__docClicks,
    }));
    assert.equal(clicks.anchor.length, 1, 'The drag synthesized no anchor click.');
    assert.equal(clicks.doc.length, 1, 'The drag synthesized click was suppressed at the track.');
    results.push({ name: 'ltr-drag', mid, afterDrag });

    // Drag-then-next-click: an ordinary click immediately after a drag works.
    await page.locator('.fl-highlights h3 a').first().click();
    clicks = await page.evaluate(() => ({
        anchor: window.__anchorClicks,
        doc: window.__docClicks,
    }));
    assert.equal(
        clicks.anchor.length,
        2,
        'The next ordinary click after a drag reaches its target.',
    );
    assert.deepEqual(clicks.anchor[1], { prevented: false, detail: 1 });
    results.push({ name: 'drag-then-next-click', anchor: clicks.anchor.length });

    // Arrow controls are unaffected by the drag wiring.
    const beforeArrows = (await trackState(page)).scrollLeft;
    await page.getByRole('button', { name: 'Next highlights', exact: true }).click();
    await page.waitForFunction(
        (previous) => document.querySelector('.fl-highlights-track').scrollLeft > previous + 50,
        beforeArrows,
    );
    results.push({
        name: 'arrow-controls',
        from: beforeArrows,
        to: (await trackState(page)).scrollLeft,
    });

    // RTL proof in the real engine: switch direction live, drag rightward and
    // read mid-drag. Modern negative-model RTL must show a negative
    // scrollLeft for dx > 0 (content follows the pointer).
    await page.evaluate(() => {
        document.documentElement.dir = 'rtl';
    });
    await page.waitForTimeout(150);
    const rtlStart = (await trackState(page)).scrollLeft;
    const rtlBox = await page.locator('.fl-highlights-track').boundingBox();
    const rtlX = rtlBox.x + rtlBox.width * 0.35;
    const rtlY = rtlBox.y + rtlBox.height / 2;
    await page.mouse.move(rtlX, rtlY);
    await page.mouse.down();
    await page.mouse.move(rtlX + 200, rtlY, { steps: 10 });
    const rtlMid = await trackState(page);
    assert.ok(
        rtlMid.scrollLeft < rtlStart - 40,
        `RTL drag right scrolls negative: start=${rtlStart} mid=${JSON.stringify(rtlMid)}`,
    );
    assert.equal(rtlMid.dragging, true);
    await page.mouse.up();
    await page.waitForTimeout(400);
    const rtlEnd = (await trackState(page)).scrollLeft;
    assert.ok(
        rtlEnd < rtlStart - 60,
        `RTL drag settles negative after snap: start=${rtlStart} end=${rtlEnd}`,
    );
    results.push({ name: 'rtl-drag', start: rtlStart, mid: rtlMid.scrollLeft, end: rtlEnd });
    await page.evaluate(() => {
        document.documentElement.dir = 'ltr';
    });

    await page.screenshot({ path: path.join(output, 'drag-proof.png'), fullPage: false });

    // Read-only proof: no highlight mutations, no settings saves, no writes.
    const writes = await page.evaluate(() => ({
        selected: window.__highlightsFixture.selected,
        mutating: window.__highlightsFixture.requests.filter(
            (request) => request.method && request.method !== 'GET',
        ),
    }));
    assert.deepEqual(writes.selected, [1, 2, 3, 4, 5], 'No highlight selection changed.');
    assert.deepEqual(writes.mutating, [], 'No mutating requests were issued.');
    results.push({ name: 'read-only', selected: writes.selected, mutating: 0 });

    await page.close();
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
