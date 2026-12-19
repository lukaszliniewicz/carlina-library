import { afterEach, expect, test } from '@jest/globals';
import {
    LINE_SPACING_STEPS,
    READER_COMPACT_QUERY,
    PDF_BACKDROPS,
    isCompactReaderScreen,
    marginSteps,
    nearestStep,
    pdfBackdropColour,
} from '../readerDisplaySteps';

const originalMatchMedia = window.matchMedia;
afterEach(() => {
    window.matchMedia = originalMatchMedia;
});

test('step tables hold the agreed values', () => {
    expect(LINE_SPACING_STEPS).toEqual({ tight: 1.4, normal: 1.65, loose: 1.9 });
    expect(marginSteps(false)).toEqual({ narrow: 0.75, normal: 1.5, wide: 2.5 });
    expect(marginSteps(true)).toEqual({ narrow: 0.5, normal: 1, wide: 1.75 });
});

test('nearestStep returns exact matches, nearest values and clamps out of range', () => {
    expect(nearestStep(LINE_SPACING_STEPS, 1.4)).toBe('tight');
    expect(nearestStep(LINE_SPACING_STEPS, 1.65)).toBe('normal');
    expect(nearestStep(LINE_SPACING_STEPS, 1.9)).toBe('loose');
    expect(nearestStep(LINE_SPACING_STEPS, 1.5)).toBe('tight');
    expect(nearestStep(LINE_SPACING_STEPS, 1.8)).toBe('loose');
    expect(nearestStep(LINE_SPACING_STEPS, 0)).toBe('tight');
    expect(nearestStep(LINE_SPACING_STEPS, 99)).toBe('loose');
    expect(nearestStep(marginSteps(true), 0.1)).toBe('narrow');
    expect(nearestStep(marginSteps(false), 10)).toBe('wide');
});

test('nearestStep sends ties to the smaller value', () => {
    expect(nearestStep({ a: 1, b: 2 }, 1.5)).toBe('a');
    expect(nearestStep({ b: 2, a: 1 }, 1.5)).toBe('a');
    expect(nearestStep(marginSteps(false), 1.125)).toBe('narrow');
});

test('nearestStep falls back to normal, or the first key, for non-finite values', () => {
    expect(nearestStep(LINE_SPACING_STEPS, NaN)).toBe('normal');
    expect(nearestStep(LINE_SPACING_STEPS, Infinity)).toBe('normal');
    expect(nearestStep({ x: 1, y: 2 }, NaN)).toBe('x');
});

test('pdfBackdropColour covers every backdrop in both modes', () => {
    expect(PDF_BACKDROPS).toEqual(['auto', 'grey', 'warm', 'dark']);
    expect(pdfBackdropColour('auto', 'light')).toBe('#e5e7eb');
    expect(pdfBackdropColour('auto', 'dark')).toBe('#0d141c');
    expect(pdfBackdropColour('grey', 'light')).toBe('#e5e7eb');
    expect(pdfBackdropColour('grey', 'dark')).toBe('#e5e7eb');
    expect(pdfBackdropColour('warm', 'light')).toBe('#a9875d');
    expect(pdfBackdropColour('warm', 'dark')).toBe('#a9875d');
    expect(pdfBackdropColour('dark', 'light')).toBe('#1f2937');
    expect(pdfBackdropColour('dark', 'dark')).toBe('#1f2937');
});

test('isCompactReaderScreen follows the phone media query and tolerates its absence', () => {
    const queries: string[] = [];
    const stub = (matches: boolean) =>
        ((query: string) => {
            queries.push(query);
            return { matches };
        }) as unknown as typeof window.matchMedia;
    window.matchMedia = stub(true);
    expect(isCompactReaderScreen()).toBe(true);
    window.matchMedia = stub(false);
    expect(isCompactReaderScreen()).toBe(false);
    expect(queries[0]).toBe(READER_COMPACT_QUERY);
    (window as { matchMedia?: unknown }).matchMedia = undefined;
    expect(isCompactReaderScreen()).toBe(false);
});
