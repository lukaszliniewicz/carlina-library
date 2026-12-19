import { readerAnnotationFixture, readerProgressFixture } from './fixtures/reader/records.mjs';
import { chromium, firefox } from '@playwright/test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { execFileSync } from 'node:child_process';
import { mkdtemp, readFile, rm, mkdir, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { openMore } from './reader-display-browser-checks.mjs';
import {
    cardAction,
    closeWorkspace,
    isPhone,
    noteCard,
    openWorkspaceTab,
    toastButton,
} from './reader-workspace-browser-checks.mjs';

// An optional external build-tool package avoids changing the product lockfile
// for this opt-in maintainer browser check.
const tools = createRequire(
    process.env.READER_BROWSER_TOOLCHAIN || new URL('../package.json', import.meta.url),
);
const { build } = tools('esbuild');

// Entirely synthetic loopback fixture. No production cookies, accounts or files.
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const directory = await mkdtemp(path.join(tmpdir(), 'reader-lms-session-'));
const evidence = process.env.READER_SHARING_EVIDENCE;
const selectedEngine = process.env.READER_BENCH_ENGINE;
// Reuse the actual reader/producer fixture for one bounded mutation acceptance row.
const annotationWritesMode = process.env.READER_ANNOTATION_WRITES === '1';
const sidebarResizeMode = process.env.READER_SIDEBAR_RESIZE === '1';
const selectedWidth = process.env.READER_BENCH_WIDTH
    ? Number(process.env.READER_BENCH_WIDTH)
    : null;
assert.ok(!selectedEngine || ['chromium', 'firefox'].includes(selectedEngine));
assert.ok(selectedWidth === null || [1440, 390].includes(selectedWidth));
assert.ok(
    !(annotationWritesMode || sidebarResizeMode) ||
        (selectedEngine === 'chromium' && selectedWidth === 1440),
    'Focused reader modes use the bounded Chromium1440 acceptance row.',
);
assert.ok(!(annotationWritesMode && sidebarResizeMode), 'Select one focused reader mode.');
const payload = JSON.parse(
    execFileSync('php', ['tests/fixtures/reader/session-metadata.php'], {
        cwd: root,
        encoding: 'utf8',
    }),
);
const nonce = new URL(payload.asset_url).searchParams.get('_wpnonce');
assert.equal(nonce, 'synthetic-reader-nonce-17');

function syntheticPdf() {
    const streams = [1, 2].map(
        (n) => `BT /F1 24 Tf 48 700 Td (Authenticated LMS PDF - page ${n}) Tj ET\n`,
    );
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R /Outlines 8 0 R >>',
        '<< /Type /Pages /Kids [3 0 R 5 0 R] /Count 2 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 7 0 R >> >> /Contents 4 0 R >>',
        `<< /Length ${streams[0].length} >>\nstream\n${streams[0]}endstream`,
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 7 0 R >> >> /Contents 6 0 R >>',
        `<< /Length ${streams[1].length} >>\nstream\n${streams[1]}endstream`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Type /Outlines /First 9 0 R /Last 10 0 R /Count 2 >>',
        '<< /Title (Opening section) /Parent 8 0 R /Next 10 0 R /Dest [0 /Fit] >>',
        '<< /Title (Second section) /Parent 8 0 R /Prev 9 0 R /Dest [5 0 R /Fit] >>',
    ];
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
const pdf = syntheticPdf();
let server,
    browser,
    origin,
    omitNonce = false,
    revoked = false;
const assetRequests = [],
    results = [],
    writes = [];
payload.item = {
    ...payload.item,
    slug: 'sharing-test',
    title: 'Reader sharing test',
    visibility: 'public',
    can_share: false,
    can_edit: false,
};
const annotations = [
    readerAnnotationFixture({
        user_id: 17,
        id: 21,
        item_id: payload.item.id,
        version_id: 111,
        format: 'pdf',
        annotation_type: 'bookmark',
        locator: { page: 2, page_count: 2 },
        note: 'Private bookmark note',
        tags: ['private-tag'],
        created_at: '2026-01-01T12:00:00Z',
    }),
    readerAnnotationFixture({
        user_id: 17,
        id: 22,
        item_id: payload.item.id,
        version_id: 111,
        format: 'pdf',
        annotation_type: 'highlight',
        locator: { page: 2, page_count: 2 },
        selected_text: 'Authenticated LMS PDF - page 2',
        note: 'Private highlight note',
        citation_text: 'Test source citation',
        created_at: '2026-01-01T12:01:00Z',
    }),
];
const pendingMutations = [];
let nextAnnotationId = 40;
let releaseInitialAnnotations;
const initialAnnotations = new Promise((resolve) => {
    releaseInitialAnnotations = resolve;
});
const waitForMutation = async (index) => {
    const deadline = Date.now() + 5000;
    while (!pendingMutations[index] && Date.now() < deadline)
        await new Promise((resolve) => setTimeout(resolve, 20));
    assert.ok(pendingMutations[index], 'The expected synthetic mutation reached the server.');
    return pendingMutations[index];
};
const finishMutation = async (index, override) => {
    const pending = await waitForMutation(index);
    pending.commit();
    pending.response.end(JSON.stringify(override ?? pending.result));
};

async function exerciseSidebarResize(page) {
    const pageErrors = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));
    const separator = page.getByRole('separator', { name: 'Resize reader sidebar' });
    await separator.waitFor();
    await page.evaluate(() => {
        document.body.style.cursor = 'crosshair';
        document.body.style.userSelect = 'text';
    });
    const width = async () => Number(await separator.getAttribute('aria-valuenow'));
    const start = async (clientX = 100) =>
        separator.evaluate(
            (element, x) =>
                element.dispatchEvent(
                    new MouseEvent('mousedown', { bubbles: true, button: 0, clientX: x }),
                ),
            clientX,
        );
    const move = async (clientX) => {
        await page.evaluate(
            (x) => window.dispatchEvent(new MouseEvent('mousemove', { clientX: x })),
            clientX,
        );
        await page.evaluate(() => new Promise(requestAnimationFrame));
    };
    const assertReleased = async () =>
        assert.deepEqual(
            await page.evaluate(() => ({
                cursor: document.body.style.cursor,
                selection: document.body.style.userSelect,
            })),
            { cursor: 'crosshair', selection: 'text' },
        );

    const initialWidth = await width();
    await start();
    await move(132);
    assert.equal(await width(), initialWidth + 32);
    await page.evaluate(() => window.dispatchEvent(new Event('blur')));
    await assertReleased();
    const blurredWidth = await width();
    await move(180);
    assert.equal(await width(), blurredWidth);

    await start();
    await move(900);
    assert.equal(await width(), 560);
    await move(-900);
    assert.equal(await width(), 260);
    await page.evaluate(() => window.dispatchEvent(new MouseEvent('mouseup')));
    await assertReleased();

    await start();
    await move(132);
    const replacementWidth = await width();
    await start(200);
    await move(232);
    assert.equal(await width(), replacementWidth + 32);
    await page.evaluate(() => window.dispatchEvent(new MouseEvent('mouseup')));
    await assertReleased();
    const finishedWidth = await width();
    await move(280);
    assert.equal(await width(), finishedWidth);

    await separator.press('ArrowRight');
    const keyboardWidth = await width();
    assert.equal(keyboardWidth, Math.min(560, finishedWidth + 16));
    // No collapsed rail any more: closing the sidebar removes it, opening brings it back.
    const toggle = page.getByRole('button', { name: 'Contents and notes', exact: true });
    await start();
    await toggle.evaluate((el) => el.click());
    await separator.waitFor({ state: 'detached' });
    await assertReleased();
    await move(900);
    await toggle.click();
    await separator.waitFor();
    assert.equal(await width(), keyboardWidth);

    await start();
    await page.evaluate(() => window.__readerNavigate('/item/sharing-test'));
    await page.waitForFunction(() => !document.querySelector('[data-free-library-reader-shell]'));
    await assertReleased();
    await move(900);
    await assertReleased();
    assert.deepEqual(pageErrors, []);
    return {
        blurAndMouseupRelease: true,
        replacementDragOwnsItsStyles: true,
        collapseAndRouteUnmountRelease: true,
        keyboardWidthPreserved: true,
    };
}

async function exerciseAnnotationWrites(page, showControls) {
    const pageErrors = [];
    page.on('pageerror', (error) => pageErrors.push(error.message));
    await showControls();
    const addNote = page.locator('header').getByRole('button', { name: 'Note', exact: true });
    assert.equal(await addNote.isDisabled(), true);
    releaseInitialAnnotations();
    await addNote.click();
    const pageNote = page
        .getByRole('textbox', { name: 'Page note', exact: true })
        .filter({ visible: true });
    const savePageNote = page
        .getByRole('button', { name: 'Save note', exact: true })
        .filter({ visible: true });
    await pageNote.fill('Submitted page note');
    await savePageNote.click();
    await waitForMutation(0);
    await pageNote.fill('Page note edited while saving');
    await finishMutation(0);
    await savePageNote.waitFor({ state: 'visible' });
    assert.equal(await pageNote.inputValue(), 'Page note edited while saving');
    assert.equal(
        new URL(
            await page.evaluate(() => window.__readerLocation),
            'http://fixture.invalid',
        ).searchParams.has('annotation'),
        false,
    );

    // A second, unchanged submission may close and focus its own admitted record.
    await savePageNote.click();
    const created = await waitForMutation(1);
    await finishMutation(1);
    await pageNote.waitFor({ state: 'detached' });
    await page.waitForFunction(
        (id) =>
            new URL(window.__readerLocation, location.origin).searchParams.get('annotation') ===
            String(id),
        created.result.id,
    );
    const row = noteCard(page, created.result.id);
    await cardAction(page, created.result.id, 'page note', 'Edit note');
    const edit = row.locator('textarea');
    const saveEdit = row.getByRole('button', { name: 'Save note', exact: true });
    await edit.fill('Submitted edit');
    await saveEdit.click();
    await waitForMutation(2);
    await edit.fill('New draft after submitting');
    await finishMutation(2);
    await saveEdit.waitFor({ state: 'visible' });
    assert.equal(await edit.inputValue(), 'New draft after submitting');

    // A well-shaped record for another ID must leave the editor open and unchanged.
    await saveEdit.click();
    const malformed = await waitForMutation(3);
    await finishMutation(3, { ...malformed.result, id: 999 });
    await page
        .getByText('Could not save bookmark note.', { exact: true })
        .filter({ visible: true })
        .waitFor();
    assert.equal(await edit.inputValue(), 'New draft after submitting');
    assert.equal(await page.locator('[data-reader-annotation-id="999"]').count(), 0);
    await saveEdit.click();
    await finishMutation(4);
    await edit.waitFor({ state: 'detached' });

    // A delete is held for its Undo toast and sent when the toast closes. The submitted delete
    // can clear its own focus but cannot restore an old query.
    await cardAction(page, created.result.id, 'page note', 'Delete');
    await row.waitFor({ state: 'detached' });
    assert.equal(
        pendingMutations.length,
        5,
        'Nothing is sent to the server while the Undo toast is open',
    );
    await page.evaluate(
        (id) => window.__readerNavigate(`/reader/111?annotation=${id}&kept=latest`),
        created.result.id,
    );
    await page.waitForFunction(() => window.__readerLocation.includes('kept=latest'));
    await toastButton(page, 'Dismiss').click();
    await waitForMutation(5);
    await finishMutation(5);
    const finalUrl = await page
        .waitForFunction(
            () =>
                !new URL(window.__readerLocation, location.origin).searchParams.has('annotation') &&
                window.__readerLocation,
        )
        .then((handle) => handle.jsonValue())
        .then((location) => new URL(location, 'http://fixture.invalid'));
    assert.equal(finalUrl.searchParams.get('kept'), 'latest');
    assert.equal(finalUrl.searchParams.has('annotation'), false);

    // A replaced native text selection survives an older highlight acknowledgement.
    const selectText = async (partial) => {
        // A native PDF drag focuses its document before creating the range.
        await page.getByRole('region', { name: 'PDF document', exact: true }).focus();
        return page
            .locator('.react-pdf__Page__textContent span')
            .first()
            .evaluate((el, trim) => {
                const range = document.createRange();
                range.selectNodeContents(el);
                if (trim) {
                    range.setStart(el.firstChild, 1);
                    range.setEnd(el.firstChild, el.textContent.length - 1);
                }
                const selection = window.getSelection();
                selection.removeAllRanges();
                selection.addRange(range);
                el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
                return selection.toString();
            }, partial);
    };
    await selectText(false);
    await page.evaluate(() => {
        window.__readerHoldClipboard = true;
    });
    await page.getByRole('button', { name: 'Copy', exact: true }).click();
    await page.waitForFunction(() => typeof window.__readerResolveClipboard === 'function');
    await selectText(true);
    await page.evaluate(() => {
        window.__readerHoldClipboard = false;
        window.__readerResolveClipboard();
        return new Promise(requestAnimationFrame);
    });
    assert.equal(await page.getByRole('button', { name: 'Copied', exact: true }).count(), 0);
    await page.getByRole('button', { name: 'Copy', exact: true }).waitFor();
    await selectText(false);
    await page.getByRole('button', { name: 'Highlight', exact: true }).click();
    await waitForMutation(6);
    const replacementText = await selectText(true);
    assert.ok(replacementText);
    await page.waitForFunction(
        (text) => window.getSelection().toString() === text,
        replacementText,
        { timeout: 3000 },
    );
    await finishMutation(6);
    await page
        .getByRole('button', { name: 'Highlight', exact: true })
        .waitFor({ state: 'visible' });
    assert.equal(await page.evaluate(() => window.getSelection().toString()), replacementText);
    await page.getByRole('button', { name: 'Highlight', exact: true }).click();
    const replacement = await waitForMutation(7);
    assert.equal(replacement.body.selected_text, replacementText.replace(/\s+/g, ' ').trim());
    assert.equal(replacement.body.locator.page, 2);
    assert.ok(Array.isArray(replacement.body.locator.highlight_rects));
    assert.ok(replacement.body.locator.highlight_rects.length > 0);
    await finishMutation(7);
    await page
        .getByRole('button', { name: 'Share selected passage', exact: true })
        .waitFor({ state: 'detached' });
    assert.equal(await page.evaluate(() => window.getSelection().toString()), '');
    // Stabilizing text callbacks must still repaint changed search results.
    await page.keyboard.press('Control+f');
    const search = page.getByRole('textbox', { name: 'Search book text', exact: true });
    await search.fill('Authenticated');
    await search.press('Enter');
    await page.locator('.fl-reader-search-hit').first().waitFor();
    await search.fill('missing-term-for-reader-fixture');
    await search.press('Enter');
    await page.waitForFunction(
        () => document.querySelectorAll('.fl-reader-search-hit').length === 0,
    );
    await page.getByRole('button', { name: 'Close book search', exact: true }).click();
    // Copy citation (in More) no longer saves a citation record. Without a clipboard API it
    // cannot throw, says so in a toast, and sends nothing to the server.
    await page.evaluate(() =>
        Object.defineProperty(navigator, 'clipboard', {
            configurable: true,
            value: undefined,
        }),
    );
    const mutationsBefore = pendingMutations.length;
    await showControls();
    await (
        await openMore(page)
    )
        .getByRole('button', { name: 'Copy citation', exact: true })
        .click();
    await page
        .locator('[data-reader-toast]')
        .filter({ hasText: /Citation copied|Could not copy/ })
        .waitFor();
    assert.equal(pendingMutations.length, mutationsBefore, 'Copying a citation saves nothing');
    assert.deepEqual(pageErrors, []);
    for (const mutation of pendingMutations) {
        assert.equal(mutation.body.expected_user_id, 17);
        assert.equal(mutation.nonce, nonce);
    }
    return {
        initialReadBarrier: true,
        changedCreateAndEditDraftsPreserved: true,
        malformedAcknowledgementRetainsDraft: true,
        validDraftsClose: true,
        deletePreservesCurrentUrl: true,
        capturedPrincipalAndNonce: true,
        replacementDraftPreservedAndCurrentSelectionCleared: true,
        searchHighlightsRepaint: true,
        staleClipboardCompletionIgnored: true,
        missingClipboardCopyCitationIsHarmless: true,
        deleteWaitsForUndoToast: true,
        annotationWritesMeasured: pendingMutations.length,
    };
}
try {
    await build({
        stdin: {
            contents: `import React from 'react';import{createRoot}from'react-dom/client';import{MemoryRouter,Routes,Route,useNavigate,useLocation}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';import{SettingsProvider}from'./src/contexts/SettingsContext.tsx';const settings={library_page_url:location.origin+'/',is_logged_in:true,user_id:17,rest_nonce:'synthetic-reader-nonce-17'};window.freeLibrarySettings=settings;apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/wp-json/free-library/v1/'));apiFetch.use(apiFetch.createNonceMiddleware('synthetic-reader-nonce-17'));function FixtureReader(){const navigate=useNavigate();const current=useLocation();React.useLayoutEffect(()=>{window.__readerNavigate=navigate;window.__readerLocation=current.pathname+current.search;},[navigate,current]);return <Reader/>;}createRoot(document.getElementById('root')).render(<SettingsProvider settings={settings}><MemoryRouter initialEntries={[location.pathname.startsWith('/reader/')?location.pathname+location.search:'/reader/111']}><Routes><Route path='/reader/:versionId' element={<FixtureReader/>}/></Routes></MemoryRouter></SettingsProvider>);`,
            sourcefile: 'reader-fixture.tsx',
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
            if (url.pathname.endsWith('/reader/versions/111')) {
                const data = structuredClone(payload);
                const asset = new URL(data.asset_url);
                asset.protocol = 'http:';
                asset.host = new URL(origin).host;
                if (omitNonce) asset.searchParams.delete('_wpnonce');
                data.asset_url = asset.href;
                res.setHeader('Content-Type', 'application/json');
                res.end(JSON.stringify(data));
                return;
            }
            if (url.pathname.endsWith('/reader/assets/111')) {
                const cookie = String(req.headers.cookie || '').includes(
                    'reader_fixture_member=17',
                );
                const valid = cookie && url.searchParams.get('_wpnonce') === nonce && !revoked;
                assetRequests.push({
                    status: valid ? 200 : 404,
                    cookie,
                    nonce: url.searchParams.has('_wpnonce'),
                });
                res.statusCode = valid ? 200 : 404;
                res.setHeader('Content-Type', valid ? 'application/pdf' : 'application/json');
                res.setHeader('Cache-Control', 'private, no-store');
                res.setHeader('Accept-Ranges', 'none');
                res.end(valid ? pdf : JSON.stringify({ code: 'reader_item_not_found' }));
                return;
            }
            const method = req.headers['x-http-method-override'] || req.method;
            const annotationRoute = url.pathname.match(/\/reader\/annotations(?:\/([0-9]+))?$/);
            if (
                annotationWritesMode &&
                annotationRoute &&
                ['POST', 'PUT', 'DELETE'].includes(method)
            ) {
                let text = '';
                for await (const chunk of req) text += chunk;
                const body = JSON.parse(text);
                const fields = Object.fromEntries(
                    Object.entries(body).filter(([key]) => key !== 'expected_user_id'),
                );
                const id = Number(annotationRoute[1]);
                const previous = annotations.find((row) => row.id === id);
                if (method !== 'POST') assert.ok(previous);
                const row =
                    method === 'POST'
                        ? readerAnnotationFixture({
                              ...fields,
                              user_id: 17,
                              id: nextAnnotationId++,
                          })
                        : method === 'PUT'
                          ? { ...previous, ...fields }
                          : previous;
                const result = method === 'DELETE' ? { deleted: true, annotation: row } : row;
                const commit = () => {
                    const index = annotations.findIndex((saved) => saved.id === row.id);
                    if (method === 'DELETE') annotations.splice(index, 1);
                    else if (index >= 0) annotations[index] = row;
                    else annotations.push(row);
                };
                res.setHeader('Content-Type', 'application/json');
                pendingMutations.push({
                    body,
                    nonce: req.headers['x-wp-nonce'],
                    result,
                    commit,
                    response: res,
                });
                writes.push({ path: url.pathname, method: method });
                return;
            }
            if (
                annotationWritesMode &&
                url.pathname.endsWith('/reader/progress') &&
                req.method !== 'GET'
            ) {
                let text = '';
                for await (const chunk of req) text += chunk;
                const fields = Object.fromEntries(
                    Object.entries(JSON.parse(text)).filter(([key]) => key !== 'expected_user_id'),
                );
                res.setHeader('Content-Type', 'application/json');
                res.end(JSON.stringify(readerProgressFixture({ ...fields, user_id: 17 })));
                return;
            }
            if (!['GET', 'HEAD', 'OPTIONS'].includes(req.method)) {
                writes.push({ path: url.pathname, method: req.method });
                res.setHeader('Content-Type', 'application/json');
                res.end('{}');
                return;
            }
            if (url.pathname.endsWith('/reader/progress')) {
                // As WordPress answers a progress read with no saved place.
                res.statusCode = 204;
                res.end();
                return;
            }
            if (url.pathname.endsWith('/reader/annotations')) {
                if (annotationWritesMode) await initialAnnotations;
                res.setHeader('Content-Type', 'application/json');
                res.end(JSON.stringify(annotations));
                return;
            }
            if (url.pathname.startsWith('/wp-json/')) {
                res.setHeader('Content-Type', 'application/json');
                res.end('[]');
                return;
            }
            if (url.pathname.endsWith('pdf.worker.min.mjs')) {
                res.setHeader('Content-Type', 'text/javascript');
                res.end(
                    await readFile(
                        path.join(root, 'node_modules/pdfjs-dist/build/pdf.worker.min.mjs'),
                    ),
                );
                return;
            }
            if (url.pathname === '/main.css') {
                res.setHeader('Content-Type', 'text/css');
                res.end(await readFile(path.join(directory, 'main.css')));
                return;
            }
            if (url.pathname === '/main.js') {
                res.setHeader('Content-Type', 'text/javascript');
                res.end(await readFile(path.join(directory, 'main.js')));
                return;
            }
            if (url.pathname === '/style.css') {
                res.setHeader('Content-Type', 'text/css');
                res.end(await readFile(path.join(root, 'free-library/build/index.css')));
                return;
            }
            res.setHeader('Content-Type', 'text/html');
            res.setHeader('Set-Cookie', 'reader_fixture_member=17; HttpOnly; SameSite=Lax; Path=/');
            res.end(
                '<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/main.css"><style>body{margin:0}#root{height:100vh}</style></head><body><div class="free-library-app-scope" id="root"></div><script type="module" src="/main.js"></script></body></html>',
            );
        } catch (error) {
            res.statusCode = 500;
            res.end(String(error));
        }
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    if (evidence) await mkdir(evidence, { recursive: true, mode: 0o700 });
    omitNonce = false;
    for (const [name, engine] of [
        ['chromium', chromium],
        ['firefox', firefox],
    ].filter(([name]) => !selectedEngine || name === selectedEngine)) {
        browser = await engine.launch({ headless: true });
        for (const width of [1440, 390].filter(
            (value) => selectedWidth === null || value === selectedWidth,
        )) {
            const page = await browser.newPage({ viewport: { width, height: 1000 } });
            await page.addInitScript(() =>
                Object.defineProperty(navigator, 'clipboard', {
                    configurable: true,
                    value: {
                        writeText: async (value) => {
                            window.__readerClipboard = value;
                            if (window.__readerHoldClipboard)
                                await new Promise((resolve) => {
                                    window.__readerResolveClipboard = resolve;
                                });
                        },
                    },
                }),
            );
            await page.route('**/*', (route) =>
                new URL(route.request().url()).origin === origin ? route.continue() : route.abort(),
            );
            const showControls = async () => {
                await page.locator('[data-free-library-reader-shell]').focus();
                await page.keyboard.press('Shift');
            };
            // The share dialog is the one named "Share…"; on phones the workspace dialog may be
            // open behind it.
            const shareDialog = () => page.getByRole('dialog', { name: /^Share/ });
            const closeDialog = async () =>
                shareDialog().getByRole('button', { name: 'Close', exact: true }).click();
            await page.goto(
                origin + '/reader/111?reader_page=2' + (annotationWritesMode ? '&kept=before' : ''),
            );
            await page
                .getByText('Authenticated LMS PDF - page 2', { exact: true })
                .first()
                .waitFor({ timeout: 20000 });
            if (sidebarResizeMode) {
                const measurement = await exerciseSidebarResize(page);
                results.push({ browser: name, width, ...measurement });
                await page.close();
                continue;
            }
            if (annotationWritesMode) {
                const measurement = await exerciseAnnotationWrites(page, showControls);
                results.push({ browser: name, width, ...measurement });
                if (evidence)
                    await page.screenshot({
                        path: path.join(evidence, `${name}-${width}-annotation-writes.png`),
                    });
                await page.close();
                continue;
            }
            await showControls();
            // Exercise actual SDK integer and reference outline destinations before sharing.
            const openOutline = async (title) => {
                await showControls();
                await openWorkspaceTab(page, 'Contents');
                await page
                    .getByRole('button', { name: title, exact: true })
                    .filter({ visible: true })
                    .click();
                await closeWorkspace(page);
            };
            await openOutline('Opening section');
            await page
                .getByText('Authenticated LMS PDF - page 1', { exact: true })
                .first()
                .waitFor();
            await openOutline('Second section');
            await page
                .getByText('Authenticated LMS PDF - page 2', { exact: true })
                .first()
                .waitFor();
            await showControls();
            // Wide screens share from the header; phones from the More sheet.
            if (isPhone(page)) {
                await (
                    await openMore(page)
                )
                    .getByRole('button', { name: 'Share this place', exact: true })
                    .click();
            } else {
                await page
                    .locator('header')
                    .getByRole('button', { name: 'Share', exact: true })
                    .click();
            }
            let dialog = shareDialog();
            assert.equal(
                await dialog.getByRole('spinbutton', { name: /PDF page/ }).inputValue(),
                '2',
            );
            await dialog.getByRole('spinbutton', { name: /PDF page/ }).fill('3');
            assert.equal(
                await dialog.getByRole('button', { name: 'Copy link', exact: true }).isDisabled(),
                true,
            );
            await dialog.getByRole('spinbutton', { name: /PDF page/ }).fill('1');
            await dialog.getByRole('button', { name: 'Copy link', exact: true }).click();
            const shared = await page.evaluate(() => window.__readerClipboard);
            assert.equal(shared, origin + '/reader/111?reader_page=1');
            const receiver = await browser.newPage();
            await receiver.goto(shared);
            await receiver
                .getByText('Authenticated LMS PDF - page 1', { exact: true })
                .first()
                .waitFor({ timeout: 20000 });
            await receiver.close();
            await closeDialog();
            // Saved items are cards under "My notes"; Share is in each card's actions menu.
            const openSaved = async () => {
                await showControls();
                await openWorkspaceTab(page, 'My notes');
            };
            await openSaved();
            await cardAction(page, 21, 'bookmark', 'Share');
            dialog = shareDialog();
            assert.ok(
                (
                    await dialog
                        .getByRole('textbox', { name: 'Share link', exact: true })
                        .inputValue()
                ).endsWith('reader_page=2'),
            );
            assert.equal(
                await dialog.getByLabel('Include my private note in the message').isChecked(),
                false,
            );
            await dialog
                .getByRole('button', { name: 'Copy message and link', exact: true })
                .click();
            assert.ok(
                !(await page.evaluate(() => window.__readerClipboard)).includes(
                    'Private bookmark note',
                ),
            );
            await closeDialog();
            if (isPhone(page)) await openSaved();
            await cardAction(page, 22, 'annotated highlight', 'Share');
            dialog = shareDialog();
            assert.ok(
                (await dialog.getByLabel('Message preview', { exact: true }).inputValue()).includes(
                    'Authenticated LMS PDF - page 2',
                ),
            );
            assert.ok(
                !(
                    await dialog.getByLabel('Message preview', { exact: true }).inputValue()
                ).includes('Private highlight note'),
            );
            await dialog.getByLabel('Include my private note in the message').check();
            assert.ok(
                (await dialog.getByLabel('Message preview', { exact: true }).inputValue()).includes(
                    'Private highlight note',
                ),
            );
            await dialog.getByRole('button', { name: 'Copy link', exact: true }).click();
            assert.equal(
                await page.evaluate(() => window.__readerClipboard),
                origin + '/reader/111?reader_page=2',
            );
            const box = await dialog.boundingBox();
            assert.ok(box && box.width <= width && box.x >= 0);
            if (evidence)
                await page.screenshot({ path: path.join(evidence, `${name}-${width}-share.png`) });
            await closeDialog();
            await closeWorkspace(page);
            // Sharing selected text must not require creating a saved highlight.
            await page
                .locator('.react-pdf__Page__textContent span')
                .first()
                .evaluate((el) => {
                    const range = document.createRange();
                    range.selectNodeContents(el);
                    const selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);
                    el.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
                });
            await page
                .getByRole('button', { name: 'Share selected passage', exact: true })
                .waitFor({ timeout: 6000 });
            await page.getByRole('button', { name: 'Share selected passage', exact: true }).click();
            assert.ok(
                (
                    await shareDialog().getByLabel('Message preview', { exact: true }).inputValue()
                ).includes('Authenticated LMS PDF'),
            );
            assert.ok(
                !writes.some(
                    (w) =>
                        w.path.includes('/annotations') ||
                        w.path.includes('/share') ||
                        w.path.includes('/items/'),
                ),
            );
            results.push({
                browser: name,
                width,
                pageLinkOpensChosenPage: true,
                integerAndReferenceOutlineNavigation: true,
                bookmark: true,
                highlight: true,
                unsavedSelection: true,
                privateNoteOptIn: true,
                noAnnotationOrAccessWrites: true,
            });
            await page.close();
        }
        await browser.close();
        browser = null;
    }
    console.log(
        JSON.stringify(
            {
                mode: annotationWritesMode
                    ? 'Real reader annotation writes, held synthetic acknowledgements, loopback only'
                    : sidebarResizeMode
                      ? 'Real reader sidebar drag lifetime, synthetic loopback only'
                      : 'Real reader and share dialog, synthetic two-page PDF and private annotations, loopback only',
                results,
            },
            null,
            2,
        ),
    );
    if (evidence)
        await writeFile(path.join(evidence, 'results.json'), JSON.stringify(results, null, 2), {
            mode: 0o600,
        });
} finally {
    releaseInitialAnnotations();
    for (const pending of pendingMutations) {
        if (pending.response.writableEnded) continue;
        pending.response.statusCode = 503;
        pending.response.end('{}');
    }
    await browser?.close();
    if (server) await new Promise((resolve) => server.close(resolve));
    await rm(directory, { recursive: true, force: true });
}
