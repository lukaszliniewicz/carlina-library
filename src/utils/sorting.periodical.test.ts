import { describe, expect, test } from '@jest/globals';
import { resolveChildSortConfig, resolveChronologyFields, sortChildItems } from './sorting';

const ids = (items: any[], order: 'asc' | 'desc' = 'asc', fields = {}) =>
    sortChildItems(items, 'chronology', order, fields).map((item) => item.id);

describe('periodical chronology', () => {
    test('the date selector preserves canonical emptiness and ignores retired data aliases', () => {
        const items = [
            { id: 1, date_display: '2024', date: '1991', book_publication_date: '1991' },
            { id: 2, date_display: '2023', date: '2099', book_publication_date: '2099' },
            { id: 3, date_display: '', date: '1980', book_publication_date: '1980' },
            { id: 4, date_display: null, date: '1981', book_publication_date: '1981' },
            { id: 5, date: '1982', book_publication_date: '1982' },
        ];
        expect(ids(items)).toEqual([2, 1, 3, 4, 5]);
        expect(sortChildItems(items, 'date', 'desc').map((item) => item.id)).toEqual([
            1, 2, 5, 4, 3,
        ]);
    });
    test('semantic issue and volume selectors read canonical fields only', () => {
        const items = [
            { id: 1, part_detail_1: '2', part_detail_2: '2', volume: '90', issue: '90' },
            {
                id: 2,
                part_detail_1: '10',
                part_detail_2: '10',
                periodical_volume: '1',
                periodical_issue: '1',
            },
            { id: 3, part_detail_1: '', part_detail_2: '', volume: '1', issue: '1' },
            {
                id: 4,
                part_detail_1: null,
                part_detail_2: null,
                periodical_volume: '0',
                periodical_issue: '0',
            },
            { id: 5, volume: '0', issue: '0' },
        ];
        expect(sortChildItems(items, 'issue', 'asc').map((item) => item.id)).toEqual([
            3, 4, 5, 1, 2,
        ]);
        expect(sortChildItems(items, 'volume', 'asc').map((item) => item.id)).toEqual([
            3, 4, 5, 1, 2,
        ]);
        expect(ids(items)).toEqual([1, 2, 3, 4, 5]);
    });

    test('defaults archives to chronology and preserves explicit choices and LMS order', () => {
        expect(resolveChildSortConfig({}, 'grid')).toEqual({ field: 'chronology', order: 'desc' });
        expect(
            resolveChildSortConfig({ child_sort_field: 'id', child_sort_order: 'asc' }, 'grid'),
        ).toEqual({ field: 'id', order: 'asc' });
        expect(
            resolveChildSortConfig({ child_sort_field: 'chronology' }, 'accordion', true),
        ).toEqual({ field: 'menu_order', order: 'asc' });
    });
    test('year then issue beats import order, full-date precision and title', () => {
        const items = [
            { id: 50, title: 'Z', date_display: '2024-02-03', part_detail_2: 'No. 2' },
            { id: 10, title: 'A', date_display: '2024', part_detail_2: '10' },
            { id: 80, date_display: 'Spring 2023', part_detail_2: 'III' },
            { id: 2, date_display: '2025', part_detail_2: '1' },
        ];
        expect(ids(items)).toEqual([80, 50, 10, 2]);
        expect(ids(items, 'desc')).toEqual([2, 10, 50, 80]);
        expect(items.map((item) => item.id)).toEqual([50, 10, 80, 2]);
    });
    test('accepts catalogue-observed year, year-month, full-date and unnumbered annual formats', () => {
        // Date/number formats from a read-only 2026-09-19 catalogue sample.
        // No production IDs, titles, ownership or access data are retained.
        const items = [
            { id: 1, date_display: '1986', part_detail_2: '2' },
            { id: 2, date_display: '1986', part_detail_2: '1' },
            { id: 3, date_display: '2000-12-01', part_detail_2: '2' },
            { id: 4, date_display: '1889-05', part_detail_2: '5' },
            { id: 5, date_display: '1888-01', part_detail_2: '1' },
            { id: 6, date_display: '1870', part_detail_2: '' },
            { id: 7, date_display: '1871', part_detail_2: '' },
        ];
        expect(ids(items, 'desc')).toEqual([3, 1, 2, 4, 5, 7, 6]);
    });
    test('combined year and issue labels never become months or float prefixes', () => {
        const items = [
            { id: 1, part_detail_2: '2024/14' },
            { id: 2, part_detail_2: '2024/13' },
            { id: 3, part_detail_2: '2023/12' },
            { id: 4, part_detail_2: '2 (2024)' },
        ];
        expect(ids(items)).toEqual([3, 4, 2, 1]);
    });
    test('combined issues, suffixes and Roman numerals retain significant components', () => {
        const values = ['10', 'II', '2b', '2a', '2/4', '2/3', 'III-IV', '1'];
        const items = values.map((issue, id) => ({
            id,
            date_display: '1924',
            part_detail_2: issue,
        }));
        expect(ids(items)).toEqual([7, 1, 5, 4, 3, 2, 6, 0]);
    });
    test('separator typography never outranks range endpoints', () => {
        const items = [
            { id: 1, date_display: '2024', part_detail_2: '2-10' },
            { id: 2, date_display: '2024', part_detail_2: '2/3' },
        ];
        expect(ids(items)).toEqual([2, 1]);
    });
    test('conflicting years never silently select one of two dates', () => {
        expect(
            ids([
                { id: 1, date_display: '2024', part_detail_2: '2025/2' },
                { id: 2, date_display: '2023', part_detail_2: '3' },
            ]),
        ).toEqual([2, 1]);
        expect(
            ids(
                [
                    { id: 1, date_display: '2024 and 2025', part_detail_2: '2024/2' },
                    { id: 2, date_display: '2023', part_detail_2: '3' },
                ],
                'desc',
            ),
        ).toEqual([2, 1]);
    });
    test('scalar decimal and negative numbers still sort numerically', () => {
        const items = ['1.2', '-10', '1.10', '-2'].map((value, id) => ({
            id,
            extra_data: { position: value },
        }));
        expect(sortChildItems(items, 'position', 'asc').map((item) => item.id)).toEqual([
            1, 3, 2, 0,
        ]);
    });
    test('the explicit date sort preserves supported calendar precision without native date guessing', () => {
        const items = ['December 1, 2024', '2024', 'February 2024', '2024-02-03', '31/12/2023'].map(
            (date, id) => ({ id, date_display: date }),
        );
        expect(sortChildItems(items, 'date', 'asc').map((item) => item.id)).toEqual([
            4, 1, 2, 3, 0,
        ]);
    });
    test('mixed scalar and suffix labels have a transitive order', () => {
        const items = ['1.2', '1.3a', '1.10'].map((value, id) => ({
            id,
            extra_data: { position: value },
        }));
        const expected = sortChildItems(items, 'position', 'asc').map((item) => item.id);
        for (const permutation of [
            [...items].reverse(),
            [...items.slice(1), ...items.slice(0, 1)],
        ]) {
            expect(sortChildItems(permutation, 'position', 'asc').map((item) => item.id)).toEqual(
                expected,
            );
        }
    });
    test('unknown years stay last; unknown issue labels follow numbers and missing follows labels', () => {
        const items = [
            { id: 1, date_display: 'unknown', part_detail_2: '1' },
            { id: 2, date_display: '2024', part_detail_2: 'Special issue' },
            { id: 3, date_display: '2024', part_detail_2: '2' },
            { id: 4, date_display: '2024', part_detail_2: '' },
        ];
        expect(ids(items)).toEqual([3, 2, 4, 1]);
        expect(ids(items, 'desc')).toEqual([3, 2, 4, 1]);
    });
    test('custom fields provide an explicit escape hatch and optional volume precedes issue', () => {
        const items = [
            {
                id: 1,
                date_display: '2025',
                part_detail_2: '1',
                extra_data: { publication_year: '1924', ordinal: '10', volume_order: 'II' },
            },
            {
                id: 2,
                date_display: '2023',
                part_detail_2: '2',
                extra_data: { publication_year: '1924', ordinal: '2', volume_order: 'III' },
            },
        ];
        const fields = resolveChronologyFields({
            child_sort_year_field: 'publication_year',
            child_sort_issue_field: 'ordinal',
        });
        expect(ids(items, 'asc', fields)).toEqual([2, 1]);
        expect(ids(items, 'asc', { ...fields, volumeField: 'volume_order' })).toEqual([1, 2]);
    });
    test('unknown labels and identical numbers sort deterministically across input permutations', () => {
        const items = [
            { id: 2, date_display: '2024', part_detail_2: 'Special', title: 'B' },
            { id: 1, date_display: '2024', part_detail_2: 'Special', title: 'A' },
            { id: 3, date_display: '2024', part_detail_2: 'Special', title: 'A' },
        ];
        expect(ids(items)).toEqual([1, 3, 2]);
        expect(ids([...items].reverse())).toEqual([1, 3, 2]);
    });
});
