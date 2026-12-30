// Read the reader's cached bytes, URL response or large-file range transport.
import type { ReaderPdfFile } from '../useReaderPdfFile';

export interface LoadProgress {
    loaded: number;
    total: number;
}

const cancelled = () => {
    const error = new Error('DjVu loading was cancelled.');
    error.name = 'AbortException';
    return error;
};

/** The transport has told the reader already, which may be loading the book again. */
export const wasReported = (error: unknown) =>
    error instanceof Error && error.name === 'ReportedException';

const reported = () => {
    const error = new Error('The DjVu file could not be read.');
    error.name = 'ReportedException';
    return error;
};

const joinChunks = (chunks: readonly Uint8Array[], length: number) => {
    const bytes = new Uint8Array(length);
    let offset = 0;
    for (const chunk of chunks) {
        bytes.set(chunk, offset);
        offset += chunk.byteLength;
    }
    return bytes;
};

const readResponse = async (
    url: string,
    withCredentials: boolean,
    signal: AbortSignal,
    onProgress: (progress: LoadProgress) => void,
): Promise<Uint8Array> => {
    const response = await fetch(url, {
        credentials: withCredentials ? 'include' : 'same-origin',
        signal,
    });
    if (!response.ok) throw new Error(`Request failed with status ${response.status}.`);
    const header = Number(response.headers.get('Content-Length') || 0);
    const total = Number.isFinite(header) && header > 0 ? header : 0;
    onProgress({ loaded: 0, total });
    if (!response.body) {
        const bytes = new Uint8Array(await response.arrayBuffer());
        onProgress({ loaded: bytes.byteLength, total: total || bytes.byteLength });
        return bytes;
    }
    const reader = response.body.getReader();
    const chunks: Uint8Array[] = [];
    let loaded = 0;
    for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        if (value) {
            chunks.push(value);
            loaded += value.byteLength;
            onProgress({ loaded, total });
        }
    }
    onProgress({ loaded, total: total || loaded });
    return joinChunks(chunks, loaded);
};

const readRanges = async (
    range: {
        length: number;
        initialData: Uint8Array | null;
        addRangeListener: (listener: (begin: number, chunk: Uint8Array | null) => void) => void;
        requestDataRange: (begin: number, end: number) => void;
        onFailure?: () => void;
    },
    signal: AbortSignal,
    onProgress: (progress: LoadProgress) => void,
): Promise<Uint8Array> => {
    const length = range.length;
    if (!Number.isSafeInteger(length) || length <= 0) throw new Error('Invalid DjVu file length.');
    const bytes = new Uint8Array(length);
    let received = 0;
    if (range.initialData?.byteLength) {
        received = Math.min(length, range.initialData.byteLength);
        bytes.set(range.initialData.subarray(0, received));
    }
    onProgress({ loaded: received, total: length });
    const waiters = new Map<number, (chunk: Uint8Array | null) => void>();
    range.addRangeListener((begin, chunk) => {
        waiters.get(begin)?.(chunk);
        waiters.delete(begin);
    });
    const chunkSize = 512 * 1024;
    while (received < length) {
        if (signal.aborted) throw cancelled();
        const begin = received;
        const end = Math.min(length, begin + chunkSize);
        const chunk = await new Promise<Uint8Array | null>((resolve, reject) => {
            const onAbort = () => reject(cancelled());
            range.onFailure = () => {
                waiters.delete(begin);
                signal.removeEventListener('abort', onAbort);
                reject(reported());
            };
            signal.addEventListener('abort', onAbort, { once: true });
            waiters.set(begin, (value) => {
                signal.removeEventListener('abort', onAbort);
                resolve(value);
            });
            try {
                range.requestDataRange(begin, end);
            } catch (error) {
                waiters.delete(begin);
                signal.removeEventListener('abort', onAbort);
                reject(error instanceof Error ? error : new Error(String(error)));
            }
        });
        if (!chunk) throw new Error('The DjVu file could not be read.');
        if (chunk.byteLength < end - begin)
            throw new Error('A range of the DjVu file was cut short.');
        bytes.set(chunk.subarray(0, end - begin), begin);
        received = end;
        onProgress({ loaded: received, total: length });
    }
    return bytes;
};

export async function readDjvuFile(
    file: ReaderPdfFile,
    signal: AbortSignal,
    onProgress: (progress: LoadProgress) => void,
): Promise<Uint8Array> {
    if ('data' in file) return file.data;
    if ('url' in file) return readResponse(file.url, file.withCredentials, signal, onProgress);
    return readRanges(file.range, signal, onProgress);
}
