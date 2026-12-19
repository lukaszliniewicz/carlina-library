import { describe, expect, test } from '@jest/globals';
import { resolveEpubLayout } from '../epubLayout';
import type { EpubColumnMode, EpubReadingWidth } from '../epubLayout';

// Caps are a measure in em of the current text size, plus the padding (and
// gap, for spreads) the appearance applies. At 1.5rem margins the padding is
// 24px a side and the gap 48px.
describe('EPUB layout preferences', () => {
    test.each([
        [390, 1, 390],
        [999, 1, 592],
        [1000, 2, 1000],
        [1440, 2, 1184],
        [2560, 2, 1184],
    ])('automatic layout at %i available pixels (defaults)', (available, columns, width) => {
        expect(resolveEpubLayout({ pageMode: 'auto' }, available)).toEqual({ columns, width });
    });

    test.each([
        [80, 'single', 483.2],
        [80, 'spread', 966],
        [100, 'single', 592],
        [100, 'spread', 1184],
        [180, 'single', 1027.2],
        [180, 'spread', 2054],
    ] as const)(
        'Normal cap at %i%% text in %s layout follows the font size',
        (fontSize, pageMode, width) => {
            const resolved = resolveEpubLayout(
                { pageMode: pageMode as EpubColumnMode, fontSize, pageMargin: 1.5 },
                2560,
            );
            expect(resolved.columns).toBe(pageMode === 'spread' ? 2 : 1);
            expect(resolved.width).toBeCloseTo(width, 2);
        },
    );

    test('available width wins below the cap, at small and large text alike', () => {
        expect(
            resolveEpubLayout({ pageMode: 'single', fontSize: 80, pageMargin: 1.5 }, 390).width,
        ).toBe(390);
        expect(
            resolveEpubLayout({ pageMode: 'spread', fontSize: 180, pageMargin: 1.5 }, 1200).width,
        ).toBe(1200);
    });

    test('a portrait tablet gets a centred column under the cap, a phone the full width', () => {
        // Compact screens use 1rem Normal margins: 16px padding a side.
        expect(resolveEpubLayout({ pageMode: 'auto', fontSize: 100, pageMargin: 1 }, 768)).toEqual({
            columns: 1,
            width: 576,
        });
        expect(resolveEpubLayout({ pageMode: 'auto', fontSize: 100, pageMargin: 1 }, 375)).toEqual({
            columns: 1,
            width: 375,
        });
    });

    test('the cap follows the margin step as well as the text size', () => {
        for (const [pageMargin, width] of [
            [0.75, 568],
            [1.5, 592],
            [2.5, 624],
        ] as const) {
            expect(
                resolveEpubLayout({ pageMode: 'single', fontSize: 100, pageMargin }, 2560).width,
            ).toBe(width);
        }
    });

    test('keeps manual columns independent of the chosen reading width', () => {
        for (const readingWidth of ['comfortable', 'wide', 'full'] as const) {
            expect(resolveEpubLayout({ pageMode: 'single', readingWidth }, 1920).columns).toBe(1);
            expect(resolveEpubLayout({ pageMode: 'spread', readingWidth }, 1920).columns).toBe(2);
        }
    });

    test('manual two-column preference has a safe narrow-window fallback', () => {
        expect(resolveEpubLayout({ pageMode: 'spread' }, 390).columns).toBe(1);
        expect(resolveEpubLayout({ pageMode: 'spread' }, 640).columns).toBe(2);
    });

    test('Wide is a 44em measure and Full is the available width', () => {
        const base = { fontSize: 100, pageMargin: 1.5 };
        expect(
            resolveEpubLayout(
                { pageMode: 'single', readingWidth: 'wide' as EpubReadingWidth, ...base },
                2560,
            ).width,
        ).toBe(752);
        expect(
            resolveEpubLayout(
                { pageMode: 'spread', readingWidth: 'wide' as EpubReadingWidth, ...base },
                2560,
            ).width,
        ).toBe(1504);
        expect(
            resolveEpubLayout(
                { pageMode: 'spread', readingWidth: 'full' as EpubReadingWidth, ...base },
                2560,
            ).width,
        ).toBe(2560);
        expect(
            resolveEpubLayout(
                { pageMode: 'single', readingWidth: 'full' as EpubReadingWidth, ...base },
                2560,
            ).width,
        ).toBe(2560);
    });

    test('rounds spread widths to whole page strides and bounds invalid sizes', () => {
        expect(resolveEpubLayout({ pageMode: 'spread', readingWidth: 'full' }, 1441.5).width).toBe(
            1440,
        );
        expect(resolveEpubLayout({ pageMode: 'auto' }, NaN)).toEqual({ columns: 1, width: 1 });
        expect(resolveEpubLayout({ pageMode: 'auto' }, -100)).toEqual({ columns: 1, width: 1 });
        expect(
            resolveEpubLayout({ pageMode: 'single', fontSize: NaN, pageMargin: 1.5 }, 2560).width,
        ).toBe(592);
        expect(
            resolveEpubLayout({ pageMode: 'single', fontSize: 100, pageMargin: NaN }, 2560).width,
        ).toBe(592);
    });
});
