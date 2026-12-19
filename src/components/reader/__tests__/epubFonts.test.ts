import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { EPUB_FONT_FACES } from '../epubFontFaces';

const originalFetch = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
const originalFontFace = Object.getOwnPropertyDescriptor(globalThis, 'FontFace');
const buffers = new Map<string, ArrayBuffer>();
const created: FontFixture[] = [];
let failFetch = false;
let failLoad = false;
let prepare: typeof import('../epubFonts').prepareEpubFont;
const base = 'https://reader.invalid/build/';
const faces = EPUB_FONT_FACES.literata;
const fetchFont =
    jest.fn<
        (
            input: RequestInfo | URL,
        ) => Promise<{ ok: boolean; arrayBuffer: () => Promise<ArrayBuffer> }>
    >();

class FontFixture {
    constructor(
        readonly family: string,
        readonly source: ArrayBuffer,
        readonly descriptors: FontFaceDescriptors,
    ) {
        created.push(this);
    }
    load(): Promise<FontFixture> {
        if (failLoad) {
            failLoad = false;
            return Promise.reject(new Error('synthetic font decoding failure'));
        }
        return Promise.resolve(this);
    }
}

const chapter = () => {
    const doc = document.implementation.createHTMLDocument();
    const add = jest.fn<(face: FontFixture) => void>();
    Object.defineProperty(doc, 'fonts', { configurable: true, value: { add } });
    return { doc, add };
};

beforeEach(async () => {
    jest.resetModules();
    buffers.clear();
    created.length = 0;
    failFetch = false;
    failLoad = false;
    fetchFont.mockReset().mockImplementation(async (input) => {
        if (failFetch) {
            failFetch = false;
            return { ok: false, arrayBuffer: async () => new ArrayBuffer(0) };
        }
        const key = String(input);
        let buffer = buffers.get(key);
        if (!buffer) {
            buffer = new ArrayBuffer(buffers.size + 1);
            buffers.set(key, buffer);
        }
        return { ok: true, arrayBuffer: async () => buffer };
    });
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: fetchFont });
    Object.defineProperty(globalThis, 'FontFace', { configurable: true, value: FontFixture });
    prepare = (await import('../epubFonts')).prepareEpubFont;
});

afterEach(() => {
    if (originalFetch) Object.defineProperty(globalThis, 'fetch', originalFetch);
    else Reflect.deleteProperty(globalThis, 'fetch');
    if (originalFontFace) Object.defineProperty(globalThis, 'FontFace', originalFontFace);
    else Reflect.deleteProperty(globalThis, 'FontFace');
});

test('system fonts require no downloads or decoded faces', async () => {
    const page = chapter();
    await prepare('system', [page.doc], base);
    expect(fetchFont).not.toHaveBeenCalled();
    expect(created).toHaveLength(0);
    expect(page.add).not.toHaveBeenCalled();
});

test('each chapter receives the matching face bytes and descriptors with shared file caching', async () => {
    const first = chapter();
    const second = chapter();
    await prepare('literata', [first.doc, second.doc], base);
    expect(fetchFont.mock.calls.map(([url]) => String(url))).toEqual(
        faces.map((face) => new URL(face.file, base).href),
    );
    const expected = faces.map((face) => ({
        family: 'FreeLibrary-literata',
        source: buffers.get(new URL(face.file, base).href),
        descriptors: {
            weight: face.weight,
            style: face.style,
            ...('unicodeRange' in face ? { unicodeRange: face.unicodeRange } : {}),
        },
    }));
    for (const page of [first, second]) {
        expect(page.add.mock.calls.map(([face]) => ({ ...face }))).toEqual(expected);
        for (const [face] of page.add.mock.calls) {
            expect([...buffers.values()].includes(face.source)).toBe(true);
        }
    }
    await prepare('literata', [first.doc, second.doc], base);
    expect(fetchFont).toHaveBeenCalledTimes(faces.length);
    expect(created).toHaveLength(faces.length * 2);
});

test('a failed download installs nothing and retries only the missing file', async () => {
    const page = chapter();
    failFetch = true;
    await expect(prepare('literata', [page.doc], base)).rejects.toThrow('reader_font_unavailable');
    expect(created).toHaveLength(0);
    expect(page.add).not.toHaveBeenCalled();
    await prepare('literata', [page.doc], base);
    expect(fetchFont).toHaveBeenCalledTimes(faces.length + 1);
    expect(page.add).toHaveBeenCalledTimes(faces.length);
});

test('a decoding failure releases the document attempt while retaining cached bytes', async () => {
    const page = chapter();
    failLoad = true;
    await expect(prepare('literata', [page.doc], base)).rejects.toThrow('synthetic font decoding');
    expect(page.add).not.toHaveBeenCalled();
    await prepare('literata', [page.doc], base);
    expect(fetchFont).toHaveBeenCalledTimes(faces.length);
    expect(created).toHaveLength(faces.length * 2);
    expect(page.add).toHaveBeenCalledTimes(faces.length);
});
