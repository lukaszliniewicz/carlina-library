import {
    readerMetadataFixture,
    readerAnnotationFixture,
    readerProgressFixture,
} from './fixtures/reader/records.mjs';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { execFileSync } from 'node:child_process';
import { readFile, mkdir, writeFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';

const tools = createRequire(
    process.env.READER_BROWSER_TOOLCHAIN || new URL('../package.json', import.meta.url),
);
const { build } = tools('esbuild');
const JSZip = tools('jszip');
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const label = process.env.READER_BENCH_LABEL || 'after';
assert.match(label, /^[a-z0-9-]+$/);
if (process.env.READER_BENCH_REF) assert.match(process.env.READER_BENCH_REF, /^[a-f0-9]{7,40}$/);
const directory = path.join(root, '.cache/reader-reliability-browser');
await mkdir(directory, { recursive: true, mode: 0o700 });
await build({
    stdin: {
        contents: `import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter,Routes,Route}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';import{SettingsProvider}from'./src/contexts/SettingsContext.tsx';const settings={library_page_url:location.origin+'/',is_logged_in:true,user_id:77,rest_nonce:'synthetic-reader-nonce'};window.freeLibrarySettings=settings;apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/api/'));createRoot(document.getElementById('root')).render(<SettingsProvider settings={settings}><BrowserRouter><Routes><Route path='/reader/:versionId' element={<Reader/>}/></Routes></BrowserRouter></SettingsProvider>);`,
        sourcefile: 'fixture.tsx',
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
                            `${marker}\n(window as any).__readerTest = { book, rendition, navigate: (target: string) => { settingsAnchorRef.current = ''; hasUserNavigatedRef.current = true; return rendition.display(target); } };`,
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
if (process.env.REVIEW_ASSETS) {
    const { randomBytes } = await import('node:crypto');
    let opf = await zip.file('content.opf').async('string');
    for (let i = 0; i < 32; i++) {
        zip.file(
            `unused${i}.svg`,
            '<svg xmlns="http://www.w3.org/2000/svg"><!--' +
                randomBytes(192 * 1024).toString('base64') +
                '--></svg>',
        );
        opf = opf.replace(
            '</manifest>',
            `<item id="unused${i}" href="unused${i}.svg" media-type="image/svg+xml"/></manifest>`,
        );
    }
    zip.file('content.opf', opf);
}
const epub = process.env.READER_EPUB_PATH
    ? await readFile(process.env.READER_EPUB_PATH)
    : await zip.generateAsync({ type: 'nodebuffer', compression: 'DEFLATE' });
let origin;
const writes = [];
let saved = null;
let annotationFailure = false;
let annotationCount = 0;
const annotationOffsets = [];
let metadataDelay = 0;
let assetFailures = 0;
let assetRequests = 0;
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
            assetRequests++;
            if (assetFailures > 0) {
                assetFailures--;
                res.statusCode = 403;
                res.end('expired');
                return;
            }
            res.setHeader('Content-Type', 'application/epub+zip');
            res.end(epub);
            return;
        }
        if (url.pathname.endsWith('/reader/progress')) {
            if (req.method !== 'GET') {
                let body = '';
                for await (const chunk of req) body += chunk;
                const observation = JSON.parse(body);
                writes.push(observation);
                const { expected_user_id, ...fields } = observation;
                assert.equal(expected_user_id, 77);
                saved = readerProgressFixture(fields);
            }
            res.setHeader('Content-Type', 'application/json');
            const selected =
                saved &&
                saved.item_id === Number(url.searchParams.get('item_id')) &&
                saved.version_id === Number(url.searchParams.get('version_id'))
                    ? saved
                    : null;
            res.end(JSON.stringify(req.method === 'GET' ? selected : saved));
            return;
        }
        if (url.pathname.endsWith('/reader/annotations')) {
            const offset = Number(url.searchParams.get('offset'));
            annotationOffsets.push(offset);
            const annotations = Array.from({ length: annotationCount }, (_, i) =>
                readerAnnotationFixture({
                    id: i + 1,
                    item_id: Number(url.searchParams.get('item_id')),
                    version_id: Number(url.searchParams.get('version_id')),
                    format: 'epub',
                    annotation_type: 'bookmark',
                    locator: { format: 'epub', href: 'ch1.xhtml' },
                    note: `Saved annotation ${i + 1}`,
                    created_at: '2026-09-29 00:00:00',
                    updated_at: '2026-09-29 00:00:00',
                }),
            ).slice(offset, offset + 100);
            res.statusCode = annotationFailure ? 503 : 200;
            res.setHeader('Content-Type', 'application/json');
            res.end(
                JSON.stringify(
                    annotationFailure ? { message: 'Synthetic unavailable notes' } : annotations,
                ),
            );
            return;
        }
        if (url.pathname.startsWith('/api/')) {
            const id = Number(url.pathname.match(/reader\/versions\/(\d+)/)?.[1]);
            if (id === 1 && metadataDelay)
                await new Promise((resolve) => setTimeout(resolve, metadataDelay));
            const data = id
                ? readerMetadataFixture({
                      id,
                      title: `Reader settings fixture ${id}`,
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

const browser = await chromium.launch({ headless: true });
await new Promise((r) => server.listen(0, '127.0.0.1', r));
origin = `http://127.0.0.1:${server.address().port}`;
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
const ready = () =>
    page.waitForFunction(
        () =>
            window.__readerTest?.rendition?.location?.start?.cfi &&
            document.querySelector('iframe')?.contentDocument?.body?.textContent?.length > 100,
    );
try {
    await page.goto(origin + '/reader/1');
    await ready();
    await page.waitForTimeout(2800);
    assert.deepEqual(
        await page.evaluate(() =>
            window.__readerTest.book.spine.spineItems.map((section) => Boolean(section.document)),
        ),
        [true, true, false],
        'idle preparation loads only the next chapter',
    );
    await page.evaluate(() => window.__readerTest.navigate('ch2.xhtml'));
    await page.waitForTimeout(2800);
    const count = writes.length;
    const previous = writes.at(-1);
    await page.evaluate(() => window.__readerTest.rendition.next());
    await page.waitForTimeout(150);
    const departed = await page.evaluate(() => window.__readerTest.rendition.location.start.cfi);
    await page.goto(origin + '/outside-reader');
    await page.waitForTimeout(2800);
    assert.ok(writes.length > count, 'departure must flush pending progress to the server');
    assert.equal(writes.at(-1).locator.cfi, departed);
    const loss = {
        writesBefore: count,
        writesAfter: writes.length,
        previous: previous?.locator?.cfi,
        departed,
    };
    saved = readerProgressFixture({
        item_id: 1,
        version_id: 1,
        format: 'epub',
        locator: previous?.locator,
        progress_percent: previous?.progress_percent || 0,
    });
    annotationFailure = true;
    await page.goto(origin + '/reader/1');
    await ready();
    await page.waitForTimeout(400);
    const failed = await page.evaluate(() => ({
        href: window.__readerTest.rendition.location.start.href,
        cfi: window.__readerTest.rendition.location.start.cfi,
    }));
    annotationFailure = false;
    await page.reload();
    await ready();
    await page.waitForTimeout(400);
    const success = await page.evaluate(() => ({
        href: window.__readerTest.rendition.location.start.href,
        cfi: window.__readerTest.rendition.location.start.cfi,
    }));
    assert.equal(failed.href, 'ch2.xhtml');
    assert.equal(success.href, 'ch2.xhtml');
    annotationCount = 125;
    annotationOffsets.length = 0;
    await page.reload();
    await ready();
    const notesTab = page.getByRole('tab', { name: /^My notes\b/ });
    // The sidebar opens by itself on wide screens; open it if it did not.
    if (!(await notesTab.count()))
        await page.getByRole('button', { name: 'Contents and notes', exact: true }).click();
    await notesTab.click();
    await page.locator('[data-reader-annotation-id="125"]').waitFor();
    assert.match(await notesTab.innerText(), /125/, 'All 125 saved items are counted');
    assert.deepEqual(annotationOffsets, [0, 100]);
    metadataDelay = 600;
    await page.goto(origin + '/reader/1');
    await page.waitForTimeout(80);
    await page.evaluate(() => {
        history.pushState({}, '', '/reader/2');
        window.dispatchEvent(new PopStateEvent('popstate'));
    });
    await page.getByRole('heading', { name: 'Reader settings fixture 2', exact: true }).waitFor();
    await page.waitForTimeout(750);
    assert.equal(await page.getByText('Reader settings fixture 1', { exact: true }).count(), 0);
    metadataDelay = 0;
    annotationCount = 0;
    assetFailures = 2;
    assetRequests = 0;
    await page.addInitScript(() =>
        Object.defineProperty(navigator, 'connection', {
            value: { saveData: true, effectiveType: '4g' },
            configurable: true,
        }),
    );
    await page.reload();
    await page.getByRole('button', { name: 'Retry', exact: true }).waitFor();
    assert.equal(assetRequests, 2, 'one automatic retry, then manual recovery');
    await page.getByRole('button', { name: 'Retry', exact: true }).click();
    await ready();
    assert.equal(assetRequests, 3);
    await page.waitForTimeout(600);
    assert.equal(
        await page.evaluate(
            () =>
                window.__readerTest.book.spine.spineItems.filter((section) => section.document)
                    .length,
        ),
        1,
        'Save-Data disables speculative chapters',
    );
    console.log('ok - paginated annotations, stale metadata cancellation and bounded asset retry');
    const result = {
        loss,
        savedCfi: saved.locator?.cfi,
        withAnnotationFailure: failed,
        withoutAnnotationFailure: success,
    };
    await writeFile(path.join(directory, 'state-review.json'), JSON.stringify(result, null, 2));
    console.log(JSON.stringify(result));
} finally {
    await browser.close();
    await new Promise((r) => server.close(r));
}
