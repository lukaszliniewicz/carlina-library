import { readerMetadataFixture } from './fixtures/reader/records.mjs';
import { checkReaderEnhancements } from './reader-enhancements-browser-checks.mjs';
import { checkReaderControls } from './reader-controls-browser-checks.mjs';
import {
    checkReaderKeys,
    chooseDisplay,
    closeDisplay,
    openDisplay,
    openMore,
    pressDisplay,
    resetDisplay,
} from './reader-display-browser-checks.mjs';
import { checkEpubFonts } from './reader-fonts-browser-checks.mjs';
import {
    checkEpubPageNavigation,
    checkEpubOuterMargins,
    checkEpubTouchNavigation,
} from './reader-navigation-browser-checks.mjs';
// Opt-in loopback browser regression and frame-sampled before/after benchmark.
// READER_BROWSER_TOOLCHAIN points to an external package with esbuild installed.
// No production content, credentials, server, or product instrumentation is used.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { execFileSync } from 'node:child_process';
import { readFile, mkdir, writeFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, firefox } from '@playwright/test';

const tools = createRequire(
    process.env.READER_BROWSER_TOOLCHAIN || new URL('../package.json', import.meta.url),
);
const { build } = tools('esbuild');
const JSZip = tools('jszip');
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const label = process.env.READER_BENCH_LABEL || 'after';
assert.match(label, /^[a-z0-9-]+$/);
const baseline = label === 'before' || Boolean(process.env.READER_BENCH_REF);
if (process.env.READER_BENCH_REF) assert.match(process.env.READER_BENCH_REF, /^[a-f0-9]{7,40}$/);
const engineName = process.env.READER_BENCH_ENGINE || 'chromium';
const width = Number(process.env.READER_BENCH_WIDTH || 1440);
const directory = path.join(root, '.cache/reader-settings', `${label}-${engineName}-${width}`);
await mkdir(directory, { recursive: true, mode: 0o700 });
await build({
    stdin: {
        contents: `import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter,Routes,Route}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';import{SettingsProvider}from'./src/contexts/SettingsContext.tsx';const settings={library_page_url:location.origin+'/',is_logged_in:false};window.freeLibrarySettings=settings;apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/api/'));createRoot(document.getElementById('root')).render(<SettingsProvider settings={settings}><BrowserRouter><Routes><Route path='/reader/:versionId' element={<Reader/>}/></Routes></BrowserRouter></SettingsProvider>);`,
        sourcefile: 'fixture.tsx',
        resolveDir: root,
        loader: 'tsx',
    },
    outfile: path.join(directory, 'main.js'),
    bundle: true,
    format: 'esm',
    jsx: 'automatic',
    define: { 'process.env.NODE_ENV': '"production"' },
    logLevel: 'silent',
    plugins: [
        {
            name: 'test-only-rendition-access',
            setup(builder) {
                let instrumented = 0;
                builder.onLoad({ filter: /Reader(?:View|EpubEngine)\.tsx$/ }, async (args) => {
                    const text = process.env.READER_BENCH_REF
                        ? execFileSync(
                              'git',
                              [
                                  'show',
                                  `${process.env.READER_BENCH_REF}:${path.relative(root, args.path).split(path.sep).join('/')}`,
                              ],
                              { cwd: root, encoding: 'utf8' },
                          )
                        : await readFile(args.path, 'utf8');
                    const marker = 'renditionRef.current = rendition;';
                    if (!text.includes(marker)) return { contents: text, loader: 'tsx' };
                    assert.equal(text.split(marker).length, 2);
                    instrumented++;
                    return {
                        contents: text.replace(
                            marker,
                            `${marker}\n(window as any).__readerTest = { rendition, navigate: (target: string) => { settingsAnchorRef.current = ''; hasUserNavigatedRef.current = true; return rendition.display(target); } };`,
                        ),
                        loader: 'tsx',
                    };
                });
                builder.onEnd(() => {
                    assert.equal(instrumented, 1, 'Exactly one actual EPUB owner is instrumented');
                });
            },
        },
    ],
});
const zip = new JSZip();
zip.file('mimetype', 'application/epub+zip');
zip.file(
    'META-INF/container.xml',
    '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>',
);
zip.file(
    'content.opf',
    '<?xml version="1.0"?><package version="3.0" unique-identifier="id" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="id">settings-fixture</dc:identifier><dc:title>Reader settings fixture</dc:title><dc:language>en</dc:language></metadata><manifest><item id="nav" href="nav.xhtml" properties="nav" media-type="application/xhtml+xml"/>' +
        [1, 2, 3]
            .map(
                (n) => `<item id="ch${n}" href="ch${n}.xhtml" media-type="application/xhtml+xml"/>`,
            )
            .join('') +
        '</manifest><spine>' +
        [1, 2, 3].map((n) => `<itemref idref="ch${n}"/>`).join('') +
        '</spine></package>',
);
zip.file(
    'nav.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><head><title>Contents</title></head><body><nav epub:type="toc"><ol>' +
        [1, 2, 3].map((n) => `<li><a href="ch${n}.xhtml">Chapter ${n}</a></li>`).join('') +
        '</ol></nav></body></html>',
);
for (const chapter of [1, 2, 3]) {
    zip.file(
        `ch${chapter}.xhtml`,
        '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>The journey</title><style>main{max-width:32rem;margin:auto}p{margin:0 0 1em}em{font-style:italic}</style></head><body><main><h1>Chapter ' +
            chapter +
            '</h1>' +
            Array.from(
                { length: 100 },
                (_, i) =>
                    `<p id="p${i}">Chapter ${chapter}, paragraph ${i + 1}. The library holds many different editions. Readers can explore books at a comfortable size without losing their place. A clear page has a stable margin, <em>a readable line length</em>, and enough space between lines. The journey continues across the sea, through the city, and into the countryside. <a role="doc-noteref" href="ch2.xhtml#note-one" id="ref${i}">[1]</a></p>`,
            ).join('') +
            '<aside id="note-one" role="doc-footnote"><p>A useful <em>footnote</em> with safe formatting.</p><a role="doc-backlink" href="ch1.xhtml#ref0">Back</a></aside></main></body></html>',
    );
}
const epub = process.env.READER_EPUB_PATH
    ? await readFile(process.env.READER_EPUB_PATH)
    : await zip.generateAsync({ type: 'nodebuffer' });
let origin;
const server = createServer(async (req, res) => {
    try {
        const url = new URL(req.url, origin);
        if (url.pathname.includes('/reader-fonts/')) {
            const file = path.basename(url.pathname);
            res.setHeader('Content-Type', 'font/woff2');
            res.end(await readFile(path.join(root, 'src/assets/reader-fonts', file)));
            return;
        }
        if (url.pathname === '/book.epub') {
            res.setHeader('Content-Type', 'application/epub+zip');
            res.end(epub);
            return;
        }
        if (url.pathname.startsWith('/api/')) {
            const data = url.pathname.endsWith('/reader/versions/1')
                ? readerMetadataFixture({
                      title: 'Reader settings fixture',
                      assetUrl: origin + '/book.epub',
                  })
                : url.pathname.endsWith('/reader/progress')
                  ? null
                  : [];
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
        if (['/main.js', '/main.css', '/style.css'].includes(url.pathname)) {
            res.setHeader(
                'Content-Type',
                url.pathname.endsWith('.js') ? 'text/javascript' : 'text/css',
            );
            res.end(
                await readFile(
                    url.pathname === '/style.css'
                        ? path.join(root, 'free-library/build/index.css')
                        : path.join(directory, url.pathname.slice(1)),
                ),
            );
            return;
        }
        res.setHeader('Content-Type', 'text/html');
        res.end(
            '<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/main.css"><style>body{margin:0}#root{height:100vh}</style></head><body><div class="free-library-app-scope" id="root"></div><script type="module" src="/main.js"></script></body></html>',
        );
    } catch (error) {
        res.statusCode = 500;
        res.end(String(error));
    }
});
let browser, page;
const errors = [],
    results = [];
try {
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    browser = await { chromium, firefox }[engineName].launch({ headless: true });
    page = await browser.newPage({ viewport: { width, height: 1000 }, reducedMotion: 'reduce' });
    page.setDefaultTimeout(8000);
    page.on('pageerror', (error) => errors.push(error.message));
    const fontRequests = [];
    page.on('request', (request) => {
        if (request.url().includes('/reader-fonts/')) fontRequests.push(request.url());
    });
    await page.goto(origin + '/reader/1');
    await page.waitForFunction(
        () =>
            window.__readerTest?.rendition?.location?.start?.cfi &&
            document.querySelector('iframe')?.contentDocument?.body?.textContent?.length > 100,
    );
    await page.waitForTimeout(500);
    if (!baseline && !process.env.READER_EPUB_PATH) {
        await checkEpubOuterMargins(page);
        await checkReaderControls(
            page,
            page.locator('.epub-container').locator('..').locator('..'),
            () => page.evaluate(() => window.__readerTest.rendition.location.start.cfi),
            { touch: width < 600 && engineName === 'chromium' },
        );
        await checkEpubPageNavigation(page);
        if (width >= 900) await checkReaderKeys(page);
        if (width < 600 && engineName === 'chromium') await checkEpubTouchNavigation(page);
    }
    const firstLayout = await page.evaluate(() => {
        const frame = document.querySelector('iframe'),
            doc = frame.contentDocument;
        return {
            available: frame.closest('.epub-container').parentElement.parentElement.clientWidth,
            columns: Number(doc.defaultView.getComputedStyle(doc.body).columnCount),
            width: Number.parseFloat(doc.defaultView.getComputedStyle(doc.body).width),
        };
    });
    if (!baseline)
        assert.equal(
            firstLayout.columns,
            firstLayout.available >= 1000 ? 2 : 1,
            'Initial display must already use the resolved columns',
        );
    // Test away from the first spread, where rounded-CFI drift is visible.
    for (let i = 0; i < 4; i++) {
        // The place bar's Next page on desktop; phones show page arrows only to touch input.
        if (width < 900) await page.locator('[data-free-library-reader-shell]').press('ArrowRight');
        else
            await page
                .getByRole('button', { name: 'Next page', exact: true })
                .filter({ visible: true })
                .first()
                .click();
        await page.waitForTimeout(90);
    }
    await page.waitForTimeout(300);
    await page.evaluate(() => {
        const rendition = window.__readerTest.rendition;
        window.__benchCounters = { clear: 0, display: 0, layout: 0 };
        for (const [owner, key, count] of [
            [rendition, 'clear', 'clear'],
            [rendition, 'display', 'display'],
            [rendition.manager, 'updateLayout', 'layout'],
        ]) {
            const original = owner[key];
            owner[key] = function (...args) {
                window.__benchCounters[count]++;
                return original.apply(this, args);
            };
        }
        window.__snapshot = () => {
            const iframe = document.querySelector('iframe');
            const doc = iframe?.contentDocument;
            const view = iframe?.closest('.epub-view');
            const container = iframe?.closest('.epub-container');
            const rect = container?.getBoundingClientRect();
            const frameRect = iframe?.getBoundingClientRect();
            const css = doc?.body && doc.defaultView.getComputedStyle(doc.body);
            let visible = [];
            if (doc?.body && rect && frameRect)
                for (const [index, p] of [...doc.querySelectorAll('p')].entries()) {
                    const range = doc.createRange();
                    range.selectNodeContents(p);
                    if (
                        [...range.getClientRects()].some(
                            (r) =>
                                r.width > 1 &&
                                r.height > 1 &&
                                r.left + frameRect.left < rect.right - 1 &&
                                r.right + frameRect.left > rect.left + 1 &&
                                r.top + frameRect.top < rect.bottom &&
                                r.bottom + frameRect.top > rect.top,
                        )
                    )
                        visible.push(p.id || `paragraph-${index}`);
                }
            const shown =
                !!iframe &&
                !!doc?.body &&
                getComputedStyle(iframe).visibility !== 'hidden' &&
                (!view || getComputedStyle(view).visibility !== 'hidden') &&
                visible.length > 0;
            return {
                shown,
                visible,
                font: css?.fontSize,
                line: css?.lineHeight,
                margin: css?.paddingLeft,
                background: css?.backgroundColor,
                surface:
                    container?.parentElement &&
                    getComputedStyle(container.parentElement).backgroundColor,
                columns: css?.columnWidth,
                columnCount: css?.columnCount,
                bodyWidth: css?.width,
                textWidth: doc?.querySelector('p')
                    ? doc.defaultView.getComputedStyle(doc.querySelector('p')).width
                    : null,
                width: iframe?.style.width,
                scroll: container?.scrollLeft,
                cfi: rendition.location?.start?.cfi,
            };
        };
        window.__startMeasure = () => {
            window.__benchCounters = { clear: 0, display: 0, layout: 0 };
            const m = (window.__measurement = {
                samples: [],
                added: 0,
                removed: 0,
                start: performance.now(),
                click: 0,
                initial: window.__snapshot(),
            });
            const count = (nodes) =>
                [...nodes].reduce(
                    (n, node) =>
                        n +
                        (node.nodeName === 'IFRAME'
                            ? 1
                            : node.querySelectorAll?.('iframe').length || 0),
                    0,
                );
            m.observer = new MutationObserver((records) =>
                records.forEach((r) => {
                    m.added += count(r.addedNodes);
                    m.removed += count(r.removedNodes);
                }),
            );
            m.observer.observe(document.body, { subtree: true, childList: true });
            m.clicked = () => {
                if (!m.click) m.click = performance.now();
            };
            document.addEventListener('click', m.clicked, true);
            const sample = () => {
                m.samples.push({
                    ms: performance.now() - (m.click || m.start),
                    ...window.__snapshot(),
                });
                m.frame = requestAnimationFrame(sample);
            };
            m.frame = requestAnimationFrame(sample);
        };
        window.__finishMeasure = () => {
            const m = window.__measurement;
            cancelAnimationFrame(m.frame);
            m.observer.disconnect();
            document.removeEventListener('click', m.clicked, true);
            const final = window.__snapshot();
            const signature = (s) =>
                JSON.stringify([
                    s.shown,
                    s.visible,
                    s.font,
                    s.line,
                    s.margin,
                    s.background,
                    s.columns,
                    s.width,
                    s.scroll,
                ]);
            const lastDifferent = m.samples.findLastIndex((s) => signature(s) !== signature(final));
            return {
                initial: m.initial,
                final,
                intermediateFrames: m.samples.filter(
                    (s) =>
                        signature(s) !== signature(m.initial) && signature(s) !== signature(final),
                ).length,
                emptyFrames: m.samples.filter((s) => !s.shown).length,
                frames: m.samples.length,
                added: m.added,
                removed: m.removed,
                settledMs: Math.round(m.samples[lastDifferent + 1]?.ms || 0),
                calls: { ...window.__benchCounters },
                samples: m.samples,
            };
        };
    });
    if (!baseline && !process.env.READER_EPUB_PATH) {
        const fontReport = await checkEpubFonts(page, fontRequests, directory);
        await writeFile(path.join(directory, 'fonts.json'), JSON.stringify(fontReport, null, 2));
    }
    const initial = await page.evaluate(() => window.__snapshot());
    if (!baseline) {
        const available = await page.evaluate(
            () =>
                document.querySelector('iframe').closest('.epub-container').parentElement
                    .parentElement.clientWidth,
        );
        assert.equal(
            Number(initial.columnCount),
            available >= 1000 ? 2 : 1,
            'Automatic mode uses actual available reader width',
        );
    }
    // The reader's controls all live in the Display dialog now; each old control name maps to
    // a group and option (or a labelled button) there.
    const displayControls = {
        'Warm background': ['Page colour', 'Warm'],
        'Increase text size': [null, 'Larger text'],
        'Increase line height': ['Line spacing', 'Loose'],
        'Increase page margin': ['Margins', 'Wide'],
        'Decrease page margin': ['Margins', 'Narrow'],
        'Show one page': ['Columns', 'One'],
        'Show two pages': ['Columns', 'Two'],
    };
    const click = async (name) => {
        if (name === 'Next section' || name === 'Previous section') {
            // There are no section buttons; the place bar turns pages.
            await closeDisplay(page);
            await page.locator('[data-free-library-reader-shell]').press('Shift');
            // Phones show page arrows only to touch input; the arrow keys turn pages there.
            if (width < 900)
                return page
                    .locator('[data-free-library-reader-shell]')
                    .press(name === 'Next section' ? 'ArrowRight' : 'ArrowLeft');
            await page
                .getByRole('button', {
                    name: name === 'Next section' ? 'Next page' : 'Previous page',
                    exact: true,
                })
                .filter({ visible: true })
                .first()
                .click();
            return;
        }
        await page.locator('[data-free-library-reader-shell]').press('Shift');
        if (name === 'Reset reading settings') return resetDisplay(page);
        const [group, option] = displayControls[name];
        if (group) return chooseDisplay(page, group, option);
        return pressDisplay(page, option);
    };
    const measure = async (name, action) => {
        await page.evaluate(() => window.__startMeasure());
        await action();
        await page.waitForTimeout(600);
        const result = await page.evaluate(() => window.__finishMeasure());
        result.name = name;
        results.push(result);
        if (!baseline) {
            assert.equal(result.emptyFrames, 0, `${name}: blank frames`);
            assert.equal(result.removed, 0, `${name}: replaced iframe`);
            assert.equal(result.calls.clear, 0, `${name}: cleared rendition`);
            assert.equal(result.intermediateFrames, 0, `${name}: intermediate text/layout frames`);
        }
    };
    for (let repeat = 0; repeat < 3; repeat++) {
        await measure(`warm-${repeat}`, () => click('Warm background'));
        await measure(`font-${repeat}`, () => click('Increase text size'));
        await measure(`line-${repeat}`, () => click('Increase line height'));
        await measure(`margin-${repeat}`, () => click('Increase page margin'));
        if (!baseline)
            assert.equal(
                results.at(-1).final.columnCount,
                results.at(-1).initial.columnCount,
                'Margins never change column count',
            );
        // The Layout section (columns) is a wide-screen control; phones have none.
        if (width >= 900) {
            await measure(`columns-${repeat}`, () =>
                click(width >= 1280 ? 'Show one page' : 'Show two pages'),
            );
            if (!baseline)
                assert.equal(
                    Number(results.at(-1).final.columnCount),
                    width >= 1280 ? 1 : width >= 640 ? 2 : 1,
                );
            await measure(`columns-back-${repeat}`, () =>
                click(width >= 1280 ? 'Show two pages' : 'Show one page'),
            );
            if (!baseline)
                assert.equal(Number(results.at(-1).final.columnCount), width >= 1280 ? 2 : 1);
        }
        await measure(`reset-${repeat}`, () => click('Reset reading settings'));
        if (!baseline)
            assert.deepEqual(
                results.at(-1).final.visible,
                initial.visible,
                'Reset must restore the original spread',
            );
    }
    if (!baseline) {
        await click('Next section');
        await page.waitForTimeout(200);
        const navigated = await page.evaluate(() => window.__snapshot());
        await measure('navigated-font', () => click('Increase text size'));
        await measure('navigated-reset', () => click('Reset reading settings'));
        assert.deepEqual(
            results.at(-1).final.visible,
            navigated.visible,
            'Settings anchor must follow explicit navigation',
        );
    }
    if (!baseline && width >= 900) {
        for (const mode of ['single', 'spread']) {
            await chooseDisplay(page, 'Columns', mode === 'single' ? 'One' : 'Two');
            await page.waitForTimeout(300);
            for (const readingWidth of ['wide', 'full', 'comfortable']) {
                await measure(`width-${mode}-${readingWidth}`, () =>
                    chooseDisplay(
                        page,
                        'Line length',
                        { wide: 'Wide', full: 'Full', comfortable: 'Normal' }[readingWidth],
                    ),
                );
                const snapshot = results.at(-1).final;
                const count = Number(snapshot.columnCount),
                    body = Number.parseFloat(snapshot.bodyWidth),
                    padding = Number.parseFloat(snapshot.margin);
                assert.equal(count, mode === 'spread' && width >= 640 ? 2 : 1);
                assert.ok(
                    Math.abs(Number.parseFloat(snapshot.textWidth) - (body / count - 2 * padding)) <
                        1,
                    'Actual text width must match the requested columns, not publisher max-width',
                );
            }
            for (const change of ['Increase page margin', 'Decrease page margin']) {
                await measure(`manual-margin-${mode}-${change}`, () => click(change));
                assert.equal(
                    results.at(-1).initial.columnCount,
                    results.at(-1).final.columnCount,
                    'Manual columns must survive margin changes',
                );
            }
        }
        await click('Reset reading settings');
        await page.waitForTimeout(300);
    }
    await openDisplay(page);
    const custom = page
        .getByRole('dialog', { name: 'Display', exact: true })
        .getByLabel('Choose another page colour', { exact: true });
    if (await custom.count()) {
        await measure('custom-color', () => custom.fill('#243548'));
        assert.equal(results.at(-1).final.background, 'rgb(36, 53, 72)');
        const appearance = await page.evaluate(() => {
            const doc = document.querySelector('iframe').contentDocument;
            const css = doc.defaultView.getComputedStyle(doc.body);
            return { background: css.backgroundColor, color: css.color };
        });
        assert.notEqual(appearance.background, appearance.color);
        await measure('color-burst', () =>
            custom.evaluate((input) => {
                for (const value of ['#eeeeee', '#ddeedd', '#aaddcc', '#bbddff', '#f0eee7']) {
                    input.value = value;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                }
            }),
        );
        assert.equal(results.at(-1).calls.layout, 0, 'Colors must not repaginate');
        assert.equal(results.at(-1).final.background, 'rgb(240, 238, 231)');
        await click('Reset reading settings');
    }
    if (!baseline) {
        await openDisplay(page);
        assert.equal(
            await page.locator('[data-reader-overlay-panel]').count(),
            1,
            'Display and More never overlap',
        );
        // A phone's Display sheet is modal and covers the More button: close it first there.
        if (width < 900) await closeDisplay(page);
        await openMore(page);
        await page
            .getByRole('dialog', { name: 'Display', exact: true })
            .waitFor({ state: 'detached' });
        assert.equal(
            await page.locator('[data-reader-overlay-panel]').count(),
            1,
            'Opening More closes Display',
        );
        await page.keyboard.press('Escape');
        await page
            .getByRole('dialog', { name: 'More', exact: true })
            .waitFor({ state: 'detached' });
        const dialog = await openDisplay(page);
        for (const [name, color] of [
            ['White', 'rgb(255, 255, 255)'],
            ['Warm', 'rgb(244, 234, 216)'],
            ['Cool', 'rgb(248, 250, 252)'],
            ['Night', 'rgb(17, 24, 39)'],
        ]) {
            const swatch = dialog
                .getByRole('group', { name: 'Page colour', exact: true })
                .getByRole('button', { name, exact: true });
            assert.equal(
                await swatch
                    .locator('span.block')
                    .evaluate((e) => getComputedStyle(e).backgroundColor),
                color,
            );
        }
    }
    // New chapter content hooks must receive the current appearance.
    await click('Warm background');
    await page.evaluate((real) => {
        const r = window.__readerTest.rendition;
        return window.__readerTest.navigate(
            real
                ? r.book.spine.spineItems[Math.min(1, r.book.spine.spineItems.length - 1)].href
                : 'ch2.xhtml#p20',
        );
    }, !!process.env.READER_EPUB_PATH);
    await page.waitForTimeout(600);
    const chapter = await page.evaluate(() => window.__snapshot());
    assert.equal(chapter.background, 'rgb(244, 234, 216)');
    const resizes = [];
    if (!baseline && width >= 1280) {
        await click('Reset reading settings');
        await page.waitForTimeout(250);
        // A resize must also work after navigation has cleared the settings
        // anchor, not only immediately after an appearance change.
        await click('Next section');
        await page.waitForTimeout(250);
        const stableFrame = await page.evaluate(() => {
            window.__resizeFrame = document.querySelector('iframe');
            return window.__snapshot();
        });
        for (const targetWidth of [1441, 1920, 2560, 900, width]) {
            await page.setViewportSize({ width: targetWidth, height: 1000 });
            await page.waitForTimeout(500);
            const snapshot = await page.evaluate(() => {
                const frame = document.querySelector('iframe');
                return {
                    ...window.__snapshot(),
                    sameFrame: frame === window.__resizeFrame,
                    available:
                        frame.closest('.epub-container').parentElement.parentElement.clientWidth,
                };
            });
            console.log(
                'resize-check',
                JSON.stringify({
                    targetWidth,
                    available: snapshot.available,
                    body: snapshot.bodyWidth,
                    columns: snapshot.columnCount,
                    sameFrame: snapshot.sameFrame,
                }),
            );
            assert.equal(snapshot.shown, true);
            assert.equal(
                snapshot.sameFrame,
                true,
                'Viewport resize must retain the chapter iframe',
            );
            assert.equal(
                Number(snapshot.columnCount),
                snapshot.available >= 1000 ? 2 : 1,
                'Automatic columns track available width',
            );
            // The Normal cap is a 34em measure per column at the current text
            // size, plus the padding (and gap on a spread) the book applies.
            const fontPx = Number.parseFloat(snapshot.font),
                paddingPx = Number.parseFloat(snapshot.margin),
                cap =
                    snapshot.columnCount === '2'
                        ? 2 * 34 * fontPx + 4 * paddingPx
                        : 34 * fontPx + 2 * paddingPx;
            assert.ok(
                Number.parseFloat(snapshot.bodyWidth) <= Math.min(snapshot.available, cap) + 1,
            );
            assert.ok(
                snapshot.visible.includes(stableFrame.visible[0]),
                'Viewport resize must keep the anchored passage visible',
            );
            resizes.push({
                width: targetWidth,
                available: snapshot.available,
                columns: Number(snapshot.columnCount),
                readingWidth: Number.parseFloat(snapshot.bodyWidth),
                sameFrame: true,
            });
        }
    }
    const notes = [];
    if (!baseline) {
        // Below 1280 the steps above leave Display open, and its popover covers the reference.
        await closeDisplay(page);
        await page.evaluate(async () => {
            const rendition = window.__readerTest.rendition;
            await window.__readerTest.navigate(rendition.book.spine.spineItems[0].href);
        });
        await page.waitForTimeout(400);
        const hasNote = await page.evaluate(async () => {
            const rendition = window.__readerTest.rendition,
                contents = rendition.getContents()[0];
            const link = contents.document.querySelector('a[role="doc-noteref"]');
            if (!link) return false;
            const range = contents.document.createRange();
            range.selectNodeContents(link);
            range.collapse(true);
            await window.__readerTest.navigate(contents.cfiFromRange(range));
            window.__noteOpener = link;
            return true;
        });
        assert.ok(hasNote, 'The fixture/book must contain a note reference');
        await page.waitForTimeout(400);
        const beforeNote = await page.evaluate(() => {
            window.__noteFrame = document.querySelector('iframe');
            return window.__snapshot();
        });
        // Do not let automation scroll the oversized paginated iframe itself.
        // The EPUB CFI above has already brought this reference into view.
        const clickNote = async () => {
            const point = await page.evaluate(() => {
                const link = window.__noteOpener;
                const rect = link.getClientRects()[0];
                const frame = link.ownerDocument.defaultView.frameElement.getBoundingClientRect();
                return {
                    x: frame.left + rect.left + rect.width / 2,
                    y: frame.top + rect.top + rect.height / 2,
                };
            });
            await page.mouse.click(point.x, point.y);
        };
        await clickNote();
        const dialog = page.getByRole('dialog');
        await dialog.waitFor();
        await page.waitForFunction(
            () =>
                document.querySelector('[role="dialog"] [aria-busy]')?.getAttribute('aria-busy') ===
                'false',
        );
        assert.ok(
            !(await dialog.textContent()).includes('could not be displayed'),
            'Note must load without moving to the note chapter',
        );
        const afterNote = await page.evaluate(() => ({
            snapshot: window.__snapshot(),
            sameFrame: window.__noteFrame === document.querySelector('iframe'),
        }));
        assert.equal(afterNote.sameFrame, true);
        assert.equal(afterNote.snapshot.cfi, beforeNote.cfi);
        assert.deepEqual(afterNote.snapshot.visible, beforeNote.visible);
        assert.equal(await dialog.locator('script, style, iframe, img, [onclick]').count(), 0);
        await page.screenshot({ path: path.join(directory, 'note-popover.png') });
        await dialog.press('Escape');
        await dialog.waitFor({ state: 'detached' });
        assert.equal(
            await page.evaluate(
                () => window.__noteOpener.ownerDocument.activeElement === window.__noteOpener,
            ),
            true,
        );
        notes.push({
            case: 'cross-chapter-popup',
            positionPreserved: true,
            framePreserved: true,
            focusRestored: true,
        });
        await clickNote();
        await dialog.waitFor();
        await page.waitForFunction(
            () =>
                document.querySelector('[role="dialog"] [aria-busy]')?.getAttribute('aria-busy') ===
                'false',
        );
        await dialog
            .getByRole('button', { name: 'Go to the note in the book', exact: true })
            .click();
        await dialog.waitFor({ state: 'detached' });
        await page.waitForTimeout(400);
        assert.notEqual((await page.evaluate(() => window.__snapshot())).cfi, beforeNote.cfi);
        notes.push({ case: 'explicit-note-navigation', navigated: true });
    }
    if (!baseline) await checkReaderEnhancements(page);
    await page.screenshot({ path: path.join(directory, 'reader.png') });
    assert.deepEqual(errors, []);
    const report = {
        label,
        engine: engineName,
        browserVersion: browser.version(),
        width,
        firstLayout,
        initial,
        chapter,
        resizes,
        notes,
        errors,
        results,
    };
    await writeFile(path.join(directory, 'report.json'), JSON.stringify(report, null, 2));
    console.log(
        JSON.stringify(
            {
                evidence: directory,
                results: results.map((result) => {
                    const compact = { ...result, visible: result.final.visible };
                    delete compact.samples;
                    delete compact.initial;
                    delete compact.final;
                    return compact;
                }),
            },
            null,
            2,
        ),
    );
} catch (error) {
    if (page) {
        await page.screenshot({ path: path.join(directory, 'failure.png') }).catch(() => {});
        console.error(
            JSON.stringify(
                await page.evaluate(() => ({
                    snapshot: window.__snapshot?.(),
                    buttons: [...document.querySelectorAll('[aria-label]')]
                        .filter((e) =>
                            /Show .+ page|Reading settings|Background color/.test(
                                e.getAttribute('aria-label'),
                            ),
                        )
                        .map((e) => ({
                            label: e.getAttribute('aria-label'),
                            rect: e.getBoundingClientRect().toJSON(),
                            opacity: getComputedStyle(e).opacity,
                            pointer: getComputedStyle(e).pointerEvents,
                        })),
                    iframe: document.querySelector('iframe')?.getBoundingClientRect().toJSON(),
                })),
                null,
                2,
            ),
        );
    }
    throw error;
} finally {
    if (browser) await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
