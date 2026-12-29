// A PDF.js-shaped document for DjVu files, backed by djvu-rs in a worker.
// It keeps only the calls made by react-pdf and the reader on this path.
import type { TextContent } from 'pdfjs-dist/types/src/display/api';
import type { DjvuWorkerRequest, DjvuWorkerResponse, DjvuWorkerZone } from './djvu.worker';
import { RenderQueue } from './djvuRender';
import { textContentFromZones } from './djvuText';
import { DjvuPageViewport } from './djvuViewport';

export interface DjvuWorkerLike {
    postMessage: (message: DjvuWorkerRequest, transfer?: Transferable[]) => void;
    terminate: () => void;
    addEventListener: (type: string, listener: (event: Event) => void) => void;
    removeEventListener: (type: string, listener: (event: Event) => void) => void;
}

interface DjvuPageProxy {
    rotate: number;
    getViewport: (options?: {
        scale?: number;
        rotation?: number;
        offsetX?: number;
        offsetY?: number;
        dontFlip?: boolean;
    }) => DjvuPageViewport;
    render: (context: {
        canvas?: HTMLCanvasElement | OffscreenCanvas | null;
        canvasContext?: CanvasRenderingContext2D | OffscreenCanvasRenderingContext2D | null;
        viewport?: DjvuPageViewport;
    }) => { promise: Promise<void>; cancel: () => void };
    getTextContent: (params?: unknown) => Promise<TextContent>;
    streamTextContent: (params?: unknown) => ReadableStream<TextContent>;
    getAnnotations: () => Promise<[]>;
    cleanup: () => Promise<void>;
}

export interface DjvuDocumentProxy {
    numPages: number;
    annotationStorage: undefined;
    getPage: (pageNumber: number) => Promise<DjvuPageProxy>;
    getOutline: () => Promise<null>;
    getPageLabels: () => Promise<null>;
    getData: () => Promise<Uint8Array>;
    getDownloadInfo: () => Promise<{ length: number }>;
    destroy: () => Promise<void>;
}

const WASM_CSP_MESSAGE =
    "DjVu files need WebAssembly, but this page's Content-Security-Policy does not allow it. " +
    "Add 'wasm-unsafe-eval' to the script-src directive.";

const logCsp = (code?: string) => {
    if (code === 'wasm-csp') console.error(`DjVu reader: ${WASM_CSP_MESSAGE}`);
};

const abortError = (message = 'DjVu document destroyed.') => {
    const error = new Error(message);
    error.name = 'AbortException';
    return error;
};

const unavailable = () => new Error('The DjVu worker is unavailable.');

const normalise = (error: unknown) => (error instanceof Error ? error : new Error(String(error)));

const failedTask = (error: Error) => ({
    promise: Promise.reject(error),
    cancel: () => undefined,
});

const terminate = (worker: DjvuWorkerLike) => {
    try {
        worker.terminate();
    } catch {
        /* The worker may already be gone. */
    }
};

interface Pending {
    resolve: (value: unknown) => void;
    reject: (error: Error) => void;
}

type RenderMessage = Extract<DjvuWorkerResponse, { type: 'render' }>;

class WorkerLink {
    closed = false;
    failed = false;
    private next = 1;
    private readonly pending = new Map<number, Pending>();
    private renderHandler: ((message: RenderMessage) => void) | null = null;
    private failHandler: ((error: Error) => void) | null = null;

    constructor(private readonly worker: DjvuWorkerLike) {
        worker.addEventListener('message', this.onMessage);
        worker.addEventListener('error', this.onError);
        worker.addEventListener('messageerror', this.onError);
    }

    private readonly onMessage = (event: Event) => {
        const message = (event as MessageEvent<DjvuWorkerResponse>).data;
        if (message.type === 'response') this.receiveResponse(message);
        else if (message.type === 'render') this.renderHandler?.(message);
    };

    private readonly onError = (event: Event) => {
        const errorEvent = event as ErrorEvent;
        const message =
            errorEvent.message ||
            (errorEvent.error instanceof Error ? errorEvent.error.message : '') ||
            'The DjVu worker stopped unexpectedly.';
        console.error(`DjVu reader: ${message}`);
        this.fail(new Error(message), true);
    };

    private receiveResponse(message: Extract<DjvuWorkerResponse, { type: 'response' }>) {
        const request = this.pending.get(message.id);
        if (!request) return;
        this.pending.delete(message.id);
        if (message.ok) request.resolve(message.result);
        else {
            logCsp(message.code);
            request.reject(new Error(message.error));
        }
    }

    nextId(): number {
        return this.next++;
    }

    setHandlers(render: (message: RenderMessage) => void, fail: (error: Error) => void) {
        this.renderHandler = render;
        this.failHandler = fail;
    }

    post(message: DjvuWorkerRequest, transfer?: Transferable[]) {
        this.worker.postMessage(message, transfer);
    }

    request<T>(build: (id: number) => DjvuWorkerRequest, transfer?: Transferable[]): Promise<T> {
        if (this.closed) return Promise.reject(abortError());
        if (this.failed) return Promise.reject(unavailable());
        const id = this.nextId();
        return new Promise<T>((resolve, reject) => {
            this.pending.set(id, { resolve: (value) => resolve(value as T), reject });
            try {
                this.post(build(id), transfer);
            } catch (error) {
                this.pending.delete(id);
                reject(normalise(error));
            }
        });
    }

    fail(error: Error, terminateWorker = false) {
        if (this.failed) return;
        this.failed = true;
        for (const request of this.pending.values()) request.reject(error);
        this.pending.clear();
        this.failHandler?.(error);
        this.detach();
        if (terminateWorker) terminate(this.worker);
    }

    close() {
        if (this.closed) return;
        this.closed = true;
        this.fail(abortError());
        try {
            this.post({ type: 'close', id: this.nextId() });
        } catch {
            /* The worker may already be gone. */
        }
        terminate(this.worker);
    }

    private detach() {
        this.worker.removeEventListener('message', this.onMessage);
        this.worker.removeEventListener('error', this.onError);
        this.worker.removeEventListener('messageerror', this.onError);
    }
}

interface OpenResult {
    pageCount: number;
    sizes: Array<{ width: number; height: number; dpi: number; rotation: number }>;
}

interface PageSize {
    widthPt: number;
    heightPt: number;
    rotation: number;
}

const streamText = (load: () => Promise<TextContent>) =>
    new ReadableStream<TextContent>({
        async start(controller) {
            try {
                controller.enqueue(await load());
                controller.close();
            } catch (error) {
                controller.error(normalise(error));
            }
        },
    });

const textLoader = (link: WorkerLink, pageNumber: number, rotation: number) => {
    let text: Promise<TextContent> | null = null;
    return () => {
        if (!text) {
            text = link
                .request<{ dpi: number; zones: DjvuWorkerZone[] }>((id) => ({
                    type: 'text',
                    id,
                    page: pageNumber - 1,
                }))
                .then((result) => textContentFromZones(result, rotation))
                .catch((error: unknown) => {
                    text = null;
                    throw error;
                });
        }
        return text;
    };
};

const renderPage = (
    queue: RenderQueue,
    pageNumber: number,
    size: PageSize,
    context: Parameters<DjvuPageProxy['render']>[0],
) => {
    const canvas = context.canvas ?? null;
    const canvasContext =
        context.canvasContext ??
        (canvas && 'getContext' in canvas
            ? (canvas.getContext('2d') as CanvasRenderingContext2D | null)
            : null);
    if (!canvasContext) return failedTask(new Error('No canvas context for DjVu page.'));
    const width = Math.max(
        1,
        Math.round(
            canvas && Number.isFinite(canvas.width) && canvas.width > 0
                ? canvas.width
                : (context.viewport?.width ?? size.widthPt),
        ),
    );
    const visible = (
        canvas as { closest?: (selector: string) => Element | null } | null
    )?.closest?.('[data-reader-page-number]');
    return queue.enqueue(
        pageNumber - 1,
        width,
        canvas,
        canvasContext as CanvasRenderingContext2D,
        visible ? 1 : 0,
    );
};

const createPage = (
    link: WorkerLink,
    queue: RenderQueue,
    pageNumber: number,
    size: PageSize,
): DjvuPageProxy => {
    const viewBox: [number, number, number, number] = [0, 0, size.widthPt, size.heightPt];
    const loadText = textLoader(link, pageNumber, size.rotation);
    const page: DjvuPageProxy = {
        rotate: 0,
        getViewport({ scale = 1, rotation = 0, offsetX = 0, offsetY = 0, dontFlip = false } = {}) {
            return new DjvuPageViewport({ viewBox, scale, rotation, offsetX, offsetY, dontFlip });
        },
        render: (context) => renderPage(queue, pageNumber, size, context),
        getTextContent(params?: unknown) {
            void params;
            return loadText();
        },
        streamTextContent(params?: unknown) {
            return streamText(() => page.getTextContent(params));
        },
        getAnnotations: () => Promise.resolve([]),
        cleanup: () => Promise.resolve(),
    };
    return page;
};

const createDocument = (
    link: WorkerLink,
    queue: RenderQueue,
    bytes: Uint8Array,
    result: OpenResult,
): DjvuDocumentProxy => {
    const sizes = result.sizes.map((size) => ({
        widthPt: (size.width / size.dpi) * 72,
        heightPt: (size.height / size.dpi) * 72,
        rotation: size.rotation,
    }));
    return {
        numPages: result.pageCount,
        annotationStorage: undefined,
        async getPage(pageNumber: number) {
            if (link.closed) throw abortError();
            if (link.failed) throw unavailable();
            if (!Number.isInteger(pageNumber) || pageNumber < 1 || pageNumber > sizes.length)
                throw new Error(`Invalid page number ${String(pageNumber)}.`);
            return createPage(link, queue, pageNumber, sizes[pageNumber - 1]!);
        },
        getOutline: () => Promise.resolve(null),
        getPageLabels: () => Promise.resolve(null),
        getData: async () => {
            if (link.closed) throw abortError();
            return bytes.slice();
        },
        getDownloadInfo: async () => {
            if (link.closed) throw abortError();
            return { length: bytes.byteLength };
        },
        destroy: async () => {
            link.close();
        },
    };
};

/** Open one DjVu book in the worker and return the reader's document surface. */
export async function openDjvu(
    worker: DjvuWorkerLike,
    bytes: Uint8Array,
    options: { signal?: AbortSignal } = {},
): Promise<DjvuDocumentProxy> {
    if (options.signal?.aborted) throw abortError('DjVu loading was cancelled.');
    const link = new WorkerLink(worker);
    const onAbort = () => link.fail(abortError('DjVu loading was cancelled.'), true);
    options.signal?.addEventListener('abort', onAbort, { once: true });
    let result: OpenResult;
    try {
        const copy = bytes.slice();
        result = await link.request<OpenResult>(
            (id) => ({ type: 'open', id, bytes: copy.buffer }),
            [copy.buffer],
        );
    } catch (error) {
        const failure = normalise(error);
        link.fail(failure, true);
        throw failure;
    } finally {
        options.signal?.removeEventListener('abort', onAbort);
    }
    if (options.signal?.aborted) {
        const failure = abortError('DjVu loading was cancelled.');
        link.fail(failure, true);
        throw failure;
    }
    const queue = new RenderQueue(link, logCsp);
    link.setHandlers(
        (message) => queue.receive(message),
        (error) => queue.fail(error),
    );
    return createDocument(link, queue, bytes, result);
}
