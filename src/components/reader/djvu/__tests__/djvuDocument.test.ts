import { describe, expect, jest, test } from '@jest/globals';
import { openDjvu } from '../djvuDocument';
import { readReaderPayload, ReaderPayloadError } from '../../readerPayload';
import { readerPayload } from '../../__fixtures__/readerState';
import { bytes, canvasAndContext, FakeWorker, flush, openBook } from '../__fixtures__/fakeWorker';

test('a copy says what its file is, and only what its kind of reader can show', () => {
    const told = (format: string, stored: string) => {
        const payload = readerPayload() as unknown as Record<string, unknown> & {
            version: Record<string, unknown>;
        };
        payload.format = format;
        Object.assign(payload.version, { format, stored_format: stored });
        return () => readReaderPayload(payload, payload.version.id as number).version.stored_format;
    };
    expect(told('pdf', 'djvu')()).toBe('djvu');
    for (const [format, stored] of [
        ['pdf', 'mobi'],
        ['pdf', 'pdf-ish'],
        ['epub', 'djvu'],
    ] as const)
        expect(told(format, stored)).toThrow(ReaderPayloadError);
});

describe('openDjvu document surface', () => {
    test('opens bytes without detaching them and exposes the reader document methods', async () => {
        const { worker, document } = await openBook(new FakeWorker());
        expect(document.numPages).toBe(1);
        expect(worker.terminated).toBe(0);
        expect(bytes).toEqual(new Uint8Array([1, 2, 3, 4]));
        // What is handed over is a copy: a real worker would leave the original empty.
        const [sent] = worker.requests('open');
        expect(sent?.transfer).toHaveLength(1);
        expect(sent?.transfer).not.toContain(bytes.buffer);
        expect(await document.getOutline()).toBeNull();
        expect(await document.getPageLabels()).toBeNull();
        expect(await document.getDownloadInfo()).toEqual({ length: 4 });
        expect(await document.getData()).toEqual(bytes);
        expect(document.annotationStorage).toBeUndefined();
        const page = await document.getPage(1);
        expect(page.rotate).toBe(0);
        expect(page.getViewport({ scale: 1 }).width).toBeCloseTo(288, 5);
        expect(page.getViewport({ scale: 1 }).height).toBeCloseTo(384, 5);
        expect(await page.getAnnotations()).toEqual([]);
        await expect(page.cleanup()).resolves.toBeUndefined();
        await expect(document.getPage(0)).rejects.toThrow('Invalid page number');
        await expect(document.getPage(2)).rejects.toThrow('Invalid page number');
        await document.destroy();
        expect(worker.terminated).toBe(1);
    });
});

describe('errors and lifecycle', () => {
    test('a damaged file rejects opening and terminates the worker', async () => {
        const worker = new FakeWorker();
        const pending = openDjvu(worker, bytes);
        const open = worker.last('open');
        if (!open || open.type !== 'open') throw new Error('Missing open request');
        worker.emitMessage({
            type: 'response',
            id: open.id,
            ok: false,
            error: 'IFF error: chunk claims 24653 bytes but only 12320 are available',
        });
        await expect(pending).rejects.toThrow('IFF error');
        expect(worker.terminated).toBe(1);
        expect(worker.listeners.get('message')?.size ?? 0).toBe(0);
    });

    test('a missing wasm-unsafe-eval policy logs a clear message and rejects', async () => {
        const errorSpy = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            const worker = new FakeWorker();
            const pending = openDjvu(worker, bytes);
            const open = worker.last('open');
            if (!open || open.type !== 'open') throw new Error('Missing open request');
            worker.emitMessage({
                type: 'response',
                id: open.id,
                ok: false,
                code: 'wasm-csp',
                error: 'WebAssembly could not start.',
            });
            await expect(pending).rejects.toThrow('WebAssembly could not start.');
            expect(errorSpy).toHaveBeenCalledWith(
                expect.stringContaining("Add 'wasm-unsafe-eval' to the script-src directive."),
            );
        } finally {
            errorSpy.mockRestore();
        }
    });

    test('a text error rejects and allows a later retry', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const first = page.getTextContent();
        const firstMessage = worker.last('text');
        if (!firstMessage || firstMessage.type !== 'text') throw new Error('Missing text request');
        worker.emitMessage({
            type: 'response',
            id: firstMessage.id,
            ok: false,
            error: 'text decode failed',
        });
        await expect(first).rejects.toThrow('text decode failed');
        const second = page.getTextContent();
        const secondMessage = worker.last('text');
        if (!secondMessage || secondMessage.type !== 'text')
            throw new Error('Missing second text request');
        expect(secondMessage.id).not.toBe(firstMessage.id);
        worker.emitMessage({
            type: 'response',
            id: secondMessage.id,
            ok: true,
            result: { dpi: 150, height: 800, zones: [{ t: 'Retry', x: 0, y: 0, w: 10, h: 10 }] },
        });
        expect((await second).items).toHaveLength(1);
    });

    test('a worker crash fails pending work and later requests instead of waiting', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const { canvas, canvasContext } = canvasAndContext();
        const task = page.render({ canvas, canvasContext });
        await flush();
        const errorSpy = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            worker.emitError('The DjVu worker stopped unexpectedly.');
            await expect(task.promise).rejects.toThrow('stopped unexpectedly');
            expect(errorSpy).toHaveBeenCalledWith(
                expect.stringContaining('The DjVu worker stopped unexpectedly.'),
            );
            await expect(document.getPage(1)).rejects.toThrow('worker is unavailable');
            await expect(page.getTextContent()).rejects.toThrow('worker is unavailable');
        } finally {
            errorSpy.mockRestore();
        }
    });

    test('a worker crash during open rejects open', async () => {
        const errorSpy = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            const worker = new FakeWorker();
            const pending = openDjvu(worker, bytes);
            worker.emitError('worker failed to start');
            await expect(pending).rejects.toThrow('worker failed to start');
            expect(worker.terminated).toBe(1);
        } finally {
            errorSpy.mockRestore();
        }
    });

    test('destroy rejects queued and active work, closes once and is idempotent', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const one = canvasAndContext();
        const two = canvasAndContext();
        const active = page.render({ canvas: one.canvas, canvasContext: one.canvasContext });
        await flush();
        const queued = page.render({ canvas: two.canvas, canvasContext: two.canvasContext });
        await document.destroy();
        await expect(active.promise).rejects.toMatchObject({ name: 'AbortException' });
        await expect(queued.promise).rejects.toMatchObject({ name: 'AbortException' });
        expect(worker.requests('close')).toHaveLength(1);
        expect(worker.terminated).toBe(1);
        await expect(document.getPage(1)).rejects.toMatchObject({ name: 'AbortException' });
        await expect(page.getTextContent()).rejects.toMatchObject({ name: 'AbortException' });
        await expect(document.getData()).rejects.toMatchObject({ name: 'AbortException' });
        await document.destroy();
        expect(worker.requests('close')).toHaveLength(1);
        expect(worker.terminated).toBe(1);
    });

    test('an aborted open rejects and terminates the worker', async () => {
        const worker = new FakeWorker();
        const controller = new AbortController();
        const pending = openDjvu(worker, bytes, { signal: controller.signal });
        controller.abort();
        await expect(pending).rejects.toMatchObject({ name: 'AbortException' });
        expect(worker.terminated).toBe(1);
        expect(worker.last('render')).toBeUndefined();
        expect(worker.last('open')).toBeDefined();
        const rejected = openDjvu(worker, bytes, { signal: controller.signal });
        await expect(rejected).rejects.toMatchObject({ name: 'AbortException' });
    });
});
