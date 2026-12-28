// Loopback-only real-reader coverage retained from the retired private-export probe.
// Canonical synthetic REST records, actual engines, no source injection or live auth.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { chmod, mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, expect } from '@playwright/test';
import {
    chooseDisplay,
    closeDisplay,
    openDisplay,
    openMore,
    setFullscreenViaMore,
} from './reader-display-browser-checks.mjs';
import { isPhone, openWorkspaceTab } from './reader-workspace-browser-checks.mjs';
import {
    readerAnnotationFixture,
    readerMetadataFixture,
    readerProgressFixture,
} from './fixtures/reader/records.mjs';

const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const tools = createRequire(
    process.env.READER_BROWSER_TOOLCHAIN || new URL('../package.json', import.meta.url),
);
const { build } = tools('esbuild');
const JSZip = tools('jszip');
const directory = await mkdtemp(path.join(tmpdir(), 'free-library-reader-location-'));
const evidence = process.env.READER_LOCATION_EVIDENCE || path.join(root, '.cache/reader-location');
const nonce = 'synthetic-location-nonce';
const token = 'synthetic-location-token';
const tocId = 'toc_' + 'a'.repeat(24);
const calls = [];
const passes = [];
const errors = [];
let origin, server, browser;

function syntheticPdf() {
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    const kids = [];
    for (let page = 1; page <= 30; page++) {
        const id = objects.length + 1;
        kids.push(`${id} 0 R`);
        const [width, height] = page % 5 === 0 ? [792, 612] : [612, 792];
        objects.push(
            `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${width} ${height}] /Resources << /Font << /F1 3 0 R >> >> /Contents ${id + 1} 0 R >>`,
        );
        const text = `BT /F1 24 Tf 48 ${height - 70} Td (Location fixture page ${page}) Tj ET\n`;
        objects.push(`<< /Length ${Buffer.byteLength(text)} >>\nstream\n${text}endstream`);
    }
    objects[1] = `<< /Type /Pages /Count 30 /Kids [${kids.join(' ')}] >>`;
    let pdf = '%PDF-1.4\n';
    const offsets = [0];
    objects.forEach((object, i) => {
        offsets.push(Buffer.byteLength(pdf));
        pdf += `${i + 1} 0 obj\n${object}\nendobj\n`;
    });
    const xref = Buffer.byteLength(pdf);
    pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
    pdf += offsets
        .slice(1)
        .map((offset) => `${String(offset).padStart(10, '0')} 00000 n \n`)
        .join('');
    pdf += `trailer << /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`;
    return Buffer.from(pdf);
}

async function syntheticEpub() {
    const zip = new JSZip();
    zip.file('mimetype', 'application/epub+zip', { compression: 'STORE' });
    zip.file(
        'style.css',
        'html { --fixture-resource-ready: loaded; } p { background-image: url(used.svg); }',
    );
    zip.file(
        'used.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="blue"/></svg>',
    );
    zip.file(
        'unused.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" width="500" height="500"><rect width="500" height="500" fill="red"/></svg>',
    );
    zip.file(
        'META-INF/container.xml',
        '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="book.opf" media-type="application/oebps-package+xml"/></rootfiles></container>',
    );
    zip.file(
        'book.opf',
        '<?xml version="1.0"?><package version="2.0" unique-identifier="id" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Location fixture</dc:title><dc:identifier id="id">location-fixture</dc:identifier><dc:language>en</dc:language></metadata><manifest><item id="toc" href="toc.ncx" media-type="application/x-dtbncx+xml"/><item id="chapter" href="chapter.xhtml" media-type="application/xhtml+xml"/><item id="style" href="style.css" media-type="text/css"/><item id="used" href="used.svg" media-type="image/svg+xml"/><item id="unused" href="unused.svg" media-type="image/svg+xml"/></manifest><spine toc="toc"><itemref idref="chapter"/></spine></package>',
    );
    zip.file(
        'toc.ncx',
        '<?xml version="1.0"?><ncx version="2005-1" xmlns="http://www.daisy.org/z3986/2005/ncx/"><head/><docTitle><text>Fixture</text></docTitle><navMap><navPoint id="chapter" playOrder="1"><navLabel><text>EPUB chapter</text></navLabel><content src="chapter.xhtml"/></navPoint></navMap></ncx>',
    );
    zip.file(
        'chapter.xhtml',
        '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"><head><title>Chapter</title><link rel="stylesheet" href="style.css"/></head><body><h1>EPUB chapter</h1><img id="fixture-image" src="used.svg" width="10" height="10" alt="Synthetic resource"/>' +
            Array.from(
                { length: 80 },
                (_, i) =>
                    `<p id="p${i}">Paragraph ${i + 1}: an actual EPUB reading fixture with selectable text and shared locations. The reader should resume the chosen passage.</p>`,
            ).join('') +
            '</body></html>',
    );
    return zip.generateAsync({ type: 'nodebuffer' });
}

async function showControls(page) {
    await page.locator('[data-free-library-reader-shell]').focus();
    await page.keyboard.press('Shift');
}

// Wide screens share from the header's Share button; phones from the More sheet.
const shareDialog = (page) => page.getByRole('dialog', { name: /^Share/ });

async function openShare(page) {
    await showControls(page);
    if (isPhone(page))
        await (
            await openMore(page)
        )
            .getByRole('button', { name: 'Share this place', exact: true })
            .click();
    else await page.locator('header').getByRole('button', { name: 'Share', exact: true }).click();
    const dialog = shareDialog(page);
    await dialog.waitFor();
    await expect(shareLink(dialog)).not.toHaveValue('');
    return dialog;
}

const closeShare = (page) =>
    shareDialog(page).getByRole('button', { name: 'Close', exact: true }).click();
const shareLink = (dialog) => dialog.getByRole('textbox', { name: 'Share link', exact: true });
const waitPdfPage = (page, number) =>
    page.locator(`[data-reader-page-number="${number}"] canvas`).waitFor();

// The PDF's page view is the "Pages" choice in the Display dialog.
async function choosePdfView(page, name) {
    await showControls(page);
    await chooseDisplay(page, 'Pages', name);
    // The panel sits over the place bar; close it before reading.
    await closeDisplay(page);
}

async function openBookSearch(page, query) {
    await showControls(page);
    await page
        .getByRole('button', { name: 'Search', exact: true })
        .filter({ visible: true })
        .first()
        .click();
    const panel = page.getByRole('search', { name: 'Search book text', exact: true });
    await panel.getByRole('textbox', { name: 'Search book text', exact: true }).fill(query);
    const find = panel.getByRole('button', { name: 'Find', exact: true });
    await expect(find).toBeEnabled();
    await find.click();
    await expect(panel.locator('ol button')).toHaveCount(1);
    // The progress line is empty once the search has finished.
    await expect(panel.locator('p[role="status"]')).toHaveText('');
    await expect(panel.locator('span[role="status"]')).toHaveText('1 match');
    return panel;
}

async function screenshot(page, name) {
    const target = path.join(evidence, name + '.png');
    await page.screenshot({ path: target });
    await chmod(target, 0o600);
}

async function freshPage(guest = false) {
    const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    await context.route('**/*', (route) =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort(),
    );
    await context.addInitScript((recipient) => {
        window.__locationFixtureGuest = recipient;
        Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: {
                writeText: async (text) => {
                    window.__locationFixtureClipboard = text;
                },
            },
        });
    }, guest);
    const page = await context.newPage();
    page.setDefaultTimeout(15000);
    page.on('pageerror', (error) => errors.push(error.message));
    return page;
}

try {
    await mkdir(evidence, { recursive: true, mode: 0o700 });
    const pdf = syntheticPdf();
    const epub = await syntheticEpub();
    await build({
        stdin: {
            contents: `import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter,Routes,Route}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';import{SettingsProvider}from'./src/contexts/SettingsContext.tsx';const guest=window.__locationFixtureGuest;const settings={library_page_url:location.origin+'/',is_logged_in:!guest,user_id:guest?0:17,rest_nonce:guest?'':'${nonce}'};window.freeLibrarySettings=settings;apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/api/'));if(!guest)apiFetch.use(apiFetch.createNonceMiddleware('${nonce}'));createRoot(document.getElementById('root')).render(<SettingsProvider settings={settings}><BrowserRouter><Routes><Route path='/reader/:versionId' element={<Reader/>}/></Routes></BrowserRouter></SettingsProvider>);`,
            sourcefile: 'reader-location-fixture.tsx',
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
    server = createServer(async (req, res) => {
        try {
            const url = new URL(req.url, origin);
            const owner = req.headers['x-wp-nonce'] === nonce;
            const hasToken = req.headers['x-free-library-share-token'] === token;
            const method = req.headers['x-http-method-override'] || req.method;
            if (url.pathname.startsWith('/api/')) {
                calls.push({ path: url.pathname, method, owner, tokenMatches: hasToken });
                res.setHeader('Content-Type', 'application/json');
                const version = url.pathname.match(/\/reader\/versions\/(111|112|113)$/);
                if (version) {
                    const id = Number(version[1]);
                    if (id === 111 && !owner && !hasToken) {
                        res.statusCode = 404;
                        res.end('{"code":"reader_item_not_found"}');
                        return;
                    }
                    const format = id === 112 ? 'epub' : 'pdf';
                    const data = readerMetadataFixture({
                        id,
                        itemId: 12,
                        format,
                        title: 'Location fixture',
                        assetUrl: `${origin}/assets/${id}`,
                    });
                    if (id === 111) {
                        data.item.visibility = 'private';
                        data.item.can_share = owner;
                    }
                    if (format === 'pdf')
                        data.toc = [
                            {
                                id: tocId,
                                label: 'Chapter nine',
                                target: { type: 'pdf', page: 9 },
                                children: [],
                            },
                        ];
                    res.end(JSON.stringify(data));
                    return;
                }
                if (url.pathname === '/api/share-links' && method === 'GET') {
                    assert.ok(owner);
                    res.end(
                        JSON.stringify({
                            links: [],
                            earlier: false,
                            may_create: true,
                            visible: null,
                        }),
                    );
                    return;
                }
                if (url.pathname === '/api/items/12/share' && method === 'GET') {
                    assert.ok(owner);
                    res.end(
                        JSON.stringify({
                            visibility: 'private',
                            sharing_token: token,
                            shared_users: [],
                        }),
                    );
                    return;
                }
                if (url.pathname.endsWith('/reader/annotations') && method === 'GET') {
                    res.end(
                        JSON.stringify(
                            url.searchParams.get('version_id') === '113'
                                ? [
                                      readerAnnotationFixture({
                                          id: 42,
                                          user_id: 17,
                                          item_id: 12,
                                          version_id: 113,
                                          format: 'pdf',
                                          annotation_type: 'highlight',
                                          selected_text: 'Saved test highlight',
                                          locator: {
                                              format: 'pdf',
                                              page: 23,
                                              page_count: 30,
                                              highlight_rects: [
                                                  {
                                                      page: 23,
                                                      x: 0.1,
                                                      y: 0.5,
                                                      width: 0.5,
                                                      height: 0.03,
                                                  },
                                              ],
                                          },
                                      }),
                                  ]
                                : [],
                        ),
                    );
                    return;
                }
                if (url.pathname.endsWith('/reader/progress')) {
                    if (method === 'GET') {
                        // As WordPress answers a progress read with no saved place.
                        res.statusCode = 204;
                        res.end();
                        return;
                    }
                    let body = '';
                    for await (const chunk of req) body += chunk;
                    const fields = JSON.parse(body);
                    assert.equal(fields.expected_user_id, 17);
                    delete fields.expected_user_id;
                    res.end(JSON.stringify(readerProgressFixture({ ...fields, user_id: 17 })));
                    return;
                }
                if (method !== 'GET') {
                    res.statusCode = 405;
                    res.end('{}');
                    return;
                }
                res.end('[]');
                return;
            }
            if (/^\/assets\/(111|112|113)$/.test(url.pathname)) {
                const isEpub = url.pathname.endsWith('/112');
                res.setHeader('Content-Type', isEpub ? 'application/epub+zip' : 'application/pdf');
                res.setHeader('Cache-Control', 'private, no-store');
                res.end(isEpub ? epub : pdf);
                return;
            }
            if (url.pathname.endsWith('/pdf.worker.min.mjs')) {
                res.setHeader('Content-Type', 'text/javascript');
                res.end(
                    await readFile(
                        path.join(root, 'node_modules/pdfjs-dist/build/pdf.worker.min.mjs'),
                    ),
                );
                return;
            }
            if (url.pathname.startsWith('/reader-fonts/')) {
                res.setHeader('Content-Type', 'font/woff2');
                res.end(
                    await readFile(path.join(root, 'free-library/build', url.pathname.slice(1))),
                );
                return;
            }
            const file = {
                '/main.js': ['text/javascript', path.join(directory, 'main.js')],
                '/main.css': ['text/css', path.join(directory, 'main.css')],
                '/style.css': ['text/css', path.join(root, 'free-library/build/index.css')],
            }[url.pathname];
            if (file) {
                res.setHeader('Content-Type', file[0]);
                res.end(await readFile(file[1]));
                return;
            }
            if (!url.pathname.startsWith('/reader/')) {
                res.statusCode = 404;
                res.end();
                return;
            }
            res.setHeader('Content-Type', 'text/html');
            res.end(
                '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/main.css"><style>body{margin:0}#root{height:100vh}</style></head><body><div id="root" class="free-library-app-scope"></div><script type="module" src="/main.js"></script></body></html>',
            );
        } catch (error) {
            res.statusCode = 500;
            res.end(String(error));
        }
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    browser = await chromium.launch({ headless: true });
    const page = await freshPage();

    await page.goto(origin + '/reader/113?reader_page=7');
    await waitPdfPage(page, 7);
    // Book pairing shows page 7 in the 6-7 spread; Next opens 8-9.
    await choosePdfView(page, 'Two pages');
    await page.waitForFunction(
        () => !!document.querySelector('.react-pdf__Page[data-page-number="9"] canvas'),
    );
    await page.evaluate(() => {
        window.__preloadedCanvas = document.querySelector(
            '.react-pdf__Page[data-page-number="9"] canvas',
        );
    });
    await page.getByRole('toolbar').getByRole('button', { name: 'Next page', exact: true }).click();
    await waitPdfPage(page, 9);
    assert.equal(
        await page.evaluate(
            () =>
                window.__preloadedCanvas ===
                document.querySelector('[data-reader-page-number="9"] canvas'),
        ),
        true,
        'Next spread reuses its actual preloaded canvas.',
    );
    await choosePdfView(page, 'Scroll');
    await waitPdfPage(page, 9);
    assert.ok(
        (await page.locator('canvas').count()) < 12,
        'Thirty-page scroll retains bounded raster work.',
    );
    assert.equal(
        await page.locator('[data-reader-page-number]').count(),
        30,
        'Small-document placeholders retain every page; canvas work stays bounded.',
    );
    const publicStart = calls.length;
    const publicDialog = await openShare(page);
    assert.equal(await shareLink(publicDialog).inputValue(), origin + '/reader/113?reader_page=8');
    assert.ok(!calls.slice(publicStart).some((call) => call.path.endsWith('/share')));
    await closeShare(page);
    await page.reload();
    await waitPdfPage(page, 7);
    await showControls(page);
    const display = await openDisplay(page);
    assert.equal(
        await display
            .getByRole('group', { name: 'Pages', exact: true })
            .getByRole('button', { name: 'Scroll', exact: true })
            .getAttribute('aria-pressed'),
        'true',
    );
    await page.keyboard.press('Escape');
    assert.equal(await page.locator('[data-reader-overlay-panel]').count(), 0);
    const viewport = page.getByRole('region', { name: 'PDF document', exact: true });
    await viewport.focus();
    const beforeKeyScroll = await viewport.evaluate((element) => element.scrollTop);
    await page.keyboard.press('PageDown');
    await expect
        .poll(() => viewport.evaluate((element) => element.scrollTop))
        .toBeGreaterThan(beforeKeyScroll);
    passes.push(
        'real preloaded canvas identity, thirty-page bounded raster work, retained position/preference, Escape and native PageDown',
    );

    await page.goto(origin + '/reader/113?annotation=42');
    await waitPdfPage(page, 23);
    await page.getByText('Location fixture page 23', { exact: true }).first().waitFor();
    // A saved highlight is named by its note, else its text (LIB-R-126). The sidebar
    // is open on My notes from the URL: tapping the highlight
    // keeps it selected (the address keeps ?annotation=) and does not jump.
    await page.getByRole('button', { name: 'Saved test highlight', exact: true }).click();
    await expect(page).toHaveURL(/[?&]annotation=42\b/);
    await waitPdfPage(page, 23);
    // With the sidebar closed, the same tap opens the anchored popover.
    await page.getByRole('button', { name: 'Contents and notes', exact: true }).click();
    await page.getByRole('button', { name: 'Saved test highlight', exact: true }).click();
    const highlightPopover = page.locator('[data-reader-popover]');
    await expect(highlightPopover).toBeVisible();
    assert.equal(await highlightPopover.getAttribute('aria-modal'), null);
    await expect(
        highlightPopover.getByRole('button', { name: 'Edit note', exact: true }),
    ).toBeVisible();
    await expect(page).toHaveURL(/[?&]annotation=42\b/);
    await highlightPopover.getByRole('button', { name: 'Show in My notes', exact: true }).click();
    await expect(highlightPopover).toBeHidden();
    await expect(page.locator('[data-reader-annotation-id="42"]')).toBeVisible();
    // The place line reads "chapter · page 23 of 30".
    const pageLabel = page
        .getByRole('toolbar', { name: 'PDF reader controls', exact: true })
        .locator('p');
    await expect(pageLabel).toContainText('page 23 of 30');
    await page.evaluate(() => {
        const textarea = document.createElement('textarea');
        textarea.id = 'location-fixture-note';
        document.body.append(textarea);
        textarea.focus();
    });
    await page.keyboard.press('ArrowRight');
    await expect(pageLabel).toContainText('page 23 of 30');
    await page.evaluate(() => document.getElementById('location-fixture-note').remove());
    passes.push(
        'distant saved-highlight tap selects without jumping and its popover returns to the card; text input does not turn pages',
    );

    // On a phone the same tap opens the modal sheet instead of the popover.
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto(origin + '/reader/113?reader_page=23');
    await waitPdfPage(page, 23);
    await page
        .getByRole('button', { name: 'Saved test highlight', exact: true })
        .filter({ visible: true })
        .first()
        .click();
    const highlightSheet = page.locator('[data-reader-popover][data-reader-overlay-sheet]');
    await expect(highlightSheet).toBeVisible();
    assert.equal(await highlightSheet.getAttribute('aria-modal'), 'true');
    await highlightSheet.getByRole('button', { name: 'Show in My notes', exact: true }).click();
    await expect(page.locator('[data-reader-annotation-id="42"]')).toBeVisible();
    await page.setViewportSize({ width: 1440, height: 900 });

    await page.goto(origin + '/reader/111?reader_page=9');
    await waitPdfPage(page, 9);
    const privateDialog = await openShare(page);
    // Whoever looks after a private work passes on its plain address, and makes links for others below it.
    const plainLink = origin + '/reader/111?reader_page=9';
    await expect(shareLink(privateDialog)).toHaveValue(plainLink);
    await expect(
        privateDialog.getByRole('button', { name: 'New link', exact: true }),
    ).toBeVisible();
    await privateDialog.getByText('Send via…', { exact: true }).click();
    assert.ok((await privateDialog.locator('a[target="_blank"]').count()) > 0);
    await privateDialog.getByRole('button', { name: 'Copy link', exact: true }).click();
    assert.equal(await page.evaluate(() => window.__locationFixtureClipboard), plainLink);
    await screenshot(page, 'private-share');
    await closeShare(page);
    // Contents entries keep Share in their actions disclosure.
    await openWorkspaceTab(page, 'Contents');
    await page.locator('summary[aria-label="Actions for Chapter nine"]').click();
    await page.getByRole('button', { name: 'Share from Chapter nine', exact: true }).click();
    await expect(shareLink(shareDialog(page))).toHaveValue(`${origin}/reader/111?toc=${tocId}`);
    await closeShare(page);
    await showControls(page);
    await setFullscreenViaMore(page, true);
    await openShare(page);
    await screenshot(page, 'fullscreen-share');
    await closeShare(page);
    await showControls(page);
    await setFullscreenViaMore(page, false);
    passes.push(
        'private page/TOC sharing without its earlier link, clipboard, social links and fullscreen dialog',
    );

    // A link from before there were links with a name goes on working, and is passed on as it came.
    const privateLink = plainLink + '#share_token=' + token;
    const recipient = await freshPage(true);
    const recipientStart = calls.length;
    await recipient.goto(privateLink);
    await waitPdfPage(recipient, 9);
    assert.ok(
        !recipient.url().includes(token),
        'Fresh recipient scrubs the token from the visible URL.',
    );
    assert.ok(
        calls
            .slice(recipientStart)
            .some(
                (call) =>
                    call.path.endsWith('/reader/versions/111') && call.tokenMatches && !call.owner,
            ),
        'Fresh recipient forwards the fragment token to the metadata request.',
    );
    const recipientDialog = await openShare(recipient);
    assert.equal(
        await recipientDialog.getByRole('button', { name: 'Manage access', exact: true }).count(),
        0,
    );
    await expect(shareLink(recipientDialog)).toHaveValue(privateLink);
    await closeShare(recipient);
    await recipient.goto(origin + '/reader/113?toc=' + tocId);
    await waitPdfPage(recipient, 9);
    await recipient.setViewportSize({ width: 390, height: 844 });
    const mobileDialog = await openShare(recipient);
    assert.ok(!(await shareLink(mobileDialog).inputValue()).includes('share_token'));
    const bounds = await mobileDialog.boundingBox();
    assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= 391);
    assert.equal(
        await recipient.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        true,
    );
    await screenshot(recipient, 'public-mobile-share');
    passes.push(
        'fresh private recipient token forwarding/scrubbing and no management grant; public TOC start/mobile dialog',
    );
    await recipient.context().close();

    await page.goto(origin + '/reader/112');
    // The entry's Share sits behind its "Actions for" disclosure; its presence shows the
    // chapter is listed.
    await page.locator('summary[aria-label="Actions for EPUB chapter"]').waitFor();
    const epubControls = page.getByRole('toolbar', { name: 'EPUB reader controls', exact: true });
    const epubLocation = epubControls.getByText(/page [1-9]\d* of [1-9]\d*/);
    await epubLocation.waitFor();
    await expect
        .poll(() =>
            page
                .frameLocator('iframe')
                .locator('#fixture-image')
                .evaluate((image) => ({
                    ready: image.complete && image.naturalWidth === 10,
                    source: image.getAttribute('src')?.startsWith('blob:'),
                    styles: image.ownerDocument.defaultView
                        .getComputedStyle(image.ownerDocument.documentElement)
                        .getPropertyValue('--fixture-resource-ready')
                        .trim(),
                })),
        )
        .toEqual({ ready: true, source: true, styles: 'loaded' });
    passes.push('actual SDK chapter resource hooks load manifest CSS and decode its managed image');
    const epubDialog = await openShare(page);
    const initialLink = await shareLink(epubDialog).inputValue();
    assert.match(new URL(initialLink).searchParams.get('cfi') || '', /^epubcfi\(/);
    await closeShare(page);
    const beforePageTurn = await epubLocation.innerText();
    await epubControls.getByRole('button', { name: 'Next page', exact: true }).click();
    await expect(epubLocation).not.toHaveText(beforePageTurn);
    await openShare(page);
    const epubLink = await shareLink(shareDialog(page)).inputValue();
    assert.notEqual(
        new URL(epubLink).searchParams.get('cfi'),
        new URL(initialLink).searchParams.get('cfi'),
        'The shared CFI follows actual page navigation.',
    );
    await closeShare(page);
    const epubRecipient = await freshPage(true);
    await epubRecipient.goto(epubLink);
    await epubRecipient
        .getByRole('toolbar', { name: 'EPUB reader controls', exact: true })
        .getByText(/page [1-9]\d* of [1-9]\d*/)
        .waitFor();
    const reopened = await openShare(epubRecipient);
    assert.equal(
        new URL(await shareLink(reopened).inputValue()).searchParams.get('cfi'),
        new URL(epubLink).searchParams.get('cfi'),
        'Fresh EPUB recipient retains the chosen CFI.',
    );
    await screenshot(epubRecipient, 'epub-cfi-share');
    await epubRecipient.context().close();
    passes.push(
        'actual EPUB navigation produces a noninitial CFI and a fresh recipient reopens it',
    );

    await page.goto(origin + '/reader/113?reader_page=7');
    await waitPdfPage(page, 7);
    const pdfSearch = await openBookSearch(page, 'Location fixture page 9');
    await expect(pdfSearch.locator('ol button')).toContainText('Page 9');
    await pdfSearch.locator('ol button').click();
    await waitPdfPage(page, 9);
    await expect(
        page.locator('[data-reader-page-number="9"] .fl-reader-search-hit-active'),
    ).toHaveText('Location fixture page 9');
    await screenshot(page, 'pdf-search');
    await pdfSearch.getByRole('button', { name: 'Close book search', exact: true }).click();
    await expect(page.locator('.fl-reader-search-hit-active')).toHaveCount(0);
    passes.push('actual PDF SDK search maps the exact text span and page, paints it and clears it');

    await page.goto(origin + '/reader/112');
    // The entry's Share sits behind its "Actions for" disclosure; its presence shows the
    // chapter is listed.
    await page.locator('summary[aria-label="Actions for EPUB chapter"]').waitFor();
    const chapter = page.frameLocator('iframe');
    await chapter.locator('#p59').waitFor({ state: 'attached' });
    const searchLocation = page
        .getByRole('toolbar', { name: 'EPUB reader controls', exact: true })
        .getByText(/page [1-9]\d* of [1-9]\d*/);
    await searchLocation.waitFor();
    const beforeSearchLocation = await searchLocation.innerText();
    const originalFrame = await page.locator('iframe').elementHandle();
    const originalText = await chapter
        .locator('#p59')
        .evaluateHandle((element) => element.firstChild);
    try {
        const search = await openBookSearch(page, 'Paragraph 60:');
        await search.locator('ol button').click();
        await expect(chapter.locator('#p59')).toBeInViewport({ ratio: 0.1 });
        await expect(searchLocation).not.toHaveText(beforeSearchLocation);
        await expect
            .poll(() =>
                chapter.locator('body').evaluate((element) => {
                    const active =
                        element.ownerDocument.defaultView.CSS?.highlights?.get('fl-search-active');
                    return active ? Array.from(active, (range) => range.toString()) : [];
                }),
            )
            .toEqual(['Paragraph 60:']);
        assert.equal(
            await page
                .locator('iframe')
                .evaluate((element, previous) => element === previous, originalFrame),
            true,
        );
        assert.equal(
            await chapter
                .locator('#p59')
                .evaluate((element, previous) => element.firstChild === previous, originalText),
            true,
        );
        await screenshot(page, 'epub-search');
        await search.getByRole('button', { name: 'Close book search', exact: true }).click();
        await expect
            .poll(() =>
                chapter
                    .locator('body')
                    .evaluate(
                        (element) =>
                            element.ownerDocument.defaultView.CSS?.highlights?.has(
                                'fl-search-active',
                            ) || false,
                    ),
            )
            .toBe(false);
    } finally {
        await originalFrame?.dispose();
        await originalText.dispose();
    }
    passes.push(
        'actual EPUB raw-XML search produces a native CFI and CSS highlight without replacing the frame or passage text',
    );
    assert.ok(
        !calls.some(
            (call) => call.method !== 'GET' && /\/(?:share|annotations)(?:\/|$)/.test(call.path),
        ),
        'Location sharing performs no annotation or access mutation.',
    );
    assert.deepEqual(errors, []);
    const report = {
        browser: browser.version(),
        passes,
        errors,
        scope: 'synthetic loopback source/engine proof; no server authentication or package/support claim',
    };
    await writeFile(path.join(evidence, 'report.json'), JSON.stringify(report, null, 2) + '\n', {
        mode: 0o600,
    });
    console.log(JSON.stringify({ evidence, ...report }, null, 2));
} catch (error) {
    const failedPage = browser?.contexts().at(-1)?.pages().at(-1);
    if (failedPage) await screenshot(failedPage, 'failure').catch(() => {});
    await writeFile(
        path.join(evidence, 'report.json'),
        JSON.stringify({ passes, errors, failure: String(error) }, null, 2) + '\n',
        { mode: 0o600 },
    ).catch(() => {});
    throw error;
} finally {
    await browser?.close();
    if (server) await new Promise((resolve) => server.close(resolve));
    await rm(directory, { recursive: true, force: true });
}
