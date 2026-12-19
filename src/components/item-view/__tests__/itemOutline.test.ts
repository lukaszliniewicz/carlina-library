import { expect, test } from '@jest/globals';
import { readItemOutlinePage } from '../itemOutline';

const node = (fields: Record<string, unknown> = {}) => ({
    id: 1,
    title: 'First part',
    slug: 'first',
    type_name: 'Unit',
    type_slug: 'unit',
    kind: 'structure',
    hierarchy_included: false,
    ...fields,
});
const page = (fields: Record<string, unknown> = {}) => ({
    schema: 'free-library.item-outline.v1',
    parent_id: 90,
    items: [node()],
    next_cursor: null,
    ...fields,
});

test('projects finite page metadata without carrying content, locators or complete-tree input', () => {
    const value = page({
        description: 'unconsumed-parent-body',
        items: [node({ description: 'unconsumed-child-body', source_value: '/unused-path' })],
        next_cursor: 'opaque-position',
    });
    expect(readItemOutlinePage(value, 90, 25)).toEqual({
        items: [
            {
                id: 1,
                title: 'First part',
                slug: 'first',
                typeName: 'Unit',
                typeSlug: 'unit',
                kind: 'structure',
            },
        ],
        nextCursor: 'opaque-position',
    });
    expect(
        readItemOutlinePage(page({ items: [], next_cursor: 'opaque-position' }), 90, 25),
    ).toEqual({
        items: [],
        nextCursor: 'opaque-position',
    });
});

test.each([
    { schema: 'other' },
    { parent_id: 91 },
    { parent_id: '90' },
    { items: null },
    { items: [node(), node()] },
    { items: [node({ id: 90 })] },
    { items: [node({ id: '1' })] },
    { items: [node({ title: {} })] },
    { items: [node({ slug: null })] },
    { items: [node({ type_name: null })] },
    { items: [node({ type_slug: null })] },
    { items: [node({ kind: 'complete' })] },
    { items: [node({ hierarchy_included: true })] },
    { items: [node({ hierarchy_included: undefined })] },
    { next_cursor: undefined },
    { next_cursor: '' },
    { next_cursor: {} },
    { next_cursor: 'x'.repeat(1025) },
])('refuses malformed or mismatched page evidence: %p', (fields) => {
    expect(() => readItemOutlinePage(page(fields), 90, 25)).toThrow(
        'Invalid item outline response.',
    );
});

test('refuses oversized pages and invalid requested bounds', () => {
    const value = page({ items: [node(), node({ id: 2 })] });
    expect(() => readItemOutlinePage(value, 90, 1)).toThrow();
    for (const bound of [0, 101, 1.5, NaN])
        expect(() => readItemOutlinePage(value, 90, bound)).toThrow();
});
