import { beforeAll, describe, expect, test } from '@jest/globals';
import { createHash, webcrypto } from 'node:crypto';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { Blob as NodeBlob } from 'node:buffer';
import { TextDecoder as NodeTextDecoder, TextEncoder as NodeTextEncoder } from 'node:util';
import JSZip from 'jszip';
import { kindleToEpub } from '../kindleToEpub';

const FIXTURE_DIR = path.join(__dirname, '../../../../../tests/fixtures/kindle');
const BOOK_NAMES = ['book.mobi', 'book.azw3', 'both.mobi'] as const;
type BookName = (typeof BOOK_NAMES)[number];

const SECTION_COUNTS: Record<BookName, number> = {
    'book.mobi': 5,
    'book.azw3': 4,
    'both.mobi': 4,
};

const RESULT_SHA256: Record<BookName, string> = {
    'book.mobi': 'c45ae93511f9e8aad3032962b310b49ebd06141e8c2cb7d5c2e5ef09be6ce7f9',
    'book.azw3': '5ef4ec42ab44239d358628ee9fe45dc55b40961bd679c4586de0d0c711fb056a',
    'both.mobi': 'f9b55f08a19385d00d64b95d1bb4b324edb9e4075ad25e6446272af48abe6cc9',
};

const TITLE = 'The Lantern of Quiet Harbour';
const AUTHOR = 'Mara Fenwick';
const SPECIAL_TEXT = 'Polish letters: ąęłóśż ĄĘŁÓŚŻ. 日本語の文章。 Emoji: 😊📚';

function installJsdomPolyfills(): void {
    Object.defineProperty(globalThis, 'TextDecoder', {
        configurable: true,
        writable: true,
        value: NodeTextDecoder,
    });
    Object.defineProperty(globalThis, 'TextEncoder', {
        configurable: true,
        writable: true,
        value: NodeTextEncoder,
    });
    Object.defineProperty(globalThis, 'Blob', {
        configurable: true,
        writable: true,
        value: NodeBlob,
    });
    Object.defineProperty(globalThis, 'crypto', {
        configurable: true,
        writable: true,
        value: webcrypto,
    });
    const css = (globalThis.CSS ?? {}) as { escape?: (value: string) => string };
    if (typeof css.escape !== 'function') {
        css.escape = (value: string) =>
            value.replace(
                /(^-?\d)|[^a-zA-Z0-9_-]/g,
                (character, leadingDigit: string | undefined) => {
                    if (leadingDigit) return `\\3${leadingDigit} `;
                    return `\\${character}`;
                },
            );
        Object.defineProperty(globalThis, 'CSS', {
            configurable: true,
            writable: true,
            value: css,
        });
    }
}

installJsdomPolyfills();

function fixtureBuffer(name: string): ArrayBuffer {
    const bytes = readFileSync(path.join(FIXTURE_DIR, name));
    return bytes.buffer.slice(bytes.byteOffset, bytes.byteOffset + bytes.byteLength) as ArrayBuffer;
}

function sha256Hex(bytes: ArrayBuffer): string {
    return createHash('sha256').update(Buffer.from(bytes)).digest('hex');
}

async function zipText(zip: JSZip, name: string): Promise<string> {
    const file = zip.file(name);
    if (!file) throw new Error(`Missing archive entry ${name}`);
    return file.async('string');
}

async function zipBytes(zip: JSZip, name: string): Promise<Uint8Array> {
    const file = zip.file(name);
    if (!file) throw new Error(`Missing archive entry ${name}`);
    return file.async('uint8array');
}

function parseXhtml(text: string): Document {
    const doc = new DOMParser().parseFromString(text, 'application/xhtml+xml');
    expect(doc.documentElement.localName).not.toBe('parsererror');
    expect(doc.getElementsByTagName('parsererror')).toHaveLength(0);
    return doc;
}

function parseXml(text: string): Document {
    const doc = new DOMParser().parseFromString(text, 'application/xml');
    expect(doc.documentElement.localName).not.toBe('parsererror');
    return doc;
}

function childElements(parent: Element, localName?: string): Element[] {
    return Array.from(parent.children).filter(
        (child) => !localName || child.localName === localName,
    );
}

function firstChild(parent: Element, localName: string): Element | null {
    return childElements(parent, localName)[0] ?? null;
}

function linkByText(doc: Document, text: string): Element | null {
    return (
        Array.from(doc.querySelectorAll('a[href]')).find((anchor) =>
            (anchor.textContent ?? '').includes(text),
        ) ?? null
    );
}

function xhtmlTargetName(href: string): { entry: string; anchor: string | null } {
    const [pathPart, anchor] = href.split('#');
    return {
        entry: `OEBPS/${(pathPart ?? '').replace(/^\.\.\//, '')}`,
        anchor: anchor ?? null,
    };
}

function pdbRecords(bytes: ArrayBuffer): Uint8Array[] {
    const view = new DataView(bytes);
    const count = view.getUint16(76, false);
    const offsets: number[] = [];
    for (let index = 0; index < count; index++) {
        offsets.push(view.getUint32(78 + index * 8, false));
    }
    return offsets.map((start, index) => {
        const end = index + 1 < count ? (offsets[index + 1] ?? bytes.byteLength) : bytes.byteLength;
        return new Uint8Array(bytes, start, end - start);
    });
}

function originalResource(bytes: ArrayBuffer, resourceIndex: number): Uint8Array {
    const records = pdbRecords(bytes);
    const first = records[0];
    if (!first) throw new Error('Missing first record');
    const view = new DataView(first.buffer, first.byteOffset, first.byteLength);
    const resourceStart = view.getUint32(108, false);
    const record = records[resourceStart + resourceIndex];
    if (!record) throw new Error(`Missing resource record ${resourceIndex}`);
    return record;
}

function resourcePath(zip: JSZip, number: string): string {
    const prefix = `OEBPS/res/${number}.`;
    const matches = Object.keys(zip.files).filter((name) => name.startsWith(prefix));
    expect(matches).toHaveLength(1);
    return matches[0] ?? '';
}

describe.each(BOOK_NAMES)('%s', (bookName) => {
    let input: ArrayBuffer;
    let first: ArrayBuffer;
    let second: ArrayBuffer;
    let zip: JSZip;

    beforeAll(async () => {
        input = fixtureBuffer(bookName);
        first = await kindleToEpub(fixtureBuffer(bookName));
        second = await kindleToEpub(fixtureBuffer(bookName));
        zip = await JSZip.loadAsync(first);
    });

    test('opens with JSZip, with a stored first mimetype entry and the book metadata', async () => {
        const names = Object.keys(zip.files);
        expect(names[0]).toBe('mimetype');
        expect(names.every((name) => !name.endsWith('/'))).toBe(true);
        expect(await zipText(zip, 'mimetype')).toBe('application/epub+zip');
        const raw = new DataView(first);
        expect(raw.getUint32(0, true)).toBe(0x04034b50);
        expect(raw.getUint16(8, true)).toBe(0);
        expect(raw.getUint16(26, true)).toBe('mimetype'.length);
        expect(new TextDecoder('ascii').decode(new Uint8Array(first, 30, 'mimetype'.length))).toBe(
            'mimetype',
        );

        const opfText = await zipText(zip, 'OEBPS/content.opf');
        const opf = parseXml(opfText);
        const dc = (localName: string) =>
            Array.from(
                opf.getElementsByTagNameNS('http://purl.org/dc/elements/1.1/', localName),
            ).map((element) => element.textContent);
        expect(dc('title')).toEqual([TITLE]);
        expect(dc('creator')).toEqual([AUTHOR]);
        expect(dc('language')).toEqual(['en']);
        expect(dc('identifier')).toEqual([`urn:sha256:${sha256Hex(input)}`]);
        expect(opfText).toContain('2000-01-01T00:00:00Z');
        expect(opfText).toContain('property="dcterms:modified"');

        const coverItem = Array.from(opf.getElementsByTagName('item')).find(
            (item) => item.getAttribute('properties') === 'cover-image',
        );
        expect(coverItem).toBeTruthy();
        expect(coverItem?.getAttribute('href')).toBe(
            resourcePath(zip, '00002').slice('OEBPS/'.length),
        );
        expect(opfText).toContain(`name="cover" content="${coverItem?.getAttribute('id')}"`);
    });

    test('has one well-formed XHTML spine item per parser section', async () => {
        const sectionNames = Object.keys(zip.files).filter((name) =>
            /^OEBPS\/text\/\d{5}\.xhtml$/.test(name),
        );
        expect(sectionNames).toEqual(
            Array.from(
                { length: SECTION_COUNTS[bookName] },
                (_, index) => `OEBPS/text/${String(index + 1).padStart(5, '0')}.xhtml`,
            ),
        );
        const opf = parseXml(await zipText(zip, 'OEBPS/content.opf'));
        const spine = opf.getElementsByTagName('spine')[0];
        expect(spine?.getElementsByTagName('itemref')).toHaveLength(SECTION_COUNTS[bookName]);
        for (const name of sectionNames) {
            const doc = parseXhtml(await zipText(zip, name));
            expect(doc.documentElement.localName).toBe('html');
            expect(doc.documentElement.namespaceURI).toBe('http://www.w3.org/1999/xhtml');
        }
    });

    test('keeps the made table of contents nested in nav.xhtml and toc.ncx, and its targets exist', async () => {
        const nav = parseXhtml(await zipText(zip, 'OEBPS/nav.xhtml'));
        const navElement = nav.querySelector('nav#toc');
        expect(navElement).toBeTruthy();
        const topList = navElement ? firstChild(navElement, 'ol') : null;
        expect(topList).toBeTruthy();
        const topItems = topList ? childElements(topList, 'li') : [];
        expect(topItems).toHaveLength(3);
        const labelOf = (item: Element) => (firstChild(item, 'a')?.textContent ?? '').trim();
        expect(topItems.map(labelOf)).toEqual([
            'Chapter One: The Lamplighter',
            'Chapter Two: A Map of Small Things',
            'Chapter Three: The Amber Paragraph',
        ]);
        const firstNested = topItems[0] ? firstChild(topItems[0], 'ol') : null;
        const secondNested = topItems[1] ? firstChild(topItems[1], 'ol') : null;
        expect(firstNested ? childElements(firstNested, 'li').map(labelOf) : []).toEqual([
            'A Line of Many Letters',
        ]);
        expect(secondNested ? childElements(secondNested, 'li').map(labelOf) : []).toEqual([
            'A Note on Paper Boats',
        ]);
        expect(topItems[2] ? firstChild(topItems[2], 'ol') : null).toBeNull();

        const ncx = parseXml(await zipText(zip, 'OEBPS/toc.ncx'));
        const navMap = ncx.getElementsByTagNameNS(
            'http://www.daisy.org/z3986/2005/ncx/',
            'navMap',
        )[0];
        expect(navMap).toBeTruthy();
        const ncxTop = navMap ? childElements(navMap, 'navPoint') : [];
        expect(ncxTop).toHaveLength(3);
        const ncxLabel = (point: Element) =>
            (point.getElementsByTagName('text')[0]?.textContent ?? '').trim();
        expect(ncxTop.map(ncxLabel)).toEqual([
            'Chapter One: The Lamplighter',
            'Chapter Two: A Map of Small Things',
            'Chapter Three: The Amber Paragraph',
        ]);
        expect(ncxTop[0] ? childElements(ncxTop[0], 'navPoint').map(ncxLabel) : []).toEqual([
            'A Line of Many Letters',
        ]);
        expect(ncxTop[1] ? childElements(ncxTop[1], 'navPoint').map(ncxLabel) : []).toEqual([
            'A Note on Paper Boats',
        ]);

        const navLinks = Array.from(nav.querySelectorAll('a[href]')).map(
            (anchor) => anchor.getAttribute('href') ?? '',
        );
        const ncxLinks = Array.from(ncx.getElementsByTagName('content')).map(
            (content) => content.getAttribute('src') ?? '',
        );
        expect(ncxLinks).toEqual(navLinks);
        for (const href of navLinks) {
            expect(href.startsWith('text/')).toBe(true);
            const { entry, anchor } = xhtmlTargetName(`../${href}`);
            const targetDoc = parseXhtml(await zipText(zip, entry));
            expect(targetDoc.getElementById(anchor ?? '')).not.toBeNull();
        }
    });

    test('cross-links and the footnote land on the intended elements', async () => {
        const section1 = parseXhtml(await zipText(zip, 'OEBPS/text/00001.xhtml'));
        const forward = linkByText(section1, 'amber paragraph in chapter three');
        expect(forward).toBeTruthy();
        const forwardHref = forward?.getAttribute('href') ?? '';
        expect(forwardHref).toMatch(/^\.\.\/text\/00003\.xhtml#./);
        const forwardTarget = xhtmlTargetName(forwardHref);
        const section3 = parseXhtml(await zipText(zip, forwardTarget.entry));
        const amber = section3.getElementById(forwardTarget.anchor ?? '');
        expect(amber).not.toBeNull();
        expect((amber?.textContent ?? '').replace(/\s+/g, ' ')).toContain(
            'This is the amber paragraph in chapter three. Its anchor is the place chapter one points to.',
        );

        const back = linkByText(section3, 'Return to chapter one');
        expect(back).toBeTruthy();
        const backHref = back?.getAttribute('href') ?? '';
        expect(backHref).toMatch(/^\.\.\/text\/00001\.xhtml#./);
        const backTarget = xhtmlTargetName(backHref);
        expect(backTarget.entry).toBe('OEBPS/text/00001.xhtml');
        const jump = section1.getElementById(backTarget.anchor ?? '');
        expect(jump).not.toBeNull();
        expect((jump?.textContent ?? '').replace(/\s+/g, ' ')).toContain(
            'You can read the amber paragraph in chapter three',
        );

        const noteLink = Array.from(section1.querySelectorAll('a[href]')).find(
            (anchor) => (anchor.textContent ?? '').trim() === '1',
        );
        expect(noteLink).toBeTruthy();
        const noteTarget = xhtmlTargetName(noteLink?.getAttribute('href') ?? '');
        const noteSection = parseXhtml(await zipText(zip, noteTarget.entry));
        const note = noteSection.getElementById(noteTarget.anchor ?? '');
        expect(note).not.toBeNull();
        expect((note?.textContent ?? '').replace(/\s+/g, ' ')).toContain(
            'Footnote: The brass compass always swung toward warm tea and quiet company.',
        );
        expect(linkByText(noteSection, 'Return to the text')).toBeTruthy();
    });

    test('keeps image bytes identical to the input records and marks the cover', async () => {
        const picture = resourcePath(zip, '00001');
        const cover = resourcePath(zip, '00002');
        expect(picture).toMatch(/^OEBPS\/res\/00001\.(?:png|jpg|jpeg|gif|webp)$/);
        expect(cover).toMatch(/^OEBPS\/res\/00002\.(?:png|jpg|jpeg|gif|webp)$/);
        expect(
            Buffer.from(await zipBytes(zip, picture)).equals(
                Buffer.from(originalResource(input, 0)),
            ),
        ).toBe(true);
        expect(
            Buffer.from(await zipBytes(zip, cover)).equals(Buffer.from(originalResource(input, 1))),
        ).toBe(true);
        const section2 = parseXhtml(await zipText(zip, 'OEBPS/text/00002.xhtml'));
        const image = section2.querySelector('img');
        expect(image?.getAttribute('src')).toBe(`../${picture.slice('OEBPS/'.length)}`);
        expect(section2.documentElement.textContent).toContain(
            'A tiny lantern drawn for the harbour map.',
        );
    });

    test('keeps stylesheets, links them locally and leaves no remote CSS resources', async () => {
        const styleNames = Object.keys(zip.files).filter((name) =>
            /^OEBPS\/styles\/.*\.css$/.test(name),
        );
        expect(styleNames.length > 0).toBe(bookName !== 'book.mobi');
        for (const name of styleNames) {
            const css = await zipText(zip, name);
            expect(css).not.toMatch(/@import\s+(?:url\()?['"]?https?:/i);
            expect(css).not.toMatch(/url\(\s*['"]?https?:/i);
        }
        const sectionNames = Object.keys(zip.files).filter((name) =>
            /^OEBPS\/text\/\d{5}\.xhtml$/.test(name),
        );
        for (const name of sectionNames) {
            const doc = parseXhtml(await zipText(zip, name));
            for (const link of Array.from(doc.querySelectorAll('link[rel="stylesheet"]'))) {
                const href = link.getAttribute('href') ?? '';
                expect(href.startsWith('../styles/')).toBe(true);
                expect(zip.file(`OEBPS/${href.slice('../'.length)}`)).not.toBeNull();
            }
        }
    });

    test('keeps the special letters intact', async () => {
        const section1 = await zipText(zip, 'OEBPS/text/00001.xhtml');
        const doc = parseXhtml(section1);
        expect(doc.body.textContent).toContain(SPECIAL_TEXT);
        expect(section1).toContain('ąęłóśż');
        expect(section1).toContain('日本語の文章');
        expect(section1).toContain('😊📚');
    });

    test('has no blob addresses, scripts or other active content', async () => {
        const textNames = Object.keys(zip.files).filter((name) =>
            /\.(?:xhtml|opf|ncx|css)$/.test(name),
        );
        const xhtmlNames = textNames.filter((name) => name.endsWith('.xhtml'));
        for (const name of textNames) {
            expect(await zipText(zip, name)).not.toMatch(/blob:/i);
        }
        for (const name of xhtmlNames) {
            const html = await zipText(zip, name);
            expect(html).not.toMatch(/<script\b/i);
            const doc = parseXhtml(html);
            expect(doc.querySelector('script, iframe, object, embed, meta[http-equiv]')).toBeNull();
            for (const element of Array.from(doc.querySelectorAll('*'))) {
                for (const attribute of Array.from(element.attributes)) {
                    expect(attribute.name.toLowerCase().startsWith('on')).toBe(false);
                    expect(attribute.value).not.toMatch(/^\s*(?:javascript|blob|data):/i);
                }
            }
        }
    });

    test('two runs give equal bytes and the stored SHA-256', () => {
        expect(Buffer.from(first).equals(Buffer.from(second))).toBe(true);
        expect(sha256Hex(first)).toBe(RESULT_SHA256[bookName]);
    });
});

test('a cut-off file, an empty one, random bytes and an encrypted header give the codes', async () => {
    const valid = fixtureBuffer('book.mobi');
    const view = new DataView(valid);
    const record0 = view.getUint32(78, false);
    const encrypted = valid.slice(0);
    new DataView(encrypted).setUint16(record0 + 12, 2, false);

    const random = new Uint8Array(4096);
    for (let index = 0; index < random.length; index++) {
        random[index] = (index * 131 + 17) % 256;
    }

    const cases: { name: string; input: ArrayBuffer; code: string }[] = [
        {
            name: 'cut off',
            input: valid.slice(0, Math.floor(valid.byteLength / 2)),
            code: 'kindle_unreadable',
        },
        { name: 'empty', input: new ArrayBuffer(0), code: 'kindle_unreadable' },
        { name: 'random', input: random.buffer, code: 'kindle_unreadable' },
        { name: 'encrypted', input: encrypted, code: 'kindle_protected' },
    ];
    for (const item of cases) {
        const started = Date.now();
        await expect(kindleToEpub(item.input)).rejects.toThrow(item.code);
        expect(Date.now() - started).toBeLessThan(2000);
    }

    const absurdCount = valid.slice(0);
    new DataView(absurdCount).setUint16(76, 0xffff, false);
    await expect(kindleToEpub(absurdCount)).rejects.toThrow('kindle_unreadable');

    const absurdOffset = valid.slice(0);
    new DataView(absurdOffset).setUint32(78, 0xfffffff0, false);
    await expect(kindleToEpub(absurdOffset)).rejects.toThrow('kindle_unreadable');
});
