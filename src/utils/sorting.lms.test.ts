import { describe, expect, test } from '@jest/globals';
import { isLmsManagedStructure, resolveChildSortConfig, sortChildItems } from './sorting';

describe('LMS curriculum ordering', () => {
    test('keeps an LMS syllabus in explicit menu order', () => {
        const config = resolveChildSortConfig(
            { child_sort_field: 'id', child_sort_order: 'desc' },
            'accordion',
            true,
        );
        const items = [
            { id: 10, menu_order: 1 },
            { id: 11, menu_order: 2 },
            { id: 12, menu_order: 3 },
        ];

        expect(config).toEqual({ field: 'menu_order', order: 'asc' });
        expect(sortChildItems(items, config.field, config.order).map((item) => item.id)).toEqual([
            10, 11, 12,
        ]);
    });

    test('defaults curricula to manual order and grids to newest first', () => {
        expect(resolveChildSortConfig({}, 'accordion')).toEqual({
            field: 'menu_order',
            order: 'asc',
        });
        expect(resolveChildSortConfig({}, 'grid')).toEqual({ field: 'chronology', order: 'desc' });
    });

    test('does not mistake a standalone periodical structural flag for LMS ownership', () => {
        expect(
            isLmsManagedStructure({
                lms_mode: true,
                lms_authority_kind: 'standalone',
                lms_managed: false,
                extra_data: {},
            }),
        ).toBe(false);
    });

    test('recognises real LMS ownership while keeping linked Library items standalone', () => {
        expect(isLmsManagedStructure({ lms_mode: true, lms_managed: true })).toBe(true);
        expect(
            isLmsManagedStructure({
                lms_mode: true,
                lms_authority_kind: 'owned',
                extra_data: { lms_course_id: 42, lms_sync_mode: 'owned' },
            }),
        ).toBe(true);
        expect(
            isLmsManagedStructure({
                lms_mode: true,
                lms_authority_kind: 'linked',
                extra_data: { lms_course_id: 42, lms_sync_mode: 'linked' },
            }),
        ).toBe(false);
    });

    test('uses the current classifier without inferring ownership from old response markers', () => {
        expect(isLmsManagedStructure({ lms_authority_kind: 'ambiguous' })).toBe(true);
        expect(isLmsManagedStructure({ lms_authority_kind: 'legacy_owned' })).toBe(false);
        expect(
            isLmsManagedStructure({
                lms_mode: true,
                extra_data: { lms_course_id: 42, lms_sync_mode: 'owned' },
            }),
        ).toBe(false);
        expect(
            isLmsManagedStructure({
                lms_managed: false,
                extra_data: { lms_course_id: 42 },
            }),
        ).toBe(false);
    });
});
