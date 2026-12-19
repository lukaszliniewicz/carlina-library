import { expect, test } from '@jest/globals';
import {
    getPdfLoadingOptions,
    PDF_RANGE_CHUNK_BYTES,
    PDF_RANGE_ONLY_MIN_BYTES,
    prefersSavedData,
    shouldLoadPdfByRange,
} from '../readerPdfLoading';

test('Save-Data comes only from an explicit connection flag', () => {
    expect(prefersSavedData({ connection: { saveData: true } })).toBe(true);
    expect(prefersSavedData({ connection: { saveData: false } })).toBe(false);
    expect(prefersSavedData({ connection: { saveData: 'yes' } })).toBe(false);
    expect(prefersSavedData({})).toBe(false);
    expect(prefersSavedData(undefined)).toBe(false);
});

test('range-only loading starts above 50 MB or on Save-Data', () => {
    expect(PDF_RANGE_ONLY_MIN_BYTES).toBe(50 * 1024 * 1024);
    expect(shouldLoadPdfByRange({ saveData: false, size: null })).toBe(false);
    expect(shouldLoadPdfByRange({ saveData: false, size: 0 })).toBe(false);
    expect(shouldLoadPdfByRange({ saveData: false, size: PDF_RANGE_ONLY_MIN_BYTES })).toBe(false);
    expect(shouldLoadPdfByRange({ saveData: false, size: PDF_RANGE_ONLY_MIN_BYTES + 1 })).toBe(
        true,
    );
    expect(shouldLoadPdfByRange({ saveData: false, size: Number.NaN })).toBe(false);
    expect(shouldLoadPdfByRange({ saveData: true, size: 1024 })).toBe(true);
    expect(shouldLoadPdfByRange({ saveData: true, size: null })).toBe(true);
});

test('range-only loading stops the background fetch and the stream, in 512 KB ranges', () => {
    expect(getPdfLoadingOptions(false)).toEqual({});
    expect(PDF_RANGE_CHUNK_BYTES).toBe(512 * 1024);
    expect(getPdfLoadingOptions(true)).toEqual({
        disableAutoFetch: true,
        disableStream: true,
        rangeChunkSize: PDF_RANGE_CHUNK_BYTES,
    });
});
