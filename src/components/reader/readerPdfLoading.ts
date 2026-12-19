// Above this size a PDF loads only the byte ranges of the pages being read.
export const PDF_RANGE_ONLY_MIN_BYTES = 50 * 1024 * 1024;

// A range-only reader asks for this much at a time, so a scanned page is one
// or two requests rather than eight of pdf.js's default 64 KB.
export const PDF_RANGE_CHUNK_BYTES = 512 * 1024;

// By default pdf.js asks for the opening pages by range and streams the rest
// of the file in the background. Stopping that fill needs both options: with
// streaming left on, disableAutoFetch alone still downloads the whole file.
const RANGE_ONLY_OPTIONS = {
    disableAutoFetch: true,
    disableStream: true,
    rangeChunkSize: PDF_RANGE_CHUNK_BYTES,
} as const;

export const prefersSavedData = (
    browser: unknown = typeof navigator === 'undefined' ? undefined : navigator,
): boolean => {
    const connection: unknown =
        browser !== null && typeof browser === 'object'
            ? Reflect.get(browser, 'connection')
            : undefined;
    return (
        connection !== null &&
        typeof connection === 'object' &&
        Reflect.get(connection, 'saveData') === true
    );
};

export const shouldLoadPdfByRange = ({
    saveData,
    size,
}: {
    saveData: boolean;
    size: number | null | undefined;
}) =>
    saveData ||
    (typeof size === 'number' && Number.isFinite(size) && size > PDF_RANGE_ONLY_MIN_BYTES);

export const getPdfLoadingOptions = (rangeOnly: boolean) => (rangeOnly ? RANGE_ONLY_OPTIONS : {});
