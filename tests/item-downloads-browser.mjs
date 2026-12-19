import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium, expect } from '@playwright/test';
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const build = path.join(root, '.cache/item-downloads-browser');
const output = path.join(root, 'output/item-downloads');
await mkdir(build, { recursive: true });
await mkdir(output, { recursive: true, mode: 0o700 });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/item-downloads/entry.tsx'),
            output: {
                path: build,
                filename: 'harness.js',
                chunkFilename: '[name].js',
                publicPath: '/',
            },
            resolve: { extensions: ['.tsx', '.ts', '.js'] },
            module: {
                rules: [
                    {
                        test: /\.tsx?$/,
                        exclude: /node_modules/,
                        use: path.join(root, 'tests/fixtures/highlights/ts-loader.cjs'),
                    },
                    { test: /\.css$/, type: 'asset/source' },
                ],
            },
        },
        (error, stats) =>
            error || stats.hasErrors()
                ? reject(error || new Error(stats.toString({ all: false, errors: true })))
                : resolve(),
    ),
);
// Test the packaged stylesheet itself: missing build output must not be masked
// by injecting source-only fixes into this browser fixture.
const packagedCss = await readFile(path.join(root, 'free-library/build/index.css'), 'utf8');
assert.ok(
    packagedCss.includes('.fl-download-list'),
    'Build the current source before running download browser checks',
);
const html =
    '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/index.css"><style>body{margin:0;background:#f8fafc;font-family:system-ui}main{max-width:1120px;margin:24px auto;padding:16px}h1{margin-bottom:24px}.fixture-layout{display:grid;grid-template-columns:260px minmax(0,1fr);gap:32px}aside ul{list-style:disc inside}aside ul li{list-style:disc inside;margin-left:1.5em;padding-left:.5em}aside ul li::marker{content:normal}@media(max-width:639px){main{margin:0;padding:16px}.fixture-layout{grid-template-columns:minmax(0,1fr);gap:24px}}</style></head><body><main id="app" class="free-library-app-scope"></main><script src="/harness.js"></script></body></html>';
const server = createServer(async (request, response) => {
    try {
        const url = new URL(request.url, 'http://localhost');
        if (url.pathname === '/') {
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
let browser;
const results = [];
try {
    browser = await chromium.launch({ headless: true });
    for (const width of [1440, 390]) {
        const page = await browser.newPage({
            viewport: { width, height: 1000 },
            reducedMotion: 'reduce',
        });
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        await page.goto(origin, { waitUntil: 'networkidle' });
        const sidebar = page.getByRole('complementary', { name: 'Book actions' });
        const downloads = sidebar.getByRole('group', { name: 'Download', exact: true });
        await expect(downloads.getByRole('link')).toHaveText(['Download EPUB', 'Download PDF']);
        await expect(downloads.locator('ul.fl-download-list')).toHaveCount(1);
        const markers = await downloads.locator('ul.fl-download-list > li').evaluateAll((nodes) =>
            nodes.map((node) => ({
                listStyle: getComputedStyle(node).listStyleType,
                content: getComputedStyle(node, '::marker').content,
            })),
        );
        assert.ok(markers.length > 0, `download list renders items at ${width}px`);
        assert.ok(
            markers.every((marker) => marker.listStyle === 'none' && marker.content === '""'),
            `No host-theme bullets beside download buttons at ${width}px: ${JSON.stringify(markers)}`,
        );
        const gap = await downloads
            .locator('ul.fl-download-list')
            .evaluate((node) => getComputedStyle(node).gap);
        assert.equal(
            gap,
            '8px',
            `Download buttons keep a real flex gap at ${width}px (got ${gap})`,
        );
        await expect(downloads.locator('.fl-download-caption')).toHaveCount(0);
        const downloadLabels = await downloads.getByRole('link').evaluateAll((nodes) =>
            nodes.map((node) => ({
                text: node.textContent?.trim(),
                aria: node.getAttribute('aria-label'),
            })),
        );
        assert.ok(
            downloadLabels.every((entry) => entry.text && /^Download (EPUB|PDF)/.test(entry.text)),
            `Buttons stay canonical at ${width}px: ${JSON.stringify(downloadLabels)}`,
        );
        assert.ok(
            downloadLabels.every(
                (entry) =>
                    !/\b(main|default|original|primary)\b/i.test(`${entry.text} ${entry.aria}`),
            ),
            `No technical role names leak at ${width}px: ${JSON.stringify(downloadLabels)}`,
        );
        assert.ok(
            downloadLabels.every(
                (entry) => !/Download (EPUB|PDF) - (EPUB|PDF)$/i.test(entry.aria || ''),
            ),
            `Format is never repeated in aria labels at ${width}px: ${JSON.stringify(downloadLabels)}`,
        );
        const read = sidebar.getByRole('button', { name: 'Read', exact: true });
        await expect(read).toHaveCount(1);
        await read.focus();
        await page.keyboard.press('Tab');
        await expect(downloads.getByRole('link', { name: /^Download EPUB/ })).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(downloads.getByRole('link', { name: /^Download PDF/ })).toBeFocused();
        assert.equal(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
            true,
            `overflow at ${width}px`,
        );
        await page.screenshot({ path: path.join(output, `${width}-downloads.png`) });
        await read.click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await expect(dialog.getByRole('link', { name: 'EPUB', exact: true })).toHaveAttribute(
            'href',
            '/reader/102',
        );
        await expect(dialog.getByRole('link', { name: 'PDF', exact: true })).toHaveAttribute(
            'href',
            '/reader/101',
        );
        await expect(dialog.getByText('Primary', { exact: true })).toHaveCount(0);
        await page.keyboard.press('Escape');
        await expect(dialog).toHaveCount(0);
        await page.goto(origin + '/?restricted=1', { waitUntil: 'networkidle' });
        await expect(sidebar.getByRole('group', { name: 'Download', exact: true })).toHaveCount(0);
        await expect(
            sidebar.getByRole('link', { name: 'Log in to Download', exact: true }),
        ).toBeVisible();
        await expect(page.getByRole('link', { name: /^Download (PDF|EPUB)/ })).toHaveCount(0);
        await page.goto(origin + '/?variants=1', { waitUntil: 'networkidle' });
        const variantDownloads = sidebar.getByRole('group', { name: 'Download', exact: true });
        await expect(variantDownloads.getByRole('link')).toHaveText([
            'Download EPUB',
            'Download PDF (1)',
            'Download PDF (2)',
        ]);
        const variantCaptions = await variantDownloads
            .locator('.fl-download-caption')
            .evaluateAll((nodes) => nodes.map((node) => node.textContent?.trim()));
        assert.deepEqual(
            variantCaptions,
            ['Large print edition'],
            `Same-format copies carry a visible distinguishing name at ${width}px: ${JSON.stringify(variantCaptions)}`,
        );
        await expect(variantDownloads.getByText('Large print edition')).toBeVisible();
        await expect(variantDownloads.getByText('main', { exact: true })).toHaveCount(0);
        await read.click();
        const variantDialog = page.getByRole('dialog');
        await expect(variantDialog).toBeVisible();
        await expect(variantDialog.getByText('Primary', { exact: true })).toHaveCount(1);
        await page.keyboard.press('Escape');
        await expect(variantDialog).toHaveCount(0);
        assert.deepEqual(errors, []);
        results.push({
            width,
            formatLabels: true,
            keyboard: true,
            onePrimaryRead: true,
            readerChooser: true,
            restricted: true,
            overflow: false,
            bullets: false,
            coherentLabels: true,
            gap: true,
            visibleSecondary: true,
        });
        await page.close();
    }
    await writeFile(path.join(output, 'results.json'), JSON.stringify(results, null, 2));
    console.log(JSON.stringify(results, null, 2));
} finally {
    await browser?.close();
    await new Promise((resolve) => server.close(resolve));
}
