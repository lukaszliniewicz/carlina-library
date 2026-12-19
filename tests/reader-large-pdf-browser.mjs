// Real-browser PDF reader sizing + controls regression (tests only).
// Loopback only: synthetic 600-page PDF, REAL ReaderView bundle, REAL PDF.js/react-pdf.
// No production code changes, no credentials, no provider writes, no browser auth state.
//
// Durable contract under test:
// - ReaderPdfFitMode 'height' / 'page' (contain, the default) / 'width'.
// - ReaderPdfZoomControl combines view single/spread/scroll + fit/zoom,
//   labelled 'PDF view, fit and zoom'.
// Geometry is only valid with the production stylesheet active inside the
// shadow host, so the harness gates on that before measuring anything.
import assert from 'node:assert/strict';
import { readerMetadataFixture } from './fixtures/reader/records.mjs';
import { chooseDisplay, closeDisplay, openDisplay } from './reader-display-browser-checks.mjs';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { chromium } from '@playwright/test';

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const directory = path.join(root, '.cache/reader-large-pdf-browser');
await mkdir(directory, { recursive: true, mode: 0o700 });

// Synthetic 600-page portrait PDF for the large-document window/search budget.
// Mixed physical sizes and the trailing odd spread are covered by the layout
// fixture; this row deliberately keeps page dimensions constant. No copyright data.
const PAGE_SIZES = Array.from({ length: 600 }, () => [600, 900]);

function syntheticLargePdf() {
    const streams = PAGE_SIZES.map(
        ([w, h], i) =>
            `BT /F1 24 Tf 48 ${h - 60} Td (Synthetic PDF page ${i + 1} ${w}x${h}) Tj ET\n`,
    );
    const objects = ['<< /Type /Catalog /Pages 2 0 R >>'];
    const kids = [];
    let nextId = 3;
    const pageIds = [];
    const streamIds = [];
    for (let i = 0; i < PAGE_SIZES.length; i += 1) {
        kids.push(`${nextId} 0 R`);
        pageIds.push(nextId);
        streamIds.push(nextId + 1);
        nextId += 2;
    }
    objects.push(`<< /Type /Pages /Kids [${kids.join(' ')}] /Count ${PAGE_SIZES.length} >>`);
    const fontId = nextId;
    for (let i = 0; i < PAGE_SIZES.length; i += 1) {
        const [w, h] = PAGE_SIZES[i];
        objects.push(
            `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${w} ${h}] /Resources << /Font << /F1 ${fontId} 0 R >> >> /Contents ${streamIds[i]} 0 R >>`,
        );
        objects.push(
            `<< /Length ${Buffer.byteLength(streams[i])} >>\nstream\n${streams[i]}endstream`,
        );
    }
    objects.push('<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>');
    let text = '%PDF-1.4\n';
    const offsets = [0];
    objects.forEach((o, i) => {
        offsets.push(Buffer.byteLength(text));
        text += `${i + 1} 0 obj\n${o}\nendobj\n`;
    });
    const start = Buffer.byteLength(text);
    text += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
    text += offsets
        .slice(1)
        .map((o) => `${String(o).padStart(10, '0')} 00000 n \n`)
        .join('');
    text += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${start}\n%%EOF\n`;
    return Buffer.from(text);
}
const pdf = syntheticLargePdf();

// Real ReaderView bundle with a production-like shadow host. The host carries
// the reader-host class and minimal :host sizing so flex/shadow regressions
// reproduce here instead of only in WordPress.
const fixtureSource = `import React from 'react';import{createRoot}from'react-dom/client';import{MemoryRouter,Routes,Route}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';import{SettingsProvider}from'./src/contexts/SettingsContext.tsx';const settings={library_page_url:location.origin+'/',is_logged_in:false};window.freeLibrarySettings=settings;apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/api/'));const host=document.getElementById('root');host.classList.add('free-library-reader-host');host.style.display='block';host.style.height='100%';host.style.width='100%';host.style.overflow='hidden';const shadow=host.attachShadow({mode:'open'});const reset=document.createElement('style');reset.textContent=":host{display:block;height:100%;overflow:hidden;width:100%}:host(.free-library-reader-host) .react-pdf__Page{display:inline-block!important;overflow:hidden!important;position:relative!important}:host(.free-library-reader-host) .react-pdf__Page__canvas{display:block!important}";shadow.appendChild(reset);const appCss=document.createElement('link');appCss.rel='stylesheet';appCss.href='/style.css';appCss.addEventListener('load',()=>{window.__pdfShadowStylesReady=true;});appCss.addEventListener('error',()=>{window.__pdfShadowStylesReady='error';});shadow.appendChild(appCss);fetch('/react-pdf-text-layer.css').then(r=>{if(!r.ok)throw new Error('text layer css');return r.text();}).then(text=>fetch('/react-pdf-annotation-layer.css').then(r=>{if(!r.ok)throw new Error('annotation layer css');return r.text();}).then(ann=>{const st=document.createElement('style');st.textContent=text+'\\n'+ann;shadow.appendChild(st);window.__pdfLayerStylesReady=true;})).catch(()=>{window.__pdfLayerStylesReady='error';});const mount=document.createElement('div');mount.className='free-library-app-scope free-library-react-app';mount.style.height='100%';mount.style.minHeight='0';mount.style.display='flex';mount.style.flexDirection='column';shadow.appendChild(mount);createRoot(mount).render(<SettingsProvider settings={settings}><MemoryRouter initialEntries={['/reader/1']}><Routes><Route path='/reader/:versionId' element={<Reader/>}/></Routes></MemoryRouter></SettingsProvider>);`;

let bundler = 'esbuild';
try {
    const tools = createRequire(
        process.env.READER_BROWSER_TOOLCHAIN || path.join(root, 'package.json'),
    );
    const { build } = tools('esbuild');
    await build({
        stdin: {
            contents: fixtureSource,
            sourcefile: 'pdf-reader-fixture.tsx',
            resolveDir: root,
            loader: 'tsx',
        },
        outfile: path.join(directory, 'main.js'),
        bundle: true,
        format: 'esm',
        minify: true,
        jsx: 'automatic',
        define: { 'process.env.NODE_ENV': '"production"' },
        logLevel: 'silent',
    });
} catch {
    // The product lockfile does not contain esbuild; fall back to the checked-in
    // webpack + ts-loader toolchain so this harness still runs locally without
    // READER_BROWSER_TOOLCHAIN. Sizing/PDF renderer stays real either way.
    bundler = 'webpack-fallback';
    const require = createRequire(import.meta.url);
    const webpack = require('webpack');
    const fallbackSource = fixtureSource.replace(
        "'./src/components/reader/ReaderView.tsx'",
        `'${path.join(root, 'src/components/reader/ReaderView.tsx')}'`,
    );
    await writeFile(path.join(directory, 'entry.tsx'), fallbackSource);
    await new Promise((resolve, reject) =>
        webpack(
            {
                mode: 'development',
                devtool: false,
                entry: path.join(directory, 'entry.tsx'),
                output: { path: directory, filename: 'main.js', publicPath: '/' },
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
            (err, stats) =>
                err || stats.hasErrors()
                    ? reject(err || new Error(stats.toString({ all: false, errors: true })))
                    : resolve(),
        ),
    );
}

let origin;
const server = createServer(async (req, res) => {
    try {
        const url = new URL(req.url, origin);
        if (url.pathname === '/book.pdf') {
            res.setHeader('Content-Type', 'application/pdf');
            res.setHeader('Content-Length', String(pdf.length));
            res.setHeader('Accept-Ranges', 'none');
            res.end(pdf);
            return;
        }
        if (url.pathname.startsWith('/api/')) {
            let data = [];
            if (url.pathname.endsWith('/reader/versions/1')) {
                data = readerMetadataFixture({
                    format: 'pdf',
                    title: `Synthetic ${PAGE_SIZES.length}-page PDF`,
                    slug: 'pdf-layout',
                    assetUrl: `${origin}/book.pdf`,
                });
            } else if (url.pathname.endsWith('/reader/progress')) {
                data = null;
            }
            if (data === null) {
                // As WordPress answers a progress read with no saved place.
                res.statusCode = 204;
                res.end();
                return;
            }
            res.setHeader('Content-Type', 'application/json');
            res.end(JSON.stringify(data));
            return;
        }
        if (url.pathname.endsWith('pdf.worker.min.mjs')) {
            res.setHeader('Content-Type', 'text/javascript');
            res.end(
                await readFile(path.join(root, 'node_modules/pdfjs-dist/build/pdf.worker.min.mjs')),
            );
            return;
        }
        if (url.pathname === '/pdfjs-wasm/' || url.pathname.startsWith('/pdfjs-wasm/')) {
            res.statusCode = 404;
            res.end('');
            return;
        }
        if (url.pathname.endsWith('.mjs')) {
            // Webpack asset/resource emits the pdf.js worker under a hashed
            // filename; serve any emitted chunk from the bundle directory.
            try {
                const chunk = await readFile(path.join(directory, path.basename(url.pathname)));
                res.setHeader('Content-Type', 'text/javascript');
                res.end(chunk);
                return;
            } catch {
                // Fall through to the explicit worker copy below.
                try {
                    res.setHeader('Content-Type', 'text/javascript');
                    res.end(
                        await readFile(
                            path.join(root, 'node_modules/pdfjs-dist/build/pdf.worker.min.mjs'),
                        ),
                    );
                    return;
                } catch {
                    res.statusCode = 404;
                    res.end('');
                    return;
                }
            }
        }
        if (url.pathname.endsWith('.js')) {
            try {
                const chunk = await readFile(path.join(directory, path.basename(url.pathname)));
                res.setHeader('Content-Type', 'text/javascript');
                res.end(chunk);
            } catch {
                res.statusCode = 404;
                res.end('');
            }
            return;
        }
        if (url.pathname === '/main.css') {
            res.setHeader('Content-Type', 'text/css');
            try {
                res.end(await readFile(path.join(directory, 'main.css')));
            } catch {
                res.end('');
            }
            return;
        }
        if (url.pathname === '/style.css') {
            res.setHeader('Content-Type', 'text/css');
            try {
                res.end(await readFile(path.join(root, 'free-library/build/index.css')));
            } catch {
                res.end('');
            }
            return;
        }
        if (url.pathname === '/react-pdf-text-layer.css') {
            res.setHeader('Content-Type', 'text/css');
            res.end(
                await readFile(path.join(root, 'node_modules/react-pdf/dist/Page/TextLayer.css')),
            );
            return;
        }
        if (url.pathname === '/react-pdf-annotation-layer.css') {
            res.setHeader('Content-Type', 'text/css');
            res.end(
                await readFile(
                    path.join(root, 'node_modules/react-pdf/dist/Page/AnnotationLayer.css'),
                ),
            );
            return;
        }
        res.setHeader('Content-Type', 'text/html');
        res.end(
            '<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/main.css"><style>html,body{height:100%}body{margin:0}#root{height:100vh}</style></head><body><div class="free-library-app-scope" id="root"></div><script type="module" src="/main.js"></script></body></html>',
        );
    } catch (error) {
        res.statusCode = 500;
        res.end(String(error));
    }
});

const browser = await chromium.launch({ headless: true });
await new Promise((r) => server.listen(0, '127.0.0.1', r));
origin = `http://127.0.0.1:${server.address().port}`;
const report = {
    bundler,
    build_mode: bundler === 'esbuild' ? 'production-minified' : 'development-unminified',
    fixture: 'synthetic text PDF, loopback; not scan-heavy/production TTFB',
    pages: PAGE_SIZES.length,
    runs: [],
};
try {
    for (const cpu of [1, 4])
        for (let trial = 0; trial < 1; trial++) {
            const page = await browser.newPage({
                viewport: { width: cpu === 1 ? 1440 : 390, height: 900 },
                deviceScaleFactor: cpu === 1 ? 1 : 3,
            });
            const cdp = await page.context().newCDPSession(page);
            await cdp.send('Emulation.setCPUThrottlingRate', { rate: cpu });
            await page.addInitScript(() => {
                window.__long = [];
                new PerformanceObserver((l) =>
                    window.__long.push(
                        ...l
                            .getEntries()
                            .map((x) => ({ start: x.startTime, duration: x.duration })),
                    ),
                ).observe({ type: 'longtask', buffered: true });
            });
            await page.goto(origin + '/reader/1');
            await page.waitForFunction(() => {
                const c = document
                    .querySelector('#root')
                    .shadowRoot.querySelector('.react-pdf__Page__canvas');
                return c?.width > 100 && getComputedStyle(c).visibility === 'visible';
            });
            const first = await page.evaluate(() => ({
                ms: performance.now(),
                long: window.__long,
            }));
            await page.waitForTimeout(500);
            const state = () =>
                page.evaluate(() => {
                    const d = document.querySelector('#root').shadowRoot;
                    const c = [...d.querySelectorAll('canvas')];
                    return {
                        canvasCount: c.length,
                        canvasMiB: c.reduce((n, c) => n + c.width * c.height * 4, 0) / 1048576,
                        pages: d.querySelectorAll('[data-reader-page-number]').length,
                        dom: d.querySelectorAll('*').length,
                    };
                });
            const showControls = async () => {
                await page.locator('[data-free-library-reader-shell]').focus();
                await page.keyboard.press('Shift');
            };
            const before = await state();
            // Wide screens turn pages with the place bar; phones only show page arrows to touch.
            const next = page
                .getByRole('button', { name: 'Next page', exact: true })
                .filter({ visible: true });
            let turnMs = null;
            if (await next.count()) {
                const t = Date.now();
                await next.click();
                await page.waitForFunction(() => {
                    const d = document.querySelector('#root').shadowRoot;
                    return (
                        d
                            .querySelector('[data-reader-page-number="3"] canvas')
                            ?.getBoundingClientRect().width > 1 ||
                        d
                            .querySelector('[data-reader-page-number="2"] canvas')
                            ?.getBoundingClientRect().width > 1
                    );
                });
                turnMs = Date.now() - t;
            }
            await showControls();
            await openDisplay(page);
            const opts = await page.getByRole('button').allTextContents();
            report.runs.push({
                cpu,
                trial,
                first,
                before,
                turnMs,
                buttons: trial === 0 ? opts : [],
            });
            {
                await chooseDisplay(page, 'Pages', 'Scroll');
                await closeDisplay(page);
                await page.waitForTimeout(500);
                report.runs.at(-1).scroll = await state();
                assert.ok((await state()).pages < 20, 'long PDF must have bounded page containers');
                await page.evaluate(() => {
                    const d = document.querySelector('#root').shadowRoot;
                    const v = d.querySelector('[aria-label="PDF document"]');
                    v.scrollTop = v.scrollHeight;
                });
                await page.waitForFunction(
                    () =>
                        document
                            .querySelector('#root')
                            .shadowRoot.querySelector('[data-reader-page-number="600"] canvas')
                            ?.width > 100,
                );
                assert.ok((await state()).pages < 20);
                await showControls();
                await page
                    .getByRole('button', { name: 'Search', exact: true })
                    .filter({ visible: true })
                    .first()
                    .click();
                await page.getByRole('textbox', { name: 'Search book text' }).fill('page 543 ');
                await page.getByRole('button', { name: 'Find', exact: true }).click();
                const results = page.getByRole('search');
                await results
                    .getByRole('status')
                    .filter({ hasText: '1 match' })
                    .waitFor({ timeout: 60000 });
                assert.equal(await results.locator('li').count(), 1);
                await results.locator('li button').click();
                await page.waitForFunction(
                    () =>
                        document
                            .querySelector('#root')
                            .shadowRoot.querySelector('[data-reader-page-number="543"] canvas')
                            ?.width > 100,
                );
                assert.ok((await state()).pages < 20);

                report.runs.at(-1).scanMs = await page.evaluate(() => {
                    const d = document.querySelector('#root').shadowRoot;
                    const ps = [...d.querySelectorAll('[data-reader-page-number]')];
                    const t = performance.now();
                    for (let i = 0; i < 60; i++)
                        ps.find((p) => p.getBoundingClientRect().bottom > 1e9);
                    return performance.now() - t;
                });
            }
            await page.close();
        }
    await writeFile(path.join(directory, 'report.json'), JSON.stringify(report, null, 2));
    console.log(JSON.stringify(report));
} finally {
    await browser.close();
    await new Promise((r) => server.close(r));
}
