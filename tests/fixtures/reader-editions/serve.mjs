import { readerMetadataFixture } from '../reader/records.mjs';
import { createServer } from 'node:http';
import { mkdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { createRequire } from 'node:module';
// Optional fixture build tool; does not change the product dependency lock.
const toolchain = createRequire(
    process.env.READER_BROWSER_TOOLCHAIN || new URL('../../../package.json', import.meta.url),
);
const { build } = toolchain('esbuild');
const JSZip = toolchain('jszip');
const root = process.cwd(),
    dir = path.join(root, '.cache/reader-editions');
await mkdir(dir, { recursive: true });
await build({
    stdin: {
        contents: `import React from 'react';import{createRoot}from'react-dom/client';import{BrowserRouter,Routes,Route}from'react-router-dom';import apiFetch from'@wordpress/api-fetch';import Reader from './src/components/reader/ReaderView.tsx';import Panel from './src/components/translation/TranslationsAndEditionsPanel.tsx';import{SettingsProvider}from'./src/contexts/SettingsContext.tsx';import{NotificationsProvider}from'./src/contexts/NotificationsContext.tsx';const settings={library_page_url:location.origin+'/',rest_url:location.origin+'/api/',rest_nonce:'',user_id:0,is_logged_in:false};window.freeLibrarySettings=settings;apiFetch.use(apiFetch.createRootURLMiddleware(location.origin+'/api/'));createRoot((()=>{const host=document.getElementById('free-library-app-root');const shadow=host.attachShadow({mode:'open'});shadow.innerHTML='<link rel=stylesheet href=/style.css><link rel=stylesheet href=/main.css>';const scope=document.createElement('div');scope.className='free-library-app-scope';scope.style.height='100%';shadow.appendChild(scope);return scope;})()).render(<SettingsProvider settings={settings}><NotificationsProvider><BrowserRouter><Routes><Route path='/reader/:versionId' element={<Reader/>}/><Route path='*' element={<main style={{maxWidth:740,margin:'40px auto',padding:16}}><Panel itemId={1}/></main>}/></Routes></BrowserRouter></NotificationsProvider></SettingsProvider>);`,
        sourcefile: 'fixture.tsx',
        resolveDir: root,
        loader: 'tsx',
    },
    outfile: path.join(dir, 'main.js'),
    bundle: true,
    format: 'esm',
    jsx: 'automatic',
    define: { 'process.env.NODE_ENV': '"production"' },
    logLevel: 'silent',
});
const zip = new JSZip();
zip.file('mimetype', 'application/epub+zip');
zip.file(
    'META-INF/container.xml',
    '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>',
);
zip.file(
    'content.opf',
    '<?xml version="1.0"?><package version="3.0" unique-identifier="id" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="id">fixture</dc:identifier><dc:title>Reader layout fixture</dc:title><dc:language>en</dc:language></metadata><manifest><item id="nav" href="nav.xhtml" properties="nav" media-type="application/xhtml+xml"/><item id="text" href="text.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="text"/></spine></package>',
);
zip.file(
    'nav.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><head><title>Contents</title></head><body><nav epub:type="toc"><ol><li><a href="text.xhtml">The journey</a></li></ol></nav></body></html>',
);
zip.file(
    'text.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>The journey</title></head><body><h1>The journey</h1>' +
        Array.from(
            { length: 100 },
            (_, i) =>
                `<p id="p${i}">Paragraph ${i + 1}. The library holds many different editions. Readers can explore books at a comfortable size without losing their place. A clear page has a stable margin, a readable line length, and enough space between lines. The journey continues across the sea, through the city, and into the countryside.</p>`,
        ).join('') +
        '</body></html>',
);
const epub = process.env.READER_EPUB_PATH
    ? await readFile(process.env.READER_EPUB_PATH)
    : await zip.generateAsync({ type: 'nodebuffer' });
const annotations = new Map();
let nextAnnotationId = 1;
const annotationRecord = (id, input, previous) => {
    const type = ['bookmark', 'highlight', 'note', 'citation'].includes(input.annotation_type)
        ? input.annotation_type
        : (previous?.annotation_type ?? 'highlight');
    const text = (value, fallback) => (typeof value === 'string' ? value : fallback);
    const timestamp = '2026-09-29 00:00:00';
    return {
        id,
        user_id: Number(input.expected_user_id) || previous?.user_id || 17,
        item_id: Number(input.item_id) || previous?.item_id || 1,
        version_id: Number(input.version_id) || previous?.version_id || 1,
        format:
            input.format === 'pdf' || input.format === 'epub'
                ? input.format
                : (previous?.format ?? 'epub'),
        annotation_type: type,
        locator: 'locator' in input ? input.locator : (previous?.locator ?? null),
        selected_text: text(input.selected_text, previous?.selected_text ?? null),
        note: text(input.note, previous?.note ?? null),
        citation_text: text(input.citation_text, previous?.citation_text ?? null),
        color: text(input.color, previous?.color ?? null),
        tags: Array.isArray(input.tags) ? input.tags : (previous?.tags ?? []),
        created_at: previous?.created_at ?? timestamp,
        updated_at: timestamp,
    };
};
const readJsonBody = async (req) => {
    let body = '';
    for await (const chunk of req) body += chunk;
    try {
        const parsed = JSON.parse(body || '{}');
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
};
const server = createServer(async (req, res) => {
    try {
        const url = new URL(req.url, 'http://localhost');
        const method = req.method || 'GET';
        let data;
        if (url.pathname === '/book.epub') {
            res.setHeader('Content-Type', 'application/epub+zip');
            res.end(epub);
            return;
        }
        if (url.pathname.endsWith('/reader/versions/1'))
            data = readerMetadataFixture({
                title: 'Reader layout fixture',
                assetUrl: `http://127.0.0.1:${server.address().port}/book.epub`,
            });
        else if (url.pathname.endsWith('/document-resource'))
            data = {
                item_id: 1,
                language_codes: ['en'],
                related_items: [
                    {
                        item_id: 2,
                        slug: 'source-edition',
                        relation: 'translation_of',
                        title: 'Original edition: A journey across the Atlantic',
                        language_codes: ['de'],
                        translators: [],
                        edition_label: '1854',
                    },
                ],
            };
        else if (url.pathname.endsWith('/reader/progress')) data = null;
        else if (url.pathname.endsWith('/reader/annotations') && method === 'GET') data = [];
        else if (url.pathname.endsWith('/reader/annotations') && method === 'POST') {
            const input = await readJsonBody(req);
            const record = annotationRecord(nextAnnotationId++, input, null);
            annotations.set(record.id, record);
            data = record;
        } else if (/\/reader\/annotations\/\d+$/.test(url.pathname) && method === 'PUT') {
            const id = Number(url.pathname.match(/(\d+)$/)?.[1]);
            const input = await readJsonBody(req);
            const record = annotationRecord(id, input, annotations.get(id));
            annotations.set(record.id, record);
            data = record;
        } else if (url.pathname.startsWith('/api/')) data = [];
        if (data === null) {
            // As WordPress answers a progress read with no saved place.
            res.statusCode = 204;
            res.end();
            return;
        }
        if (data !== undefined) {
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
                        : path.join(dir, url.pathname.slice(1)),
                ),
            );
            return;
        }
        res.setHeader('Content-Type', 'text/html');
        res.end(
            '<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><link rel="stylesheet" href="/main.css"><style>body{margin:0}#root{height:100vh}</style></head><body><div class="free-library-app-scope" id="free-library-app-root"></div><script type="module" src="/main.js"></script></body></html>',
        );
    } catch (e) {
        res.statusCode = 500;
        res.end(String(e));
    }
});
const port = Number(process.env.READER_FIXTURE_PORT || 4178);
if (!Number.isSafeInteger(port) || port < 0 || port > 65535)
    throw new Error('Invalid fixture port.');
server.listen(port, '127.0.0.1', () =>
    console.log(`Reader fixture: http://127.0.0.1:${server.address().port}/reader/1`),
);
