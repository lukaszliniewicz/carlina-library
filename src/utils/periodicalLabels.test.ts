import { describe, expect, it } from '@jest/globals';
import {
    compareNaturalText,
    normalizeSortText,
    parseIssueDesignation,
    parsePublicationYear,
} from './periodicalLabels';

describe('periodical label normalization', () => {
    it.each([
        ['  Fullwidth ＡＢＣ　１２  ', 'fullwidth abc 12'],
        ['١٢ / ۳۴ – ۵۶', '12 / 34 - 56'],
        ['A\u2010B\u2011C\u2012D\u2013E\u2014F\u2015G\u2212H', 'a-b-c-d-e-f-g-h'],
        [null, ''],
        [{ value: 'ignored' }, ''],
        [Number.NaN, ''],
        [Number.POSITIVE_INFINITY, ''],
        [1924, '1924'],
    ])('normalizes %j to %j', (value, expected) => {
        expect(normalizeSortText(value)).toBe(expected);
    });

    it('bounds oversized inputs without expensive normalization', () => {
        expect(normalizeSortText('x'.repeat(4097))).toBe('');
        expect(parsePublicationYear('x'.repeat(4097))).toBeNull();
        expect(parseIssueDesignation('x'.repeat(4097))).toEqual({
            year: null,
            sequence: null,
            label: '',
        });
    });
});

describe('periodical natural comparison', () => {
    it.each([
        ['2', '10'],
        ['2a', '2b'],
        ['1.2', '1.10'],
        ['999999999999999999999999999999999999', '1000000000000000000000000000000000000'],
    ])('orders %s before %s', (a, b) => {
        expect(compareNaturalText(a, b)).toBeLessThan(0);
        expect(compareNaturalText(b, a)).toBeGreaterThan(0);
    });

    it('treats leading zeroes as equivalent numeric text', () => {
        expect(compareNaturalText('0002', '2')).toBe(0);
    });

    it('retains trailing tokens and is antisymmetric/transitive for representative labels', () => {
        const values = ['1', '1a', '1b', '1.2', '1.10', '2', '02', '10', 'x', 'x2', 'x10'];
        for (const a of values) {
            expect(compareNaturalText(a, a)).toBe(0);
            for (const b of values) {
                const ab = Math.sign(compareNaturalText(a, b));
                const ba = Math.sign(compareNaturalText(b, a));
                expect(ab).toBe(ba === 0 ? 0 : -ba);
                for (const c of values) {
                    const ordered = compareNaturalText(a, b) <= 0 && compareNaturalText(b, c) <= 0;
                    // For every triple, a <= b and b <= c implies a <= c.
                    expect(!ordered || compareNaturalText(a, c) <= 0).toBe(true);
                }
            }
        }
        expect(compareNaturalText('1', '1a')).toBeLessThan(0);
    });
});

describe('periodical publication years', () => {
    it.each([
        ['1924', 1924],
        ['[1924]', 1924],
        ['ca. 1924', 1924],
        ['May 1924', 1924],
        ['1889-05', 1889],
        ['1924-05-01', 1924],
        ['01/05/1924', 1924],
        ['1924-1925', 1924],
        ['1924–1925', 1924],
        ['1924/25', 1924],
        ['1924-25', 1924],
        ['Winter 1924–1925', 1924],
        ['12/31/1924', 1924],
        ['31.12.1924', 1924],
        ['1924/12/31', 1924],
    ])('parses %s as %s', (value, expected) => {
        expect(parsePublicationYear(value)).toBe(expected);
    });

    it.each([
        ['1924 and 1930'],
        ['3024'],
        ['1924-13-40'],
        ['31/02/1924'],
        ['1924-02-30'],
        ['May 24'],
        [null],
        [{}],
    ])('rejects ambiguous or malformed publication year %j', (value) => {
        expect(parsePublicationYear(value)).toBeNull();
    });
});

describe('periodical issue designations', () => {
    it.each([
        ['No. 2', { year: null, sequence: '2', label: 'no. 2' }],
        ['issues 02a', { year: null, sequence: '02a', label: 'issues 02a' }],
        ['[Volume IV]', { year: null, sequence: '4', label: '[volume iv]' }],
        ['IV-V', { year: null, sequence: '4/5', label: 'iv-v' }],
        ['No. 1 & 2', { year: null, sequence: '1/2', label: 'no. 1 & 2' }],
        ['No. 1 + 2', { year: null, sequence: '1/2', label: 'no. 1 + 2' }],
        ['2024/13', { year: 2024, sequence: '13', label: '2024/13' }],
        ['2/3/2024', { year: 2024, sequence: '2/3', label: '2/3/2024' }],
        ['2024/2–3', { year: 2024, sequence: '2/3', label: '2024/2-3' }],
        ['13/2024', { year: 2024, sequence: '13', label: '13/2024' }],
        ['2024-13', { year: 2024, sequence: '13', label: '2024-13' }],
        ['No. 2 (2024)', { year: 2024, sequence: '2', label: 'no. 2 (2024)' }],
        ['2024-2025', { year: null, sequence: '2024/2025', label: '2024-2025' }],
        ['Special issue (2024)', { year: 2024, sequence: null, label: 'special issue (2024)' }],
        ['Special issue', { year: null, sequence: null, label: 'special issue' }],
        ['IC', { year: null, sequence: null, label: 'ic' }],
        ['2024', { year: null, sequence: '2024', label: '2024' }],
    ])('parses %s', (value, expected) => {
        expect(parseIssueDesignation(value)).toEqual(expected);
    });

    it('does not mutate the displayed input', () => {
        const value = 'No. IV (2024)';
        expect(parseIssueDesignation(value)).toEqual({
            year: 2024,
            sequence: '4',
            label: 'no. iv (2024)',
        });
        expect(value).toBe('No. IV (2024)');
    });
});
