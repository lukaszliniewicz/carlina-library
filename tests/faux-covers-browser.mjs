import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium } from '@playwright/test';

const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const build = path.join(root, '.cache/faux-covers-browser');
const output = path.join(root, 'output/faux-covers');
await mkdir(build, { recursive: true });
await mkdir(output, { recursive: true });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/faux-covers/entry.tsx'),
            output: { path: build, filename: 'harness.js' },
            resolve: {
                extensions: ['.tsx', '.ts', '.js'],
                alias: {
                    '@wordpress/api-fetch': path.join(root, 'tests/fixtures/faux-covers/api.ts'),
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
const stylesheet = (
    await require('postcss')([require('@tailwindcss/postcss')()]).process(
        await readFile(path.join(root, 'src/index.css'), 'utf8'),
        { from: path.join(root, 'src/index.css') },
    )
).css;
const html =
    '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/index.css"><style>body{margin:0;padding:24px;font-family:system-ui;background:#f6f3ed;color:#293437}h1,h2{margin:16px 0}.samples{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.heroes{display:grid;grid-template-columns:repeat(3,minmax(0,240px));gap:24px}.compact{max-width:600px}#failed-card{max-width:420px;margin-top:20px}[data-theme=dark] body{background:#181d22;color:#eae5da}@media(max-width:800px){.samples{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:500px){body{padding:12px}.samples,.heroes{grid-template-columns:minmax(0,1fr)}.heroes{max-width:260px}}</style></head><body><main id="app" class="free-library-app-scope"></main><script src="/harness.js"></script></body></html>';
const server = createServer(async (request, response) => {
    try {
        if (request.url === '/') {
            response.setHeader('Content-Type', 'text/html');
            response.end(html);
            return;
        }
        if (request.url === '/index.css') {
            response.setHeader('Content-Type', 'text/css');
            response.end(stylesheet);
            return;
        }
        if (request.url === '/missing.jpg') {
            response.writeHead(404);
            response.end();
            return;
        }
        if (request.url === '/real.svg') {
            response.setHeader('Content-Type', 'image/svg+xml');
            response.end(
                '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="450"><rect width="300" height="450" fill="#ddd0ae"/><text x="30" y="130" font-size="28">Original cover</text></svg>',
            );
            return;
        }
        response.setHeader('Content-Type', 'application/javascript');
        response.end(await readFile(path.join(build, 'harness.js')));
    } catch {
        response.writeHead(500);
        response.end();
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
const origin = `http://127.0.0.1:${server.address().port}`;
const browser = await chromium.launch({ headless: true });
const page = await browser.newPage({ viewport: { width: 1440, height: 1400 } });
const errors = [];
page.on('pageerror', (error) => errors.push(error.message));
try {
    await page.goto(origin);
    await page.locator('.samples .fl-faux-cover').first().waitFor();
    await page.locator('#failed .fl-faux-cover').waitFor();
    await page.locator('#failed-card .fl-faux-cover').waitFor();
    assert.equal(
        await page.locator('#failed-card .fl-faux-cover-author').textContent(),
        'Николай Пример',
    );
    assert.equal(await page.locator('#actual .fl-faux-cover').count(), 0);
    assert.equal(await page.locator('#actual img').count(), 1);
    assert.equal(await page.locator('.samples .fl-faux-cover').count(), 5);
    assert.equal(
        await page.locator('.samples .fl-faux-cover').nth(1).getAttribute('aria-label'),
        'Collected Essays on Freedom, Conscience, and the Astonishing Complexity of Being Human · A. Writer and B. Thinker · 1908',
    );
    assert.equal(
        await page
            .locator('.samples .fl-faux-cover-title')
            .nth(4)
            .evaluate((el) => getComputedStyle(el).direction),
        'rtl',
    );
    for (const width of [1440, 768, 390, 320]) {
        await page.setViewportSize({ width, height: 1400 });
        assert.ok(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
            `no horizontal overflow at ${width}px`,
        );
        assert.ok(
            await page.locator('.fl-faux-cover-title').evaluateAll((elements) =>
                elements.every((el) => {
                    const title = el.getBoundingClientRect();
                    const cover = el.closest('.fl-faux-cover').getBoundingClientRect();
                    return (
                        title.width > 0 &&
                        title.height > 0 &&
                        title.left >= cover.left &&
                        title.right <= cover.right + 1 &&
                        title.top >= cover.top &&
                        title.bottom <= cover.bottom + 1
                    );
                }),
            ),
            `titles stay inside covers at ${width}px`,
        );
        await page.screenshot({ path: path.join(output, `covers-${width}.png`), fullPage: true });
    }
    await page.setViewportSize({ width: 1440, height: 1400 });
    const before = await page
        .locator('.fl-faux-cover')
        .first()
        .evaluate((el) => getComputedStyle(el).color);
    await page.locator('#theme').click();
    assert.equal(
        await page
            .locator('.fl-faux-cover')
            .first()
            .evaluate((el) => getComputedStyle(el).color),
        before,
    );
    await page.screenshot({ path: path.join(output, 'covers-dark.png'), fullPage: true });
    assert.deepEqual(errors, []);
    await writeFile(
        path.join(output, 'results.json'),
        JSON.stringify(
            {
                status: 'passed',
                viewports: [1440, 768, 390, 320],
                checks: [
                    'bibliographic fields',
                    'RTL',
                    'missing metadata',
                    'failed image fallback',
                    'real image priority',
                    'contained titles',
                    'theme contrast',
                ],
                errors,
            },
            null,
            2,
        ),
    );
    console.log(`Cover browser checks passed; screenshots: ${output}`);
    if (process.env.FAUX_COVERS_KEEP_OPEN === '1') {
        console.log(`Preview: ${origin}`);
        await new Promise(() => {});
    }
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
