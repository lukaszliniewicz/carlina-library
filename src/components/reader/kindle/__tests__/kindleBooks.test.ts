import { describe, expect, test } from '@jest/globals';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import JSZip from 'jszip';
import '../__fixtures__/browser';
import { mobiFile } from '../__fixtures__/mobiFile';
import { pageSize } from '../epubPackage';
import { plainCss, plainSvg } from '../kindlePlain';
import type { ConversionContext } from '../kindleResources';
import { rewriteCss } from '../kindleResources';
import { kindleToEpub } from '../kindleToEpub';

const page = (body: string, head = '') =>
    `<html><head>${head}<guide></guide></head><body>${body}</body></html>`;
const PNG = new Uint8Array([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a, 1, 2, 3]);

const convert = async (parts: Parameters<typeof mobiFile>[0]) => {
    const zip = await JSZip.loadAsync(await kindleToEpub(mobiFile(parts)));
    const xhtml = await zip.file('OEBPS/text/00001.xhtml')!.async('string');
    const doc = new DOMParser().parseFromString(xhtml, 'application/xhtml+xml');
    expect(doc.getElementsByTagName('parsererror')).toHaveLength(0);
    return { zip, xhtml, doc };
};

test('tags and attributes that only HTML takes do not spoil the page', async () => {
    const { doc, xhtml } = await convert({
        text: page(
            '<p class="MsoNormal" o:gfx="1" 2="3" xml:lang="pl">Before<o:p>the lamp</o:p></p>' +
                '<st1:place w:st="on"><b>Harbour</b></st1:place><p>After</p>',
        ),
    });
    expect(doc.body.textContent).toContain('Beforethe lamp');
    expect(doc.querySelector('b')?.textContent).toBe('Harbour');
    expect(doc.querySelector('p')?.getAttribute('class')).toBe('MsoNormal');
    expect(xhtml).not.toMatch(/o:p|st1:|w:st|o:gfx/);
});

test('a book of pictures can be read, and one with nothing in it cannot', async () => {
    const { doc, zip } = await convert({
        text: page('<img recindex="00001"/>'),
        resources: [PNG],
    });
    expect(doc.querySelector('img')?.getAttribute('src')).toBe('../res/00001.png');
    expect(zip.file('OEBPS/res/00001.png')).not.toBeNull();
    await expect(kindleToEpub(mobiFile({ text: page('<p> </p>') }))).rejects.toThrow(
        'kindle_unreadable',
    );
});

test('nothing of the page is fetched from elsewhere', async () => {
    const { xhtml } = await convert({
        text: page(
            '<table background="https://tracker.example/a.png"><tr><td>Text</td></tr></table>' +
                '<svg><rect fill="url(https://tracker.example/b.svg#x)"/><rect fill="url(#own)"/></svg>' +
                '<p style="background:u\\72l(https://tracker.example/c.png)">Text</p>' +
                '<a href="https://example.org/" ping="https://tracker.example/d">A link</a>',
            '<style>@import"https://tracker.example/e.css";' +
                '@import/**/"https://tracker.example/f.css";</style>',
        ),
    });
    expect(xhtml).not.toContain('tracker.example');
    expect(xhtml).toContain('fill="url(&quot;#own&quot;)"');
    expect(xhtml).toContain('href="https://example.org/"');
});

describe('styles', () => {
    const rewrite = (css: string) => rewriteCss({} as ConversionContext, css, 'styles');

    test.each([
        '@import "https://tracker.example/x.css"',
        '@\\69mport url( https://tracker.example/x.css )',
        '@import url(https://tracker.example/x.css',
        'p { background: url("https://tracker.example/x.png") }',
        'p { background: \\75\\72\\6c(https://tracker.example/x.png) }',
        'p { background: u\\r\\l(https://tracker.example/x.png) }',
        'p { background: url(https://tracker.example/x.png',
        'p { background: image-set("https://tracker.example/x.png" 1x) }',
        "p { background: -webkit-image-set('//tracker.example/x.png' 1x) }",
        "/* don't */ p { background: url('//tracker.example/x.png') }",
    ])('no address is left in %s', async (css) => {
        expect(await rewrite(css)).not.toContain('tracker');
    });

    test('what is written stays as it was', async () => {
        const css =
            'p::before { content: "\\201C/* kept */ \\"url\\""; color: #a1b2c3 }\n.a\\31 { margin: 0 }';
        expect(await rewrite(css)).toBe(css);
        expect(plainCss('a/* one */b')).toBe('a b');
    });
});

describe('drawings', () => {
    const clean = (svg: string | Uint8Array) => {
        const bytes = plainSvg(typeof svg === 'string' ? new TextEncoder().encode(svg) : svg);
        return bytes && new TextDecoder().decode(bytes);
    };
    const NS = 'xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"';

    test('nothing that runs is left, however it is written', () => {
        const drawing = clean(
            `<svg ${NS} xmlns:s="http://www.w3.org/2000/svg" onload="bad()" viewBox="0 0 9 9">` +
                '<s:script>bad()</s:script><a xlink:href="java&#115;cript:bad()"><circle r="4"/></a>' +
                '<foreignObject><iframe xmlns="http://www.w3.org/1999/xhtml"/></foreignObject>' +
                '<a><set attributeName="href" to="javascript:bad()"/></a>' +
                '<style>.a &gt; .b { fill: red }</style><use xlink:href="#own"/></svg>',
        );
        expect(drawing).not.toMatch(/script|bad\(|foreignObject|iframe|onload/i);
        expect(drawing).toContain('viewBox="0 0 9 9"');
        expect(drawing).toContain('<circle r="4"></circle>');
        expect(drawing).toContain('xlink:href="#own"');
        expect(drawing).toContain('.a &gt; .b');
    });

    test('a drawing in UTF-16 is read as what it is, and a broken one is left out', () => {
        const wide = Buffer.from(
            `\ufeff<svg ${NS}><script>bad()</script><text>ą</text></svg>`,
            'utf16le',
        );
        expect(clean(new Uint8Array(wide))).toMatch(/^<svg [^>]*><text>ą<\/text><\/svg>$/);
        expect(clean('<svg><g></svg>')).toBeNull();
        expect(clean('<html/>')).toBeNull();
    });
});

test('pages of a fixed size say so, and others say nothing', () => {
    const book = (rendition?: object) => ({ sections: [], metadata: {}, rendition }) as never;
    const viewport = { width: '800', height: '1200' };
    expect(pageSize(book({ layout: 'pre-paginated', viewport }))).toBe('width=800, height=1200');
    expect(pageSize(book({ layout: 'pre-paginated', viewport: {} }))).toBeNull();
    expect(pageSize(book({ layout: 'reflowable', viewport }))).toBeNull();
    expect(pageSize(book())).toBeNull();
});

describe('damaged files end with an answer', () => {
    test('a table of codes with a code of no length', async () => {
        const huff = new Uint8Array(16 + 256 * 4 + 64 * 4);
        huff.set(new TextEncoder().encode('HUFF'));
        const view = new DataView(huff.buffer);
        view.setUint32(8, 16);
        view.setUint32(12, 16 + 256 * 4);
        // Found at once, no bits long.
        for (let at = 0; at < 256; at++) view.setUint32(16 + at * 4, 0x80);
        const cdic = new Uint8Array(16 + 2 + 3);
        cdic.set(new TextEncoder().encode('CDIC'));
        const words = new DataView(cdic.buffer);
        words.setUint32(4, 16);
        words.setUint32(8, 1);
        words.setUint32(12, 1);
        words.setUint16(16, 2);
        words.setUint16(18, 0x8001);
        await expect(
            kindleToEpub(mobiFile({ text: new Uint8Array([1, 2, 3]), huff: [huff, cdic] })),
        ).rejects.toThrow('kindle_unreadable');
    });

    const damaged = (at: number, value: number) => {
        const book = readFileSync(
            path.join(__dirname, '../../../../../tests/fixtures/kindle/book.azw3'),
        );
        const copy = new Uint8Array(book);
        copy[at] = value;
        return copy.buffer;
    };

    test('an index that goes on past the end of its record', async () => {
        await expect(kindleToEpub(damaged(12782, 0))).rejects.toThrow('kindle_unreadable');
    });

    test('a page that is not well-formed is read as a browser would read it', async () => {
        // "</a></li>" on the page of contents becomes "</q></li>".
        const zip = await JSZip.loadAsync(await kindleToEpub(damaged(11088, 'q'.charCodeAt(0))));
        const contents = await zip.file('OEBPS/text/00004.xhtml')!.async('string');
        const doc = new DOMParser().parseFromString(contents, 'application/xhtml+xml');
        expect(doc.getElementsByTagName('parsererror')).toHaveLength(0);
        expect(doc.body.textContent).toContain('A Line of Many Letters');
    });
});
