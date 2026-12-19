// Loopback-only EPUB archive acceptance: actual epub.js, ZIPs and browser Blob URLs.
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { mkdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const directory = path.join(root, '.cache/reader-runtime-browser');
const tools = createRequire(
    process.env.READER_BROWSER_TOOLCHAIN || new URL('../package.json', import.meta.url),
);
const { build } = tools('esbuild');
const JSZip = tools('jszip');
await mkdir(directory, { recursive: true, mode: 0o700 });
await build({
    stdin: {
        contents:
            "import {createBook} from './src/components/reader/epubRuntime';window.createBook=createBook;",
        resolveDir: root,
    },
    outfile: path.join(directory, 'runtime.js'),
    bundle: true,
    format: 'iife',
    logLevel: 'silent',
});
const zip = new JSZip();
zip.file('mimetype', 'application/epub+zip');
zip.file(
    'META-INF/container.xml',
    '<container xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OPS/package.opf" media-type="application/oebps-package+xml"/></rootfiles></container>',
);
const manifest = [
    ['one', 'one.xhtml', 'application/xhtml+xml'],
    ['two', 'two.xhtml', 'application/xhtml+xml'],
    ['css', 'styles/main.css', 'text/css'],
    ['nested', 'styles/nested.css', 'text/css'],
    ['image', 'images/used.svg', 'image/svg+xml'],
    ['unused', 'images/unused.svg', 'image/svg+xml'],
];
zip.file(
    'OPS/package.opf',
    `<package version="3.0" unique-identifier="id" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="id">runtime-test</dc:identifier><dc:title>Runtime test</dc:title><dc:language>en</dc:language></metadata><manifest>${manifest.map(([id, href, type]) => `<item id="${id}" href="${href}" media-type="${type}"/>`).join('')}</manifest><spine><itemref idref="one"/><itemref idref="two"/></spine></package>`,
);
zip.file(
    'OPS/one.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>One</title></head><body><p>First chapter has no illustrations.</p></body></html>',
);
zip.file(
    'OPS/two.xhtml',
    '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>Two</title><link rel="stylesheet" href="styles/main.css"/></head><body><p>Second chapter has an illustration.</p><img src="images/used.svg" srcset="images/used.svg 1x, images/used.svg 2x"/></body></html>',
);
zip.file(
    'OPS/styles/main.css',
    '@import "nested.css"; p{background-image:url(../images/used.svg)}',
);
zip.file('OPS/styles/nested.css', '@import "main.css"; p{color:rgb(10,20,30)}');
for (const name of ['used', 'unused'])
    zip.file(
        `OPS/images/${name}.svg`,
        '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10" fill="red"/></svg>',
    );
const archive = await zip.generateAsync({ type: 'nodebuffer' });
const server = createServer(async (request, response) => {
    if (request.url === '/book.epub') {
        response.setHeader('Content-Type', 'application/epub+zip');
        response.end(archive);
    } else if (request.url === '/runtime.js') {
        response.setHeader('Content-Type', 'text/javascript');
        response.end(await readFile(path.join(directory, 'runtime.js')));
    } else response.end('<!doctype html><script src="/runtime.js"></script>');
});
await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
const browser = await chromium.launch({ headless: true });
try {
    const page = await browser.newPage();
    await page.goto(`http://127.0.0.1:${server.address().port}/`);
    const result = await page.evaluate(async () => {
        const book = window.createBook('/book.epub', () => {});
        await book.opened;
        await book.spine.get(0).load(book.load.bind(book));
        const initial = Object.keys(book.archive.urlCache);
        await book.spine.get(1).load(book.load.bind(book));
        const doc = book.spine.get(1).document;
        const image = doc.querySelector('img');
        const cssUrl = doc.querySelector('link[rel="stylesheet"]').getAttribute('href');
        const css = await (await fetch(cssUrl)).text();
        const nestedUrl = css.match(/@import "([^"]+)"/)[1];
        const nested = await (await fetch(nestedUrl)).text();
        const answer = {
            initial,
            loaded: Object.keys(book.archive.urlCache),
            image: image.getAttribute('src'),
            srcset: image.getAttribute('srcset'),
            css,
            nested,
        };
        book.destroy();
        try {
            await fetch(cssUrl);
            answer.revoked = false;
        } catch {
            answer.revoked = true;
        }
        return answer;
    });
    assert.deepEqual(result.initial, []);
    assert.deepEqual(result.loaded, ['/OPS/images/used.svg']);
    assert.match(result.image, /^blob:/);
    assert.match(result.srcset, /blob:.* 1x, blob:.* 2x/);
    assert.match(result.css, /url\("blob:/);
    assert.match(result.nested, /rgb\(10,20,30\)/);
    assert.equal(result.revoked, true);
    console.log(
        'ok - chapter-only assets, relative CSS imports and cycles, image/srcset rewriting, URL cleanup',
    );
} finally {
    await browser.close();
    await new Promise((resolve) => server.close(resolve));
}
