import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile } from 'node:fs/promises';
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
const html = `<!doctype html><html lang="en" data-iarf-appearance="v1"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/index.css"><script src="/bootstrap.js" data-iarf-owner="theme" data-iarf-scope="document" data-iarf-storage-policy="allowed"></script><style>body{margin:0;background:var(--iarf-appearance-surface,#fff);font-family:system-ui,sans-serif}.preview-shell{max-width:1920px;margin:auto}</style></head><body><main class="free-library-app-scope preview-shell"><div id="app"></div></main><script src="/harness.js"></script></body></html>`;
const server = createServer(async (request, response) => {
    try {
        const pathname = new URL(request.url, 'http://localhost').pathname;
        if (pathname === '/') {
            response.setHeader('Content-Type', 'text/html');
            response.end(html);
            return;
        }
        const file =
            pathname === '/bootstrap.js'
                ? path.join(root, 'free-library/includes/appearance-v1/bootstrap.js')
                : pathname === '/index.css'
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

try {
    const page = await browser.newPage();
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    for (const mode of ['light', 'dark']) {
        await page.emulateMedia({ colorScheme: mode });
        for (const width of [390, 768, 1102, 1573, 2000]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`${origin}/?layout=1`);
            await page.locator('.fl-catalogue-cards .fl-item-card').first().waitFor();
            const metrics = await page.evaluate(() => {
                const grid = document.querySelector('.fl-catalogue-cards');
                // Each page of the list is a wrapper of its own that takes no part in the layout.
                const cards = [...grid.querySelectorAll('.fl-item-card')];
                const columns = new Set(
                    cards.map((card) => Math.round(card.getBoundingClientRect().left)),
                ).size;
                return {
                    columns,
                    overflow: document.documentElement.scrollWidth > innerWidth + 1,
                    cardOverflow: cards.some((card) => card.scrollWidth > card.clientWidth + 1),
                    // Below 768px the cover stacks above the details, centred in the card;
                    // from 768px it sits to the left of the title.
                    coverPlaced: cards.every((card) => {
                        const cover = card
                            .querySelector('.fl-item-card-cover')
                            .getBoundingClientRect();
                        const title = card.querySelector('h3').getBoundingClientRect();
                        if (innerWidth >= 768) {
                            return cover.right <= title.left + 1;
                        }
                        const box = card.getBoundingClientRect();
                        const centred =
                            Math.abs(cover.left + cover.width / 2 - (box.left + box.width / 2)) <=
                            2;
                        return cover.bottom <= title.top + 1 && centred;
                    }),
                    mode: document.querySelector('.free-library-browse').dataset.iarfMode,
                };
            });
            assert.equal(metrics.mode, mode);
            assert.equal(metrics.overflow, false, `${mode} ${width}: page overflow`);
            assert.equal(metrics.cardOverflow, false, `${mode} ${width}: card overflow`);
            assert.equal(metrics.coverPlaced, true, `${mode} ${width}: cover position`);
            assert.equal(
                metrics.columns,
                width >= 2000 ? 3 : width >= 1573 ? 2 : 1,
                `${mode} ${width}: columns`,
            );
            await page.screenshot({ path: path.join(output, `catalogue-${mode}-${width}.png`) });
            console.log(JSON.stringify({ mode, width, ...metrics }));
        }
    }
    await page.setViewportSize({ width: 390, height: 850 });
    await page.goto(`${origin}/?layout=1&role=reader`);
    await page.getByRole('heading', { name: 'Carlina Library', exact: true }).waitFor();
    assert.equal(await page.getByRole('link', { name: 'Add Item', exact: true }).count(), 0);
    assert.equal(await page.getByRole('link', { name: 'My Library', exact: true }).count(), 0);
    await page.getByRole('button', { name: /Filters/ }).click();
    await page.getByRole('dialog').waitFor();
    await page.keyboard.press('Escape');
    await page.getByRole('dialog').waitFor({ state: 'hidden' });
    await page.goto(`${origin}/?layout=1&localization=1`);
    await page.getByRole('button', { name: /Filters/ }).click();
    // The catalogue (listing text) language sits in the collapsed "Catalogue display"
    // section; "Resource language" filters by the resources' own language.
    const drawer = page.getByRole('dialog');
    await drawer.getByText('Catalogue display', { exact: true }).click();
    await drawer.getByLabel('Catalogue language', { exact: true }).selectOption('pl');
    await page.keyboard.press('Escape');
    await page.waitForFunction(() =>
        window.__highlightsFixture.requests.some(
            (r) => r.path.startsWith('items?') && r.path.includes('lang=pl'),
        ),
    );
    await page.setViewportSize({ width: 1573, height: 1000 });
    const sidebar = page.getByRole('complementary', { name: 'Catalogue filters' });
    await sidebar.getByLabel('Resource language', { exact: true }).waitFor();
    assert.equal(await page.getByLabel('Resource language', { exact: true }).count(), 1);
    assert.equal(await page.getByLabel('Catalogue language', { exact: true }).count(), 1);
    assert.equal(
        await sidebar.getByLabel('Catalogue language', { exact: true }).inputValue(),
        'pl',
    );
    await page.goto(`${origin}/?presentation=1`);
    await page.getByLabel('Catalogue heading', { exact: true }).fill('IARF Library');
    await page
        .getByLabel('Catalogue description', { exact: true })
        .fill('A public collection of books and recordings.');
    await page.getByRole('button', { name: 'Save catalogue presentation', exact: true }).click();
    await page.getByText('Catalogue presentation saved.', { exact: true }).waitFor();
    const saved = await page.evaluate(() =>
        window.__highlightsFixture.requests.find((r) => r.method === 'PUT'),
    );
    assert.equal(saved.data.expected_revision, 0);
    assert.equal(saved.data.presentation.catalogue_name, 'IARF Library');
    assert.deepEqual(errors, []);
    console.log('Catalogue layout and mobile drawer checks passed.');
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
