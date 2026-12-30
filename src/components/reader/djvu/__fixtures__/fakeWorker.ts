import { jest } from '@jest/globals';
import { ReadableStream as NodeReadableStream } from 'node:stream/web';
import { openDjvu, type DjvuDocumentProxy, type DjvuWorkerLike } from '../djvuDocument';
import type { DjvuWorkerRequest, DjvuWorkerResponse } from '../djvu.worker';

if (typeof globalThis.ReadableStream === 'undefined') {
    Object.defineProperty(globalThis, 'ReadableStream', {
        configurable: true,
        value: NodeReadableStream,
    });
}

type Listener = (event: Event) => void;

export class FakeWorker implements DjvuWorkerLike {
    readonly messages: Array<{ message: DjvuWorkerRequest; transfer?: Transferable[] }> = [];
    readonly listeners = new Map<string, Set<Listener>>();
    terminated = 0;

    postMessage(message: DjvuWorkerRequest, transfer?: Transferable[]): void {
        this.messages.push({ message, ...(transfer ? { transfer } : {}) });
    }

    terminate(): void {
        this.terminated += 1;
    }

    addEventListener(type: string, listener: Listener): void {
        const set = this.listeners.get(type) ?? new Set<Listener>();
        set.add(listener);
        this.listeners.set(type, set);
    }

    removeEventListener(type: string, listener: Listener): void {
        this.listeners.get(type)?.delete(listener);
    }

    emitMessage(data: DjvuWorkerResponse): void {
        const event = { data } as MessageEvent<DjvuWorkerResponse>;
        for (const listener of this.listeners.get('message') ?? []) listener(event as Event);
    }

    emitError(message: string): void {
        const event = { message } as ErrorEvent;
        for (const listener of this.listeners.get('error') ?? []) listener(event as Event);
    }

    requests(type: DjvuWorkerRequest['type']) {
        return this.messages.filter(({ message }) => message.type === type);
    }

    last(type: DjvuWorkerRequest['type']) {
        const matching = this.requests(type);
        return matching[matching.length - 1]?.message;
    }
}

export interface PageSize {
    width: number;
    height: number;
    dpi: number;
    rotation: number;
}

export const defaultSizes: PageSize[] = [{ width: 600, height: 800, dpi: 150, rotation: 0 }];
export const bytes = new Uint8Array([1, 2, 3, 4]);

export const flush = async () => {
    await Promise.resolve();
    await Promise.resolve();
};

export const openBook = async (
    worker = new FakeWorker(),
    pageSizes: PageSize[] = defaultSizes,
): Promise<{ worker: FakeWorker; document: DjvuDocumentProxy }> => {
    const promise = openDjvu(worker, bytes);
    const open = worker.last('open');
    if (!open || open.type !== 'open') throw new Error('Missing open request');
    worker.emitMessage({
        type: 'response',
        id: open.id,
        ok: true,
        result: { pageCount: pageSizes.length, sizes: pageSizes },
    });
    return { worker, document: await promise };
};

export const canvasAndContext = (width = 100, height = 200, visible = false) => {
    const putImageData = jest.fn();
    const drawImage = jest.fn();
    const canvas = {
        width,
        height,
        closest: visible ? () => ({}) : () => null,
        ownerDocument: {
            createElement: () => ({
                width: 0,
                height: 0,
                getContext: () => ({ putImageData: jest.fn() }),
            }),
        },
    } as unknown as HTMLCanvasElement;
    const canvasContext = {
        putImageData,
        drawImage,
    } as unknown as CanvasRenderingContext2D;
    return { canvas, canvasContext, putImageData, drawImage };
};

export const finishRender = (
    worker: FakeWorker,
    message: DjvuWorkerRequest,
    width = 100,
    height = 200,
) => {
    if (message.type !== 'render') throw new Error('Expected render request');
    worker.emitMessage({
        type: 'render',
        id: message.id,
        ok: true,
        width,
        height,
        pixels: new Uint8Array(width * height * 4).buffer as ArrayBuffer,
    });
};
