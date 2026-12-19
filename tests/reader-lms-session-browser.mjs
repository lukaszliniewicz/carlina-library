import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { execFileSync } from 'node:child_process';
import { mkdtemp, readFile, rm, mkdir, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';

// An optional external build-tool package avoids changing the product lockfile
// for this opt-in maintainer browser check.
const tools = createRequire(process.env.READER_BROWSER_TOOLCHAIN || new URL('../package.json', import.meta.url));
const { build } = tools('esbuild');
const { chromium, firefox } = tools('playwright');

// Entirely synthetic loopback fixture. No production cookies, accounts or files.
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const directory = await mkdtemp(path.join(tmpdir(), 'reader-lms-session-'));
const evidence = process.env.READER_SESSION_EVIDENCE;
const payload = JSON.parse(execFileSync('php', ['tests/fixtures/reader/session-metadata.php'], { cwd: root, encoding: 'utf8' }));
const nonce = new URL(payload.asset_url).searchParams.get('_wpnonce');
assert.equal(nonce, 'synthetic-reader-nonce-17');

function syntheticPdf() {
    const streams = [1, 2].map(n => `BT /F1 24 Tf 48 700 Td (Authenticated LMS PDF - page ${n}) Tj ET\n`);
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R 5 0 R] /Count 2 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 7 0 R >> >> /Contents 4 0 R >>',
        `<< /Length ${streams[0].length} >>\nstream\n${streams[0]}endstream`,
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 7 0 R >> >> /Contents 6 0 R >>',
        `<< /Length ${streams[1].length} >>\nstream\n${streams[1]}endstream`,
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    let text = '%PDF-1.4\n'; const offsets = [0];
    objects.forEach((o, i) => { offsets.push(Buffer.byteLength(text)); text += `${i + 1} 0 obj\n${o}\nendobj\n`; });
    const start = Buffer.byteLength(text);
    text += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
    text += offsets.slice(1).map(o => `${String(o).padStart(10, '0')} 00000 n \n`).join('');
    text += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${start}\n%%EOF\n`;
    return Buffer.from(text);
}
const pdf = syntheticPdf();
let server, browser, origin, omitNonce = false, revoked = false;
const assetRequests = [], results = [];
try {
    await build({ stdin: { contents: `import React from 'react';import{createRoot}from'react-dom/client';import{MemoryRouter,Routes,Route}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/wp-json/free-library/v1/'));apiFetch.use(apiFetch.createNonceMiddleware('synthetic-reader-nonce-17'));createRoot(document.getElementById('root')).render(<MemoryRouter initialEntries={['/reader/111']}><Routes><Route path='/reader/:versionId' element={<Reader/>}/></Routes></MemoryRouter>);`, sourcefile: 'reader-fixture.tsx', resolveDir: root, loader: 'tsx' }, outfile: path.join(directory, 'main.js'), bundle: true, format: 'esm', jsx: 'automatic', define: { 'process.env.NODE_ENV': '"production"' }, logLevel: 'silent' });
    server = createServer(async (req, res) => {
        try {
            const url = new URL(req.url, origin);
            if (url.pathname.endsWith('/reader/versions/111')) {
                const data = structuredClone(payload);
                const asset = new URL(data.asset_url); asset.protocol = 'http:'; asset.host = new URL(origin).host;
                if (omitNonce) asset.searchParams.delete('_wpnonce');
                data.asset_url = asset.href;
                res.setHeader('Content-Type', 'application/json');res.end(JSON.stringify(data));return;
            }
            if (url.pathname.endsWith('/reader/assets/111')) {
                const cookie = String(req.headers.cookie || '').includes('reader_fixture_member=17');
                const valid = cookie && url.searchParams.get('_wpnonce') === nonce && !revoked;
                assetRequests.push({ status: valid ? 200 : 404, cookie, nonce: url.searchParams.has('_wpnonce') });
                res.statusCode = valid ? 200 : 404;
                res.setHeader('Content-Type', valid ? 'application/pdf' : 'application/json');
                res.setHeader('Cache-Control', 'private, no-store');
                res.setHeader('Accept-Ranges', 'none');
                res.end(valid ? pdf : JSON.stringify({ code: 'reader_item_not_found' })); return;
            }
            if (url.pathname.startsWith('/wp-json/')) { res.setHeader('Content-Type', 'application/json');res.end('[]');return; }
            if (url.pathname.endsWith('pdf.worker.min.mjs')) { res.setHeader('Content-Type', 'text/javascript');res.end(await readFile(path.join(root, 'node_modules/pdfjs-dist/build/pdf.worker.min.mjs')));return; }
            if (url.pathname === '/main.css') { res.setHeader('Content-Type', 'text/css');res.end(await readFile(path.join(directory, 'main.css')));return; }
            if (url.pathname === '/main.js') { res.setHeader('Content-Type', 'text/javascript');res.end(await readFile(path.join(directory, 'main.js')));return; }
            if (url.pathname === '/style.css') { res.setHeader('Content-Type', 'text/css');res.end(await readFile(path.join(root, 'free-library/build/index.css')));return; }
            res.setHeader('Content-Type', 'text/html');res.setHeader('Set-Cookie', 'reader_fixture_member=17; HttpOnly; SameSite=Lax; Path=/');
            res.end('<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/main.css"><style>body{margin:0}#root{height:100vh}</style></head><body><div class="free-library-app-scope" id="root"></div><script type="module" src="/main.js"></script></body></html>');
        } catch (error) { res.statusCode = 500;res.end(String(error)); }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    if (evidence) await mkdir(evidence, { recursive: true, mode: 0o700 });
    for (const [name, engine] of [['chromium', chromium], ['firefox', firefox]]) {
        browser = await engine.launch({ headless: true });
        for (const width of [1440, 390]) {
            const page = await browser.newPage({ viewport: { width, height: 1000 } });
            await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
            omitNonce = true;revoked = false;
            await page.goto(origin);
            await page.getByText('Unable to load this PDF.', { exact: true }).waitFor({ timeout: 20000 });
            assert.equal(assetRequests.at(-1).status, 404);
            omitNonce = false;
            await page.reload();
            await page.locator('.react-pdf__Page__canvas').first().waitFor({ timeout: 20000 });
            await page.getByText('Authenticated LMS PDF - page 1', { exact: true }).waitFor({ timeout: 15000 });
            assert.equal(assetRequests.at(-1).status, 200);
            assert.equal(assetRequests.at(-1).cookie, true);
            assert.equal(assetRequests.at(-1).nonce, true);
            const canvas = await page.locator('.react-pdf__Page__canvas').first().evaluate(c => ({ width: c.width, height: c.height }));
            assert.ok(canvas.width > 0 && canvas.height > 0);
            if (evidence) await page.screenshot({ path: path.join(evidence, `${name}-${width}.png`) });
            results.push({ browser: name, width, before: '404 and visible PDF error', after: '200 and PDF canvas plus text rendered', canvas });
            revoked = true;await page.reload();await page.getByText('Unable to load this PDF.', { exact: true }).waitFor({ timeout: 20000 });
            assert.equal(assetRequests.at(-1).status, 404);
            await page.close();revoked = false;
        }
        await browser.close();browser = null;
    }
    console.log(JSON.stringify({ mode: 'Real ReaderView and PHP-generated metadata; synthetic loopback cookie/nonce boundary, not live WordPress login', results }, null, 2));
    if (evidence) await writeFile(path.join(evidence, 'results.json'), JSON.stringify(results, null, 2), { mode: 0o600 });
} finally {
    await browser?.close();
    if (server) await new Promise(resolve => server.close(resolve));
    await rm(directory, { recursive: true, force: true });
}
