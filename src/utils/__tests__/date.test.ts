import { afterEach, beforeEach, describe, expect, test } from '@jest/globals';
import { formatDate, formatShortDate } from '../date';

const previousSettings = window.freeLibrarySettings;

beforeEach(() => {
    window.freeLibrarySettings = { ...previousSettings, locale: 'en-US' };
});
afterEach(() => {
    window.freeLibrarySettings = previousSettings;
});

describe('display-date precision', () => {
    test.each(['1983', '2026', 'Spring 1983', 'May 1983', 'circa 1983', 'not a date'])(
        'retains the precision of %s',
        (value) => expect(formatDate(value)).toBe(value),
    );

    test('formats a month without adding a day', () => {
        expect(formatDate('1983-05')).toBe('May 1983');
    });

    test('formats an ISO civil day independently of the browser timezone', () => {
        expect(formatDate('2026-05-12')).toBe('May 12, 2026');
    });

    test.each([
        '2026-02-30',
        '2026-13-12',
        '1983-13',
        '0000-01',
        '0000-01-01',
        '2026-05-12T24:00:00Z',
        '',
        null,
        undefined,
    ])('retains invalid labels or empty input (%s)', (value) =>
        expect(formatDate(value)).toBe(value ?? ''),
    );

    test('formats a valid leap day', () => {
        expect(formatDate('2024-02-29')).toBe('February 29, 2024');
    });

    test('retains local-time presentation for an explicitly zoned instant', () => {
        const value = '2026-05-12T01:00:00Z';
        const expected = new Intl.DateTimeFormat('en-US', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        }).format(new Date(value));
        expect(formatDate(value)).toBe(expected);
    });

    test('falls back to the base language when Intl rejects the locale tag', () => {
        const civilDate = new Date('2026-05-12T00:00:00Z');
        const expected = new Intl.DateTimeFormat('pt', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            timeZone: 'UTC',
        }).format(civilDate);
        expect(formatDate('2026-05-12', 'pt-PT-ao90')).toBe(expected);

        const instant = '2026-05-12T01:00:00Z';
        const expectedInstant = new Intl.DateTimeFormat('pt', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        }).format(new Date(instant));
        expect(formatDate(instant, 'pt-PT-ao90')).toBe(expectedInstant);
    });

    test('falls back to English when Intl rejects both the locale and its base language', () => {
        const civilDate = new Date('2026-05-12T00:00:00Z');
        const expected = new Intl.DateTimeFormat('en', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            timeZone: 'UTC',
        }).format(civilDate);
        expect(formatDate('2026-05-12', 'not-a-valid-tag!!')).toBe(expected);

        const instant = '2026-05-12T01:00:00Z';
        const expectedInstant = new Intl.DateTimeFormat('en', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        }).format(new Date(instant));
        expect(formatDate(instant, 'not-a-valid-tag!!')).toBe(expectedInstant);
    });

    test('does not throw when the settings locale is rejected by Intl', () => {
        window.freeLibrarySettings = { ...previousSettings, locale: 'pt-PT-ao90' };
        expect(() => formatDate('2026-05-12')).not.toThrow();
    });
});

describe('short saved-reading dates', () => {
    test('formats a saved date in the Library locale', () => {
        expect(formatShortDate('2026-10-16 10:00:00')).toBe('Oct 16');
    });

    test.each(['', null, undefined, '0000-00-00 00:00:00', 'not a date'])(
        'stays empty for unusable input (%s)',
        (value) => expect(formatShortDate(value)).toBe(''),
    );

    test('follows the page locale rather than the browser default', () => {
        window.freeLibrarySettings = { ...previousSettings, locale: 'pl-PL' };
        const expected = new Intl.DateTimeFormat('pl-PL', {
            month: 'short',
            day: 'numeric',
        }).format(new Date('2026-10-16T10:00:00'));
        expect(formatShortDate('2026-10-16 10:00:00')).toBe(expected);
    });
});
