/* eslint-disable prettier/prettier -- tests/*.mjs keep the repository's four-space Prettier style */
// Loopback server and real ReaderView bundle for the DjVu browser test.
import { createServer } from 'node:http';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { createRequire } from 'node:module';
import { readerMetadataFixture } from '../reader/records.mjs';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../..');
export const directory = path.join(root, '.cache/reader-djvu-browser');
const fixtureDirectory = path.join(root, 'tests/fixtures/djvu');
await mkdir(directory, { recursive: true, mode: 0o700 });

const fixtureSource = `import React from 'react';import{createRoot}from'react-dom/client';import{MemoryRouter,Routes,Route}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';import{SettingsProvider}from'./src/contexts/SettingsContext.tsx';const settings={library_page_url:location.origin+'/',is_logged_in:false};window.freeLibrarySettings=settings;apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/api/'));const host=document.getElementById('root');host.classList.add('free-library-reader-host');host.style.display='block';host.style.height='100%';host.style.width='100%';host.style.overflow='hidden';const shadow=host.attachShadow({mode:'open'});const reset=document.createElement('style');reset.textContent=":host{display:block;height:100%;overflow:hidden;width:100%}:host(.free-library-reader-host) .react-pdf__Page{display:inline-block!important;overflow:hidden!important;position:relative!important}:host(.free-library-reader-host) .react-pdf__Page__canvas{display:block!important}";shadow.appendChild(reset);const appCss=document.createElement('link');appCss.rel='stylesheet';appCss.href='/style.css';appCss.addEventListener('load',()=>{window.__pdfShadowStylesReady=true;});appCss.addEventListener('error',()=>{window.__pdfShadowStylesReady='error';});shadow.appendChild(appCss);fetch('/react-pdf-text-layer.css').then(r=>{if(!r.ok)throw new Error('text layer css');return r.text();}).then(text=>fetch('/react-pdf-annotation-layer.css').then(r=>{if(!r.ok)throw new Error('annotation layer css');return r.text();}).then(ann=>{const st=document.createElement('style');st.textContent=text+'\\n'+ann;shadow.appendChild(st);window.__pdfLayerStylesReady=true;})).catch(()=>{window.__pdfLayerStylesReady='error';});const mount=document.createElement('div');mount.className='free-library-app-scope free-library-react-app';mount.style.height='100%';mount.style.minHeight='0';mount.style.display='flex';mount.style.flexDirection='column';shadow.appendChild(mount);createRoot(mount).render(<SettingsProvider settings={settings}><MemoryRouter initialEntries={[location.pathname]}><Routes><Route path='/reader/:versionId' element={<Reader/>}/></Routes></MemoryRouter></SettingsProvider>);`;

const require = createRequire(import.meta.url);
const webpack = require('webpack');
const source = fixtureSource
    .replace(
        "'./src/components/reader/ReaderView.tsx'",
        `'${path.join(root, 'src/components/reader/ReaderView.tsx')}'`,
    )
    .replace(
        "'./src/contexts/SettingsContext.tsx'",
        `'${path.join(root, 'src/contexts/SettingsContext.tsx')}'`,
    );
await writeFile(path.join(directory, 'entry.tsx'), source);
await new Promise((resolve, reject) =>
    webpack(
        {
            mode: 'development',
            devtool: false,
            entry: path.join(directory, 'entry.tsx'),
            output: { path: directory, filename: 'main.js', publicPath: '/' },
            resolve: { extensions: ['.tsx', '.ts', '.jsx', '.js', '.json'] },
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

const book = await readFile(path.join(fixtureDirectory, 'book.djvu'));
const colour = await readFile(path.join(fixtureDirectory, 'colour.djvu'));
const damaged = book.subarray(0, Math.floor(book.length / 2));

const metadata = (versionId, title, slug, assetUrl) => {
    const payload = readerMetadataFixture({ format: 'pdf', title, slug, assetUrl });
    payload.version.stored_format = 'djvu';
    payload.version.id = versionId;
    payload.version.file_type = 'djvu';
    payload.version.original_filename = 'fixture.djvu';
    return payload;
};

const apiResponse = (url, origin) => {
    if (url.endsWith('/reader/versions/1')) {
        return metadata(1, 'Synthetic DjVu book', 'djvu-book', `${origin}/book.djvu`);
    }
    if (url.endsWith('/reader/versions/2')) {
        return metadata(2, 'Damaged DjVu book', 'djvu-damaged', `${origin}/damaged.djvu`);
    }
    if (url.endsWith('/reader/versions/3')) {
        return metadata(3, 'Colour DjVu page', 'djvu-colour', `${origin}/colour.djvu`);
    }
    if (url.endsWith('/reader/progress')) {
        return null;
    }
    return [];
};

const serveApi = (url, res, origin) => {
    const data = apiResponse(url.pathname, origin);
    if (data === null) {
        res.statusCode = 204;
        res.end();
        return;
    }
    res.setHeader('Content-Type', 'application/json');
    res.end(JSON.stringify(data));
};

const serveAsset = async (url, res) => {
    const assetPath = path.join(directory, path.basename(url.pathname));
    try {
        const asset = await readFile(assetPath);
        const contentTypes = { '.wasm': 'application/wasm', '.css': 'text/css' };
        res.setHeader('Content-Type', contentTypes[path.extname(assetPath)] ?? 'text/javascript');
        res.end(asset);
        return true;
    } catch {
        return false;
    }
};

const serveStatic = async (url, res) => {
    if (url.pathname === '/style.css') {
        res.setHeader('Content-Type', 'text/css');
        res.end(await readFile(path.join(root, 'free-library/build/index.css')));
        return true;
    }
    if (url.pathname === '/react-pdf-text-layer.css') {
        res.setHeader('Content-Type', 'text/css');
        res.end(await readFile(path.join(root, 'node_modules/react-pdf/dist/Page/TextLayer.css')));
        return true;
    }
    if (url.pathname === '/react-pdf-annotation-layer.css') {
        res.setHeader('Content-Type', 'text/css');
        res.end(
            await readFile(path.join(root, 'node_modules/react-pdf/dist/Page/AnnotationLayer.css')),
        );
        return true;
    }
    if (
        url.pathname.endsWith('/book.djvu') ||
        url.pathname.endsWith('/damaged.djvu') ||
        url.pathname.endsWith('/colour.djvu')
    ) {
        let bytes = colour;
        if (url.pathname.endsWith('/book.djvu')) {
            bytes = book;
        } else if (url.pathname.endsWith('/damaged.djvu')) {
            bytes = damaged;
        }
        res.setHeader('Content-Type', 'image/vnd.djvu');
        res.setHeader('Content-Length', String(bytes.length));
        res.setHeader('Accept-Ranges', 'none');
        res.end(bytes);
        return true;
    }
    if (url.pathname === '/main.css') {
        res.setHeader('Content-Type', 'text/css');
        res.end('');
        return true;
    }
    if (url.pathname.startsWith('/pdfjs-wasm/') || url.pathname.endsWith('pdf.worker.min.mjs')) {
        res.statusCode = 404;
        res.end('');
        return true;
    }
    return false;
};

const pageHtml =
    '<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/main.css"><style>html,body{height:100%}body{margin:0}#root{height:100vh}</style></head><body><div class="free-library-app-scope" id="root"></div><script type="module" src="/main.js"></script></body></html>';

export const startDjvuServer = async () => {
    let origin = '';
    let strictCsp = false;
    const server = createServer(async (req, res) => {
        try {
            const url = new URL(req.url, origin);
            if (strictCsp || url.searchParams.get('csp') === 'strict') {
                res.setHeader('Content-Security-Policy', "script-src 'self'");
            }
            if (url.pathname.startsWith('/api/')) {
                serveApi(url, res, origin);
                return;
            }
            if (await serveStatic(url, res)) {
                return;
            }
            if (url.pathname !== '/' && (await serveAsset(url, res))) {
                return;
            }
            res.setHeader('Content-Type', 'text/html');
            res.end(pageHtml);
        } catch (error) {
            res.statusCode = 500;
            res.end(String(error));
        }
    });
    await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    return {
        origin,
        setStrictCsp: (value) => {
            strictCsp = value;
        },
        close: () => new Promise((resolve) => server.close(resolve)),
    };
};
