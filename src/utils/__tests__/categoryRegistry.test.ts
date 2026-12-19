import { expect, test } from '@jest/globals';
import {
    categoryChoiceRows,
    categoryParentChoices,
    expandedCategoryRows,
    readCategoryRegistry,
} from '../categoryRegistry';
import { categoryFixture } from '../categoryTestFixture';

const row = (id: number, parent = 0) =>
    categoryFixture({ id, parent, slug: `category-${id}`, name: `Category ${id}` });
test('copies canonical native fields, keeps endpoint order, orphan roots and complete preorder', () => {
    const source = [
        row(3, 2),
        row(2, 1),
        row(5, 9),
        categoryFixture({
            id: '1',
            slug: 'root',
            name: 'Root',
            item_count: '4',
            parent: '0',
            term_id: 999,
        }),
    ];
    const registry = readCategoryRegistry(source);
    expect(registry.terms.map((category) => category.id)).toEqual([3, 2, 5, 1]);
    expect(registry.tree.map((category) => category.id)).toEqual([5, 1]);
    expect(registry.rows.map(({ category, depth }) => [category.id, depth])).toEqual([
        [5, 0],
        [1, 0],
        [2, 1],
        [3, 2],
    ]);
    expect(registry.tree[0]?.parent).toBe(9);
    expect(registry.tree[1]?.item_count).toBe(4);
    expect(registry.tree[1]).not.toHaveProperty('term_id');
    source[3]!.name = 'Changed source';
    expect(registry.tree[1]?.name).toBe('Root');
    expect(
        expandedCategoryRows(registry.rows, new Set([1])).map(({ category }) => category.id),
    ).toEqual([5, 1, 2]);
    expect(categoryParentChoices(registry, 2).map(({ category }) => category.id)).toEqual([5, 1]);
});

test.each([
    null,
    {},
    [null],
    [categoryFixture({ id: undefined, term_id: 1 })],
    [categoryFixture({ id: '01' })],
    [categoryFixture({ id: true })],
    [categoryFixture({ id: 1.5 })],
    [categoryFixture({ id: '9007199254740992' })],
    [categoryFixture({ parent: -1 })],
    [categoryFixture({ parent: '2junk' })],
    [categoryFixture({ item_count: null })],
    [categoryFixture({ name: {} })],
    [categoryFixture({ description: [] })],
    [categoryFixture({ slug: false })],
    [categoryFixture({ children: [] })],
    [row(1), row(1)],
    [row(1), categoryFixture({ id: 2, slug: 'category-1' })],
    [row(1, 1)],
    [row(1, 2), row(2, 1)],
    [row(3), row(1, 2), row(2, 1)],
])('rejects malformed, duplicate, obsolete nested or cyclic rows atomically: %j', (input) => {
    expect(() => readCategoryRegistry(input)).toThrow();
});

test('accepts empty and deeply nested complete registries without recursive stack limits', () => {
    expect(readCategoryRegistry([])).toEqual({ terms: [], tree: [], rows: [] });
    const source = Array.from({ length: 5000 }, (_, index) => Object.freeze(row(index + 1, index)));
    const registry = readCategoryRegistry(Object.freeze(source));
    expect(registry.rows).toHaveLength(5000);
    expect(registry.rows[4999]?.depth).toBe(4999);
    expect(categoryParentChoices(registry, 1)).toEqual([]);
});

test('retains selected/faceted slugs, ancestors and virtual roots without fake term IDs', () => {
    const registry = readCategoryRegistry([row(1), row(2, 1), row(3, 2), row(4, 1), row(5)]);
    const choices = new Set(['category-3', 'missing', '__proto__', 'constructor']);
    const rows = categoryChoiceRows(registry, choices);
    expect(rows).toEqual([
        { slug: 'category-1', name: 'Category 1', depth: 0, hasChildren: true },
        { slug: 'category-2', name: 'Category 2', depth: 1, hasChildren: true },
        { slug: 'category-3', name: 'Category 3', depth: 2, hasChildren: false },
        { slug: 'missing', name: 'missing', depth: 0, hasChildren: false },
        { slug: '__proto__', name: '__proto__', depth: 0, hasChildren: false },
        { slug: 'constructor', name: 'constructor', depth: 0, hasChildren: false },
    ]);
    expect(rows.some((category) => 'term_id' in category || 'id' in category)).toBe(false);
    expect(categoryChoiceRows(null, choices).map((category) => category.slug)).toEqual([
        ...choices,
    ]);
});
