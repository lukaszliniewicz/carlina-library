import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { mkdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
import { chromium } from '@playwright/test';
const require = createRequire(import.meta.url);
const webpack = require('webpack');
const root = process.cwd();
const build = path.join(root, '.cache/multipart-books-browser');
const output = path.join(root, 'output/multipart-books');
await mkdir(build, { recursive: true });
await mkdir(output, { recursive: true });
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(root, 'tests/fixtures/multipart-books/entry.tsx'),
            output: { path: build, filename: 'harness.js', publicPath: '/' },
            resolve: { extensions: ['.tsx', '.ts', '.js'] },
            module: {
                rules: [
                    {
                        test: /\.tsx?$/,
                        exclude: /node_modules/,
                        use: path.join(root, 'tests/fixtures/periodical-order/ts-loader.cjs'),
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
const entry = (id, label, page, kind, versionId = 10) => ({
    id: `toc_${String(id).padStart(24, '0')}`,
    label,
    ...(kind ? { kind } : {}),
    contributors: [],
    target: { type: 'pdf', page },
    children: [],
    reader_path: `/reader/${versionId}?toc=toc_${String(id).padStart(24, '0')}`,
});
const entries = [
    entry(1, 'First booklet. Journey and arrival', 9, 'part'),
    entry(2, 'Second booklet', 91, 'part'),
];
entries[0].children.push(entry(3, 'I. First letter', 11));
entries[0].children[0].contributors = [
    {
        name: 'Printed child credit',
        role: 'editor',
        author_id: 32,
        display_name: 'Child pen name',
        author_name: 'Canonical child author',
        author_slug: 'child-author',
        author_url: '/authors/child-author',
    },
];
const epubEntries = [
    {
        ...entry(5, 'I. The journey', 1, undefined, 12),
        target: { type: 'epub', href: 'Text/part1.xhtml#start' },
    },
];
let savedDraft,
    savedType,
    onlyPdfToc = false,
    unavailableCopy = 0,
    uncertainDraft = false,
    storedDraft = null,
    tocRevision = 1;
const tocRequests = [];
const state = (draft = storedDraft) => ({
    version_id: 10,
    item_id: 1,
    content_revision: tocRevision,
    state: draft ? 'published_with_draft' : 'published',
    draft: draft
        ? { ...draft, content_hash: 'b'.repeat(64), warnings: draft.warnings || [] }
        : null,
    published: { source_kind: 'manual', content_hash: 'a'.repeat(64), entries },
    draft_stale: false,
    published_stale: false,
    can_publish: Boolean(draft),
});
const server = createServer(async (req, res) => {
    const url = new URL(req.url, 'http://localhost');
    try {
        if (url.pathname.startsWith('/api/')) {
            res.setHeader('Content-Type', 'application/json');
            if (url.pathname.startsWith('/api/tocs/')) {
                const currentNonce = req.headers['x-wp-nonce'] === 'synthetic-multipart-session';
                const currentShare =
                    url.searchParams.get('context') === 'edit' ||
                    req.method !== 'GET' ||
                    req.headers['x-free-library-share-token'] === 'fixture-share';
                tocRequests.push({ currentNonce, currentShare, method: req.method });
                if (!currentNonce || !currentShare) {
                    res.writeHead(403);
                    res.end('{}');
                    return;
                }
            }
            if (req.method === 'PUT' || req.method === 'POST') {
                let body = '';
                for await (const chunk of req) body += chunk;
                const data = JSON.parse(body);
                if (url.pathname.endsWith('/draft')) {
                    savedDraft = data;
                    storedDraft = data.entries.length ? data : null;
                    tocRevision++;
                    if (uncertainDraft) {
                        uncertainDraft = false;
                        res.writeHead(503);
                        res.end('{}');
                        return;
                    }
                    res.end(JSON.stringify(state()));
                    return;
                }
                savedType = data;
                res.end('{}');
                return;
            }
            if (url.searchParams.get('context') === 'edit') {
                res.end(JSON.stringify(state()));
                return;
            }
            const versionId = Number(url.pathname.split('/').pop());
            if (versionId === unavailableCopy) {
                res.writeHead(503);
                res.end('{}');
                return;
            }
            const tocEntries =
                versionId === 10
                    ? entries
                    : onlyPdfToc || versionId === 13
                      ? []
                      : versionId === 12
                        ? epubEntries
                        : [entry(4, 'Chapter without a part marker', 1, undefined, 11)];
            res.end(
                JSON.stringify({
                    version_id: versionId,
                    content_revision: tocEntries.length ? 1 : 0,
                    state: tocEntries.length ? 'published' : 'empty',
                    source_kind: tocEntries.length ? 'manual' : '',
                    published_at: tocEntries.length ? '2026-10-29T00:00:00Z' : null,
                    entries: tocEntries,
                }),
            );
            return;
        }
        if (url.pathname === '/harness.js') {
            res.setHeader('Content-Type', 'application/javascript');
            res.end(await readFile(path.join(build, 'harness.js')));
            return;
        }
        if (url.pathname === '/style.css') {
            res.setHeader('Content-Type', 'text/css');
            res.end(await readFile(path.join(root, 'free-library/build/index.css')));
            return;
        }
        res.setHeader('Content-Type', 'text/html');
        res.end(
            '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><style>body{margin:0;background:#f8fafc;font-family:system-ui}main{max-width:880px;margin:auto;padding:24px 16px}.free-library-app-scope ol,.free-library-app-scope ol>li{list-style:decimal!important}.free-library-app-scope ol>li::marker{content:counter(list-item)". "}</style></head><body><main class="free-library-app-scope" data-iarf-appearance="v1" data-iarf-product="free-library"><div id="app"></div></main><script src="/harness.js"></script></body></html>',
        );
    } catch (error) {
        res.writeHead(500);
        res.end(String(error));
    }
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
const browser = await chromium.launch({ headless: true });
const errors = [];
try {
    const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
    page.on('pageerror', (error) => errors.push(error.message));
    await page.goto(`http://127.0.0.1:${server.address().port}`);
    await page.getByRole('heading', { name: 'Parts in this copy' }).waitFor();
    const first = page.getByRole('link', { name: /First booklet.*Read part/ });
    assert.match(
        await first.getAttribute('href'),
        /reader\/10\?toc=toc_000000000000000000000001#share_token=fixture-share/,
    );
    assert.equal(
        await page.getByText('I. First letter', { exact: true }).isVisible(),
        false,
        'Detailed chapters start collapsed',
    );
    const children = page.getByRole('region', { name: 'Separate part records' }).getByRole('link');
    assert.match(await children.nth(0).textContent(), /Journey, arrival/);
    assert.match(await children.nth(1).textContent(), /second part/);
    assert.equal(await page.getByLabel('Issue order', { exact: true }).count(), 0);
    for (const width of [1280, 390, 320]) {
        await page.setViewportSize({ width, height: 1100 });
        assert.ok(
            await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
            `No overflow at ${width}`,
        );
        await page.screenshot({ path: path.join(output, `parts-${width}.png`), fullPage: true });
    }
    await first.focus();
    assert.equal(await first.evaluate((el) => el === document.activeElement), true);
    await page
        .getByRole('group', { name: 'Reading copy' })
        .getByRole('button', { name: 'PDF · (2)', exact: true })
        .click();
    assert.equal(
        await page.getByRole('heading', { name: 'Parts in this copy' }).count(),
        0,
        'Ordinary chapters never become published parts',
    );
    await page
        .getByRole('group', { name: 'Reading copy' })
        .getByRole('button', { name: 'PDF · (1)', exact: true })
        .click();
    await page.getByText('Table of contents', { exact: true }).click();
    assert.equal(await page.getByText('I. First letter', { exact: true }).isVisible(), true);
    const assertNoGeneratedMarkers = async () => {
        assert.ok((await page.locator('.fl-toc-list > li').count()) > 0);
        const markers = await page.locator('.fl-toc-list > li').evaluateAll((nodes) =>
            nodes.map((node) => ({
                listStyle: getComputedStyle(node).listStyleType,
                content: getComputedStyle(node, '::marker').content,
            })),
        );
        assert.ok(
            markers.every((marker) => marker.listStyle === 'none' && marker.content === '""'),
            `Source labels have no extra markers even under numbered host-theme lists: ${JSON.stringify(markers)}`,
        );
    };
    await assertNoGeneratedMarkers();
    assert.equal(
        await page.getByText('I. First letter', { exact: true }).textContent(),
        'I. First letter',
    );
    await page
        .getByRole('group', { name: 'Reading copy' })
        .getByRole('button', { name: 'EPUB', exact: true })
        .click();
    const pressedCopy = page
        .getByRole('group', { name: 'Reading copy' })
        .getByRole('button', { pressed: true });
    assert.equal(await pressedCopy.textContent(), 'EPUB');
    assert.equal(await pressedCopy.getAttribute('title'), 'EPUB · Combined edition');
    const epubChapter = page.getByRole('link', { name: 'I. The journey' });
    assert.match(
        await epubChapter.getAttribute('href'),
        /reader\/12\?toc=toc_000000000000000000000005#share_token=fixture-share/,
    );
    assert.equal(
        await page.getByText('I. First letter', { exact: true }).count(),
        0,
        'EPUB never borrows the PDF TOC',
    );
    await assertNoGeneratedMarkers();
    await page.screenshot({ path: path.join(output, 'epub-toc-320.png'), fullPage: true });
    await page
        .getByRole('group', { name: 'Reading copy' })
        .getByRole('button', { name: 'PDF · (1)', exact: true })
        .click();
    await page.getByRole('button', { name: 'Configure Book type' }).click();
    const dialog = page.getByRole('dialog');
    await dialog.getByLabel('Display Style', { exact: true }).selectOption('parts');
    assert.equal(await dialog.getByLabel('Sort Children By', { exact: true }).count(), 0);
    assert.equal(await dialog.getByRole('group', { name: 'Year and issue sorting' }).count(), 0);
    assert.ok(await dialog.evaluate((el) => el.scrollWidth <= el.clientWidth + 1));
    await dialog.getByLabel('Display Style', { exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: path.join(output, 'config-320.png') });
    await dialog.getByRole('button', { name: 'Save Changes', exact: true }).click();
    await dialog.waitFor({ state: 'hidden' });
    assert.equal(savedType.logical_archetype, 'singular');
    assert.equal(
        savedType.type_config,
        undefined,
        'Unchanged configuration is omitted rather than reconstructed',
    );
    await page.getByRole('button', { name: 'Edit contents', exact: true }).click();
    const checks = page.getByRole('checkbox', { name: /Published part/ });
    await checks.first().waitFor();
    assert.equal(await checks.nth(0).isChecked(), true);
    assert.equal(await checks.nth(1).isChecked(), false);
    assert.equal(await checks.nth(2).isChecked(), true);
    await checks.nth(2).uncheck();
    await page
        .getByRole('button', { name: 'Add person or organization', exact: true })
        .first()
        .click();
    await page
        .getByRole('textbox', { name: 'Contributor name', exact: true })
        .first()
        .fill('Synthetic contributor');
    const displayName = page
        .getByRole('textbox', {
            name: 'Contributor display name',
            exact: true,
        })
        .first();
    await displayName.fill('Synthetic pen name');
    await displayName.fill('');
    const authorId = page
        .getByRole('spinbutton', {
            name: 'Linked Library author ID',
            exact: true,
        })
        .first();
    await authorId.fill('52');
    await page.getByRole('button', { name: 'Unlink', exact: true }).first().click();
    assert.equal(await authorId.inputValue(), '');
    await authorId.fill('53');
    await authorId.fill('');
    const pages = page.getByRole('spinbutton', { name: 'PDF page', exact: true });
    await pages.nth(0).fill('10');
    await page
        .getByRole('textbox', { name: 'Printed page label (optional)', exact: true })
        .nth(1)
        .fill('xi');
    await pages.nth(1).fill('12');
    await page.getByRole('button', { name: 'Save draft', exact: true }).click();
    await page
        .getByText('Draft saved. The published contents have not changed.', { exact: true })
        .waitFor();
    assert.equal(savedDraft.entries[0].kind, 'part');
    assert.equal(Object.hasOwn(savedDraft.entries[1], 'kind'), false);
    assert.equal(savedDraft.entries[0].id, entries[0].id);
    assert.deepEqual(savedDraft.entries[0].contributors, [
        { name: 'Synthetic contributor', role: 'author' },
    ]);
    assert.deepEqual(savedDraft.entries[0].children[0].contributors, [
        {
            name: 'Printed child credit',
            role: 'editor',
            author_id: 32,
            display_name: 'Child pen name',
        },
    ]);
    assert.deepEqual(savedDraft.entries[0].target, { type: 'pdf', page: 10 });
    assert.deepEqual(savedDraft.entries[0].children[0].target, {
        type: 'pdf',
        page: 12,
        page_label: 'xi',
    });
    assert.equal(savedDraft.expected_revision, 1);
    assert.ok(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
        'Editor fits at 320px',
    );
    assert.ok(
        await page
            .locator('.fl-toc-list fieldset')
            .evaluateAll((nodes) =>
                nodes.every(
                    (node) =>
                        node.getBoundingClientRect().right <=
                        node.closest('section').getBoundingClientRect().right,
                ),
            ),
        'Nested editor cards stay inside the editor panel',
    );
    assert.equal(
        await page
            .getByText('Subsection of First booklet. Journey and arrival', { exact: true })
            .isVisible(),
        true,
    );
    const mobileCards = await page.locator('.fl-toc-list fieldset').evaluateAll((nodes) =>
        nodes.map((node) => ({
            left: node.getBoundingClientRect().left,
            width: node.getBoundingClientRect().width,
        })),
    );
    assert.ok(
        mobileCards.every(
            (card) =>
                Math.abs(card.left - mobileCards[0].left) <= 1 &&
                Math.abs(card.width - mobileCards[0].width) <= 1,
        ),
        'Mobile entries and subsections use the same full width',
    );
    await checks.nth(0).scrollIntoViewIfNeeded();
    await page.screenshot({ path: path.join(output, 'toc-editor-320.png') });
    await assertNoGeneratedMarkers();
    assert.equal(
        savedDraft.entries[0].children[0].label,
        'I. First letter',
        'Saving preserves source numbering',
    );
    onlyPdfToc = true;
    await page.reload();
    await page.getByText('Table of contents', { exact: true }).waitFor();
    assert.equal(await page.getByRole('group', { name: 'Reading copy' }).count(), 0);
    assert.equal(
        await page
            .getByText('Other reading copies have no published contents available here.', {
                exact: true,
            })
            .count(),
        1,
    );
    await page.screenshot({
        path: path.join(output, 'single-published-toc-320.png'),
        fullPage: true,
    });
    onlyPdfToc = false;
    unavailableCopy = 11;
    await page.reload();
    await page.getByText('Some contents could not be loaded.', { exact: true }).waitFor();
    assert.equal(
        await page.getByRole('link', { name: /First booklet.*Read part/ }).isVisible(),
        true,
    );
    assert.deepEqual(
        await page
            .getByRole('group', { name: 'Reading copy' })
            .getByRole('button')
            .evaluateAll((nodes) => nodes.map((node) => node.getAttribute('title'))),
        ['PDF · Combined scan — both booklets', 'EPUB · Combined edition'],
    );
    unavailableCopy = 0;
    await page.getByRole('button', { name: 'Try again', exact: true }).click();
    await page
        .getByRole('group', { name: 'Reading copy' })
        .getByRole('button', { name: 'PDF · (2)', exact: true })
        .waitFor({ state: 'attached' });
    await page.getByRole('button', { name: 'Edit contents', exact: true }).click();
    const title = page.getByPlaceholder('Chapter, article, or section title').first();
    await title.fill('Retained after an uncertain save');
    uncertainDraft = true;
    await page.getByRole('button', { name: 'Save draft', exact: true }).click();
    await page.getByText(/The update could not be confirmed\./).waitFor();
    assert.equal(await title.inputValue(), 'Retained after an uncertain save');
    assert.equal(await title.isDisabled(), true);
    assert.ok(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
        'Uncertain-write recovery fits at 320px',
    );
    await page
        .getByRole('button', { name: 'Reload stored contents', exact: true })
        .scrollIntoViewIfNeeded();
    await page.screenshot({ path: path.join(output, 'toc-recovery-320.png') });
    await page.getByRole('button', { name: 'Reload stored contents', exact: true }).click();
    await page.getByText('Revision 3', { exact: true }).waitFor();
    assert.equal(await title.inputValue(), 'Retained after an uncertain save');
    assert.equal(await title.isDisabled(), false);
    assert.ok(
        tocRequests.every((request) => request.currentNonce && request.currentShare),
        'Every TOC request uses its captured credentials',
    );
    assert.deepEqual(errors, []);
    console.log(
        'Multipart book browser acceptance passed (1280/390/320px, order, copy scope, keyboard, editor round trip, singular Book configuration).',
    );
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
