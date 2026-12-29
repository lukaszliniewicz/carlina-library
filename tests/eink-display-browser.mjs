// Parent-owned loopback checks: actual Library components, EPUB/PDF engines and portals.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile, writeFile, mkdir } from 'node:fs/promises';
import { createRequire } from 'node:module';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium, expect } from '@playwright/test';
import { readerMetadataFixture } from './fixtures/reader/records.mjs';
import { setupResponse } from './fixtures/eink/setup.mjs';
import { closeDisplay, openDisplay, openMore } from './reader-display-browser-checks.mjs';
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const JSZip = require('jszip');
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const directory = path.join(root, '.cache/eink-browser');
await mkdir(directory, { recursive: true, mode: 0o700 });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/eink/entry.tsx'),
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
        (error, stats) =>
            error || stats.hasErrors()
                ? reject(error || new Error(stats.toString({ all: false, errors: true })))
                : resolve(),
    ),
);

const zip = new JSZip();
zip.file('mimetype', 'application/epub+zip');
zip.file(
    'META-INF/container.xml',
    '<container xmlns="urn:oasis:names:tc:opendocument:xmlns:container" version="1.0"><rootfiles><rootfile full-path="content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>',
);
zip.file(
    'content.opf',
    '<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="id"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="id">eink-fixture</dc:identifier><dc:title>Reading on paper</dc:title><dc:language>en</dc:language></metadata><manifest><item id="nav" href="nav.xhtml" properties="nav" media-type="application/xhtml+xml"/><item id="chapter" href="chapter.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="chapter"/></spine></package>',
);
zip.file(
    'nav.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><head><title>Contents</title></head><body><nav epub:type="toc"><ol><li><a href="chapter.xhtml">Reading on paper</a><ol><li><a href="chapter.xhtml#chapter-details">Chapter details</a><ol><li><a href="chapter.xhtml#reading-notes">Reading notes</a></li></ol></li></ol></li></ol></nav></body></html>',
);
zip.file(
    'chapter.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>Reading on paper</title><style>p,pre,code{color:#ccc;background:#333}</style></head><body><h1>Reading on paper</h1><pre><code>Readable code keeps its monospace font.</code></pre><p><a href="#note" style="text-decoration:none">A linked note</a></p><p id="note">The publisher keeps this link unadorned.</p><p><sup><a href="#note">1</a></sup></p><h2 id="chapter-details">Chapter details</h2><h3 id="reading-notes">Reading notes</h3>' +
        Array.from(
            { length: 80 },
            (_, i) =>
                `<p>Passage ${i + 1}. Clear words and visible controls make reading comfortable. A library keeps editions, notes and discoveries together.</p>`,
        ).join('') +
        '</body></html>',
);
const epub = await zip.generateAsync({ type: 'nodebuffer' });
// Two synthetic pages, including a genuine image-only page (no text/OCR layer).
const gray = Buffer.from(
    Array.from({ length: 160 * 240 }, (_, i) => (Math.floor(i / 160) % 18 < 3 ? 150 : 235)),
);
const objects = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R 5 0 R] /Count 2 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 400 600] /Resources << /Font << /F1 7 0 R >> >> /Contents 4 0 R >>',
    '<< /Length 85 >>\nstream\nBT /F1 20 Tf 0.6 g 30 550 Td (Faint but readable PDF page) Tj ET\nendstream',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 400 600] /Resources << /XObject << /Scan 8 0 R >> >> /Contents 6 0 R >>',
    '<< /Length 30 >>\nstream\nq 400 0 0 600 0 0 cm /Scan Do Q\nendstream',
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    `<< /Type /XObject /Subtype /Image /Width 160 /Height 240 /ColorSpace /DeviceGray /BitsPerComponent 8 /Length ${gray.length} >>\nstream\n${gray.toString('latin1')}\nendstream`,
];
let pdfText = '%PDF-1.4\n';
const offsets = [0];
objects.forEach((object, i) => {
    offsets.push(Buffer.byteLength(pdfText, 'latin1'));
    pdfText += `${i + 1} 0 obj\n${object}\nendobj\n`;
});
const xref = Buffer.byteLength(pdfText, 'latin1');
pdfText +=
    `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n` +
    offsets
        .slice(1)
        .map((n) => `${String(n).padStart(10, '0')} 00000 n \n`)
        .join('') +
    `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`;
const pdf = Buffer.from(pdfText, 'latin1');
let origin;
const item = {
    id: 10,
    title: 'Reading on paper',
    slug: 'reading-on-paper',
    item_author: 'A. Reader',
    item_type: 'book',
    item_description: 'A synthetic catalogue record.',
    visibility: 'public',
    date_display: '2026',
    available_versions: [],
    available_languages: ['en'],
    resource_languages: ['en'],
    terms: { type: [{ slug: 'book', name: 'Book' }] },
};
const catalogueTypes = ['Book', 'Article', 'Video', 'Audio'].map((name) => ({
    name,
    slug: name.toLowerCase(),
}));
const catalogueItems = catalogueTypes.map((type, index) => ({
    ...item,
    id: item.id + index,
    title: index ? `Synthetic ${type.name}` : item.title,
    item_type: type.slug,
    terms: { type: [type] },
}));
catalogueItems.push(
    { ...item, id: 14, title: 'Fifth cover palette' },
    { ...item, id: 15, title: 'Original cover artwork', thumbnail_url: '/cover.svg' },
);
const server = createServer(async (req, res) => {
    try {
        const url = new URL(req.url, origin);
        if (url.pathname === '/cover.svg') {
            res.setHeader('Content-Type', 'image/svg+xml');
            res.end(
                '<svg xmlns="http://www.w3.org/2000/svg" width="200" height="300"><rect width="200" height="300" fill="#be123c"/><circle cx="100" cy="150" r="65" fill="#2563eb"/></svg>',
            );
            return;
        }
        if (url.pathname === '/book.epub') {
            res.setHeader('Content-Type', 'application/epub+zip');
            res.end(epub);
            return;
        }
        if (url.pathname === '/book.pdf') {
            res.setHeader('Content-Type', 'application/pdf');
            res.end(pdf);
            return;
        }
        if (url.pathname.endsWith('/pdfjs-dist/build/pdf.worker.min.mjs')) {
            res.setHeader('Content-Type', 'application/javascript');
            res.end(
                await readFile(path.join(root, 'node_modules/pdfjs-dist/build/pdf.worker.min.mjs')),
            );
            return;
        }
        if (
            url.pathname === '/style.css' ||
            url.pathname === '/setup.css' ||
            url.pathname === '/main.js' ||
            url.pathname === '/display.js'
        ) {
            res.setHeader(
                'Content-Type',
                url.pathname.endsWith('.css') ? 'text/css' : 'application/javascript',
            );
            res.end(
                await readFile(
                    url.pathname === '/main.js'
                        ? path.join(directory, 'main.js')
                        : path.join(
                              root,
                              'free-library/build',
                              url.pathname === '/style.css' ? 'index.css' : url.pathname.slice(1),
                          ),
                ),
            );
            return;
        }
        if (/\.(?:js|mjs|wasm)$/.test(url.pathname)) {
            res.setHeader(
                'Content-Type',
                url.pathname.endsWith('.wasm') ? 'application/wasm' : 'application/javascript',
            );
            res.end(await readFile(path.join(directory, path.basename(url.pathname))));
            return;
        }
        if (url.pathname.startsWith('/api/')) {
            res.setHeader('Content-Type', 'application/json');
            const id = Number(url.pathname.match(/reader\/versions\/(\d+)/)?.[1]);
            let data = [];
            if (url.pathname.includes('/setup/'))
                data = setupResponse(
                    url.pathname.split('/setup/')[1],
                    url.searchParams.get('preset_id') || 'personal_vault',
                );
            else if (url.pathname.endsWith('/collections/1'))
                data = { id: 1, title: 'Display collection', items: [{ id: item.id }] };
            else if (id)
                data = readerMetadataFixture({
                    id,
                    format: id === 2 ? 'pdf' : 'epub',
                    title: id === 2 ? 'PDF visibility sample' : 'Reading on paper',
                    assetUrl: origin + (id === 2 ? '/book.pdf' : '/book.epub'),
                });
            else if (url.pathname.endsWith('/reader/progress')) {
                // As WordPress answers a progress read with no saved place.
                res.statusCode = 204;
                res.end();
                return;
            } else if (url.pathname.endsWith('/items')) {
                data = catalogueItems;
                res.setHeader('X-WP-Total', String(catalogueItems.length));
                res.setHeader('X-WP-TotalPages', '1');
            } else if (url.pathname.endsWith('/items/facets'))
                data = {
                    type: catalogueTypes.map(({ slug }) => ({
                        value: slug,
                        count: catalogueItems.filter((record) => record.item_type === slug).length,
                    })),
                    content_category: [],
                    language: [{ value: 'en', count: catalogueItems.length }],
                    author: [],
                };
            else if (url.pathname.endsWith('/taxonomies/type/terms')) data = catalogueTypes;
            else if (url.pathname.endsWith('/highlights'))
                data = {
                    items: [item],
                    settings: { enabled: true, mode: 'carousel', limit: 8 },
                };
            res.end(JSON.stringify(data));
            return;
        }
        const base = url.pathname.startsWith('/cms/') ? '/cms/' : '/';
        const isSetup = url.pathname.endsWith('/setup');
        res.setHeader('Content-Type', 'text/html; charset=utf-8');
        res.end(
            `<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/setup.css"><script>window.freeLibraryDisplaySettings={installationUrl:location.origin+'${base}',storagePolicy:'allowed'};window.freeLibrarySettings={library_page_url:location.origin+'/',is_logged_in:${isSetup},user_id:${isSetup ? 1 : 0},can_manage_settings:${isSetup},setup_css_url:${JSON.stringify('/setup.css')},rest_url:location.origin+'/api/',rest_nonce:'synthetic',types_config:[],features:{}};window.IARFAppearanceV1={version:'1.0.0',scope:'document',getState:()=>({preference:'dark',mode:'dark',persistence:'available'}),subscribe:(f)=>{f(window.IARFAppearanceV1.getState());return()=>{}},setPreference:()=>false};</script><script src="/display.js"></script><style>body{margin:0;font-family:Arial;background:#101820;color:#fff}#host-shell{background:#111;color:#fff;padding:12px}#free-library-app-root{min-height:90vh}</style></head><body><aside id="host-shell">Host application · unchanged</aside><div id="free-library-app-root"></div><script type="module" src="/main.js"></script></body></html>`,
        );
    } catch (error) {
        res.statusCode = 500;
        res.end(String(error));
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
origin = `http://127.0.0.1:${server.address().port}`;
await writeFile(path.join(directory, 'origin'), origin);
if (process.env.EINK_REVIEW) {
    console.log('E-ink review fixture: ' + origin);
} else {
    const browser = await chromium.launch({ headless: true });
    const context = await browser.newContext({ viewport: { width: 1100, height: 900 } });
    await context.addInitScript(() => {
        if (!localStorage.getItem('free-library-reading-preferences-v1'))
            localStorage.setItem(
                'free-library-reading-preferences-v1',
                JSON.stringify({
                    surfaceTone: 'warm',
                    customBackground: '#eee4d5',
                    pageMode: 'spread',
                }),
            );
        if (!localStorage.getItem('free-library-pdf-view'))
            localStorage.setItem('free-library-pdf-view', 'spread');
    });
    const page = await context.newPage();
    let sortSnapshot = 0;
    const checkSortAlignment = async () => {
        const select = page.locator('select[aria-label="Sort"]:visible');
        await select.scrollIntoViewIfNeeded();
        const arrow = select.locator('..').locator('[data-free-library-icon="arrow-down-alt2"]');
        if (!(await arrow.isVisible())) {
            // With a mouse and a usual screen the list lies unseen over a symbol, which says what it is.
            const symbol = await select.locator('..').boundingBox();
            const list = await select.boundingBox();
            assert.ok(symbol && list && symbol.width >= 44 && symbol.height >= 44);
            assert.ok(
                Math.abs(symbol.width - list.width) <= 1 &&
                    Math.abs(symbol.height - list.height) <= 1,
                'The whole symbol opens the list',
            );
            await expect(select.locator('..')).toHaveAttribute('data-hint', /^Sort/);
            return;
        }
        const [box, arrowBox] = await Promise.all([select.boundingBox(), arrow.boundingBox()]);
        assert.ok(box && arrowBox && box.height >= 44);
        assert.ok(Math.abs(box.y + box.height / 2 - arrowBox.y - arrowBox.height / 2) <= 1);
        await expect(select).toHaveCSS('text-align', 'center');
        await expect(select).toHaveCSS('text-align-last', 'center');
        assert.equal(
            await select.evaluate((el) => getComputedStyle(el).fontFamily),
            await select.locator('..').evaluate((el) => getComputedStyle(el).fontFamily),
            'Native form controls must use the Library font rather than the browser default',
        );
        const spacing = await select.evaluate((el) => {
            const style = getComputedStyle(el);
            return [
                style.paddingInlineStart,
                style.paddingInlineEnd,
                style.paddingTop,
                style.paddingBottom,
            ];
        });
        assert.equal(spacing[0], spacing[1]);
        assert.equal(spacing[2], spacing[3]);
        assert.ok(Number.parseFloat(spacing[0]) >= arrowBox.width + 8);
        await expect(arrow).toHaveCSS('pointer-events', 'none');
        await select.screenshot({
            path: path.join(directory, `sort-detail-${++sortSnapshot}.png`),
        });
    };
    const checkCatalogueOverflow = async (trigger) => {
        await expect(trigger).toHaveCSS('border-top-width', '0px');
        const box = await trigger.boundingBox();
        assert.ok(box.width >= 44 && box.height >= 44);
        await trigger.press('Enter');
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');
        const menu = page.getByRole('dialog', { name: 'Item actions', exact: true });
        await expect(menu).toBeVisible();
        await expect(menu).toHaveCSS('border-top-width', '1px');
        await menu.press('Escape');
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
        await expect(trigger).toBeFocused();
        await expect(trigger).toHaveCSS('outline-width', '3px');
    };
    const checkNotificationAlignment = async (toast, minimumCloseSize) => {
        await expect(toast).toBeVisible();
        const [messageBox, closeBox] = await Promise.all([
            toast.locator('span').boundingBox(),
            toast.getByRole('button', { name: 'Dismiss notification', exact: true }).boundingBox(),
        ]);
        assert.ok(messageBox && closeBox);
        assert.ok(
            Math.abs(messageBox.y + messageBox.height / 2 - closeBox.y - closeBox.height / 2) <= 1,
            'Notification text and close button must share a vertical centre',
        );
        assert.ok(closeBox.width >= minimumCloseSize && closeBox.height >= minimumCloseSize);
        assert.ok(messageBox.x + messageBox.width <= closeBox.x);
        assert.ok(closeBox.x + closeBox.width <= page.viewportSize().width);
        return messageBox;
    };
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));
    try {
        await page.goto(origin);
        await page.locator('summary').filter({ hasText: 'Theme' }).click();
        await page.getByRole('checkbox', { name: 'E-ink mode', exact: true }).check();
        await expect(page.locator('html')).toHaveAttribute(
            'data-free-library-initial-display',
            'eink',
        );
        assert.equal(
            await page
                .locator('#host-shell')
                .evaluate((el) => getComputedStyle(el).backgroundColor),
            'rgb(17, 17, 17)',
        );
        assert.equal(
            await page.locator('body').evaluate((el) => getComputedStyle(el).backgroundColor),
            'rgb(16, 24, 32)',
        );
        for (const selector of ['#free-library-app-root', '.free-library-react-app']) {
            assert.equal(
                await page.locator(selector).evaluate((el) => getComputedStyle(el).backgroundColor),
                'rgb(255, 255, 255)',
                `E-ink must paint the Library canvas over a dark host: ${selector}`,
            );
        }
        assert.equal(
            await page
                .locator('[data-free-library-notifications="true"]')
                .evaluate((el) => getComputedStyle(el).backgroundColor),
            'rgba(0, 0, 0, 0)',
            'An empty notification portal must not cover the application canvas',
        );
        await page.locator('summary').filter({ hasText: 'Theme' }).click();
        // Semantic buttons also implement plain headings and disclosure links.
        // Only existing visual button treatments should acquire e-ink borders.
        await expect(page.getByRole('link', { name: 'Catalogue', exact: true })).toHaveCSS(
            'text-decoration-line',
            'none',
        );
        const sortingBar = page.locator('.fl-browse-controls');
        await expect(sortingBar).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await checkSortAlignment();
        const sortSelect = page.locator('select[aria-label="Sort"]:visible');
        await sortSelect.selectOption('title-asc');
        await expect(sortSelect).toHaveValue('title-asc');
        await sortSelect.selectOption('date_created-desc');
        const views = page.locator('.fl-bar-views');
        const cardViewButton = views.getByRole('button', { name: 'Cards', exact: true });
        const listViewButton = views.getByRole('button', { name: 'List', exact: true });
        // E-ink starts with cards like the other themes, and says in words what a symbol does elsewhere.
        await expect(cardViewButton).toHaveAttribute('aria-pressed', 'true');
        for (const [control, word] of [
            [cardViewButton, 'Cards'],
            [listViewButton, 'List'],
        ])
            await expect(control.getByText(word, { exact: true })).toBeVisible();
        await listViewButton.click();
        await expect(listViewButton).toHaveAttribute('aria-pressed', 'true');
        await checkCatalogueOverflow(
            page.getByRole('button', { name: 'Actions for Reading on paper', exact: true }).last(),
        );
        const highlightsToggle = page.getByRole('button', { name: 'Highlights', exact: true });
        const moreTypes = page.getByRole('button', { name: 'Show all 4 types', exact: true });
        for (const control of [highlightsToggle, moreTypes]) {
            await expect(control).toHaveCSS('border-top-width', '0px');
            assert.ok((await control.boundingBox()).height >= 44);
        }
        await highlightsToggle.click();
        await expect(highlightsToggle).toHaveAttribute('aria-expanded', 'false');
        await highlightsToggle.press('Enter');
        await expect(highlightsToggle).toHaveAttribute('aria-expanded', 'true');
        // An expanded catalogue disclosure keeps its chevron, not a black block.
        await expect(highlightsToggle).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await moreTypes.click();
        const fewerTypes = page.getByRole('button', { name: 'Show fewer types', exact: true });
        await expect(fewerTypes).toHaveAttribute('aria-expanded', 'true');
        await expect(fewerTypes).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await expect(fewerTypes).toHaveCSS('border-top-width', '0px');
        await fewerTypes.press('Enter');
        await expect(moreTypes).toHaveAttribute('aria-expanded', 'false');
        await expect(moreTypes).toHaveCSS('outline-style', 'solid');
        // Every semantic button stays white; the pressed "All" filter is boxed instead.
        for (const [control, background, color] of [
            [listViewButton, 'rgb(255, 255, 255)', 'rgb(17, 17, 17)'],
            [
                page.locator('#free-library-catalogue-filters').getByRole('button', {
                    name: 'All',
                    exact: true,
                }),
                'rgb(255, 255, 255)',
                'rgb(17, 17, 17)',
            ],
            [
                page.getByRole('button', { name: 'Open sample dialog' }),
                'rgb(255, 255, 255)',
                'rgb(17, 17, 17)',
            ],
        ]) {
            await expect(control).toHaveCSS('border-top-width', '2px');
            await expect(control).toHaveCSS('background-color', background);
            await expect(control).toHaveCSS('color', color);
        }
        const allFilter = page
            .locator('#free-library-catalogue-filters')
            .getByRole('button', { name: 'All', exact: true });
        await expect(allFilter).toHaveCSS('border-top-color', 'rgb(17, 17, 17)');
        await expect(allFilter).toHaveCSS('font-weight', '700');
        // No button carries a solid black fill in E-ink; a switch track is the exception.
        const solidButtons = await page.locator('button').evaluateAll((buttons) =>
            buttons
                .filter((button) => {
                    const background = getComputedStyle(button).backgroundColor;
                    return (
                        background !== 'rgb(255, 255, 255)' &&
                        background !== 'rgba(0, 0, 0, 0)' &&
                        button.getAttribute('role') !== 'switch'
                    );
                })
                .map(
                    (button) =>
                        `${button.textContent?.trim().slice(0, 40)}: ${getComputedStyle(button).backgroundColor}`,
                ),
        );
        assert.deepEqual(solidButtons, []);
        const typeLabel = page.locator('.fl-item-card-cover .fl-metadata-label--badge').first();
        for (let tone = 0; tone < 5; tone++) {
            const cover = page
                .locator(`.fl-faux-cover--compact[data-cover-tone="${tone}"]`)
                .first();
            await expect(cover).toHaveCSS('background-color', 'rgb(255, 255, 255)');
            await expect(cover).toHaveCSS('background-image', 'none');
            await expect(cover).toHaveCSS('color', 'rgb(17, 17, 17)');
        }
        const compactTypeLabel = page.locator('span.fl-metadata-label--badge').first();
        await expect(compactTypeLabel).toHaveText('Book');
        for (const badge of [typeLabel, compactTypeLabel]) {
            await expect(badge).toBeVisible();
            await expect(badge).toHaveCSS('background-color', 'rgb(255, 255, 255)');
            await expect(badge).toHaveCSS('color', 'rgb(17, 17, 17)');
            await expect(badge).toHaveCSS('border-top-width', '1px');
            await expect(badge).toHaveCSS('border-top-style', 'solid');
            await expect(badge).toHaveCSS('border-top-color', 'rgb(85, 85, 85)');
        }
        await cardViewButton.click();
        const cardMenuFrame = page.locator('.fl-catalogue-cards .fl-item-card-menu').first();
        await expect(cardMenuFrame).toHaveCSS('border-top-width', '0px');
        await checkCatalogueOverflow(cardMenuFrame.getByRole('button'));
        await expect(cardViewButton).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await expect(cardViewButton).toHaveCSS('border-top-color', 'rgb(17, 17, 17)');
        await expect(cardViewButton).toHaveCSS('font-weight', '700');
        await expect(listViewButton).toHaveCSS('border-top-color', 'rgba(0, 0, 0, 0)');
        await expect(page.getByRole('combobox', { name: 'Sort', exact: true }).last()).toHaveCSS(
            'border-top-width',
            '1px',
        );
        for (let tone = 0; tone < 5; tone++) {
            const cover = page.locator(`.fl-faux-cover[data-cover-tone="${tone}"]`).first();
            await expect(cover).toHaveCSS('background-color', 'rgb(255, 255, 255)');
            await expect(cover).toHaveCSS('background-image', 'none');
            await expect(cover.locator('.fl-faux-cover-title')).toHaveCSS(
                'color',
                'rgb(17, 17, 17)',
            );
            for (const line of ['.fl-faux-cover-sheet', '.fl-faux-cover-rule']) {
                await expect(cover.locator(line)).toHaveCSS('border-top-color', 'rgb(85, 85, 85)');
            }
        }
        const originalCover = page.getByRole('img', {
            name: 'Original cover artwork',
            exact: true,
        });
        await originalCover.scrollIntoViewIfNeeded();
        await expect(originalCover).toBeVisible();
        await expect(originalCover).toHaveCSS('filter', 'none');
        await expect.poll(() => originalCover.evaluate((image) => image.naturalWidth)).toBe(200);
        const languageLabel = page
            .getByLabel('Resource languages', { exact: true })
            .locator('.fl-metadata-label')
            .first();
        await expect(languageLabel).toHaveText('English');
        await expect(languageLabel).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
        await expect(languageLabel).toHaveCSS('border-top-width', '0px');
        await expect(page.locator('.fl-item-card-body h3 a').first()).toHaveCSS(
            'text-decoration-line',
            'none',
        );
        await page.setViewportSize({ width: 320, height: 900 });
        await page.getByRole('button', { name: 'Filters', exact: true }).click();
        await checkSortAlignment();
        await page.getByRole('button', { name: 'Show results', exact: true }).click();
        await page.setViewportSize({ width: 1100, height: 900 });
        await page.getByRole('button', { name: 'Open sample dialog' }).click();
        const dialog = page.getByRole('dialog');
        await expect(dialog).toBeVisible();
        await expect(page.locator('.free-library-modal')).toHaveCSS(
            'background-color',
            'rgba(0, 0, 0, 0)',
        );
        await expect(page.locator('button[data-modal-backdrop]')).toHaveCSS(
            'background-color',
            'rgba(0, 0, 0, 0)',
        );
        await expect(dialog.getByRole('link', { name: 'Inline link sample' })).toHaveCSS(
            'text-decoration-line',
            'underline',
        );
        assert.equal(
            await dialog
                .getByText('Secondary information remains readable.')
                .evaluate((el) => getComputedStyle(el).color),
            'rgb(51, 51, 51)',
        );
        await expect(dialog.getByRole('button', { name: 'Unavailable action' })).toBeDisabled();
        await expect(
            dialog.getByRole('button', { name: 'Unavailable inline action', exact: true }),
        ).toHaveCSS('border-top-width', '0px');
        await expect(
            dialog.getByRole('button', { name: 'Unavailable action', exact: true }),
        ).toHaveCSS('border-top-style', 'dashed');
        await dialog.getByRole('button', { name: 'Show long notification', exact: true }).click();
        const longToast = page
            .getByLabel('Notifications', { exact: true })
            .locator('[data-notification-kind]')
            .filter({ hasText: 'A longer notification' });
        await checkNotificationAlignment(longToast, 44);
        await page.setViewportSize({ width: 320, height: 900 });
        const wrappedMessageBox = await checkNotificationAlignment(longToast, 44);
        assert.ok(wrappedMessageBox.height > 44, 'Long messages must wrap within a narrow toast');
        await page.screenshot({ path: path.join(directory, 'notification-mobile.png') });
        // Open portals follow the same current installation, including other tabs.
        const peer = await context.newPage();
        await peer.goto(origin);
        await peer.locator('summary').filter({ hasText: 'Theme' }).click();
        await peer.getByRole('checkbox', { name: 'E-ink mode', exact: true }).uncheck();
        await expect(page.locator('html')).toHaveAttribute(
            'data-free-library-initial-display',
            'standard',
        );
        for (const selector of ['#free-library-app-root', '.free-library-react-app']) {
            await expect
                .poll(() =>
                    page.locator(selector).evaluate((el) => getComputedStyle(el).backgroundColor),
                )
                .toBe('rgba(0, 0, 0, 0)');
        }
        await expect
            .poll(() =>
                dialog
                    .getByText('Secondary information remains readable.')
                    .evaluate((el) => getComputedStyle(el).color),
            )
            .not.toBe('rgb(51, 51, 51)');
        await expect(languageLabel).not.toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
        await expect(typeLabel).toHaveCSS('border-top-width', '0px');
        for (let tone = 0; tone < 5; tone++) {
            const cover = page.locator(`.fl-faux-cover[data-cover-tone="${tone}"]`).first();
            await expect(cover).not.toHaveCSS('background-color', 'rgb(255, 255, 255)');
            await expect(cover).toHaveCSS('color', 'rgb(245, 236, 218)');
            await expect(cover).not.toHaveCSS('background-image', 'none');
        }
        await checkNotificationAlignment(longToast, 32);
        await page.setViewportSize({ width: 1100, height: 900 });
        await peer.getByRole('checkbox', { name: 'E-ink mode', exact: true }).check();
        await expect
            .poll(() =>
                dialog
                    .getByText('Secondary information remains readable.')
                    .evaluate((el) => getComputedStyle(el).color),
            )
            .toBe('rgb(51, 51, 51)');
        await peer.goto(origin + '/cms/');
        await expect(peer.locator('html')).toHaveAttribute(
            'data-free-library-initial-display',
            'standard',
        );
        await peer.locator('summary').filter({ hasText: 'Theme' }).click();
        await peer.getByRole('checkbox', { name: 'E-ink mode', exact: true }).check();
        await peer.getByRole('checkbox', { name: 'E-ink mode', exact: true }).uncheck();
        await expect(page.locator('html')).toHaveAttribute(
            'data-free-library-initial-display',
            'eink',
        );
        await peer.reload();
        await expect(peer.locator('html')).toHaveAttribute(
            'data-free-library-initial-display',
            'standard',
        );
        await peer.close();
        await page.screenshot({ path: path.join(directory, 'dialog.png') });
        await dialog.getByRole('button', { name: 'Close modal', exact: true }).click();
        await longToast
            .getByRole('button', { name: 'Dismiss notification', exact: true })
            .press('Enter');
        await expect(longToast).toHaveCount(0);
        await page.getByRole('button', { name: 'Show notification' }).click();
        await expect(
            page.getByLabel('Notifications', { exact: true }).getByText('Saved successfully'),
        ).toBeVisible();
        const singleToast = page
            .getByLabel('Notifications', { exact: true })
            .locator('[data-notification-kind]')
            .filter({ hasText: 'Saved successfully' });
        await checkNotificationAlignment(singleToast, 44);
        // The toast covers this control at 1100px, so open it from the keyboard.
        await page.locator('summary').filter({ hasText: 'Theme' }).press('Enter');
        await page.getByRole('checkbox', { name: 'E-ink mode', exact: true }).uncheck();
        await expect(page.locator('html')).toHaveAttribute(
            'data-free-library-initial-display',
            'standard',
        );
        await checkNotificationAlignment(singleToast, 32);
        await checkSortAlignment();
        await expect(cardMenuFrame).toHaveCSS('border-top-width', '1px');
        await expect(sortingBar).not.toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await page.getByRole('checkbox', { name: 'E-ink mode', exact: true }).check();
        await expect(page.locator('html')).toHaveAttribute(
            'data-free-library-initial-display',
            'eink',
        );
        await page.locator('summary').filter({ hasText: 'Theme' }).press('Enter');
        await page.screenshot({ path: path.join(directory, 'catalogue.png') });
        await page.goto(origin + '/embed');
        await expect(
            page.getByRole('region', { name: 'Display collection', exact: true }),
        ).toBeVisible();
        await expect(page.locator('.fl-collection-grid')).toBeVisible();
        await expect(page.locator('[aria-roledescription="carousel"]')).toHaveCount(0);
        await page.goto(origin + '/setup');
        await expect(page.locator('#free-library-setup-name')).toHaveValue(
            'Display fixture library',
        );
        assert.equal(
            await page
                .locator('#free-library-setup-name')
                .evaluate((el) => getComputedStyle(el).color),
            'rgb(17, 17, 17)',
        );
        assert.deepEqual(
            await page
                .locator('.free-library-setup-assistant .button-primary')
                .first()
                .evaluate((el) => {
                    const style = getComputedStyle(el);
                    return [style.backgroundColor, style.color];
                }),
            ['rgb(255, 255, 255)', 'rgb(17, 17, 17)'],
        );
        await page.screenshot({ path: path.join(directory, 'setup.png') });
        await page.goto(origin + '/reader/1');
        await page.waitForFunction(() => {
            const host = document.getElementById('free-library-app-root');
            return host?.shadowRoot
                ?.querySelector('iframe')
                ?.contentDocument?.body?.innerText.includes('Passage');
        });
        const frame = page.frameLocator('iframe');
        assert.ok((await page.locator('iframe').boundingBox()).height > 300);
        await expect(frame.locator('html')).toHaveAttribute('data-free-library-display', 'eink');
        // The Contents chevrons open one level at a time; Expand all opens the rest.
        const chapterDetails = page.getByRole('button', { name: 'Chapter details', exact: true });
        const readingNotes = page.getByRole('button', { name: 'Reading notes', exact: true });
        await expect(chapterDetails).toBeHidden();
        await page
            .getByRole('button', { name: 'Show subsections of Reading on paper', exact: true })
            .click();
        await expect(chapterDetails).toBeVisible();
        await expect(readingNotes).toBeHidden();
        await page.getByRole('button', { name: 'Expand all', exact: true }).click();
        await expect(readingNotes).toBeVisible();
        await page.getByRole('button', { name: 'Collapse all', exact: true }).click();
        await expect(chapterDetails).toBeHidden();
        // The current entry is marked by its outline and bold text, not by a filled row.
        assert.equal(
            await page
                .locator('.fl-reader-toc-row:has([aria-current])')
                .first()
                .evaluate((row) => getComputedStyle(row).backgroundColor),
            'rgba(0, 0, 0, 0)',
            'the current contents row has no fill in E-ink',
        );
        // Only the selected sidebar tab carries the dark underline.
        const tabUnderlines = await page.getByRole('tab').evaluateAll((tabs) =>
            tabs.map((tab) => ({
                selected: tab.getAttribute('aria-selected'),
                colour: getComputedStyle(tab).borderBottomColor,
                width: getComputedStyle(tab).borderBottomWidth,
            })),
        );
        assert.equal(tabUnderlines.length, 2);
        for (const tab of tabUnderlines) {
            assert.equal(
                tab.colour,
                tab.selected === 'true' ? 'rgb(17, 17, 17)' : 'rgba(0, 0, 0, 0)',
                `tab underline colour for selected=${tab.selected}`,
            );
            assert.equal(tab.width, '3px', `tab underline width for selected=${tab.selected}`);
        }
        // Both tabs carry the same border, so their labels share a baseline.
        const tabLabelTops = await page.getByRole('tab').evaluateAll((tabs) =>
            tabs.map((tab) => {
                const text = Array.from(tab.childNodes).find(
                    (node) => node.nodeType === Node.TEXT_NODE && node.textContent?.trim(),
                );
                if (!text) return null;
                const range = document.createRange();
                range.selectNodeContents(text);
                return range.getBoundingClientRect().top;
            }),
        );
        assert.equal(tabLabelTops.length, 2);
        assert.ok(tabLabelTops.every((top) => top !== null));
        assert.ok(
            Math.abs(tabLabelTops[0] - tabLabelTops[1]) <= 0.5,
            `tab labels align: ${tabLabelTops[0]} vs ${tabLabelTops[1]}`,
        );
        const epubToolbar = page.getByRole('toolbar', { name: 'EPUB reader controls' });
        await expect(epubToolbar).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await page.setViewportSize({ width: 951, height: 874 });
        // The place bar sits in its own row above the page, never over it.
        await expect
            .poll(async () => {
                const [toolbar, document] = await Promise.all([
                    epubToolbar.boundingBox(),
                    page.locator('iframe').boundingBox(),
                ]);
                return (
                    toolbar.y + toolbar.height <= document.y + 1 ||
                    toolbar.y >= document.y + document.height - 1
                );
            })
            .toBe(true);
        const display = await openDisplay(page);
        const [panelBox, viewportSize] = [await display.boundingBox(), page.viewportSize()];
        assert.ok(
            panelBox.x >= 0 &&
                panelBox.y >= 0 &&
                panelBox.x + panelBox.width <= viewportSize.width &&
                panelBox.y + panelBox.height <= viewportSize.height,
            'Tablet Display dialog stays inside the window',
        );
        for (const name of ['Text size', 'Line spacing', 'Margins']) {
            const group = display.getByRole('group', { name, exact: true });
            const groupBox = await group.boundingBox();
            for (const button of await group.getByRole('button').all()) {
                const box = await button.boundingBox();
                assert.ok(box.width >= 44 && box.height >= 44);
                assert.ok(
                    box.y >= groupBox.y && box.y + box.height <= groupBox.y + groupBox.height,
                    'The group contains its complete e-ink touch targets',
                );
            }
        }
        await closeDisplay(page);
        await page.setViewportSize({ width: 1100, height: 900 });
        // Wider screens carry the full-screen icon in the header.
        await expect(
            page
                .getByRole('button', { name: 'Full screen', exact: true })
                .filter({ visible: true })
                .first(),
        ).toBeVisible();
        const formatBadge = page.locator('span.fl-metadata-label--badge');
        await expect(formatBadge).toHaveText('EPUB');
        await expect(formatBadge).toHaveCSS('border-top-width', '1px');
        await expect(formatBadge).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await expect(frame.getByRole('link', { name: 'A linked note' })).toHaveCSS(
            'text-decoration-line',
            'none',
        );
        // The shared annotation popover keeps a 2px black edge in E-ink and no backdrop fill.
        await frame.locator('sup a').click();
        const notePopover = page.locator('[data-reader-popover]');
        await expect(notePopover).toBeVisible();
        await expect(notePopover).toHaveCSS('border-top-width', '2px');
        await expect(notePopover).toHaveCSS('border-top-color', 'rgb(17, 17, 17)');
        await expect(notePopover).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await notePopover.getByRole('button', { name: 'Close', exact: true }).click();
        await expect(notePopover).toBeHidden();
        assert.equal(
            await frame.locator('code').evaluate((el) => getComputedStyle(el).color),
            'rgb(17, 17, 17)',
        );
        const einkDisplay = await openDisplay(page);
        await expect(
            einkDisplay.getByText('White paper while E-ink is on.', { exact: true }),
        ).toBeVisible();
        assert.equal(
            await frame
                .locator('p')
                .first()
                .evaluate((el) => getComputedStyle(el).color),
            'rgb(17, 17, 17)',
        );
        await page.getByRole('checkbox', { name: /^E-ink mode/ }).uncheck();
        await expect(frame.locator('html')).toHaveAttribute(
            'data-free-library-display',
            'standard',
        );
        const normal = await page.evaluate(() =>
            localStorage.getItem('free-library-reading-preferences-v1'),
        );
        assert.equal(JSON.parse(normal).pageMode, 'spread');
        await page.getByRole('checkbox', { name: /^E-ink mode/ }).check();
        await expect(frame.locator('html')).toHaveAttribute('data-free-library-display', 'eink');
        assert.equal(
            await page.evaluate(() => localStorage.getItem('free-library-reading-preferences-v1')),
            normal,
        );
        await closeDisplay(page);
        await page.screenshot({ path: path.join(directory, 'epub.png') });
        await page.setViewportSize({ width: 390, height: 900 });
        // Phones: More in the top bar and Display in the bottom bar open bottom sheets.
        const showReaderControls = async () => {
            await page.locator('[data-free-library-reader-shell]').focus();
            await page.keyboard.press('Shift');
        };
        for (const label of ['More', 'Display']) {
            await showReaderControls();
            const trigger = page
                .getByRole('button', { name: label, exact: true })
                .filter({ visible: true })
                .first();
            await expect(trigger).toBeVisible();
            await expect(trigger).toHaveCSS('border-top-width', '0px');
            const box = await trigger.boundingBox();
            assert.ok(box.width >= 44 && box.height >= 44);
            await trigger.press('Enter');
            await expect(trigger).toHaveAttribute('aria-expanded', 'true');
            // In E-ink the sheet's open (top) edge carries the 2px boundary.
            await expect(page.getByRole('dialog', { name: label, exact: true })).toHaveCSS(
                'border-top-width',
                '2px',
            );
            await page.keyboard.press('Escape');
            await expect(page.getByRole('dialog', { name: label, exact: true })).toHaveCount(0);
            await expect(trigger).toHaveAttribute('aria-expanded', 'false');
            await expect(trigger).toHaveCSS('outline-width', '3px');
        }
        await showReaderControls();
        await openDisplay(page);
        await page.getByRole('checkbox', { name: /^E-ink mode/ }).uncheck();
        await expect(frame.locator('html')).toHaveAttribute(
            'data-free-library-display',
            'standard',
        );
        await page.getByRole('checkbox', { name: /^E-ink mode/ }).check();
        await expect(frame.locator('html')).toHaveAttribute('data-free-library-display', 'eink');
        await closeDisplay(page);
        await showReaderControls();
        await openMore(page);
        await page.screenshot({ path: path.join(directory, 'epub-overflow-mobile.png') });
        await page.keyboard.press('Escape');
        // E-ink manual mode: the bars dock around the page, and a centre tap
        // takes them out of the layout altogether instead of fading them.
        const einkHeader = page.locator('[data-free-library-reader-shell] > header');
        const einkBottomBar = page.locator('[data-reader-bottom-bar]');
        const epubSurface = page.locator('[data-reader-epub-surface]');
        const betweenBars = async () => {
            const [headerBox, surfaceBox, barBox] = await Promise.all([
                einkHeader.boundingBox(),
                epubSurface.boundingBox(),
                einkBottomBar.boundingBox(),
            ]);
            return Boolean(
                headerBox &&
                surfaceBox &&
                barBox &&
                surfaceBox.y >= headerBox.y + headerBox.height - 1 &&
                surfaceBox.y + surfaceBox.height <= barBox.y + 1,
            );
        };
        const firstVisiblePassage = () =>
            frame
                .locator('p')
                .evaluateAll((paragraphs) => {
                    for (const paragraph of paragraphs) {
                        const rect = paragraph.getBoundingClientRect();
                        const text = paragraph.textContent?.trim() ?? '';
                        if (
                            rect.width > 1 &&
                            rect.bottom > 0 &&
                            rect.top < window.innerHeight &&
                            text.startsWith('Passage ')
                        )
                            return text.slice(0, 40);
                    }
                    return '';
                })
                .catch(() => '');
        const tapSurfaceCentre = async () => {
            const box = await epubSurface.boundingBox();
            assert.ok(box);
            await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);
        };
        for (const { width, height } of [
            { width: 768, height: 1024 },
            { width: 375, height: 812 },
        ]) {
            await page.setViewportSize({ width, height });
            await page.waitForFunction(() => {
                const host = document.getElementById('free-library-app-root');
                return host?.shadowRoot
                    ?.querySelector('iframe')
                    ?.contentDocument?.body?.innerText.includes('Passage');
            });
            await expect.poll(betweenBars, { timeout: 10000 }).toBe(true);
            // Phones get the Display row only: no full-screen header icon.
            await expect(
                page.getByRole('button', { name: 'Full screen', exact: true }),
            ).toHaveCount(0);
            const dockedSurface = await epubSurface.boundingBox();
            const dockedHeader = await einkHeader.boundingBox();
            const dockedBar = await einkBottomBar.boundingBox();
            assert.ok(dockedSurface && dockedHeader && dockedBar);
            await expect.poll(firstVisiblePassage, { timeout: 10000 }).toMatch(/^Passage \d+\./);
            const passage = await firstVisiblePassage();
            await page.screenshot({ path: path.join(directory, `epub-eink-${width}.png`) });
            await tapSurfaceCentre();
            await expect
                .poll(
                    async () =>
                        (await einkHeader.boundingBox()) === null &&
                        (await einkBottomBar.boundingBox()) === null,
                    { timeout: 10000 },
                )
                .toBe(true);
            await expect
                .poll(
                    async () => {
                        const box = await epubSurface.boundingBox();
                        return Boolean(
                            box &&
                            box.height >=
                                dockedSurface.height + dockedHeader.height + dockedBar.height - 2,
                        );
                    },
                    { timeout: 10000 },
                )
                .toBe(true);
            await expect.poll(firstVisiblePassage, { timeout: 10000 }).toBe(passage);
            await page.screenshot({
                path: path.join(directory, `epub-eink-${width}-hidden.png`),
            });
            await tapSurfaceCentre();
            await expect.poll(betweenBars, { timeout: 10000 }).toBe(true);
            await expect.poll(firstVisiblePassage, { timeout: 10000 }).toBe(passage);
            const display = await openDisplay(page);
            // The Display sheet has the Full screen switch too; target the
            // controls switch the E-ink switch styling rules apply to.
            const controlsSwitch = display.getByRole('switch', {
                name: 'Hide controls while I read',
                exact: true,
            });
            await expect(controlsSwitch).toHaveAttribute('aria-checked', 'true');
            await expect(controlsSwitch.locator('[data-display-switch-track]')).toHaveCSS(
                'background-color',
                'rgb(17, 17, 17)',
            );
            // The open Display toggle in the bottom bar is boxed, not filled.
            const displayTrigger = page
                .getByRole('button', { name: 'Display', exact: true })
                .filter({ visible: true })
                .first();
            await expect(displayTrigger).toHaveAttribute('aria-expanded', 'true');
            await expect(displayTrigger).toHaveCSS('border-top-color', 'rgb(17, 17, 17)');
            await expect(displayTrigger).toHaveCSS('background-color', 'rgb(255, 255, 255)');
            // The sheet's backdrop does not dim the page; its top edge is the boundary.
            await expect(page.locator('[data-reader-sheet-scrim]')).toHaveCSS(
                'background-color',
                'rgba(0, 0, 0, 0)',
            );
            await expect(page.locator('[data-reader-overlay-sheet]')).toHaveCSS(
                'border-top-width',
                '2px',
            );
            await expect(page.locator('[data-reader-overlay-sheet]')).toHaveCSS(
                'border-top-color',
                'rgb(17, 17, 17)',
            );
            if (width >= 600) {
                await expect(
                    display.getByText('Theme is paused while E-ink mode is on.'),
                ).toBeVisible();
                await expect(
                    display.getByRole('group', { name: 'Line length', exact: true }),
                ).toBeVisible();
                const lineLength = display.getByRole('group', {
                    name: 'Line length',
                    exact: true,
                });
                const normalSegment = lineLength.getByRole('button', {
                    name: 'Normal',
                    exact: true,
                });
                await expect(normalSegment).toHaveCSS('background-color', 'rgb(255, 255, 255)');
                await expect(normalSegment).toHaveCSS('border-top-width', '2px');
                await expect(normalSegment).toHaveCSS('border-top-color', 'rgb(17, 17, 17)');
                await expect(normalSegment).toHaveCSS('font-weight', '700');
                await expect(
                    lineLength.getByRole('button', { name: 'Wide', exact: true }),
                ).toHaveCSS('border-top-color', 'rgba(0, 0, 0, 0)');
            } else {
                await expect(
                    display.getByRole('group', { name: 'Line length', exact: true }),
                ).toHaveCount(0);
            }
            await expect(display.getByRole('group', { name: 'Columns', exact: true })).toHaveCount(
                0,
            );
            await closeDisplay(page);
        }
        await page.setViewportSize({ width: 1100, height: 900 });
        await page.goto(origin + '/reader/2');
        await expect(page.locator('canvas.react-pdf__Page__canvas').first()).toBeVisible();
        const pdfToolbar = page.getByRole('toolbar', { name: 'PDF reader controls' });
        await expect(pdfToolbar).toHaveCSS('background-color', 'rgb(255, 255, 255)');
        await page.setViewportSize({ width: 951, height: 874 });
        const [pdfToolbarBox, pdfDocumentBox] = await Promise.all([
            pdfToolbar.boundingBox(),
            page.getByRole('region', { name: 'PDF document', exact: true }).boundingBox(),
        ]);
        assert.ok(
            pdfToolbarBox.y + pdfToolbarBox.height <= pdfDocumentBox.y + 1 ||
                pdfToolbarBox.y >= pdfDocumentBox.y + pdfDocumentBox.height - 1,
            'The PDF place bar sits clear of the page',
        );
        await page.setViewportSize({ width: 1100, height: 900 });
        await page.getByRole('button', { name: 'Search', exact: true }).click();
        await page.getByRole('textbox', { name: 'Search book text' }).fill('Faint');
        await page.getByRole('button', { name: 'Find', exact: true }).click();
        await page.getByRole('search').locator('li button').first().click();
        const searchMark = page.locator(
            '.react-pdf__Page__textContent .fl-reader-search-hit-active',
        );
        await expect(searchMark).toBeVisible();
        assert.deepEqual(
            await searchMark.evaluate((el) => {
                const style = getComputedStyle(el);
                return [style.backgroundColor, style.outlineColor, style.borderBottomStyle];
            }),
            ['rgba(0, 0, 0, 0)', 'rgb(17, 17, 17)', 'solid'],
        );
        await page.getByRole('button', { name: 'Close book search' }).click();
        await page.getByRole('button', { name: 'Next page', exact: true }).click();
        await expect(page.locator('[data-reader-page-number="2"] canvas')).toBeVisible();
        const canvas = page.locator('[data-reader-page-number="2"] canvas');
        const originalPixels = await canvas.evaluate((el) => el.toDataURL());
        await canvas.screenshot({ path: path.join(directory, 'scan-original.png') });
        const assetRequests = [];
        page.on('request', (request) => {
            if (request.url().endsWith('/book.pdf')) assetRequests.push(request.url());
        });
        await openDisplay(page);
        await page.getByRole('checkbox', { name: /^High contrast/ }).check();
        assert.equal(await canvas.evaluate((el) => el.toDataURL()), originalPixels);
        assert.match(
            await page
                .locator('canvas.react-pdf__Page__canvas')
                .first()
                .evaluate((el) => getComputedStyle(el).filter),
            /brightness\(0.8\) contrast\(1.8\)/,
        );
        await canvas.screenshot({ path: path.join(directory, 'scan-enhanced.png') });
        await page.screenshot({ path: path.join(directory, 'pdf-contrast.png') });
        await page.getByRole('checkbox', { name: /^High contrast/ }).uncheck();
        assert.deepEqual(assetRequests, []);
        assert.equal(
            await page.evaluate(() => localStorage.getItem('free-library-pdf-view')),
            'spread',
        );
        assert.equal(
            await page
                .locator('canvas.react-pdf__Page__canvas')
                .first()
                .evaluate((el) => getComputedStyle(el).filter),
            'none',
        );
        await closeDisplay(page);
        await page.screenshot({ path: path.join(directory, 'pdf.png') });
        for (const width of [390, 768]) {
            await page.setViewportSize({ width, height: 900 });
            // Up to 899px is the phone layout: a bottom bar carries Display and the place line;
            // the page arrows are touch-only there.
            const bar = page.getByRole('navigation', { name: 'Reader controls', exact: true });
            await expect(bar).toBeInViewport();
            await expect(
                bar.getByRole('button', { name: 'Display', exact: true }),
            ).toBeInViewport();
            await expect(bar.getByRole('button', { name: 'Search', exact: true })).toBeInViewport();
            await expect(canvas).toBeInViewport();
            const overflow = page
                .getByRole('button', { name: 'More', exact: true })
                .filter({ visible: true })
                .first();
            await expect(overflow).toHaveCSS('border-top-width', '0px');
            const overflowBox = await overflow.boundingBox();
            assert.ok(overflowBox.width >= 44 && overflowBox.height >= 44);
            assert.equal(
                await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
                true,
            );
            await page.screenshot({ path: path.join(directory, `pdf-${width}.png`) });
        }
        const fontPage = await context.newPage();
        await fontPage.goto(origin + '/?uiFont=serif');
        const bodyFont = 'Georgia, serif';
        for (const control of [
            fontPage.locator('.free-library-react-app'),
            fontPage.getByRole('searchbox', { name: 'Search library', exact: true }),
            fontPage.locator('select[aria-label="Sort"]:visible'),
            fontPage.getByRole('button', { name: 'Open sample dialog', exact: true }),
        ]) {
            await expect(control).toHaveCSS('font-family', bodyFont);
        }
        await fontPage.getByRole('button', { name: 'Show notification', exact: true }).click();
        await expect(
            fontPage
                .getByLabel('Notifications', { exact: true })
                .getByText('Saved successfully', { exact: true }),
        ).toHaveCSS('font-family', bodyFont);
        await fontPage.getByRole('button', { name: 'Open sample dialog', exact: true }).click();
        await expect(
            fontPage.getByRole('textbox', { name: 'Sample field', exact: true }),
        ).toHaveCSS('font-family', bodyFont);
        await expect(fontPage.getByRole('textbox', { name: 'Prose field', exact: true })).toHaveCSS(
            'font-family',
            bodyFont,
        );
        await expect(fontPage.getByRole('textbox', { name: 'Code field', exact: true })).toHaveCSS(
            'font-family',
            /monospace/,
        );
        await fontPage.screenshot({ path: path.join(directory, 'font-ownership-dialog.png') });
        await fontPage.goto(origin + '/setup?uiFont=serif&setupOnly=1');
        await expect(fontPage.locator('#free-library-setup-name')).toHaveValue(
            'Display fixture library',
        );
        for (const control of await fontPage
            .locator('.free-library-setup-assistant :is(input, select, textarea, button)')
            .all()) {
            await expect(control).toHaveCSS('font-family', bodyFont);
        }
        await fontPage.screenshot({ path: path.join(directory, 'font-ownership-setup.png') });
        await fontPage.close();
        assert.deepEqual(errors, []);
        console.log(
            'E-ink browser checks passed: scoped roots/portal, host isolation, EPUB/prefs and reversible PDF contrast.',
        );
    } catch (error) {
        await page.screenshot({ path: path.join(directory, 'failure.png') });
        console.error('Browser errors:', errors);
        throw error;
    } finally {
        await browser.close();
        await new Promise((resolve) => server.close(resolve));
    }
}
