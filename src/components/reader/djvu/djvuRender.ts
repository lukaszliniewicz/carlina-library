// One drawing at a time through the worker, newest visible page first.
import type { DjvuWorkerRequest, DjvuWorkerResponse } from './djvu.worker';

interface RenderLink {
    closed: boolean;
    failed: boolean;
    nextId: () => number;
    post: (message: DjvuWorkerRequest, transfer?: Transferable[]) => void;
}

type RenderMessage = Extract<DjvuWorkerResponse, { type: 'render' }>;

const abortError = () => {
    const error = new Error('DjVu document destroyed.');
    error.name = 'AbortException';
    return error;
};

const cancelError = () => {
    const error = new Error('Rendering cancelled.');
    error.name = 'RenderingCancelledException';
    return error;
};

const unavailable = () => new Error('The DjVu worker is unavailable.');

const normalise = (error: unknown) => (error instanceof Error ? error : new Error(String(error)));

const failedTask = (error: Error) => ({
    promise: Promise.reject(error),
    cancel: () => undefined,
});

const imageData = (data: Uint8ClampedArray<ArrayBuffer>, width: number, height: number) =>
    typeof ImageData === 'function'
        ? new ImageData(data, width, height)
        : ({ data, width, height } as ImageData);

interface RenderTask {
    id: number;
    sequence: number;
    page: number;
    width: number;
    priority: number;
    canvas: HTMLCanvasElement | OffscreenCanvas | null;
    context: CanvasRenderingContext2D | OffscreenCanvasRenderingContext2D;
    resolve: () => void;
    reject: (error: Error) => void;
    state: 'queued' | 'sent' | 'done' | 'cancelled';
}

const paint = (task: RenderTask, width: number, height: number, pixels: ArrayBuffer) => {
    const image = imageData(new Uint8ClampedArray(pixels), width, height);
    const canvas = task.canvas as
        (HTMLCanvasElement & { ownerDocument?: Document }) | OffscreenCanvas | null;
    const canvasWidth = canvas && Number.isFinite(canvas.width) ? canvas.width : width;
    const canvasHeight = canvas && Number.isFinite(canvas.height) ? canvas.height : height;
    if (canvasWidth === width && canvasHeight === height) {
        task.context.putImageData(image, 0, 0);
        return;
    }
    const document = canvas && 'ownerDocument' in canvas ? canvas.ownerDocument : undefined;
    const temp = document?.createElement('canvas');
    if (temp) {
        temp.width = width;
        temp.height = height;
    }
    const context = temp?.getContext('2d');
    if (!temp || !context) {
        task.context.putImageData(image, 0, 0);
        return;
    }
    context.putImageData(image, 0, 0);
    task.context.drawImage(temp, 0, 0, canvasWidth, canvasHeight);
};

export class RenderQueue {
    private readonly queue: RenderTask[] = [];
    private readonly tasks = new Map<number, RenderTask>();
    private active: RenderTask | null = null;
    private sequence = 0;
    private scheduled = false;

    constructor(
        private readonly link: RenderLink,
        private readonly logCsp: (code?: string) => void,
    ) {}

    enqueue(
        page: number,
        width: number,
        canvas: HTMLCanvasElement | OffscreenCanvas | null,
        context: CanvasRenderingContext2D | OffscreenCanvasRenderingContext2D,
        priority: number,
    ) {
        if (this.link.closed) return failedTask(abortError());
        if (this.link.failed) return failedTask(unavailable());
        let resolve!: () => void;
        let reject!: (error: Error) => void;
        const promise = new Promise<void>((yes, no) => {
            resolve = yes;
            reject = no;
        });
        const task: RenderTask = {
            id: this.link.nextId(),
            sequence: ++this.sequence,
            page,
            width,
            priority,
            canvas,
            context,
            resolve,
            reject,
            state: 'queued',
        };
        this.queue.push(task);
        this.schedule();
        return { promise, cancel: () => this.cancel(task) };
    }

    private schedule() {
        if (this.scheduled) return;
        this.scheduled = true;
        queueMicrotask(() => {
            this.scheduled = false;
            this.flush();
        });
    }

    private flush() {
        if (this.active || this.queue.length === 0) return;
        let best = 0;
        for (let index = 1; index < this.queue.length; index += 1) {
            const candidate = this.queue[index]!;
            const current = this.queue[best]!;
            if (
                candidate.priority > current.priority ||
                (candidate.priority === current.priority && candidate.sequence > current.sequence)
            )
                best = index;
        }
        const [task] = this.queue.splice(best, 1);
        if (!task) return;
        this.active = task;
        task.state = 'sent';
        this.tasks.set(task.id, task);
        try {
            this.link.post({ type: 'render', id: task.id, page: task.page, width: task.width });
        } catch (error) {
            this.tasks.delete(task.id);
            this.active = null;
            task.reject(normalise(error));
            this.schedule();
        }
    }

    private cancel(task: RenderTask) {
        if (task.state === 'done' || task.state === 'cancelled') return;
        const error = cancelError();
        if (task.state === 'queued') {
            const index = this.queue.indexOf(task);
            if (index >= 0) this.queue.splice(index, 1);
            task.state = 'cancelled';
            task.reject(error);
            return;
        }
        this.tasks.delete(task.id);
        if (this.active === task) this.active = null;
        task.state = 'cancelled';
        try {
            this.link.post({ type: 'cancel', id: task.id });
        } catch {
            /* The worker may already be gone. */
        }
        task.reject(error);
        this.schedule();
    }

    receive(message: RenderMessage) {
        const task = this.tasks.get(message.id);
        if (!task) return;
        this.tasks.delete(message.id);
        if (message.ok) {
            try {
                paint(task, message.width, message.height, message.pixels);
                task.resolve();
            } catch (error) {
                task.reject(normalise(error));
            }
        } else {
            this.logCsp(message.code);
            task.reject(new Error(message.error));
        }
        if (this.active === task) this.active = null;
        task.state = 'done';
        this.schedule();
    }

    fail(error: Error) {
        this.active = null;
        const tasks = new Set([...this.queue, ...this.tasks.values()]);
        this.queue.length = 0;
        this.tasks.clear();
        for (const task of tasks) {
            if (task.state === 'cancelled' || task.state === 'done') continue;
            task.state = 'cancelled';
            task.reject(error);
        }
    }
}
