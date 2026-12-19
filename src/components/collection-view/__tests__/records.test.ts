import { describe, expect, test } from '@jest/globals';
import { itemFixture } from '../../my-library/itemTestFixture';
import { collectionFixture } from '../testFixture';
import {
    orderCollectionItems,
    readCollectionItemBatch,
    readCollectionIndexPage,
    readCollectionRecord,
    readCollectionSeed,
    readDirectCollectionItemIds,
} from '../records';

describe('collection index records', () => {
    test('admits only consumed canonical summary fields without requiring detail authority', () => {
        expect(
            readCollectionIndexPage([
                {
                    id: '7',
                    title: '0',
                    slug: 'opaque-slug',
                    description: null,
                    item_count: 2,
                    private_marker: 'not projected',
                },
            ]),
        ).toEqual([
            {
                id: 7,
                title: '0',
                slug: 'opaque-slug',
                description: '',
                item_count: 2,
                preview_images: [],
                thumbnail_image: null,
                thumbnail_url: null,
            },
        ]);
        expect(readCollectionIndexPage([])).toEqual([]);
    });

    test.each([
        {
            label: 'legacy rendered title',
            value: [{ ...collectionFixture(), title: { rendered: 'Title' } }],
        },
        {
            label: 'legacy rendered description',
            value: [{ ...collectionFixture(), description: { rendered: 'Text' } }],
        },
        {
            label: 'SEO-only seed',
            value: [{ id: '7', title: 'SEO title', slug: 'seo', description: '' }],
        },
        { label: 'non-native count', value: [{ ...collectionFixture(), item_count: '2' }] },
        { label: 'duplicate IDs', value: [collectionFixture(), collectionFixture({ id: 11 })] },
        {
            label: 'oversized page',
            value: Array.from({ length: 101 }, (_, index) => collectionFixture({ id: index + 1 })),
        },
    ])('refuses $label instead of formatting it as an empty or alternate response', ({ value }) => {
        expect(() => readCollectionIndexPage(value)).toThrow('Invalid collection response.');
    });
});

describe('collection detail records', () => {
    test('selects canonical capabilities and preserves nullable and opaque metadata', () => {
        const collection = readCollectionRecord({
            ...collectionFixture({
                display_mode: 'opaque-mode',
                visibility: null,
                description: null,
            }),
            can_share: true,
            private_marker: 'must not enter the view model',
        });
        expect(collection.id).toBe(11);
        expect(collection.description).toBe('');
        expect(collection.visibility).toBeNull();
        expect(collection.display_mode).toBe('opaque-mode');
        expect(collection.capabilities.share).toBe(false);
        expect(collection).not.toHaveProperty('can_share');
        expect(collection).not.toHaveProperty('private_marker');
        expect(() =>
            readCollectionRecord({
                ...collectionFixture(),
                capabilities: undefined,
                can_share: true,
            }),
        ).toThrow();
    });

    test('requires native membership summaries, unique identities and complete normal counts', () => {
        for (const items of [[11], [{ id: '01' }], [{ id: 11 }, { id: '11' }], [{ id: 0 }]]) {
            expect(() =>
                readCollectionRecord({ ...collectionFixture(), items, item_count: items.length }),
            ).toThrow();
        }
        expect(() => readCollectionRecord(collectionFixture({ item_count: 1 }))).toThrow();
        expect(() =>
            readCollectionRecord({ ...collectionFixture(), item_scope: 'direct' }),
        ).toThrow();
        expect(
            readCollectionRecord(
                collectionFixture({ item_count: 2, items: [{ id: '2' }, { id: 1 }] }),
            ).itemIds,
        ).toEqual([2, 1]);
    });

    test('retains responsive cover attributes while optional malformed images fall back', () => {
        const collection = readCollectionRecord({
            ...collectionFixture(),
            preview_images: [
                { src: '/cover.jpg', srcset: '/small.jpg 400w, /large.jpg 800w' },
                { src: ['invalid'] },
            ],
            thumbnail_image: { src: '/bad-dimensions.jpg', width: 0 },
        });
        expect(collection.preview_images).toEqual([
            { src: '/cover.jpg', srcset: '/small.jpg 400w, /large.jpg 800w' },
        ]);
        expect(collection.thumbnail_image).toBeNull();
    });

    test('direct membership requires the requested root, echoed operation and full count', () => {
        const direct = {
            id: '11',
            item_scope: 'direct',
            item_count: 2,
            items: [{ id: '7' }, { id: 8 }],
        };
        expect(readDirectCollectionItemIds(direct, 11)).toEqual([7, 8]);
        for (const value of [
            { ...direct, id: 12 },
            { ...direct, item_scope: undefined },
            { ...direct, item_count: 3 },
        ]) {
            expect(() => readDirectCollectionItemIds(value, 11)).toThrow();
        }
    });

    test('item reads permit policy omissions, reject unrelated rows and restore collection order', () => {
        const first = itemFixture({ id: 1 });
        const third = itemFixture({ id: 3 });
        const batch = readCollectionItemBatch([third, first], [1, 2, 3]);
        expect(orderCollectionItems([1, 2, 3], batch).map((item) => item.id)).toEqual([1, 3]);
        expect(() => readCollectionItemBatch([first], [2])).toThrow();
        expect(() => readCollectionItemBatch([first, first], [1])).toThrow();
    });

    test('only complete flattened SSR seeds avoid a new collection read', () => {
        const collection = collectionFixture({ item_count: 2, items: [{ id: 2 }, { id: 1 }] });
        const items = [itemFixture({ id: 1 }), itemFixture({ id: 2 })];
        expect(readCollectionSeed({ collection, items })?.items.map((item) => item.id)).toEqual([
            2, 1,
        ]);
        expect(readCollectionSeed({ collection, items: [items[0]] })).toBeNull();
        expect(
            readCollectionSeed({ collection, items: [items[0], itemFixture({ id: 3 })] }),
        ).toBeNull();
        expect(
            readCollectionSeed({
                collection: collectionFixture({ display_mode: 'subcollections' }),
                items: [],
            }),
        ).toBeNull();
        const large = collectionFixture({
            item_count: 101,
            items: Array.from({ length: 101 }, (_, index) => ({ id: index + 1 })),
        });
        expect(
            readCollectionSeed({
                collection: large,
                items: Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 })),
            }),
        ).toBeNull();
    });
});
