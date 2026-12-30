import { describe, expect, test } from '@jest/globals';
import {
    canvasAndContext,
    FakeWorker,
    finishRender,
    flush,
    openBook,
} from '../__fixtures__/fakeWorker';

describe('drawing queue', () => {
    test('draws at the pixel size asked for and paints the returned RGBA', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const { canvas, canvasContext, putImageData } = canvasAndContext(600, 800);
        const task = page.render({
            canvas,
            canvasContext,
            viewport: page.getViewport({ scale: 2 }),
        });
        await flush();
        const message = worker.last('render');
        expect(message).toMatchObject({ type: 'render', page: 0, width: 600 });
        if (!message || message.type !== 'render') throw new Error('Missing render request');
        const pixels = new Uint8Array(600 * 800 * 4);
        pixels[0] = 255;
        worker.emitMessage({
            type: 'render',
            id: message.id,
            ok: true,
            width: 600,
            height: 800,
            pixels: pixels.buffer as ArrayBuffer,
        });
        await task.promise;
        expect(putImageData).toHaveBeenCalledTimes(1);
        const image = putImageData.mock.calls[0]?.[0] as {
            width: number;
            height: number;
            data: Uint8ClampedArray;
        };
        expect(image.width).toBe(600);
        expect(image.height).toBe(800);
        expect(image.data[0]).toBe(255);
    });

    test('paints a one-pixel size difference through a scaled draw', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const { canvas, canvasContext, putImageData, drawImage } = canvasAndContext(598, 800);
        const task = page.render({ canvas, canvasContext });
        await flush();
        const message = worker.last('render');
        if (!message || message.type !== 'render') throw new Error('Missing render request');
        finishRender(worker, message, 600, 800);
        await task.promise;
        expect(putImageData).not.toHaveBeenCalled();
        expect(drawImage).toHaveBeenCalledTimes(1);
    });

    test('newest visible page goes first and same-priority pages run newest first', async () => {
        const pageSizes = Array.from({ length: 4 }, () => ({
            width: 600,
            height: 800,
            dpi: 150,
            rotation: 0,
        }));
        const { document, worker } = await openBook(new FakeWorker(), pageSizes);
        const pages = await Promise.all([1, 2, 3, 4].map((number) => document.getPage(number)));
        const render = (pageIndex: number, visible: boolean) =>
            pages[pageIndex - 1]!.render(canvasAndContext(100, 200, visible));
        const first = render(1, false);
        const visibleSecond = render(2, true);
        const third = render(3, false);
        const fourth = render(4, false);
        await flush();
        const messages = worker.requests('render');
        expect(messages[0]?.message).toMatchObject({ page: 1 });
        finishRender(worker, messages[0]!.message);
        await visibleSecond.promise;
        await flush();
        expect(
            worker
                .requests('render')
                .map(({ message }) => (message.type === 'render' ? message.page : -1)),
        ).toEqual([1, 3]);
        finishRender(worker, worker.last('render')!);
        await fourth.promise;
        await flush();
        expect(
            worker
                .requests('render')
                .map(({ message }) => (message.type === 'render' ? message.page : -1)),
        ).toEqual([1, 3, 2]);
        finishRender(worker, worker.last('render')!);
        await third.promise;
        await flush();
        expect(
            worker
                .requests('render')
                .map(({ message }) => (message.type === 'render' ? message.page : -1)),
        ).toEqual([1, 3, 2, 0]);
        finishRender(worker, worker.last('render')!);
        await first.promise;
    });

    test('a drawing cancelled before it starts never reaches the worker', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page1 = await document.getPage(1);
        const page2 = await document.getPage(1);
        const one = canvasAndContext();
        const two = canvasAndContext();
        const first = page1.render({ canvas: one.canvas, canvasContext: one.canvasContext });
        const second = page2.render({ canvas: two.canvas, canvasContext: two.canvasContext });
        second.cancel();
        await expect(second.promise).rejects.toMatchObject({
            name: 'RenderingCancelledException',
        });
        await flush();
        expect(worker.requests('render')).toHaveLength(1);
        finishRender(worker, worker.last('render')!);
        await first.promise;
    });

    test('cancelling an active drawing tells the worker and lets the next drawing run', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const one = canvasAndContext();
        const two = canvasAndContext();
        const first = page.render({ canvas: one.canvas, canvasContext: one.canvasContext });
        await flush();
        expect(worker.requests('render')).toHaveLength(1);
        const second = page.render({ canvas: two.canvas, canvasContext: two.canvasContext });
        expect(worker.requests('render')).toHaveLength(1);
        first.cancel();
        await expect(first.promise).rejects.toMatchObject({
            name: 'RenderingCancelledException',
        });
        expect(worker.last('cancel')).toMatchObject({ type: 'cancel' });
        await flush();
        expect(worker.requests('render')).toHaveLength(2);
        const cancelled = worker.requests('render')[0]!.message;
        if (cancelled.type !== 'render') throw new Error('Missing cancelled render');
        worker.emitMessage({
            type: 'render',
            id: cancelled.id,
            ok: true,
            width: 100,
            height: 200,
            pixels: new Uint8Array(100 * 200 * 4).buffer as ArrayBuffer,
        });
        expect(one.putImageData).not.toHaveBeenCalled();
        const next = worker.last('render');
        if (!next || next.type !== 'render') throw new Error('Missing second render');
        worker.emitMessage({
            type: 'render',
            id: next.id,
            ok: true,
            width: 100,
            height: 200,
            pixels: new Uint8Array(100 * 200 * 4).buffer as ArrayBuffer,
        });
        await second.promise;
        expect(two.putImageData).toHaveBeenCalledTimes(1);
    });

    test('a render error rejects that drawing without killing the document', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const one = canvasAndContext();
        const failed = page.render({ canvas: one.canvas, canvasContext: one.canvasContext });
        await flush();
        const message = worker.last('render');
        if (!message || message.type !== 'render') throw new Error('Missing render request');
        worker.emitMessage({ type: 'render', id: message.id, ok: false, error: 'unreachable' });
        await expect(failed.promise).rejects.toThrow('unreachable');
        const two = canvasAndContext();
        const next = page.render({ canvas: two.canvas, canvasContext: two.canvasContext });
        await flush();
        const second = worker.last('render');
        if (!second || second.type !== 'render') throw new Error('Missing second render');
        expect(second.id).not.toBe(message.id);
        finishRender(worker, second);
        await next.promise;
    });
});
