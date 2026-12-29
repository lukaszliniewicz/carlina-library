// The Web Worker that owns the djvu-rs WebAssembly module and one open book.
// It receives whole files only: djvu-rs 0.46.0's lazy document cannot expose
// text zones or the rotated page size, so the reader loads the file itself.
import init, { wasmSimd128Supported, WasmDocument } from 'djvu-rs';

/** A page's native rendered size, DPI and clockwise quarter turns. */
interface DjvuWorkerPageSize {
    width: number;
    height: number;
    dpi: number;
    rotation: number;
}

/** A text zone in djvu-rs's JSON shape, in pixels at the page's native DPI. */
export interface DjvuWorkerZone {
    t: string;
    x: number;
    y: number;
    w: number;
    h: number;
}

export type DjvuWorkerRequest =
    | { type: 'open'; id: number; bytes: ArrayBuffer }
    | { type: 'render'; id: number; page: number; width: number }
    | { type: 'text'; id: number; page: number }
    | { type: 'cancel'; id: number }
    | { type: 'close'; id: number };

export type DjvuWorkerResponse =
    | {
          type: 'response';
          id: number;
          ok: true;
          result:
              | { pageCount: number; sizes: DjvuWorkerPageSize[] }
              | { dpi: number; zones: DjvuWorkerZone[] }
              | null;
      }
    | { type: 'response'; id: number; ok: false; error: string; code?: string }
    | {
          type: 'render';
          id: number;
          ok: true;
          width: number;
          height: number;
          pixels: ArrayBuffer;
      }
    | { type: 'render'; id: number; ok: false; error: string; code?: string };

interface WorkerScope {
    onmessage: ((event: MessageEvent<DjvuWorkerRequest>) => void) | null;
    postMessage: (message: DjvuWorkerResponse, transfer?: Transferable[]) => void;
}

const scope = self as unknown as WorkerScope;

interface RenderJob {
    id: number;
    page: number;
    width: number;
}

let initPromise: Promise<void> | null = null;
let book: WasmDocument | null = null;
const queue: RenderJob[] = [];
let processing = false;
let scheduled = false;

const errorDetails = (error: unknown): { error: string; code?: string } => {
    const message = error instanceof Error ? error.message : String(error);
    const name = error instanceof Error ? error.name : '';
    const csp =
        name === 'CompileError' ||
        /wasm-unsafe-eval|unsafe-eval|WebAssembly|Content Security Policy|CSP/i.test(message);
    return csp ? { error: 'WebAssembly could not start.', code: 'wasm-csp' } : { error: message };
};

const ensureWasm = () => {
    if (initPromise) return initPromise;
    initPromise = (async () => {
        try {
            // Webpack emits each build next to the bundle on our own origin.
            const url = wasmSimd128Supported()
                ? new URL(
                      '../../../../node_modules/djvu-rs/simd128/djvu_rs_bg.wasm',
                      import.meta.url,
                  ).toString()
                : new URL(
                      '../../../../node_modules/djvu-rs/scalar/djvu_rs_bg.wasm',
                      import.meta.url,
                  ).toString();
            await init(url);
        } catch (error) {
            initPromise = null;
            throw error;
        }
    })();
    return initPromise;
};

const parseZones = (json: string | undefined): DjvuWorkerZone[] =>
    json ? (JSON.parse(json) as DjvuWorkerZone[]) : [];

const tagAt = (view: DataView, offset: number) =>
    String.fromCharCode(
        view.getUint8(offset),
        view.getUint8(offset + 1),
        view.getUint8(offset + 2),
        view.getUint8(offset + 3),
    );

const rotationFromFlags = (flag: number) => [0, 2, 3, 1][Math.floor(flag / 2) % 4] ?? 0;

const infoRotation = (view: DataView, start: number, end: number): number | null => {
    for (let pos = start; pos + 8 <= end;) {
        const length = view.getUint32(pos + 4);
        if (tagAt(view, pos) === 'INFO' && length >= 10 && pos + 18 <= end)
            return rotationFromFlags(view.getUint8(pos + 17));
        pos += 8 + length + (length % 2);
    }
    return null;
};

const scanForm = (view: DataView, start: number, end: number, rotations: number[]) => {
    for (let pos = start; pos + 8 <= end;) {
        const id = tagAt(view, pos);
        const length = view.getUint32(pos + 4);
        const data = pos + 8;
        const dataEnd = Math.min(end, data + length);
        if (id === 'FORM' && data + 4 <= dataEnd) {
            const form = tagAt(view, data);
            if (form === 'DJVM') scanForm(view, data + 4, dataEnd, rotations);
            else if (form === 'DJVU') {
                const rotation = infoRotation(view, data + 4, dataEnd);
                if (rotation !== null) rotations.push(rotation);
            }
        }
        pos = data + length + (length % 2);
    }
};

const readRotations = (bytes: Uint8Array): number[] => {
    const rotations: number[] = [];
    if (bytes.byteLength < 16) return rotations;
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    if (tagAt(view, 0) !== 'AT&T' || tagAt(view, 4) !== 'FORM') return rotations;
    const end = Math.min(bytes.byteLength, 12 + view.getUint32(8));
    const form = tagAt(view, 12);
    if (form === 'DJVM') scanForm(view, 16, end, rotations);
    else if (form === 'DJVU') {
        const rotation = infoRotation(view, 16, end);
        if (rotation !== null) rotations.push(rotation);
    }
    return rotations;
};

const respondError = (id: number, error: unknown): void => {
    scope.postMessage({ type: 'response', id, ok: false, ...errorDetails(error) });
};

const openBook = async (id: number, bytes: ArrayBuffer): Promise<void> => {
    try {
        await ensureWasm();
        if (book) {
            book.free();
            book = null;
        }
        const body = new Uint8Array(bytes);
        const rotations = readRotations(body);
        const document = WasmDocument.from_bytes(body);
        const pageCount = document.page_count();
        const sizes = [];
        for (let index = 0; index < pageCount; index += 1) {
            const page = document.page(index);
            try {
                const dpi = page.dpi();
                sizes.push({
                    width: page.width_at(dpi),
                    height: page.height_at(dpi),
                    dpi,
                    rotation: rotations[index] ?? 0,
                });
            } finally {
                page.free();
            }
        }
        book = document;
        scope.postMessage({ type: 'response', id, ok: true, result: { pageCount, sizes } });
    } catch (error) {
        respondError(id, error);
    }
};

const readText = (id: number, pageIndex: number): void => {
    try {
        if (!book) throw new Error('No DjVu document is open.');
        const page = book.page(pageIndex);
        try {
            const dpi = page.dpi();
            const zones = parseZones(page.text_zones_json(dpi));
            scope.postMessage({ type: 'response', id, ok: true, result: { dpi, zones } });
        } finally {
            page.free();
        }
    } catch (error) {
        respondError(id, error);
    }
};

const scheduleQueue = () => {
    if (scheduled || processing) return;
    scheduled = true;
    setTimeout(processQueue, 0);
};

const renderJob = (job: RenderJob) => {
    if (!book) throw new Error('No DjVu document is open.');
    const page = book.page(job.page);
    try {
        const dpi = page.dpi();
        const nativeWidth = page.width_at(dpi);
        if (!(nativeWidth > 0)) throw new Error('Invalid DjVu page width.');
        const targetDpi = (Math.max(1, job.width) * dpi) / nativeWidth;
        const width = page.width_at(targetDpi);
        const height = page.height_at(targetDpi);
        const pixels = page.render(targetDpi);
        if (pixels.byteLength !== width * height * 4)
            throw new Error('Unexpected DjVu render size.');
        const pixelsBuffer =
            pixels.byteOffset === 0 && pixels.byteLength === pixels.buffer.byteLength
                ? (pixels.buffer as ArrayBuffer)
                : (pixels.buffer.slice(
                      pixels.byteOffset,
                      pixels.byteOffset + pixels.byteLength,
                  ) as ArrayBuffer);
        return { width, height, pixelsBuffer };
    } finally {
        page.free();
    }
};

const processQueue = () => {
    scheduled = false;
    if (processing) return;
    while (queue.length > 0) {
        // Newest requests first; cancelled jobs were already filtered out.
        const job = queue.pop()!;
        processing = true;
        try {
            const { width, height, pixelsBuffer } = renderJob(job);
            scope.postMessage(
                { type: 'render', id: job.id, ok: true, width, height, pixels: pixelsBuffer },
                [pixelsBuffer],
            );
        } catch (error) {
            scope.postMessage({
                type: 'render',
                id: job.id,
                ok: false,
                ...errorDetails(error),
            });
        } finally {
            processing = false;
        }
    }
};

scope.onmessage = (event) => {
    const message = event.data;
    switch (message.type) {
        case 'open':
            void openBook(message.id, message.bytes);
            break;
        case 'render': {
            if (!queue.some((job) => job.id === message.id)) {
                queue.push({ id: message.id, page: message.page, width: message.width });
            }
            scheduleQueue();
            break;
        }
        case 'cancel': {
            const index = queue.findIndex((job) => job.id === message.id);
            if (index >= 0) queue.splice(index, 1);
            break;
        }
        case 'text':
            readText(message.id, message.page);
            break;
        case 'close':
            if (book) {
                book.free();
                book = null;
            }
            queue.length = 0;
            scope.postMessage({ type: 'response', id: message.id, ok: true, result: null });
            break;
    }
};
