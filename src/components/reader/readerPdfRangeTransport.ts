// A large PDF is read by range for as long as it is open, but its signed link
// expires after five minutes. pdf.js's own loader keeps using the first link,
// so a range-only reader fetches its ranges here and renews the link when the
// server stops accepting it.

/** The part of pdf.js's PDFDataRangeTransport this loader drives. */
export interface ReaderRangeTransport {
    onDataRange: (begin: number, chunk: Uint8Array | null) => void;
    requestDataRange: (begin: number, end: number) => void;
    abort: () => void;
    /** Called after `onError`, for a reader that waits for the bytes itself. */
    onFailure?: () => void;
}

export type ReaderRangeTransportClass<T extends ReaderRangeTransport> = new (
    length: number,
    initialData: Uint8Array | null,
) => T;

export class ReaderRangeError extends Error {
    /** `transient`: a server error, or a body cut short in transit; worth one retry. */
    constructor(
        readonly status: number,
        readonly transient = false,
    ) {
        super(`reader_range_${status}`);
    }
}

// fetch and a body read report a dropped connection as a TypeError, an abort otherwise.
const isTransient = (error: unknown) =>
    error instanceof TypeError || (error instanceof ReaderRangeError && error.transient);

// The asset route answers an expired link as a refused read.
const EXPIRED_LINK = new Set([401, 403]);
// A dropped connection or a server error is tried once more, after this pause.
const RANGE_RETRY_DELAY_MS = 1000;

const discard = (response: Response) => {
    response.body?.cancel().catch(() => undefined);
};

const readContentRange = (header: string | null) => {
    const match = /^bytes (\d+)-(\d+)\/(\d+)$/i.exec(header?.trim() || '');
    if (!match) return null;
    const [start, end, total] = match.slice(1).map(Number);
    return start !== undefined && end !== undefined && total !== undefined
        ? { start, end, total }
        : null;
};

/** Fetches byte ranges of one reader file, renewing its link once it expires. */
class ReaderRangeFetcher {
    private url: string;
    private renewal: Promise<string> | null = null;
    // A link whose renewal failed or gave the same link back: not renewed again.
    private unrenewable: string | null = null;
    private readonly controller = new AbortController();

    constructor(
        url: string,
        private readonly renewAssetUrl?: () => Promise<string>,
    ) {
        this.url = url;
    }

    get aborted() {
        return this.controller.signal.aborted;
    }

    abort() {
        this.controller.abort();
    }

    /**
     * Ask for bytes [begin, end) and `read` the answer, a 206 range or 200 with
     * the whole file. A dropped connection, a 5xx or a body cut short is tried
     * once more after a pause, fetch, read and check together; an expired link
     * is renewed once.
     */
    async fetchRange<R>(
        begin: number,
        end: number,
        read: (response: Response) => Promise<R>,
    ): Promise<R> {
        let used = this.url;
        let retried = false;
        let renewed = false;
        for (;;) {
            try {
                const response = await this.request(used, begin, end);
                const { status } = response;
                if (status === 206 || status === 200) return await read(response);
                discard(response);
                if (
                    EXPIRED_LINK.has(status) &&
                    !renewed &&
                    !this.aborted &&
                    this.unrenewable !== used
                ) {
                    renewed = true;
                    // Another range may already have renewed the link this one used.
                    const next = this.url !== used ? this.url : await this.renew(used);
                    if (next !== used) {
                        used = next;
                        continue;
                    }
                }
                throw new ReaderRangeError(status, status >= 500);
            } catch (error: unknown) {
                if (retried || this.aborted || !isTransient(error)) throw error;
                retried = true;
                await this.pause();
                used = this.url;
            }
        }
    }

    /** Exactly bytes [begin, end) of a file `length` bytes long; end is clamped to it. */
    fetchBytes(begin: number, end: number, length: number): Promise<ArrayBuffer> {
        const stop = Math.min(end, length);
        if (begin < 0 || begin >= stop) return Promise.reject(new ReaderRangeError(416));
        return this.fetchRange(begin, stop, async (response) => {
            const body = await response.arrayBuffer();
            if (response.status === 200) {
                if (body.byteLength !== length) throw new ReaderRangeError(200, true);
                return body.slice(begin, stop);
            }
            const range = readContentRange(response.headers.get('Content-Range'));
            if (
                !range ||
                range.start !== begin ||
                range.total !== length ||
                body.byteLength !== stop - begin
            )
                throw new ReaderRangeError(206, true);
            return body;
        });
    }

    private request(url: string, begin: number, end: number) {
        return fetch(url, {
            credentials: 'include',
            headers: { Range: `bytes=${begin}-${end - 1}` },
            signal: this.controller.signal,
        });
    }

    // Resolves when the pause ends or the fetcher is aborted.
    private pause() {
        const { signal } = this.controller;
        return new Promise<void>((resolve) => {
            const done = () => {
                clearTimeout(timer);
                signal.removeEventListener('abort', done);
                resolve();
            };
            const timer = setTimeout(done, RANGE_RETRY_DELAY_MS);
            signal.addEventListener('abort', done, { once: true });
        });
    }

    // Ranges that fail together share one renewal. The failed link comes back
    // when renewal gives it again, and is then not renewed for later ranges.
    private async renew(failed: string): Promise<string> {
        const renewAssetUrl = this.renewAssetUrl;
        if (!renewAssetUrl) return failed;
        if (!this.renewal)
            this.renewal = renewAssetUrl()
                .then((url) => {
                    if (url === failed) this.unrenewable = failed;
                    else this.url = url;
                    return url;
                })
                .catch((error: unknown) => {
                    this.unrenewable = failed;
                    throw error;
                })
                .finally(() => {
                    this.renewal = null;
                });
        return this.renewal;
    }
}

export type ReaderPdfRangeSource<T> = { range: T } | { data: ArrayBuffer };

interface OpenOptions<T extends ReaderRangeTransport> {
    url: string;
    renewAssetUrl?: (() => Promise<string>) | undefined;
    chunkSize: number;
    loadTransport: () => Promise<ReaderRangeTransportClass<T>>;
    /** Called once, when a range still fails after its retry or a renewed link. */
    onError: () => void;
    signal: AbortSignal;
}

/**
 * Ask for the first range. A ranged answer gives the file's length and opens
 * a transport; an encrypted file is always sent whole, so a 200 answer is the
 * file itself and loads as data.
 */
export async function openReaderPdfRange<T extends ReaderRangeTransport>({
    url,
    renewAssetUrl,
    chunkSize,
    loadTransport,
    onError,
    signal,
}: OpenOptions<T>): Promise<ReaderPdfRangeSource<T>> {
    const fetcher = new ReaderRangeFetcher(url, renewAssetUrl);
    if (signal.aborted) fetcher.abort();
    signal.addEventListener('abort', () => fetcher.abort(), { once: true });
    const [first, Transport] = await Promise.all([
        fetcher.fetchRange(0, chunkSize, async (response) => {
            const body = await response.arrayBuffer();
            if (response.status === 200) return { body, total: null };
            const range = readContentRange(response.headers.get('Content-Range'));
            if (!range || range.start !== 0 || body.byteLength !== range.end + 1)
                throw new ReaderRangeError(206, true);
            return { body, total: range.total };
        }),
        loadTransport(),
    ]);
    const { body: initialData, total } = first;
    if (total === null || initialData.byteLength >= total) return { data: initialData };

    const length = total;
    const transport = new Transport(length, new Uint8Array(initialData));
    let failed = false;
    transport.requestDataRange = (begin, end) => {
        fetcher.fetchBytes(begin, end, length).then(
            (chunk) => {
                if (fetcher.aborted) return;
                try {
                    transport.onDataRange(begin, new Uint8Array(chunk));
                } catch {
                    // pdf.js stopped waiting for this range.
                }
            },
            () => {
                if (fetcher.aborted || failed) return;
                failed = true;
                onError();
                transport.onFailure?.();
            },
        );
    };
    transport.abort = () => fetcher.abort();
    return { range: transport };
}
