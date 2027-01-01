// Real-browser PDF reader sizing + controls regression (tests only).
// Loopback only: synthetic mixed-size PDF, REAL ReaderView bundle, REAL PDF.js/react-pdf.
// No production code changes, no credentials, no provider writes, no browser auth state.
//
// Durable contract under test:
// - ReaderPdfFitMode 'height' / 'page' (contain, the default) / 'width'
//   (the default on a narrow portrait view).
// - The Display dialog holds the PDF's pages (one/two/scroll), fit (page/width/height)
//   and contrast choices; zoom sits in the place bar's stepper.
// Geometry is only valid with the production stylesheet active inside the
// shadow host, so the harness gates on that before measuring anything.
import assert from 'node:assert/strict';
import { readerMetadataFixture } from './fixtures/reader/records.mjs';
import { checkReaderControls } from './reader-controls-browser-checks.mjs';
import {
    chooseDisplay,
    closeDisplay,
    openDisplay,
    setFullscreenViaMore,
} from './reader-display-browser-checks.mjs';
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { chromium } from '@playwright/test';

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const directory = path.join(root, '.cache/pdf-reader-layout-browser');
await mkdir(directory, { recursive: true, mode: 0o700 });

// Synthetic 5-page PDF with deliberately different physical page sizes.
// Page 1 portrait 600x900, page 2 portrait 400x600 (same aspect, smaller),
// page 3 landscape 900x600, page 4 tall 500x1000, page 5 odd 560x760.
// The trailing odd page exercises a lone page in spread mode. No copyright data.
const PAGE_SIZES = [
    [600, 900],
    [400, 600],
    [900, 600],
    [500, 1000],
    [560, 760],
];

function syntheticMixedSizePdf() {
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
const pdf = syntheticMixedSizePdf();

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
    const fallbackSource = fixtureSource
        .replace(
            "'./src/components/reader/ReaderView.tsx'",
            `'${path.join(root, 'src/components/reader/ReaderView.tsx')}'`,
        )
        .replace(
            "'./src/contexts/SettingsContext.tsx'",
            `'${path.join(root, 'src/contexts/SettingsContext.tsx')}'`,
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
                    title: 'Synthetic mixed-size PDF',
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

const failures = [];
const passes = [];
const notes = [];
const check = async (name, fn) => {
    try {
        const detail = await fn();
        passes.push({ name, detail: detail ?? null });
        console.log(`ok - ${name}`);
    } catch (error) {
        failures.push({ name, error: String(error?.message || error).slice(0, 2000) });
        console.log(`not ok - ${name}: ${String(error?.message || error).slice(0, 400)}`);
    }
};

let browser;
const errors = [];
try {
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    browser = await chromium.launch({ headless: true });
    const page = await browser.newPage({
        viewport: { width: 1280, height: 800 },
        reducedMotion: 'reduce',
    });
    page.setDefaultTimeout(15000);
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(`${origin}/reader/1`);

    // All geometry runs inside the page so open-shadow traversal stays exact.
    // No sizing stub: real canvas bounding boxes from the real PDF renderer.
    const state = () =>
        page.evaluate(() => {
            const host = document.getElementById('root');
            const shadow = host?.shadowRoot;
            const doc = shadow || document;
            const viewport = doc.querySelector('[aria-label="PDF document"]');
            const vRect = viewport?.getBoundingClientRect().toJSON() || null;
            const canvases = [...doc.querySelectorAll('.react-pdf__Page__canvas')].map((c) => {
                const r = c.getBoundingClientRect().toJSON();
                const pageEl = c.closest('[data-reader-page-number]');
                return {
                    page: Number(pageEl?.getAttribute('data-reader-page-number') || 0),
                    x: r.x,
                    y: r.y,
                    width: r.width,
                    height: r.height,
                    canvasWidth: c.width,
                    canvasHeight: c.height,
                };
            });
            const visible = canvases.filter(
                (c) =>
                    c.page >= 1 &&
                    vRect &&
                    c.width > 2 &&
                    c.height > 2 &&
                    c.x < vRect.x + vRect.width - 1 &&
                    c.x + c.width > vRect.x + 1 &&
                    c.y < vRect.y + vRect.height &&
                    c.y + c.height > vRect.y,
            );
            const tallest = visible.reduce((m, c) => Math.max(m, c.height), 0);
            const label = doc.querySelector('[role="toolbar"]')?.textContent || '';
            const progressMatch =
                label.match(/(\d+)\s*%/) || (doc.body || doc).textContent.match(/(\d+)\s*%/);
            return {
                viewport: vRect
                    ? { x: vRect.x, y: vRect.y, width: vRect.width, height: vRect.height }
                    : null,
                canvases,
                visible,
                tallest,
                // The place line reads "chapter · page 4 of 5"; keep the old "4 / 5" shape.
                pageLabel: (() => {
                    const text =
                        doc.querySelector('[role="toolbar"] p, nav[aria-label="Reader controls"] p')
                            ?.textContent || '';
                    const found = text.match(/pages? (\d+)(?:–(\d+))? of 5/i);
                    return found ? `${found[1]}${found[2] ? '-' + found[2] : ''} / 5` : null;
                })(),
                progress: progressMatch ? Number(progressMatch[1]) : null,
                hasShadowHost: Boolean(shadow),
                fullscreenElement: Boolean(document.fullscreenElement),
                visualScale: window.visualViewport ? window.visualViewport.scale : 1,
            };
        });
    const menuLabels = () =>
        page.evaluate(() => {
            const host = document.getElementById('root');
            const doc = host?.shadowRoot || document;
            return [...doc.querySelectorAll('summary[aria-label],button[aria-label]')]
                .map((e) => e.getAttribute('aria-label'))
                .filter(Boolean);
        });
    // Zoom lives in the place bar's Zoom stepper on wider screens.
    const zoomControls = () =>
        page
            .getByRole('toolbar', { name: 'PDF reader controls', exact: true })
            .getByRole('group', { name: 'Zoom', exact: true });
    const zoomPercent = async () => {
        const text = await zoomControls().locator('output').textContent();
        const match = (text || '').match(/(\d+)\s*%/);
        return match ? Number(match[1]) : null;
    };
    // Display and More are dialogs; close whichever is open.
    const closeAllMenus = async () => {
        for (const name of ['Display', 'More']) {
            const open = page.getByRole('dialog', { name, exact: true });
            if (await open.isVisible()) {
                await page.keyboard.press('Escape');
                await open.waitFor({ state: 'detached' });
            }
        }
    };
    // Phone-width immersive mode hides the controls a few seconds after the
    // last interaction; a key press on the shell shows them before a menu opens.
    const showControls = async () => {
        await page.locator('[data-free-library-reader-shell]').focus();
        await page.keyboard.press('Shift');
        await page.waitForTimeout(100);
    };
    const fitChoices = { 'Fit page': 'Page', 'Fit width': 'Width', 'Fit height': 'Height' };
    const viewChoices = {
        'Single page': 'One page',
        'Two-page spread': 'Two pages',
        'Continuous scroll': 'Scroll',
    };
    const setFit = async (label) => {
        await showControls();
        await chooseDisplay(page, 'Fit', fitChoices[label]);
        await page.waitForTimeout(450);
        await closeAllMenus();
        await page.waitForTimeout(200);
    };
    const setView = async (label) => {
        await showControls();
        await chooseDisplay(page, 'Pages', viewChoices[label]);
        await page.waitForTimeout(500);
        await closeAllMenus();
        await page.waitForTimeout(150);
    };
    const gotoPdfPage = async (n) => {
        // Real toolbar pagination: step Previous/Next toward page n.
        for (let i = 0; i < 10; i += 1) {
            const s = await state();
            const first = s.visible[0]?.page || 0;
            if (first === n) return s;
            const dir = first === 0 || first < n ? 'Next page' : 'Previous page';
            await page.evaluate((label) => {
                const host = document.getElementById('root');
                const doc = host?.shadowRoot || document;
                const btn = [...doc.querySelectorAll('button')].find(
                    (b) => (b.getAttribute('aria-label') || '') === label,
                );
                btn?.click();
            }, dir);
            await page.waitForTimeout(450);
        }
        return state();
    };
    const waitState = async (pred, timeout = 6000) => {
        const start = Date.now();
        let s = await state();
        while (!pred(s) && Date.now() - start < timeout) {
            await page.waitForTimeout(150);
            s = await state();
        }
        return s;
    };

    await page.waitForFunction(
        () => {
            const host = document.getElementById('root');
            const doc = host?.shadowRoot || document;
            return doc.querySelectorAll('.react-pdf__Page__canvas').length > 0;
        },
        null,
        { timeout: 30000 },
    );
    // Fail fast on harness setup: the production Tailwind stylesheet must be
    // active INSIDE the shadow root (a light-document link is not enough), and
    // the react-pdf layer CSS must be injected there too. Without them every
    // geometry assertion below is invalid.
    await page.waitForFunction(
        () => window.__pdfShadowStylesReady === true || window.__pdfShadowStylesReady === 'error',
        null,
        { timeout: 15000 },
    );
    await page.waitForFunction(
        () => window.__pdfLayerStylesReady === true || window.__pdfLayerStylesReady === 'error',
        null,
        { timeout: 15000 },
    );
    const styleGate = await page.evaluate(() => {
        const host = document.getElementById('root');
        const shadow = host?.shadowRoot;
        const probe = (shadow || document).ownerDocument.createElement('div');
        probe.className = 'flex absolute inset-0 overflow-auto';
        probe.style.visibility = 'hidden';
        (shadow || document.body).appendChild(probe);
        const cs = probe.ownerDocument.defaultView.getComputedStyle(probe);
        const result = {
            shadowStyles: window.__pdfShadowStylesReady,
            layerStyles: window.__pdfLayerStylesReady,
            tailwindFlex: cs.display,
            tailwindAbsolute: cs.position,
            tailwindOverflow: cs.overflow,
        };
        probe.remove();
        return result;
    });
    notes.push({ styleGate });
    assert.equal(
        styleGate.shadowStyles,
        true,
        `app CSS link inside shadow root must load (got ${styleGate.shadowStyles}); rebuild free-library/build/index.css if the route serves it empty`,
    );
    assert.equal(
        styleGate.layerStyles,
        true,
        'react-pdf layer CSS must inject into the shadow root',
    );
    assert.equal(
        styleGate.tailwindFlex,
        'flex',
        `Tailwind utilities must apply inside shadow (display is ${styleGate.tailwindFlex}); geometry without them is invalid`,
    );
    assert.equal(
        styleGate.tailwindAbsolute,
        'absolute',
        `Tailwind positioning must apply inside shadow (position is ${styleGate.tailwindAbsolute})`,
    );
    await page.waitForTimeout(1200);
    // Deterministic start: localStorage may persist a previous view mode, so
    // pin Single page before the sizing checks.
    await setView('Single page');
    // Fail-fast invalid geometry: with layout CSS confirmed above, the PDF
    // viewport must be a bounded shell (not content-sized). Stop here before
    // any interaction that could rasterize gigantic pages on a broken shell.
    const geometryGate = await page.evaluate(() => ({
        innerHeight: window.innerHeight,
        viewportH:
            document
                .getElementById('root')
                ?.shadowRoot?.querySelector('[aria-label="PDF document"]')
                ?.getBoundingClientRect().height || 0,
    }));
    notes.push({ geometryGate });
    assert.ok(
        geometryGate.viewportH > 200,
        `PDF viewport height must exceed 200px (got ${geometryGate.viewportH}); harness shell is broken`,
    );
    assert.ok(
        geometryGate.viewportH <= geometryGate.innerHeight + 2,
        `PDF viewport height ${geometryGate.viewportH} must not exceed window ${geometryGate.innerHeight}; content is leaking into the shell`,
    );
    const loaded = await state();
    notes.push({ bundler, loadedCanvases: loaded.canvases.length, labels: await menuLabels() });

    await check('renders inside production-like shadow host with real PDF canvases', async () => {
        assert.ok(
            loaded.hasShadowHost,
            'Reader must mount inside an open shadow root like production',
        );
        assert.ok(loaded.canvases.length >= 1, 'real PDF.js canvases must render (no stub)');
        assert.ok(
            loaded.viewport && loaded.viewport.height > 300,
            'PDF viewport must have real height',
        );
        // Real raster output, not a placeholder: every mounted canvas on a real
        // page wrapper needs a non-trivial backing store and CSS box. Hidden
        // preload neighbours render with no page number and display:none, so
        // they must contribute zero area rather than leaking layout.
        for (const c of loaded.canvases) {
            if (c.page === 0) {
                assert.ok(
                    c.width === 0 && c.height === 0,
                    `hidden preload canvas must not leak layout (got ${c.width}x${c.height})`,
                );
                continue;
            }
            assert.ok(
                c.canvasWidth > 100 && c.canvasHeight > 100,
                `page ${c.page} canvas backing store must be real (got ${c.canvasWidth}x${c.canvasHeight})`,
            );
            assert.ok(
                c.width > 50 && c.height > 50,
                `page ${c.page} canvas CSS box must be real (got ${c.width}x${c.height})`,
            );
            assert.ok(
                c.page >= 1 && c.page <= 5,
                `canvas must sit on a real page wrapper (got ${c.page})`,
            );
        }
        return { canvases: loaded.canvases.length, viewport: loaded.viewport };
    });

    await check(
        'Display dialog offers PDF pages, fit and contrast; place bar offers zoom',
        async () => {
            const dialog = await openDisplay(page);
            const groups = {};
            for (const [group, options] of Object.entries({
                Pages: ['One page', 'Two pages', 'Scroll'],
                Fit: ['Page', 'Width', 'Height'],
            })) {
                for (const option of options)
                    assert.equal(
                        await dialog
                            .getByRole('group', { name: group, exact: true })
                            .getByRole('button', { name: option, exact: true })
                            .count(),
                        1,
                        `${group} offers ${option}`,
                    );
                groups[group] = options;
            }
            assert.equal(await dialog.getByRole('checkbox', { name: 'High contrast' }).count(), 1);
            assert.equal(
                await dialog.getByRole('group', { name: 'Zoom', exact: true }).count(),
                0,
                'Zoom moved out of the Display dialog to the place bar',
            );
            await closeDisplay(page);
            const zoom = zoomControls();
            for (const option of ['Zoom out', 'Zoom in'])
                assert.equal(
                    await zoom.getByRole('button', { name: option, exact: true }).count(),
                    1,
                    `place bar offers ${option}`,
                );
            assert.equal(await zoom.locator('output').count(), 1, 'place bar reads out zoom');
            return { groups };
        },
    );

    await check('page fit is the default on a wide view', async () => {
        const dialog = await openDisplay(page);
        const fit = dialog.getByRole('group', { name: 'Fit', exact: true });
        assert.equal(await fit.getByRole('button', { name: 'Height', exact: true }).count(), 1);
        const pressed = await fit
            .getByRole('button', { name: 'Page', exact: true })
            .getAttribute('aria-pressed');
        await closeDisplay(page);
        assert.equal(pressed, 'true', 'page fit must be pressed by default');
        return { pressed };
    });

    await check('default tallest visible page fits viewport height (single)', async () => {
        const s = await state();
        assert.ok(s.visible.length >= 1, 'at least one canvas must be visible');
        assert.ok(
            s.tallest <= s.viewport.height + 6,
            `tallest ${s.tallest.toFixed(1)}px must fit viewport height ${s.viewport.height.toFixed(1)}px`,
        );
        return { tallest: s.tallest, viewportHeight: s.viewport.height };
    });

    await check('viewport does not grow with the page (tall page keeps shell stable)', async () => {
        const before = (await state()).viewport;
        await gotoPdfPage(4);
        await page.waitForTimeout(400);
        const after = (await state()).viewport;
        assert.ok(
            Math.abs(after.height - before.height) <= 4,
            `viewport height moved ${before.height} -> ${after.height}`,
        );
        assert.ok(
            Math.abs(after.width - before.width) <= 4,
            `viewport width moved ${before.width} -> ${after.width}`,
        );
        const tall = await state();
        assert.ok(
            tall.tallest <= tall.viewport.height + 8,
            `tall 500x1000 page must still fit height, got ${tall.tallest}`,
        );
        await gotoPdfPage(1);
        return { before, after };
    });

    await check('spread uses equal scale for mixed sizes, not equal widths', async () => {
        // Book pairing: page 1 alone, then 2-3 and 4-5. Pages 4 (500x1000)
        // and 5 (560x760) differ in size and fit side by side at 1280x800.
        await setView('Two-page spread');
        await gotoPdfPage(1);
        await page.waitForTimeout(400);
        const cover = await state();
        assert.deepEqual(
            cover.visible.map((c) => c.page),
            [1],
            'page 1 stands alone in a spread',
        );
        await gotoPdfPage(4);
        await page.waitForTimeout(400);
        const s = await state();
        assert.deepEqual(
            s.visible.map((c) => c.page),
            [4, 5],
            `spread of pages 4-5 must show 2 canvases, saw ${JSON.stringify(s.visible.map((c) => c.page))}`,
        );
        const [a, b] = s.visible;
        assert.ok(
            Math.abs(a.width - b.width) > 5,
            `mixed 500-wide vs 560-wide pages must not render equal widths (${a.width} vs ${b.width})`,
        );
        const scaleA = a.width / 500;
        const scaleB = b.width / 560;
        assert.ok(
            Math.abs(scaleA - scaleB) / Math.max(scaleA, scaleB) < 0.08,
            `spread scale must match (${scaleA} vs ${scaleB})`,
        );
        assert.ok(
            s.tallest <= s.viewport.height + 8,
            'tallest spread page must fit viewport height',
        );
        // A fitted spread does not scroll, so the wheel turns it as in single view.
        const box = await page.getByRole('region', { name: 'PDF document' }).boundingBox();
        await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
        for (let i = 0; i < 6; i++) await page.mouse.wheel(0, -100);
        await page.waitForTimeout(400);
        const back = await state();
        assert.ok(
            back.visible[0].page < 4,
            `the wheel turns a fitted spread back, saw ${JSON.stringify(back.visible.map((c) => c.page))}`,
        );
        await gotoPdfPage(4);
        return { a, b, scaleA, scaleB, wheelBack: back.visible.map((c) => c.page) };
    });

    await check('fit height vs width visibly differ, oversize stays scrollable', async () => {
        // Landscape page 3 (900x600) at a narrow viewport makes width the
        // binding constraint, so height-fit (uncapped) and width-fit must
        // visibly differ. Fit page must contain within both dimensions.
        await setView('Single page');
        await gotoPdfPage(3);
        await page.setViewportSize({ width: 900, height: 800 });
        await page.waitForTimeout(600);
        await setFit('Fit width');
        const wide = (await state()).visible[0];
        await setFit('Fit height');
        const high = (await state()).visible[0];
        assert.ok(wide && high, 'both fit modes must render a visible canvas');
        assert.ok(
            Math.abs(wide.width - high.width) > 10,
            `fit width (${wide.width}) and fit height (${high.width}) must visibly differ`,
        );
        const scroll = await page.evaluate(() => {
            const host = document.getElementById('root');
            const doc = host?.shadowRoot || document;
            const viewport = doc.querySelector('[aria-label="PDF document"]');
            return {
                scrollWidth: viewport.scrollWidth,
                clientWidth: viewport.clientWidth,
                scrollLeft: viewport.scrollLeft,
            };
        });
        assert.ok(
            scroll.scrollWidth >= high.width - 1,
            'oversize height-fit row must be scrollable, not clipped',
        );
        assert.equal(
            scroll.scrollLeft,
            0,
            'oversize row must keep its left edge accessible (no centered cutoff)',
        );
        await setFit('Fit page');
        const contained = await state();
        assert.ok(
            contained.visible[0].width <= contained.viewport.width + 2,
            'fit page must fit the viewport width',
        );
        assert.ok(
            contained.tallest <= contained.viewport.height + 8,
            'fit page must fit the viewport height',
        );
        await setFit('Fit height');
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.waitForTimeout(600);
        return {
            wide: wide.width,
            high: high.width,
            contained: contained.visible[0].width,
            scroll,
        };
    });

    await check('fit page vs width explicitly differ on portrait', async () => {
        await setView('Single page');
        await gotoPdfPage(1);
        await setFit('Fit width');
        const wide = (await state()).visible[0];
        await setFit('Fit page');
        const contained = await state();
        assert.ok(wide && contained.visible[0], 'both fit modes must render a visible canvas');
        assert.ok(
            Math.abs(wide.width - contained.visible[0].width) > 10,
            `fit width (${wide.width}) and fit page (${contained.visible[0].width}) must visibly differ on portrait`,
        );
        assert.ok(
            contained.visible[0].width <= contained.viewport.width + 2,
            'fit page must fit the viewport width',
        );
        assert.ok(
            contained.tallest <= contained.viewport.height + 8,
            'fit page must fit the viewport height',
        );
        await setFit('Fit height');
        return { wide: wide.width, contained: contained.visible[0].width };
    });

    await check('scroll fits every row independently, later tall page included', async () => {
        await setView('Continuous scroll');
        await page.waitForTimeout(800);
        const rows = () =>
            page.evaluate(() => {
                const host = document.getElementById('root');
                const doc = host?.shadowRoot || document;
                const viewport = doc.querySelector('[aria-label="PDF document"]');
                const vRect = viewport.getBoundingClientRect();
                return [...doc.querySelectorAll('.react-pdf__Page__canvas')].map((c) => {
                    const r = c.getBoundingClientRect();
                    const pageEl = c.closest('[data-reader-page-number]');
                    return {
                        page: Number(pageEl?.getAttribute('data-reader-page-number') || 0),
                        width: r.width,
                        height: r.height,
                        top: r.top - vRect.top,
                        viewportH: vRect.height,
                    };
                });
            });
        // Scroll the later tall page (500x1000) into view: per-row fit height
        // must keep it inside the viewport height without rescaling earlier rows.
        const before = await rows();
        const row1Before = before.find((r) => r.page === 1);
        assert.ok(row1Before, 'scroll must mount the first row');
        assert.ok(
            row1Before.height <= row1Before.viewportH + 12,
            `first row must fit viewport height (got ${row1Before.height} vs ${row1Before.viewportH})`,
        );
        await page.evaluate(() => {
            const host = document.getElementById('root');
            const doc = host?.shadowRoot || document;
            doc.querySelector('[data-reader-page-number="4"]')?.scrollIntoView({ block: 'start' });
        });
        await page.waitForTimeout(800);
        const after = await rows();
        const tall = after.find((r) => r.page === 4);
        assert.ok(tall, 'scroll must render the tall page 4 row');
        assert.ok(
            tall.height <= tall.viewportH + 12,
            `tall row must fit viewport height (got ${tall.height} vs ${tall.viewportH})`,
        );
        // Passive active-page movement must not rescale other rows: every row
        // mounted in both snapshots keeps its width (no scroll jumps).
        const common = before.filter((b) => after.some((r) => r.page === b.page));
        assert.ok(
            common.length >= 1,
            'at least one row must stay mounted across the scroll for the stability comparison',
        );
        for (const b of common) {
            const a = after.find((r) => r.page === b.page);
            assert.ok(
                Math.abs(a.width - b.width) <= 2,
                `row ${b.page} rescaled on passive active-page change (${b.width} -> ${a.width})`,
            );
        }
        return { tall, common: common.map((b) => b.page) };
    });

    await check('viewport resize in continuous scroll retains the current page', async () => {
        await setView('Continuous scroll');
        // Bring page 4 into view even if its row is not mounted yet.
        await page.evaluate(() => {
            const host = document.getElementById('root');
            const doc = host?.shadowRoot || document;
            const viewport = doc.querySelector('[aria-label="PDF document"]');
            for (let i = 0; i < 12 && !doc.querySelector('[data-reader-page-number="4"]'); i += 1) {
                viewport.scrollTop += viewport.clientHeight;
            }
            doc.querySelector('[data-reader-page-number="4"]')?.scrollIntoView({ block: 'center' });
        });
        const settled = await waitState((s) => (s.pageLabel || '').startsWith('4 '));
        assert.ok(
            (settled.pageLabel || '').startsWith('4 '),
            `active page must become 4 before resizing (saw ${settled.pageLabel})`,
        );
        await page.setViewportSize({ width: 900, height: 800 });
        await page.waitForTimeout(700);
        const after = await state();
        assert.ok(
            (after.pageLabel || '').startsWith('4 '),
            `resize must retain page 4 (saw ${after.pageLabel})`,
        );
        await page.setViewportSize({ width: 1280, height: 800 });
        await page.waitForTimeout(600);
        return { before: settled.pageLabel, after: after.pageLabel };
    });

    await check('fitting resets zoom to 1 (100 percent)', async () => {
        await setView('Single page');
        await zoomControls().getByRole('button', { name: 'Zoom in', exact: true }).click();
        await page.waitForTimeout(400);
        const zoomed = await zoomPercent();
        assert.ok(zoomed !== null && zoomed > 100, `zoom in must exceed 100%, saw ${zoomed}`);
        await setFit('Fit width');
        const reset = await zoomPercent();
        assert.equal(reset, 100, `selecting a fit mode must reset zoom to 100%, saw ${reset}`);
        return { zoomed, reset };
    });

    await check('toolbar view switch preserves page progress', async () => {
        // Page 5 pairs with page 4, a pair that fits side by side at 1280x800;
        // pages 2-3 (portrait beside landscape) do not, so no spread is offered there.
        await gotoPdfPage(5);
        const before = await state();
        await setView('Two-page spread');
        await page.waitForTimeout(300);
        const mid = await state();
        await setView('Single page');
        await page.waitForTimeout(300);
        const after = await state();
        assert.deepEqual(
            mid.visible.map((c) => c.page),
            [4, 5],
            'page 5 shows in the 4-5 spread',
        );
        const stillThere =
            after.visible.some((c) => c.page === 5) ||
            (after.pageLabel && after.pageLabel.includes('5'));
        assert.ok(
            stillThere,
            `page 5 must survive view switches, saw ${JSON.stringify(after.visible.map((c) => c.page))} label ${after.pageLabel}`,
        );
        if (before.progress !== null && after.progress !== null) {
            assert.ok(
                Math.abs(before.progress - after.progress) <= 20,
                `progress drifted ${before.progress}% -> ${after.progress}%`,
            );
        }
        return {
            beforePage: before.visible.map((c) => c.page),
            afterPage: after.visible.map((c) => c.page),
            mid: mid.visible.map((c) => c.page),
        };
    });

    await check('PDF centre/spine controls preserve hidden chrome during navigation', async () => {
        await setView('Single page');
        await setFit('Fit page');
        await gotoPdfPage(1);
        await checkReaderControls(
            page,
            page.getByRole('region', { name: 'PDF document' }),
            async () => (await state()).visible[0].page,
        );
    });

    await check('fullscreen enter/exit is real requestFullscreen with remeasure', async () => {
        await showControls();
        await setFullscreenViaMore(page, true);
        // Fullscreen remeasure is async (fullscreenchange -> observer -> React
        // state -> re-render): poll for the settled fit instead of one snapshot.
        await page.waitForFunction(
            () => {
                const host = document.getElementById('root');
                const doc = host?.shadowRoot || document;
                if (!document.fullscreenElement) return false;
                const viewport = doc.querySelector('[aria-label="PDF document"]');
                const vRect = viewport?.getBoundingClientRect();
                if (!vRect) return false;
                return [...doc.querySelectorAll('.react-pdf__Page__canvas')].every((c) => {
                    const r = c.getBoundingClientRect();
                    const inView =
                        r.width > 2 &&
                        r.height > 2 &&
                        r.y < vRect.y + vRect.height &&
                        r.y + r.height > vRect.y;
                    return !inView || r.height <= vRect.height + 8;
                });
            },
            null,
            { timeout: 8000 },
        );
        const s = await state();
        if (!s.fullscreenElement) {
            notes.push({ fullscreen: 'headless denied requestFullscreen; remeasure skipped' });
            assert.ok(true, 'skip');
            return { skipped: true };
        }
        await page.evaluate(() => document.exitFullscreen?.().catch(() => undefined));
        await page.waitForTimeout(600);
        const exited = await state();
        assert.equal(exited.fullscreenElement, false, 'exitFullscreen must leave fullscreen');
        assert.ok(
            exited.tallest <= exited.viewport.height + 8,
            'remeasure after exit must still fit height',
        );
        return { fullscreenViewport: s.viewport, exitedViewport: exited.viewport };
    });

    await check('Ctrl/Cmd +/-/0 zooms the PDF, not the visual viewport', async () => {
        await page.evaluate(() => {
            const host = document.getElementById('root');
            const doc = host?.shadowRoot || document;
            doc.querySelector('[aria-label="PDF document"]')?.focus?.();
        });
        const before = await state();
        const beforeW = before.visible[0]?.width || 0;
        await page.keyboard.press('Control+Equal');
        await page.waitForTimeout(450);
        const zoomed = await state();
        assert.ok(
            (zoomed.visible[0]?.width || 0) > beforeW + 3,
            `Ctrl+= must grow the PDF canvas (${beforeW} -> ${zoomed.visible[0]?.width})`,
        );
        assert.equal(
            zoomed.visualScale,
            1,
            'browser visualViewport.scale must stay 1 (PDF zoom, not page zoom)',
        );
        await page.keyboard.press('Control+Minus');
        await page.waitForTimeout(450);
        const zoomedOut = await state();
        assert.ok(
            Math.abs((zoomedOut.visible[0]?.width || 0) - beforeW) <= 8,
            `Ctrl+- must shrink back toward 100% (${zoomed.visible[0]?.width} -> ${zoomedOut.visible[0]?.width})`,
        );
        await page.keyboard.press('Control+Digit0');
        await page.waitForTimeout(450);
        const reset = await state();
        assert.ok(
            Math.abs((reset.visible[0]?.width || 0) - beforeW) <= 6,
            'Ctrl+0 must reset PDF zoom',
        );
        return { beforeW, zoomedW: zoomed.visible[0]?.width, resetW: reset.visible[0]?.width };
    });

    await check('Escape and outside click dismiss the Display dialog', async () => {
        const openCount = () => page.locator('[data-reader-overlay-panel]').count();
        await showControls();
        await openDisplay(page);
        assert.equal(await openCount(), 1, 'opening Display must show its dialog');
        // Outside pointerdown (capture, path-aware) must close it.
        await page.mouse.click(640, 780);
        await page.waitForTimeout(250);
        const afterOutside = await openCount();
        assert.equal(afterOutside, 0, 'outside click must close the Display dialog');
        // Reopen, then Escape must close it too.
        await showControls();
        await openDisplay(page);
        assert.equal(await openCount(), 1, 'reopening Display must show its dialog');
        await page.keyboard.press('Escape');
        await page.waitForTimeout(250);
        const afterEscape = await openCount();
        assert.equal(afterEscape, 0, 'Escape must close the Display dialog');
        return { afterOutside, afterEscape };
    });

    await check(
        'real click opens the Display dialog inside the viewport (desktop + mobile390)',
        async () => {
            const perWidth = [];
            try {
                for (const width of [1280, 390]) {
                    await page.setViewportSize({ width, height: 800 });
                    await page.waitForTimeout(500);
                    await closeAllMenus();
                    await showControls();
                    // Trusted click on the real Display button (header, or the phone's bar).
                    const dialog = await openDisplay(page);
                    // The panel is positioned after layout settles: await two frames,
                    // then poll until its box is stable.
                    await page.evaluate(
                        () =>
                            new Promise((resolve) =>
                                requestAnimationFrame(() => requestAnimationFrame(resolve)),
                            ),
                    );
                    let bounds = await dialog.boundingBox();
                    for (let i = 0; i < 14; i += 1) {
                        await page.waitForTimeout(150);
                        const next = await dialog.boundingBox();
                        const settled =
                            Math.abs(next.x - bounds.x) < 0.5 &&
                            Math.abs(next.width - bounds.width) < 0.5;
                        bounds = next;
                        if (settled) break;
                    }
                    assert.ok(
                        bounds.x >= -1 && bounds.x + bounds.width <= width + 1,
                        `Display must stay horizontally inside the viewport at ${width}px (got x=${bounds.x} w=${bounds.width})`,
                    );
                    assert.ok(
                        bounds.y >= -1 && bounds.y + bounds.height <= 800 + 1,
                        `Display must stay vertically inside the viewport at ${width}px`,
                    );
                    await page.keyboard.press('Escape');
                    await page.waitForTimeout(250);
                    perWidth.push({ width, bounds });
                }
            } finally {
                await closeAllMenus().catch(() => {});
                await page.setViewportSize({ width: 1280, height: 800 });
                await page.waitForTimeout(500);
            }
            return { perWidth };
        },
    );

    await check('real text selection dismisses on outside canvas click', async () => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await closeAllMenus();
        await setView('Single page');
        await gotoPdfPage(1);
        const target = await page.evaluate(() => {
            const doc = document.getElementById('root')?.shadowRoot || document;
            const spans = [
                ...doc.querySelectorAll(
                    '[data-reader-page-number="1"] .react-pdf__Page__textContent span',
                ),
            ]
                .map((s) => ({
                    text: s.textContent || '',
                    rect: s.getBoundingClientRect().toJSON(),
                }))
                .filter((s) => s.text.trim().length >= 3 && s.rect.width > 10 && s.rect.height > 2);
            return spans[0] || null;
        });
        assert.ok(target, 'the real PDF.js text layer must expose a selectable span on page 1');
        // Real drag across the word: trusted pointer/mouse events, real selection.
        await page.mouse.move(target.rect.x + 2, target.rect.y + target.rect.height / 2);
        await page.mouse.down();
        await page.mouse.move(
            target.rect.x + target.rect.width - 2,
            target.rect.y + target.rect.height / 2,
            { steps: 5 },
        );
        await page.mouse.up();
        // Capture runs on mouseup through setTimeout + React render: poll.
        await page.waitForFunction(
            () => {
                const doc = document.getElementById('root')?.shadowRoot || document;
                return [...doc.querySelectorAll('button')].some(
                    (b) => (b.getAttribute('aria-label') || '') === 'Clear selection',
                );
            },
            null,
            { timeout: 4000 },
        );
        const toolbarShown = true;
        assert.ok(
            toolbarShown,
            'a selected-text toolbar must appear (read-only copy toolbar, nothing saved)',
        );
        const clickPoint = await page.evaluate(() => {
            const doc = document.getElementById('root')?.shadowRoot || document;
            const canvas = doc.querySelector(
                '[data-reader-page-number="1"] .react-pdf__Page__canvas',
            );
            const r = canvas?.getBoundingClientRect().toJSON();
            if (!r) return null;
            const tools = [...doc.querySelectorAll('button')]
                .find((b) => (b.getAttribute('aria-label') || '') === 'Clear selection')
                ?.closest('div')
                ?.getBoundingClientRect()
                .toJSON();
            const candidates = [
                { x: r.x + 30, y: r.y + r.height - 30 },
                { x: r.x + r.width - 30, y: r.y + 30 },
            ];
            return (
                candidates.find(
                    (p) =>
                        !tools ||
                        p.x < tools.x - 8 ||
                        p.x > tools.x + tools.width + 8 ||
                        p.y < tools.y - 8 ||
                        p.y > tools.y + tools.height + 8,
                ) || null
            );
        });
        assert.ok(clickPoint, 'must find a canvas point outside the selection toolbar');
        await page.mouse.click(clickPoint.x, clickPoint.y);
        await page.waitForFunction(
            () => {
                const doc = document.getElementById('root')?.shadowRoot || document;
                return ![...doc.querySelectorAll('button')].some(
                    (b) => (b.getAttribute('aria-label') || '') === 'Clear selection',
                );
            },
            null,
            { timeout: 5000 },
        );
        const cleared = await page.evaluate(() => {
            const shadow = document.getElementById('root')?.shadowRoot;
            const selection =
                typeof shadow?.getSelection === 'function'
                    ? shadow.getSelection()
                    : document.getSelection();
            return !selection || selection.isCollapsed;
        });
        assert.ok(cleared, 'outside canvas click must clear the selection along with the toolbar');
        return { selected: target.text.trim().slice(0, 60), clickPoint };
    });

    await check('blank surface clicks and wheel preserve PDF content and scrolling', async () => {
        await page.setViewportSize({ width: 1280, height: 800 });
        await setView('Single page');
        await setFit('Fit page');
        await gotoPdfPage(1);
        await page.waitForTimeout(300);
        const viewport = page.getByRole('region', { name: 'PDF document' });
        const blankClick = async (side) => {
            const r = await viewport.boundingBox();
            await page.mouse.click(r.x + (side === 'left' ? 6 : r.width - 6), r.y + r.height / 2);
            await page.waitForTimeout(300);
        };
        await blankClick('right');
        assert.equal((await state()).visible[0].page, 2, 'blank right surface turns forward');
        await blankClick('left');
        assert.equal((await state()).visible[0].page, 1, 'blank left surface turns back');
        const paper = (await state()).visible[0];
        await page.mouse.click(paper.x + paper.width - 25, paper.y + paper.height - 30);
        await page.waitForTimeout(300);
        assert.equal(
            (await state()).visible[0].page,
            2,
            'blank paper beyond the old edge zone turns',
        );
        const secondPaper = (await state()).visible[0];
        await page.mouse.click(secondPaper.x + 25, secondPaper.y + secondPaper.height - 30);
        await page.waitForTimeout(300);
        assert.equal((await state()).visible[0].page, 1, 'blank left paper turns back');
        const text = page.locator('[data-reader-page-number="1"] .textLayer span').first();
        await text.click();
        await page.waitForTimeout(250);
        assert.equal((await state()).visible[0].page, 1, 'text click is not a page turn');
        // A representative annotation link in the old 16% overlay zone must
        // receive the actual pointer click. Its local handler stands in for PDF.js.
        await viewport.evaluate((el) => {
            const link = document.createElement('a');
            link.href = '#fixture-note';
            link.textContent = '[1]';
            link.style.cssText = 'position:absolute;left:4px;top:80px;z-index:10';
            link.dataset.fixtureNote = 'true';
            link.addEventListener('click', (event) => {
                event.preventDefault();
                link.dataset.clicked = 'true';
            });
            el.appendChild(link);
        });
        const link = page.locator('[data-fixture-note]');
        await link.click();
        assert.equal(await link.getAttribute('data-clicked'), 'true');
        assert.equal((await state()).visible[0].page, 1, 'edge link preserves the page');
        await link.evaluate((el) => el.remove());
        const r = await viewport.boundingBox();
        await page.mouse.move(r.x + r.width / 2, r.y + r.height / 2);
        for (let i = 0; i < 6; i++) await page.mouse.wheel(0, 100);
        await page.waitForTimeout(300);
        assert.equal((await state()).visible[0].page, 2, 'wheel burst advances one page');
        await page.mouse.wheel(0, -100);
        await page.waitForTimeout(300);
        assert.equal((await state()).visible[0].page, 1, 'reverse wheel returns');
        await setFit('Fit width');
        await viewport.hover();
        const beforeScroll = await viewport.evaluate((el) => el.scrollTop);
        await page.mouse.wheel(0, 180);
        await page.waitForTimeout(300);
        assert.ok(
            (await viewport.evaluate((el) => el.scrollTop)) > beforeScroll,
            'oversized page scrolls normally',
        );
        assert.equal((await state()).visible[0].page, 1, 'zoomed scroll does not turn the page');
        await setView('Continuous scroll');
        await showControls();
        await setFullscreenViaMore(page, true);
        await page.waitForFunction(() => Boolean(document.fullscreenElement));
        // Let the fullscreen layout settle before measuring the centre zone.
        await page.waitForTimeout(500);
        const middle = await viewport.boundingBox();
        const title = page.locator('[data-free-library-reader-shell] > header');
        const readPage = (await state()).visible[0].page;
        const clickMiddle = () =>
            page.mouse.click(middle.x + middle.width / 2, middle.y + middle.height / 2);
        // The page is measured again and put back in its place after the bars have gone or come.
        const settlesAt = async (height, message) => {
            const end = Date.now() + 5000;
            let now;
            do {
                await page.waitForTimeout(50);
                now = {
                    height: Math.round((await viewport.boundingBox()).height),
                    page: (await state()).visible[0]?.page,
                };
            } while ((!height(now.height) || now.page !== readPage) && Date.now() < end);
            assert.ok(height(now.height) && now.page === readPage, message + JSON.stringify(now));
        };
        await clickMiddle();
        await title.waitFor({ state: 'hidden' });
        await settlesAt((high) => high > middle.height + 50, 'Hiding gives the page its room ');
        // Longer than a double-click, which would select a word.
        await page.waitForTimeout(600);
        await clickMiddle();
        await title.waitFor({ state: 'visible' });
        await settlesAt((high) => Math.abs(high - middle.height) <= 1, 'Showing keeps the page ');
        await page.evaluate(() => document.exitFullscreen());
        await page.waitForTimeout(350);
        const beforeContinuous = await viewport.evaluate((el) => el.scrollTop);
        await viewport.hover();
        await page.mouse.wheel(0, 150);
        await page.waitForTimeout(300);
        assert.ok(
            (await viewport.evaluate((el) => el.scrollTop)) > beforeContinuous,
            'continuous mode scrolls normally',
        );
        return { blankClicks: true, textAndEdgeLinks: true, wheelBurst: true, nativeScroll: true };
    });

    await check('mobile PDF swipes turn paginated pages and preserve scroll mode', async () => {
        await page.setViewportSize({ width: 390, height: 844 });
        await setView('Single page');
        await setFit('Fit page');
        await gotoPdfPage(1);
        const viewport = page.getByRole('region', { name: 'PDF document' });
        await checkReaderControls(page, viewport, async () => (await state()).visible[0].page, {
            touch: true,
        });
        const session = await page.context().newCDPSession(page);
        await session.send('Emulation.setTouchEmulationEnabled', {
            enabled: true,
            maxTouchPoints: 5,
        });
        // What a swipe can change: the page shown and the viewport's scroll offsets.
        const readGesture = async () => ({
            page: (await state()).visible[0]?.page ?? 0,
            ...(await viewport.evaluate((el) => ({ left: el.scrollLeft, top: el.scrollTop }))),
        });
        const pollUntil = async (done, timeout = 5000) => {
            const start = Date.now();
            let value = await readGesture();
            while (!done(value) && Date.now() - start < timeout) {
                await page.waitForTimeout(50);
                value = await readGesture();
            }
            return value;
        };
        // Quiet means unchanged for a quarter of a second, so a swipe that must change
        // nothing is observed, and a page turn has finished resetting its scroll.
        const settle = async (timeout = 5000) => {
            const start = Date.now();
            let last = JSON.stringify(await readGesture());
            let since = Date.now();
            while (Date.now() - since < 250 && Date.now() - start < timeout) {
                await page.waitForTimeout(50);
                const now = JSON.stringify(await readGesture());
                if (now !== last) {
                    last = now;
                    since = Date.now();
                }
            }
        };
        const swipe = async (dx, dy = 0, expected = null) => {
            const box = await viewport.boundingBox(),
                x = box.x + box.width * (dx < 0 ? 0.8 : 0.2),
                y = box.y + box.height * 0.4;
            await session.send('Input.dispatchTouchEvent', {
                type: 'touchStart',
                touchPoints: [{ x, y, id: 1 }],
            });
            for (let step = 1; step <= 5; step++)
                await session.send('Input.dispatchTouchEvent', {
                    type: 'touchMove',
                    touchPoints: [{ x: x + (dx * step) / 5, y: y + (dy * step) / 5, id: 1 }],
                });
            await session.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
            // Wait on the condition the caller expects, then for the page to go quiet.
            if (expected) await pollUntil(expected);
            await settle();
        };
        await swipe(-180, 0, (g) => g.page === 2);
        assert.equal((await state()).visible[0].page, 2, 'left swipe advances PDF');
        await swipe(180, 0, (g) => g.page === 1);
        assert.equal((await state()).visible[0].page, 1, 'right swipe returns PDF');
        await swipe(0, -100);
        assert.equal((await state()).visible[0].page, 1, 'vertical gesture does not page');
        // Fit height makes the page wider than the phone: a swipe pans it
        // first, and a swipe that continues at the edge turns the page.
        await setFit('Fit height');
        const pan = () =>
            viewport.evaluate((el) => ({
                left: el.scrollLeft,
                room: el.scrollWidth - el.clientWidth,
            }));
        assert.ok((await pan()).room > 40, 'Fit height page is wider than the phone');
        await swipe(-120, 0, (g) => g.left > 0 || g.page !== 1);
        assert.equal((await state()).visible[0].page, 1, 'a swipe on a wider page pans first');
        assert.ok((await pan()).left > 0, 'the first swipe panned the page');
        for (let i = 0; i < 6 && (await state()).visible[0].page === 1; i++) await swipe(-180);
        await pollUntil((g) => g.page === 2 && g.left === 0);
        assert.equal((await state()).visible[0].page, 2, 'a swipe past the edge turns the page');
        assert.equal((await pan()).left, 0, 'the turned page opens at its start');
        await setFit('Fit page');
        await setView('Continuous scroll');
        const before = await viewport.evaluate((el) => el.scrollTop);
        await swipe(0, -180, (g) => g.top > before);
        assert.ok(
            (await viewport.evaluate((el) => el.scrollTop)) > before,
            'native touch scroll remains available',
        );
        await session.detach();
        return { width: 390, swipe: true, verticalScroll: true };
    });

    await check('no page errors during the full control pass', async () => {
        assert.deepEqual(errors, []);
        return { errorCount: errors.length };
    });
    if (failures.length > 0) {
        throw new Error(
            `${failures.length} PDF reader layout assertion(s) failed: ${failures.map((f) => f.name).join('; ')}`,
        );
    }
    const report = { bundler, passes: passes.map((p) => p.name), failures: [], notes, errors };
    await writeFile(
        path.join(directory, 'report.json'),
        JSON.stringify({ ...report, passes, pageSizes: PAGE_SIZES }, null, 2),
        { mode: 0o600 },
    );
    console.log(
        JSON.stringify({ evidence: directory, bundler, passed: passes.length, failed: 0 }, null, 2),
    );
} catch (error) {
    const report = {
        bundler,
        passes,
        failures: [
            ...failures,
            { name: '__harness__', error: String(error?.message || error).slice(0, 2000) },
        ],
        notes,
        errors,
    };
    await writeFile(path.join(directory, 'report.json'), JSON.stringify(report, null, 2), {
        mode: 0o600,
    }).catch(() => {});
    console.log(
        JSON.stringify(
            {
                evidence: directory,
                bundler,
                passed: passes.length,
                failed: report.failures.length,
                failures: report.failures,
            },
            null,
            2,
        ),
    );
    process.exitCode = 1;
} finally {
    await browser?.close().catch(() => {});
    await new Promise((resolve) => server.close(resolve));
}
