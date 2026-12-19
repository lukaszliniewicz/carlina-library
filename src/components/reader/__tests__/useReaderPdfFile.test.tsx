import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import { useReaderPdfFile } from '../useReaderPdfFile';
import { hasCachedBook, storeCachedBook } from '../readerBookCache';
import { PDF_RANGE_CHUNK_BYTES } from '../readerPdfLoading';
import type { ReaderAssetSource } from '../useReaderAssetSource';
import { installBookCacheFakes } from '../__fixtures__/readerBookCacheFakes';

// The transport class comes from the lazily loaded pdf.js runtime.
jest.mock('../pdfRuntime', () => ({
    PdfDataRangeTransport: class {
        length: number;
        initialData: Uint8Array | null;
        constructor(mockLength: number, mockInitialData: Uint8Array | null) {
            this.length = mockLength;
            this.initialData = mockInitialData;
        }
        onDataRange() {}
        requestDataRange() {}
        abort() {}
    },
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const megabytes = 1024 * 1024;
const contentKey = 'e'.repeat(32);
const fetchDescriptor = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
// The asset route: a file of `served` bytes, answered by range for valid links.
let served = 60 * megabytes;
let validLinks = new Set(['/asset?cap=1']);
let status = 206;
const fetchMock = jest.fn<(input: RequestInfo | URL, init?: RequestInit) => Promise<Response>>(
    async (input) => {
        const ok = validLinks.has(String(input));
        const answer = ok ? status : 403;
        const length = Math.min(PDF_RANGE_CHUNK_BYTES, served);
        return {
            status: answer,
            body: null,
            headers: new Headers(
                answer === 206 ? { 'Content-Range': `bytes 0-${length - 1}/${served}` } : {},
            ),
            arrayBuffer: async () => new ArrayBuffer(answer === 206 ? length : 0),
        } as unknown as Response;
    },
);

let result: ReturnType<typeof useReaderPdfFile>;
let restore: () => void;
const mounted: Array<() => void> = [];
const source = (overrides: Partial<ReaderAssetSource> = {}): ReaderAssetSource => ({
    versionId: 8,
    contentKey,
    fileSize: null,
    storable: true,
    renewAssetUrl: jest.fn(async () => '/asset?cap=2'),
    ...overrides,
});
const Harness = (props: Parameters<typeof useReaderPdfFile>[0]) => {
    result = useReaderPdfFile(props);
    return null;
};
const mount = async (assetSource: ReaderAssetSource | null, onAssetError = jest.fn()) => {
    const host = document.createElement('div');
    const root = createRoot(host);
    await act(async () =>
        root.render(
            <Harness assetUrl="/asset?cap=1" source={assetSource} onAssetError={onAssetError} />,
        ),
    );
    mounted.push(() => act(() => root.unmount()));
    return onAssetError;
};
const settle = () => act(async () => new Promise((resolve) => setTimeout(resolve, 0)));
const pdfDocument = (length: number) => {
    const getDownloadInfo = jest.fn(async () => ({ length }));
    const getData = jest.fn(async () => new Uint8Array(length).fill(3));
    return {
        getDownloadInfo,
        getData,
        proxy: { getDownloadInfo, getData } as unknown as PDFDocumentProxy,
    };
};
const kind = () => {
    const { file } = result;
    if (!file) return 'none';
    return 'url' in file ? 'url' : 'range' in file ? 'range' : 'data';
};

beforeEach(() => {
    ({ restore } = installBookCacheFakes(17));
    served = 60 * megabytes;
    validLinks = new Set(['/asset?cap=1']);
    status = 206;
    fetchMock.mockClear();
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: fetchMock });
});
afterEach(() => {
    for (const unmount of mounted.splice(0)) unmount();
    restore();
    Reflect.deleteProperty(navigator, 'connection');
    if (fetchDescriptor) Object.defineProperty(globalThis, 'fetch', fetchDescriptor);
    else Reflect.deleteProperty(globalThis, 'fetch');
});

test('a small or unsized file opens at once with pdf.js’s own loader and background fill', async () => {
    await mount(source({ fileSize: 4 * megabytes }));
    expect(result.file).toEqual({ url: '/asset?cap=1', withCredentials: true });
    expect(result.rangeOnly).toBe(false);
    await mount(null);
    expect(kind()).toBe('url');
    expect(fetchMock).not.toHaveBeenCalled();
});

test('a payload size over 50 MB loads by range from the start, in 512 KB ranges', async () => {
    await mount(source({ fileSize: 60 * megabytes }));
    expect(result.rangeOnly).toBe(true);
    await settle();
    expect(kind()).toBe('range');
    const file = result.file;
    expect(file && 'range' in file && file.range.length).toBe(60 * megabytes);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    const headers = fetchMock.mock.calls[0]?.[1]?.headers;
    expect(
        headers && !Array.isArray(headers) && !(headers instanceof Headers) ? headers.Range : '',
    ).toBe(`bytes=0-${PDF_RANGE_CHUNK_BYTES - 1}`);
});

test('Save-Data loads by range from the start', async () => {
    Object.defineProperty(navigator, 'connection', {
        configurable: true,
        value: { saveData: true },
    });
    await mount(source({ fileSize: 4 * megabytes }));
    expect(result.rangeOnly).toBe(true);
    await settle();
    expect(kind()).toBe('range');
});

test('without a payload size, a large first response reloads by range before it opens', async () => {
    await mount(source());
    await act(async () => result.onLoadProgress(5 * megabytes));
    expect(kind()).toBe('url');
    await act(async () => result.onLoadProgress(60 * megabytes));
    expect(result.rangeOnly).toBe(true);
    await settle();
    expect(kind()).toBe('range');
});

test.each(['a payload size', 'an opened document'])(
    'with %s a late size never reloads',
    async (reason) => {
        await mount(source({ fileSize: reason === 'a payload size' ? 4 * megabytes : null }));
        if (reason === 'an opened document')
            await act(async () => result.onDocumentLoaded(pdfDocument(1024).proxy));
        await act(async () => result.onLoadProgress(60 * megabytes));
        expect(result.rangeOnly).toBe(false);
        expect(kind()).toBe('url');
    },
);

test('an expired link during range loading renews through the payload, in place', async () => {
    validLinks = new Set(['/asset?cap=2']);
    const assetSource = source({ fileSize: 60 * megabytes });
    const onAssetError = await mount(assetSource);
    await settle();
    expect(kind()).toBe('range');
    expect(assetSource.renewAssetUrl).toHaveBeenCalledTimes(1);
    expect(onAssetError).not.toHaveBeenCalled();
});

test('a refused first range reports an asset error', async () => {
    // A server error would be tried again after a second; a refusal is final.
    status = 404;
    const onAssetError = await mount(source({ fileSize: 60 * megabytes }));
    await settle();
    expect(onAssetError).toHaveBeenCalledTimes(1);
    expect(kind()).toBe('none');
});

test('a stored book opens without a file request, each load with its own copy', async () => {
    await storeCachedBook({ versionId: 8, contentKey }, new Uint8Array(2048).fill(9), {
        shareRead: false,
    });
    await mount(source());
    await settle();
    expect(kind()).toBe('data');
    const file = result.file;
    if (!file || !('data' in file)) throw new Error('Expected stored bytes');
    const first = file.data;
    const second = file.data;
    expect(first).toEqual(new Uint8Array(2048).fill(9));
    expect(second).toEqual(first);
    expect(second.buffer).not.toBe(first.buffer);
    expect(fetchMock).not.toHaveBeenCalled();
});

test('a book that may not be kept is not read from the browser, though a copy is there', async () => {
    await storeCachedBook({ versionId: 8, contentKey }, new Uint8Array(2048).fill(9), {
        shareRead: false,
    });
    await mount(source({ storable: false }));
    await settle();
    expect(kind()).toBe('url');
    // A large one loads by range from the network, not from the copy.
    await mount(source({ storable: false, fileSize: 60 * megabytes }));
    await settle();
    expect(kind()).toBe('range');
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test('pdf.js’s loader keeps the book once it holds all of it', async () => {
    await mount(source());
    const loaded = pdfDocument(2048);
    await act(async () => result.onDocumentLoaded(loaded.proxy));
    await settle();
    expect(loaded.getData).toHaveBeenCalledTimes(1);
    expect(hasCachedBook({ versionId: 8, contentKey })).toBe(true);
});

test.each([
    ['a read through a share token', { storable: false }, 2048],
    ['range-only loading', { fileSize: 60 * megabytes }, 2048],
    ['a book without a content key', { contentKey: null }, 2048],
    ['a file over 50 MB', {}, 51 * megabytes],
] as const)('nothing is stored for %s', async (_label, overrides, length) => {
    await mount(source(overrides));
    await settle();
    const loaded = pdfDocument(length);
    await act(async () => result.onDocumentLoaded(loaded.proxy));
    await settle();
    expect(loaded.getData).not.toHaveBeenCalled();
    expect(hasCachedBook({ versionId: 8, contentKey })).toBe(false);
});
