// Loopback-only synthetic API; no production data, identity or external writes.
import { createServer } from 'node:http';
import { mkdir, readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import path from 'node:path';
import { readerMetadataFixture } from '../reader/records.mjs';
import { item, title, copies, annotation, progress, contents } from './records.mjs';

const require = createRequire(import.meta.url);
const webpack = require('webpack');
const JSZip = require('jszip');
const root = process.cwd();
const output = path.join(root, '.cache/library-usability/browser');
await mkdir(output, { recursive: true, mode: 0o700 });
const compile = (name, entry, alias = {}) =>
    new Promise((resolve, reject) => {
        webpack(
            {
                mode: 'development',
                devtool: false,
                entry: path.join(root, entry),
                output: {
                    path: path.join(output, name),
                    filename: 'index.js',
                    chunkFilename: 'chunk-[name].js',
                    publicPath: `/${name}/`,
                },
                resolve: { extensions: ['.tsx', '.ts', '.js'], alias },
                module: {
                    rules: [
                        {
                            test: /\.tsx?$/,
                            exclude: /node_modules/,
                            use: path.join(root, 'tests/fixtures/highlights/ts-loader.cjs'),
                        },
                        // Use the qualified product stylesheet instead of rebuilding Tailwind in this fixture.
                        { test: /\.css$/, type: 'asset/source' },
                        {
                            test: /pdf\.worker\.min\.mjs$/,
                            type: 'asset/resource',
                            generator: { filename: 'pdf-worker.js' },
                        },
                    ],
                },
            },
            (error, stats) =>
                error || stats?.hasErrors()
                    ? reject(error || new Error(stats.toString({ all: false, errors: true })))
                    : resolve(),
        );
    });
await Promise.all([
    compile('app', 'src/index.tsx'),
    compile('highlights', 'tests/fixtures/highlights/entry.tsx', {
        '@wordpress/api-fetch': path.join(root, 'tests/fixtures/highlights/api.ts'),
    }),
]);
const zip = new JSZip();
zip.file('mimetype', 'application/epub+zip');
zip.file(
    'META-INF/container.xml',
    '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>',
);
zip.file(
    'content.opf',
    '<?xml version="1.0"?><package version="3.0" unique-identifier="id" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="id">library-usability</dc:identifier><dc:title>Library usability fixture</dc:title><dc:language>en</dc:language></metadata><manifest><item id="nav" href="nav.xhtml" properties="nav" media-type="application/xhtml+xml"/><item id="text" href="text.xhtml" media-type="application/xhtml+xml"/><item id="second" href="second.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="text"/><itemref idref="second"/></spine></package>',
);
zip.file(
    'nav.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><head><title>Contents</title></head><body><nav epub:type="toc"><ol><li><a href="text.xhtml">The journey</a></li><li><a href="second.xhtml">The next chapter</a></li></ol></nav></body></html>',
);
for (const filename of ['text.xhtml', 'second.xhtml'])
    zip.file(
        filename,
        '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>The journey</title></head><body><h1>The journey</h1>' +
            Array.from(
                { length: 70 },
                (_, i) =>
                    `<p id="p${i}">Paragraph ${i + 1}. Ideas travel across languages, traditions, and generations. A comfortable reader leaves enough room for the words and keeps the controls within easy reach. Reading progress belongs to the whole book, while the page count responds to the size of the reading area.</p>`,
            ).join('') +
            '</body></html>',
    );
const epub = await zip.generateAsync({ type: 'nodebuffer' });
const metadata = readerMetadataFixture({
    id: 1,
    title,
    slug: item.slug,
    assetUrl: 'http://127.0.0.1:4189/book.epub',
});
Object.assign(metadata, { available_versions: copies, toc: contents });
const server = createServer(async (req, res) => {
    try {
        const url = new URL(req.url, 'http://127.0.0.1:4189');
        const route = url.pathname.replace(/^\/api\//, '');
        if (url.pathname === '/book.epub') {
            res.setHeader('Content-Type', 'application/epub+zip');
            res.end(epub);
            return;
        }
        const asset = url.pathname.match(/^\/(app|highlights)\/([a-zA-Z0-9_.-]+\.js)$/);
        if (asset || url.pathname === '/style.css') {
            res.setHeader('Content-Type', asset ? 'text/javascript' : 'text/css');
            res.setHeader('Cache-Control', 'no-store');
            res.end(
                await readFile(
                    asset
                        ? path.join(output, asset[1], asset[2])
                        : path.join(root, 'free-library/build/index.css'),
                ),
            );
            return;
        }
        if (url.pathname.startsWith('/api/')) {
            let data = [];
            if (route === 'users/77/bookmarks') data = [1];
            else if (route === 'users/me/settings')
                data = {
                    profile_visibility: 'private',
                    profile_sharing_token: '',
                    library_page_url: 'http://127.0.0.1:4189/',
                };
            else if (route === 'items')
                data = url.searchParams.get('status') === 'draft' ? [] : [item];
            else if (route === `items/slug/${item.slug}` || route === 'items/1') data = item;
            else if (route === 'reader/annotations') data = [annotation];
            else if (route === 'reader/progress')
                data =
                    req.method !== 'GET'
                        ? progress
                        : url.searchParams.has('version_id')
                          ? null
                          : // One item's place is one record; the list is everyone's.
                            url.searchParams.has('item_id')
                            ? progress
                            : [progress];
            else if (route === 'reader/versions/1') data = metadata;
            else if (route === 'reader/versions/2')
                data = { ...metadata, format: 'pdf', version: copies[1] };
            else if (route.endsWith('/share'))
                data = {
                    entity_type: 'item',
                    entity_id: 1,
                    visibility: 'private',
                    sharing_token: 'synthetic-secret',
                    shared_users: [],
                };
            else if (route === 'searches/users')
                data = [
                    {
                        id: '2',
                        label: 'Sample Reader',
                        value: 'Sample Reader',
                        avatar: '//avatar.example.test/synthetic.png',
                    },
                ];
            if (data === null) {
                // As WordPress answers a progress read with no saved place.
                res.statusCode = 204;
                res.end();
                return;
            }
            res.setHeader('Content-Type', 'application/json');
            res.setHeader('X-WP-Total', '1');
            res.setHeader('X-WP-TotalPages', '1');
            res.end(JSON.stringify(data));
            return;
        }
        if (url.pathname === '/highlights') {
            res.setHeader('Content-Type', 'text/html; charset=utf-8');
            res.end(
                '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><style>body{margin:0}.preview-shell{max-width:1120px;margin:auto;padding:16px}</style></head><body><main id="free-library-app-root" class="free-library-app-scope preview-shell"><div id="app"></div></main><script type="module" src="/highlights/index.js"></script></body></html>',
            );
            return;
        }
        const settings = {
            library_page_url: 'http://127.0.0.1:4189/',
            rest_url: 'http://127.0.0.1:4189/api/',
            rest_nonce: 'synthetic-nonce',
            user_id: 77,
            is_logged_in: true,
            is_member: true,
            is_editor_or_admin: false,
            can_manage_settings: false,
            library_title: 'Carlina Library',
        };
        res.setHeader('Content-Type', 'text/html; charset=utf-8');
        res.end(
            `<!doctype html><html lang="en"><head><meta name="viewport" content="width=device-width,initial-scale=1"><link id="free-library-react-css" rel="stylesheet" href="/style.css"><style>body{margin:0}#free-library-app-root{min-height:100vh}</style></head><body><div id="free-library-app-root"></div><script>window.freeLibrarySettings=${JSON.stringify(settings)}</script><script type="module" src="/app/index.js"></script></body></html>`,
        );
    } catch (error) {
        res.statusCode = 500;
        res.end(String(error));
    }
});
server.listen(4189, '127.0.0.1', () =>
    console.log('Library usability fixture: http://127.0.0.1:4189/my-library'),
);
