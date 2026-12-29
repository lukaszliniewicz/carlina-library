import { describe, expect, test } from '@jest/globals';
import type { TextItem, TextMarkedContent } from 'pdfjs-dist/types/src/display/api';
import { openBook, defaultSizes, FakeWorker } from '../__fixtures__/fakeWorker';

const row = (item: TextItem | TextMarkedContent): item is TextItem => 'str' in item;

describe('viewport', () => {
    test.each([0, 90, 180, 270])('builds the viewport at rotation %i', async (rotation) => {
        const { document } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const viewport = page.getViewport({ scale: 2, rotation });
        expect(viewport.rotation).toBe(rotation);
        expect(viewport.scale).toBe(2);
        expect(viewport.rawDims).toEqual({
            pageWidth: 288,
            pageHeight: 384,
            pageX: 0,
            pageY: 0,
        });
        const swapped = rotation === 90 || rotation === 270;
        expect(viewport.width).toBe(swapped ? 768 : 576);
        expect(viewport.height).toBe(swapped ? 576 : 768);
    });

    test('clones and converts viewport points', async () => {
        const { document } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const viewport = page.getViewport({ scale: 2, rotation: 90 });
        const cloned = viewport.clone({ dontFlip: true });
        expect(cloned.width).toBe(viewport.width);
        expect(cloned.height).toBe(viewport.height);
        const point = viewport.convertToViewportPoint(0, 384);
        const back = viewport.convertToPdfPoint(point[0], point[1]);
        expect(back[0]).toBeCloseTo(0, 5);
        expect(back[1]).toBeCloseTo(384, 5);
    });
});

describe('text items', () => {
    test('turns zones into one item per word with line endings, spaces and PDF geometry', async () => {
        const { document, worker } = await openBook(new FakeWorker(), [
            { width: 1275, height: 1650, dpi: 300, rotation: 0 },
        ]);
        const page = await document.getPage(1);
        const pending = page.getTextContent();
        const message = worker.last('text');
        expect(message).toMatchObject({ type: 'text', page: 0 });
        if (!message || message.type !== 'text') throw new Error('Missing text request');
        worker.emitMessage({
            type: 'response',
            id: message.id,
            ok: true,
            result: {
                dpi: 300,
                zones: [
                    { t: 'Alpha', x: 96, y: 1478, w: 121, h: 56 },
                    { t: 'beta', x: 243, y: 1478, w: 104, h: 56 },
                    { t: 'gamma delta', x: 96, y: 1392, w: 300, h: 56 },
                ],
            },
        });
        const content = await pending;
        expect(content.lang).toBeNull();
        expect(content.styles['djvu-sans']).toMatchObject({
            fontFamily: 'sans-serif',
            ascent: 0.8,
            vertical: false,
        });
        expect(content.items.map((item) => (row(item) ? item.str : ''))).toEqual([
            'Alpha ',
            'beta',
            'gamma ',
            'delta',
        ]);
        expect(content.items.map((item) => (row(item) ? item.hasEOL : null))).toEqual([
            false,
            true,
            false,
            true,
        ]);
        const first = content.items[0]!;
        if (!row(first)) throw new Error('Expected a text item');
        expect(first.dir).toBe('ltr');
        expect(first.fontName).toBe('djvu-sans');
        expect(first.transform[4]).toBeCloseTo(96 * 0.24, 5);
        expect(first.transform[5]).toBeCloseTo(1478 * 0.24 + 56 * 0.24 * 0.2, 5);
        expect(first.transform[3]).toBeCloseTo(56 * 0.24, 5);
        expect(first.width).toBeCloseTo(121 * 0.24, 5);
        expect(first.height).toBeCloseTo(56 * 0.24, 5);
        const second = content.items[1]!;
        if (!row(second)) throw new Error('Expected a text item');
        expect(second.transform[4]).toBeCloseTo(243 * 0.24, 5);
        const third = content.items[2]!;
        const fourth = content.items[3]!;
        if (!row(third) || !row(fourth)) throw new Error('Expected text items');
        expect(third.width + fourth.width).toBeCloseTo(300 * 0.24, 5);
        expect(third.transform[4]).toBeCloseTo(96 * 0.24, 5);
        expect(fourth.transform[4]).toBeCloseTo(96 * 0.24 + 300 * 0.24 * 0.5, 5);
        expect(third.transform[5]).toBeLessThan(first.transform[5]);
        await page.getTextContent();
        expect(worker.requests('text')).toHaveLength(1);
    });

    test('turns text on a page rotated 90 degrees clockwise', async () => {
        const { document, worker } = await openBook(new FakeWorker(), [
            { width: 800, height: 600, dpi: 150, rotation: 1 },
        ]);
        const page = await document.getPage(1);
        const pending = page.getTextContent();
        const message = worker.last('text');
        if (!message || message.type !== 'text') throw new Error('Missing text request');
        worker.emitMessage({
            type: 'response',
            id: message.id,
            ok: true,
            result: {
                dpi: 150,
                zones: [
                    { t: 'Rotated', x: 536, y: 405, w: 44, h: 135 },
                    { t: 'page', x: 536, y: 287, w: 44, h: 92 },
                    { t: 'Turned', x: 456, y: 418, w: 44, h: 122 },
                    { t: 'quarter', x: 456, y: 268, w: 44, h: 124 },
                ],
            },
        });
        const content = await pending;
        expect(content.items.map((item) => (row(item) ? item.str : ''))).toEqual([
            'Rotated ',
            'page',
            'Turned ',
            'quarter',
        ]);
        expect(content.items.map((item) => (row(item) ? item.hasEOL : null))).toEqual([
            false,
            true,
            false,
            true,
        ]);
        const first = content.items[0]!;
        if (!row(first)) throw new Error('Expected a text item');
        expect(first.transform[0]).toBeCloseTo(0, 5);
        expect(first.transform[1]).toBeCloseTo(-44 * 0.48, 5);
        expect(first.transform[2]).toBeCloseTo(44 * 0.48, 5);
        expect(first.transform[3]).toBeCloseTo(0, 5);
        expect(first.transform[4]).toBeCloseTo(536 * 0.48 + 0.2 * 44 * 0.48, 5);
        expect(first.transform[5]).toBeCloseTo((405 + 135) * 0.48, 5);
        expect(first.width).toBeCloseTo(135 * 0.48, 5);
        expect(first.height).toBeCloseTo(44 * 0.48, 5);
        const second = content.items[1]!;
        if (!row(second)) throw new Error('Expected a text item');
        expect(second.transform[4]).toBeCloseTo(first.transform[4], 5);
        expect(second.transform[5]).toBeCloseTo((287 + 92) * 0.48, 5);
    });

    test('turns text on a page rotated 270 degrees clockwise', async () => {
        const { document, worker } = await openBook(new FakeWorker(), [
            { width: 600, height: 800, dpi: 150, rotation: 3 },
        ]);
        const page = await document.getPage(1);
        const pending = page.getTextContent();
        const message = worker.last('text');
        if (!message || message.type !== 'text') throw new Error('Missing text request');
        worker.emitMessage({
            type: 'response',
            id: message.id,
            ok: true,
            result: {
                dpi: 150,
                zones: [
                    { t: 'First', x: 100, y: 100, w: 30, h: 80 },
                    { t: 'Second', x: 100, y: 200, w: 30, h: 90 },
                ],
            },
        });
        const content = await pending;
        expect(content.items.map((item) => (row(item) ? item.str : ''))).toEqual([
            'First ',
            'Second',
        ]);
        const first = content.items[0]!;
        if (!row(first)) throw new Error('Expected a text item');
        expect(first.transform[0]).toBeCloseTo(0, 5);
        expect(first.transform[1]).toBeCloseTo(30 * 0.48, 5);
        expect(first.transform[2]).toBeCloseTo(-30 * 0.48, 5);
        expect(first.transform[3]).toBeCloseTo(0, 5);
        expect(first.transform[4]).toBeCloseTo(100 * 0.48 + 0.8 * 30 * 0.48, 5);
        expect(first.transform[5]).toBeCloseTo(100 * 0.48, 5);
        expect(first.width).toBeCloseTo(80 * 0.48, 5);
        expect(first.height).toBeCloseTo(30 * 0.48, 5);
    });

    test('streams the text content as one chunk for pdf.js TextLayer', async () => {
        const { document, worker } = await openBook(new FakeWorker(), defaultSizes);
        const page = await document.getPage(1);
        const stream = page.streamTextContent({ includeMarkedContent: true });
        const reader = stream.getReader();
        const next = reader.read();
        const message = worker.last('text');
        if (!message || message.type !== 'text') throw new Error('Missing text request');
        worker.emitMessage({
            type: 'response',
            id: message.id,
            ok: true,
            result: { dpi: 150, zones: [{ t: 'Pelican', x: 10, y: 20, w: 40, h: 10 }] },
        });
        const chunk = await next;
        expect(chunk.done).toBe(false);
        expect(chunk.value?.items).toHaveLength(1);
        expect((await reader.read()).done).toBe(true);
    });

    test('turns a page with no text layer into an empty item list', async () => {
        const { document, worker } = await openBook(new FakeWorker());
        const page = await document.getPage(1);
        const pending = page.getTextContent();
        const message = worker.last('text');
        if (!message || message.type !== 'text') throw new Error('Missing text request');
        worker.emitMessage({
            type: 'response',
            id: message.id,
            ok: true,
            result: { dpi: 150, zones: [] },
        });
        expect((await pending).items).toEqual([]);
    });
});
