import { describe, expect, test } from '@jest/globals';
import {
    canFitPdfSpread,
    DEFAULT_PDF_PAGE_ASPECT_RATIO,
    DEFAULT_PDF_PAGE_SIZE,
    getDefaultPdfFitMode,
    resolvePdfFitMode,
    getPdfPageAspectRatio,
    getPdfPageRenderWidth,
    getPdfPageSize,
    getPdfSpreadRenderWidths,
    getPdfSpreadScale,
} from '../readerSizing';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing readerSizing fixture value.');
    return value;
}

describe('PDF default fit', () => {
    test.each<[string, number, 'page' | 'width']>([
        ['desktop', 1080, 'page'],
        ['tablet landscape', 1140, 'page'],
        ['tablet portrait', 780, 'page'],
        ['tablet portrait beside the sidebar', 480, 'width'],
        ['phone portrait', 374, 'width'],
        ['phone landscape', 800, 'page'],
        ['narrow landscape under 768', 767, 'width'],
    ])('%s (%p wide) opens at Fit %s', (_name, width, expected) => {
        expect(getDefaultPdfFitMode(width)).toBe(expected);
        expect(resolvePdfFitMode(null, width)).toBe(expected);
    });

    test("a reader's own choice wins at every size", () => {
        expect(resolvePdfFitMode('height', 374)).toBe('height');
        expect(resolvePdfFitMode('width', 1080)).toBe('width');
        expect(resolvePdfFitMode('page', 374)).toBe('page');
    });
});

describe('PDF spread availability', () => {
    const book = { width: 612, height: 850 };

    test('two book pages fit side by side on a desktop but not on a phone or portrait tablet', () => {
        expect(canFitPdfSpread({ sizes: [book, book], fitWidth: 1080, fitHeight: 740 })).toBe(true);
        expect(canFitPdfSpread({ sizes: [book, book], fitWidth: 374, fitHeight: 700 })).toBe(false);
        expect(canFitPdfSpread({ sizes: [book, book], fitWidth: 780, fitHeight: 1060 })).toBe(
            false,
        );
    });

    test('a spread may shrink at most 15 percent below its full height', () => {
        // At full height the pair needs 1224 px plus the 16 px gap.
        const fits = (fitWidth: number) =>
            canFitPdfSpread({ sizes: [book, book], fitWidth, fitHeight: 850 });
        expect(fits(1240)).toBe(true);
        expect(fits(Math.ceil(1224 * 0.85) + 16)).toBe(true);
        expect(fits(Math.floor(1224 * 0.85) + 15)).toBe(false);
    });

    test('Fit height allows a spread even when the pair overflows the width', () => {
        expect(
            canFitPdfSpread({
                sizes: [book, book],
                fitWidth: 374,
                fitHeight: 700,
                fitMode: 'height',
            }),
        ).toBe(true);
        expect(
            canFitPdfSpread({
                sizes: [book, book],
                fitWidth: 374,
                fitHeight: 700,
                fitMode: 'page',
            }),
        ).toBe(false);
    });

    test('a lone page stands in for its pair and pages load lazily', () => {
        expect(canFitPdfSpread({ sizes: [book], fitWidth: 1080, fitHeight: 740 })).toBe(true);
        expect(canFitPdfSpread({ sizes: [book], fitWidth: 374, fitHeight: 700 })).toBe(false);
        expect(
            canFitPdfSpread({ sizes: [DEFAULT_PDF_PAGE_SIZE], fitWidth: 1080, fitHeight: 740 }),
        ).toBe(true);
    });

    test('mixed pairs are judged by their own sizes', () => {
        const tall = { width: 500, height: 1000 };
        const short = { width: 560, height: 760 };
        const landscape = { width: 792, height: 612 };
        expect(canFitPdfSpread({ sizes: [tall, short], fitWidth: 1240, fitHeight: 650 })).toBe(
            true,
        );
        expect(
            canFitPdfSpread({ sizes: [landscape, landscape], fitWidth: 1080, fitHeight: 740 }),
        ).toBe(false);
    });
});

describe('PDF reader sizing', () => {
    test('fits a portrait spread inside both viewport axes', () => {
        const aspectRatio = 376 / 576;
        const width = getPdfPageRenderWidth({
            aspectRatio,
            fitHeight: 576,
            fitWidth: 921,
            fitMode: 'page',
            pageMode: 'spread',
            zoom: 1,
        });

        expect(width).toBe(376);
        expect(width / aspectRatio).toBeLessThanOrEqual(576);
        expect(width * 2 + 16).toBeLessThanOrEqual(921);
    });

    test('fits landscape spread pages by width without exceeding the viewport', () => {
        const aspectRatio = 1.5;
        const width = getPdfPageRenderWidth({
            aspectRatio,
            fitHeight: 576,
            fitWidth: 921,
            fitMode: 'page',
            pageMode: 'spread',
            zoom: 1,
        });

        expect(width).toBe(452);
        expect(width / aspectRatio).toBeLessThanOrEqual(576);
        expect(width * 2 + 16).toBeLessThanOrEqual(921);
    });

    test('fit width deliberately allows a tall page to scroll vertically', () => {
        const aspectRatio = 0.65;
        const width = getPdfPageRenderWidth({
            aspectRatio,
            fitHeight: 576,
            fitWidth: 921,
            fitMode: 'width',
            pageMode: 'spread',
            zoom: 1,
        });

        expect(width).toBe(452);
        expect(width / aspectRatio).toBeGreaterThan(576);
    });

    test('height fit fills the available height and may scroll horizontally', () => {
        const aspectRatio = 2;
        const width = getPdfPageRenderWidth({
            aspectRatio,
            fitHeight: 576,
            fitWidth: 300,
            fitMode: 'height',
            pageMode: 'single',
            zoom: 1,
        });

        expect(width).toBe(1152);
        expect(width / aspectRatio).toBeCloseTo(576, 5);
    });

    test('spread height fit shares one scale so the tallest page fills the height', () => {
        const sizes = [
            { width: 600, height: 800 },
            { width: 600, height: 400 },
        ];
        const scale = getPdfSpreadScale({
            sizes,
            fitHeight: 800,
            fitWidth: 5000,
            fitMode: 'height',
            pageMode: 'spread',
        });
        const widths = getPdfSpreadRenderWidths({
            sizes,
            fitHeight: 800,
            fitWidth: 5000,
            fitMode: 'height',
            pageMode: 'spread',
            zoom: 1,
        });

        expect(scale).toBeCloseTo(1, 5);
        expect(widths).toEqual([600, 600]);
        expect(required(widths[0]) / required(sizes[0]).height).toBeCloseTo(0.75, 5);
        expect(required(widths[1]) / required(sizes[1]).height).toBeCloseTo(1.5, 5);
    });

    test('same-ratio pages with different physical sizes retain proportions', () => {
        const sizes = [
            { width: 600, height: 800 },
            { width: 300, height: 400 },
        ];
        const widths = getPdfSpreadRenderWidths({
            sizes,
            fitHeight: 800,
            fitWidth: 5000,
            fitMode: 'height',
            pageMode: 'spread',
            zoom: 1,
        });

        expect(widths).toEqual([600, 300]);
    });

    test('spread page fit contains the combined width excluding the gap', () => {
        const sizes = [
            { width: 600, height: 800 },
            { width: 600, height: 800 },
        ];
        const widths = getPdfSpreadRenderWidths({
            sizes,
            fitHeight: 800,
            fitWidth: 1000,
            fitMode: 'page',
            pageMode: 'spread',
            zoom: 1,
        });
        const expected = Math.floor(600 * ((1000 - 16) / 1200));

        expect(widths).toEqual([expected, expected]);
        expect(required(widths[0]) * 2 + 16).toBeLessThanOrEqual(1000);
        expect(
            required(widths[0]) / (required(sizes[0]).width / required(sizes[0]).height),
        ).toBeLessThanOrEqual(800);
    });

    test('continuous rows fit independently so a later tall page also fits height', () => {
        const fitHeight = 800;
        const fitWidth = 5000;
        const first = { width: 600, height: 800 };
        const taller = { width: 600, height: 1200 };
        const widthFor = (size: { width: number; height: number }) =>
            required(
                getPdfSpreadRenderWidths({
                    sizes: [size],
                    fitHeight,
                    fitWidth,
                    fitMode: 'height',
                    pageMode: 'single',
                    zoom: 1,
                })[0],
            );

        const firstWidth = widthFor(first);
        const tallerWidth = widthFor(taller);

        // Each row fills the viewport height on its own.
        expect(firstWidth / (first.width / first.height)).toBeCloseTo(fitHeight, 5);
        expect(tallerWidth / (taller.width / taller.height)).toBeCloseTo(fitHeight, 5);
        // Sizing the tall row never changes the first row: no global rescale.
        expect(widthFor(first)).toBe(firstWidth);
    });

    test('uses PDF.js geometry and a bounded initial fallback ratio', () => {
        expect(
            getPdfPageAspectRatio({
                getViewport: () => ({ width: 792, height: 612 }),
            }),
        ).toBeCloseTo(792 / 612);
        expect(
            getPdfPageAspectRatio({
                getViewport: () => {
                    throw new Error('geometry unavailable');
                },
            }),
        ).toBe(DEFAULT_PDF_PAGE_ASPECT_RATIO);
        expect(getPdfPageAspectRatio()).toBe(DEFAULT_PDF_PAGE_ASPECT_RATIO);
        expect(
            getPdfPageSize({
                getViewport: () => ({ width: 600, height: 800 }),
            }),
        ).toEqual({ width: 600, height: 800 });
    });
});
