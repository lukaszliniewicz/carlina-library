import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import type { PDFDataRangeTransport, PDFDocumentProxy } from 'pdfjs-dist';
import {
    hasCachedBook,
    readCachedBook,
    storeCachedBook,
    BOOK_CACHE_ENTRY_MAX_BYTES,
    type BookCacheKey,
} from './readerBookCache';
import { PDF_RANGE_CHUNK_BYTES, prefersSavedData, shouldLoadPdfByRange } from './readerPdfLoading';
import { openReaderPdfRange, type ReaderRangeTransportClass } from './readerPdfRangeTransport';
import type { ReaderAssetSource } from './useReaderAssetSource';

type PdfUrlFile = { url: string; withCredentials: true };
type PdfDataFile = { readonly data: Uint8Array };
export type ReaderPdfFile = PdfUrlFile | { range: PDFDataRangeTransport } | PdfDataFile;

// pdf.js hands the bytes it is given to its worker, which empties the buffer.
// Each load (a remount, or new options) therefore reads its own copy.
const pdfDataFile = (bytes: ArrayBuffer): PdfDataFile => ({
    get data() {
        return new Uint8Array(bytes.slice(0));
    },
});

// The transport must be the class of the pdf.js instance that loads the document.
const loadRangeTransport = () =>
    import('./pdfRuntime').then(
        (runtime): ReaderRangeTransportClass<PDFDataRangeTransport> =>
            runtime.PdfDataRangeTransport,
    );

// The default loader streams the whole file; once pdf.js holds all of it, keep it.
const storeLoadedPdf = async (pdfDocument: PDFDocumentProxy, key: BookCacheKey) => {
    try {
        const { length } = await pdfDocument.getDownloadInfo();
        if (length > BOOK_CACHE_ENTRY_MAX_BYTES) return;
        const data = await pdfDocument.getData();
        const { buffer } = data;
        if (!(buffer instanceof ArrayBuffer)) return;
        await storeCachedBook(key, new Uint8Array(buffer, data.byteOffset, data.byteLength), {
            shareRead: false,
        });
    } catch {
        // The book stays readable from the network.
    }
};

/**
 * Choose how the reader loads a PDF: stored bytes for a book this person has
 * read, pdf.js's own loader with its background fill by default, or ranges
 * that renew their link for a large file or under Save-Data.
 */
export function useReaderPdfFile({
    assetUrl,
    source,
    onAssetError,
}: {
    assetUrl: string;
    source: ReaderAssetSource | null | undefined;
    onAssetError: () => void;
}) {
    const errorRef = useRef(onAssetError);
    errorRef.current = onAssetError;
    const renewRef = useRef(source?.renewAssetUrl);
    renewRef.current = source?.renewAssetUrl;
    const fileSize = source?.fileSize ?? null;
    const storable = source?.storable === true;
    const versionId = source?.versionId ?? 0;
    const contentKey = source?.contentKey ?? null;
    const cacheKey = useMemo<BookCacheKey | null>(
        () => (versionId > 0 && contentKey ? { versionId, contentKey } : null),
        [versionId, contentKey],
    );
    // Only a book in the index waits for the cache; any other starts at once.
    // A book that may not be kept is never read from it either.
    const lookup = useMemo(() => storable && hasCachedBook(cacheKey), [storable, cacheKey]);
    const [saveData] = useState(prefersSavedData);
    // Without a size in the payload, the first response shows a large file.
    const [lateLargeUrl, setLateLargeUrl] = useState('');
    const loadedUrlRef = useRef('');
    const rangeOnly =
        saveData ||
        shouldLoadPdfByRange({ saveData: false, size: fileSize }) ||
        lateLargeUrl === assetUrl;
    const urlFile = useMemo<PdfUrlFile>(
        () => ({ url: assetUrl, withCredentials: true }),
        [assetUrl],
    );
    const owner = useMemo(
        () => ({ assetUrl, rangeOnly, lookup, cacheKey }),
        [assetUrl, rangeOnly, lookup, cacheKey],
    );
    const [prepared, setPrepared] = useState<{ owner: object; file: ReaderPdfFile } | null>(null);

    useEffect(() => {
        if (!owner.lookup && !owner.rangeOnly) return;
        const controller = new AbortController();
        const active = () => !controller.signal.aborted;
        const prepare = async (): Promise<ReaderPdfFile> => {
            const cached = owner.lookup ? await readCachedBook(owner.cacheKey) : null;
            if (cached) return pdfDataFile(cached);
            if (!owner.rangeOnly) return { url: owner.assetUrl, withCredentials: true };
            const opened = await openReaderPdfRange({
                url: owner.assetUrl,
                renewAssetUrl: () =>
                    renewRef.current?.() ?? Promise.reject(new Error('reader_asset_renewal')),
                chunkSize: PDF_RANGE_CHUNK_BYTES,
                loadTransport: loadRangeTransport,
                onError: () => {
                    if (active()) errorRef.current();
                },
                signal: controller.signal,
            });
            return 'range' in opened ? opened : pdfDataFile(opened.data);
        };
        prepare().then(
            (file) => {
                if (active()) setPrepared({ owner, file });
            },
            () => {
                if (active()) errorRef.current();
            },
        );
        return () => controller.abort();
    }, [owner]);

    const file: ReaderPdfFile | null =
        !lookup && !rangeOnly ? urlFile : prepared?.owner === owner ? prepared.file : null;
    // pdf.js's own loader, as opposed to stored bytes or the range transport.
    const streaming = file !== null && 'url' in file;

    const onLoadProgress = useCallback(
        (total: number) => {
            // A large file reloads by range before it opens, without the background fill.
            if (
                streaming &&
                !rangeOnly &&
                fileSize === null &&
                loadedUrlRef.current !== assetUrl &&
                shouldLoadPdfByRange({ saveData: false, size: total })
            )
                setLateLargeUrl(assetUrl);
        },
        [streaming, rangeOnly, fileSize, assetUrl],
    );

    const onDocumentLoaded = useCallback(
        (pdfDocument: PDFDocumentProxy) => {
            loadedUrlRef.current = assetUrl;
            if (streaming && !rangeOnly && storable && cacheKey)
                void storeLoadedPdf(pdfDocument, cacheKey);
        },
        [assetUrl, streaming, rangeOnly, storable, cacheKey],
    );

    return { file, rangeOnly, onLoadProgress, onDocumentLoaded };
}
