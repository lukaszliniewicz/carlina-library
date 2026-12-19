import { beforeEach, describe, expect, jest, test } from '@jest/globals';
import type { EpubAppearance } from '../epubAppearance';
import {
    readPdfBackdrop,
    readPdfFitChoice,
    readReaderHideControls,
    readReaderPreferences,
    savePdfBackdrop,
    savePdfFitChoice,
    saveReaderHideControls,
    saveReaderPreferences,
} from '../readerPreferences';
import { resolvePdfFitMode } from '../readerSizing';

const key = 'free-library-pdf-fit-v1';

beforeEach(() => localStorage.removeItem(key));

test('no stored PDF fit means the screen decides', () => {
    expect(readPdfFitChoice('paged')).toBeNull();
    expect(resolvePdfFitMode(readPdfFitChoice('paged'), 1080)).toBe('page');
    expect(resolvePdfFitMode(readPdfFitChoice('paged'), 374)).toBe('width');
});

test("a reader's stored fit is honoured per view and kept beside the other view", () => {
    savePdfFitChoice('paged', 'height');
    savePdfFitChoice('scroll', 'width');
    expect(readPdfFitChoice('paged')).toBe('height');
    expect(readPdfFitChoice('scroll')).toBe('width');
    expect(resolvePdfFitMode(readPdfFitChoice('paged'), 374)).toBe('height');
    savePdfFitChoice('paged', 'page');
    expect(JSON.parse(localStorage.getItem(key) || '{}')).toEqual({
        paged: 'page',
        scroll: 'width',
    });
});

test('unknown or damaged stored values count as no choice and are replaced on save', () => {
    localStorage.setItem(key, JSON.stringify({ paged: 'stretch', scroll: 3 }));
    expect(readPdfFitChoice('paged')).toBeNull();
    expect(readPdfFitChoice('scroll')).toBeNull();
    localStorage.setItem(key, '{not json');
    expect(readPdfFitChoice('paged')).toBeNull();
    savePdfFitChoice('scroll', 'page');
    expect(readPdfFitChoice('scroll')).toBe('page');
    expect(readPdfFitChoice('paged')).toBeNull();
});

const prefsKey = 'free-library-reading-preferences-v1';
const backdropKey = 'free-library-pdf-backdrop-v1';
const baseAppearance: EpubAppearance = {
    surfaceTone: 'neutral',
    customBackground: null,
    fontSize: 100,
    lineHeight: 1.65,
    pageMargin: 1.5,
    pageMode: 'auto',
};

describe('display steps in stored preferences', () => {
    beforeEach(() => localStorage.removeItem(prefsKey));

    test('a step name beats the number beside it', () => {
        localStorage.setItem(
            prefsKey,
            JSON.stringify({
                lineSpacing: 'loose',
                lineHeight: 1.4,
                margins: 'wide',
                pageMargin: 0.5,
            }),
        );
        expect(readReaderPreferences()).toMatchObject({ lineHeight: 1.9, margins: 'wide' });
    });

    test('numbers from older versions snap to a step', () => {
        localStorage.setItem(prefsKey, JSON.stringify({ lineHeight: 1.5, pageMargin: 0.6 }));
        expect(readReaderPreferences()).toMatchObject({ lineHeight: 1.4, margins: 'narrow' });
        localStorage.setItem(prefsKey, JSON.stringify({ pageMargin: 3 }));
        expect(readReaderPreferences()).toMatchObject({ margins: 'wide' });
    });

    test('the defaults older versions saved on every open read as Normal', () => {
        // 1.5 was the wide-screen default and 1 the phone default, saved whether chosen or not.
        localStorage.setItem(prefsKey, JSON.stringify({ pageMargin: 1.5 }));
        expect(readReaderPreferences().margins).toBe('normal');
        localStorage.setItem(prefsKey, JSON.stringify({ pageMargin: 1 }));
        expect(readReaderPreferences().margins).toBe('normal');
    });

    test('out-of-range numbers and unknown names are ignored', () => {
        localStorage.setItem(
            prefsKey,
            JSON.stringify({ lineHeight: 3, pageMargin: 9, lineSpacing: 'huge', margins: 'vast' }),
        );
        const result = readReaderPreferences();
        expect(result).not.toHaveProperty('lineHeight');
        expect(result).not.toHaveProperty('margins');
        expect(result).not.toHaveProperty('pageMargin');
    });

    test('other preferences pass through unchanged', () => {
        localStorage.setItem(
            prefsKey,
            JSON.stringify({ fontSize: 120, pageMode: 'single', surfaceTone: 'warm' }),
        );
        expect(readReaderPreferences()).toEqual({
            fontSize: 120,
            pageMode: 'single',
            surfaceTone: 'warm',
        });
    });

    test('saving writes names and keeps the numbers for older bundles', () => {
        saveReaderPreferences({ ...baseAppearance, lineHeight: 1.9, pageMargin: 1.75 }, true);
        expect(JSON.parse(localStorage.getItem(prefsKey) || '{}')).toMatchObject({
            lineSpacing: 'loose',
            lineHeight: 1.9,
            margins: 'wide',
            pageMargin: 1.75,
        });
        saveReaderPreferences({ ...baseAppearance, pageMargin: 1.75 }, false);
        expect(JSON.parse(localStorage.getItem(prefsKey) || '{}')).toMatchObject({
            lineSpacing: 'normal',
            margins: 'normal',
        });
    });
});

describe('PDF backdrop preference', () => {
    beforeEach(() => localStorage.removeItem(backdropKey));

    test('defaults to automatic and round-trips every choice', () => {
        expect(readPdfBackdrop()).toBe('auto');
        for (const backdrop of ['grey', 'warm', 'dark', 'auto'] as const) {
            savePdfBackdrop(backdrop);
            expect(localStorage.getItem(backdropKey)).toBe(backdrop);
            expect(readPdfBackdrop()).toBe(backdrop);
        }
    });

    test('an invalid stored value counts as automatic', () => {
        localStorage.setItem(backdropKey, 'purple');
        expect(readPdfBackdrop()).toBe('auto');
    });

    test('failing storage is swallowed both ways', () => {
        const get = jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new Error('denied');
        });
        const set = jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new Error('full');
        });
        expect(readPdfBackdrop()).toBe('auto');
        expect(() => savePdfBackdrop('warm')).not.toThrow();
        get.mockRestore();
        set.mockRestore();
    });
});

describe('hide controls', () => {
    const hideKey = 'free-library-reader-hide-controls-v1';
    beforeEach(() => localStorage.removeItem(hideKey));

    test('controls hide by default, and the choice to keep them is stored', () => {
        expect(readReaderHideControls()).toBe(true);
        saveReaderHideControls(false);
        expect(readReaderHideControls()).toBe(false);
        expect(localStorage.getItem(hideKey)).toBe('off');
    });

    test('hiding them again removes the key rather than storing a default', () => {
        saveReaderHideControls(false);
        saveReaderHideControls(true);
        expect(readReaderHideControls()).toBe(true);
        expect(localStorage.getItem(hideKey)).toBeNull();
    });

    test('unavailable storage leaves the default and never throws', () => {
        const get = jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
            throw new Error('blocked');
        });
        const set = jest.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
            throw new Error('blocked');
        });
        try {
            expect(readReaderHideControls()).toBe(true);
            expect(() => saveReaderHideControls(false)).not.toThrow();
        } finally {
            get.mockRestore();
            set.mockRestore();
        }
    });
});
