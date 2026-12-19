import { sortChildItems } from '../sorting';
import { describe, expect, test } from '@jest/globals';

describe('sortChildItems', () => {
    const mockItems = [
        {
            id: 1,
            menu_order: 2,
            title: 'Item 1',
            date_display: '2026-06-01',
            part_detail_1: '1',
            part_detail_2: '2',
            extra_data: { custom_num: 10 },
        },
        {
            id: 2,
            menu_order: 1,
            title: 'Item 2',
            date_display: '2026-05-15',
            part_detail_1: '2',
            part_detail_2: '1',
            extra_data: { custom_num: 5 },
        },
        {
            id: 3,
            menu_order: 3,
            title: 'Item 3',
            date_display: '2026-06-15',
            part_detail_1: '10',
            part_detail_2: '10',
            extra_data: { custom_num: 20 },
        },
        {
            id: 4,
            menu_order: 0,
            title: 'Item 4',
            date_display: '',
            part_detail_1: 'Volume 2',
            part_detail_2: 'Part B',
            extra_data: {},
        },
    ];

    test('should sort by ID descending by default or if field is invalid', () => {
        const sorted = sortChildItems(mockItems, 'id', 'desc');
        expect(sorted.map((i) => i.id)).toEqual([4, 3, 2, 1]);
    });

    test('should sort by ID ascending', () => {
        const sorted = sortChildItems(mockItems, 'id', 'asc');
        expect(sorted.map((i) => i.id)).toEqual([1, 2, 3, 4]);
    });

    test('should sort by menu_order ascending', () => {
        const sorted = sortChildItems(mockItems, 'menu_order', 'asc');
        expect(sorted.map((i) => i.id)).toEqual([4, 2, 1, 3]);
    });

    test('should sort by canonical date descending', () => {
        const sorted = sortChildItems(mockItems, 'date', 'desc');
        // date order: 3 (June 15), 1 (June 1), 2 (May 15), 4 (empty)
        expect(sorted.map((i) => i.id)).toEqual([3, 1, 2, 4]);
    });

    test('should sort by canonical date ascending', () => {
        const sorted = sortChildItems(mockItems, 'date', 'asc');
        // date order: 4 (empty, placed at bottom for asc), 2 (May 15), 1 (June 1), 3 (June 15)
        expect(sorted.map((i) => i.id)).toEqual([4, 2, 1, 3]);
    });

    test('should sort by volume/issue descending (smart alphanumeric)', () => {
        const itemsToTest = [
            { id: 1, part_detail_1: 'Vol 2', part_detail_2: '1' },
            { id: 2, part_detail_1: 'Vol 10', part_detail_2: '1' },
            { id: 3, part_detail_1: 'Vol 2', part_detail_2: '2' },
            { id: 4, part_detail_1: 'Vol 1', part_detail_2: '1' },
        ];
        const sorted = sortChildItems(itemsToTest, 'volume', 'desc');
        // Volume order desc: Vol 10 (2), Vol 2 (3, then 1), Vol 1 (4)
        // Vol 2 issue order desc: 3 (issue 2) before 1 (issue 1)
        expect(sorted.map((i) => i.id)).toEqual([2, 3, 1, 4]);
    });

    test('should sort by custom numerical fields inside extra_data', () => {
        const sorted = sortChildItems(mockItems, 'custom_num', 'asc');
        // custom_num values: 4 (undefined/empty, first in asc), 2 (5), 1 (10), 3 (20)
        expect(sorted.map((i) => i.id)).toEqual([4, 2, 1, 3]);
    });

    test('should sort by custom numerical fields inside extra_data descending', () => {
        const sorted = sortChildItems(mockItems, 'custom_num', 'desc');
        // custom_num values desc: 3 (20), 1 (10), 2 (5), 4 (empty, last)
        expect(sorted.map((i) => i.id)).toEqual([3, 1, 2, 4]);
    });
});
