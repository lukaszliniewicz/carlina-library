import { expect, test } from '@jest/globals';
import { readRelatedEditions } from '../relatedEditions';
import { editionDescriptor, editionRecord } from '../relatedEditionTestFixture';

test('keeps directed sources and group discovery distinct and preserves human metadata/order', () => {
    const input = editionDescriptor(10, {
        metadata_only: true,
        versions: [{ source_value: '/private/ignored', secret: true }],
        related_items: [
            editionRecord({ item_id: 11, relation: 'group' }),
            editionRecord({ translators: ['J. Dupont'] }),
            editionRecord({ item_id: 12, relation: 'edition_of' }),
            editionRecord({ item_id: 13, relation: 'revision_of' }),
            editionRecord({ item_id: 14, relation: 'excerpt_of' }),
            editionRecord({ item_id: 15, relation: 'adaptation_of' }),
        ],
    });
    const before = JSON.stringify(input);
    const model = readRelatedEditions(input, 10);
    expect(model.sources.map((row) => row.itemId)).toEqual([9, 12, 13, 14, 15]);
    expect(model.group.map((row) => row.itemId)).toEqual([11]);
    expect(model.sources[0]).toMatchObject({
        title: 'Original work',
        translators: ['J. Dupont'],
        edition: '1854',
        path: '/item/source-edition',
    });
    expect(JSON.stringify(model)).not.toContain('private');
    expect(JSON.stringify(input)).toBe(before);
});
test('keeps explicit empty content languages and never uses sibling or permalink fallback', () => {
    const model = readRelatedEditions(
        editionDescriptor(10, {
            language_codes: [],
            language_code: 'de',
            sibling_translations: [{ id: 9, permalink: 'https://example.test/legacy' }],
            related_items: [editionRecord({ slug: '', permalink: 'https://example.test/raw' })],
        }),
        10,
    );
    expect(model.languages).toEqual([]);
    expect(model.sources[0]?.path).toBeNull();
    expect(readRelatedEditions(editionDescriptor(10, { related_items: [] }), 10)).toMatchObject({
        sources: [],
        group: [],
    });
});
test("reads each related edition's own language codes, with [] for older cached rows", () => {
    const { language_codes: _omitted, ...older } = editionRecord({ item_id: 12 });
    const model = readRelatedEditions(
        editionDescriptor(10, {
            language_codes: ['fr'],
            related_items: [editionRecord({ language_codes: ['de'] }), older],
        }),
        10,
    );
    expect(model.sources.map((row) => row.languages)).toEqual([['de'], []]);
    expect(model.languages).toEqual(['fr']);
    expect(() =>
        readRelatedEditions(
            editionDescriptor(10, { related_items: [editionRecord({ language_codes: [3] })] }),
            10,
        ),
    ).toThrow('Invalid related editions response.');
});
test('encodes only the current descriptor slug and omits the current record itself', () => {
    const model = readRelatedEditions(
        editionDescriptor(10, {
            language_codes: ['en', '42'],
            related_items: [
                editionRecord({ item_id: 10 }),
                editionRecord({ slug: 'https://example.test/a#share_token=private' }),
            ],
        }),
        10,
    );
    expect(model.sources).toHaveLength(1);
    expect(model.sources[0]?.path).toBe(
        '/item/https%3a%2f%2fexample.test%2fa%23share_token%3dprivate',
    );
    expect(model.languages).toEqual(['en', '42']);
});
test.each(
    [
        null,
        [],
        editionDescriptor(11),
        editionDescriptor(10, { item_id: '10' }),
        editionDescriptor(10, { related_items: undefined }),
        editionDescriptor(10, { language_codes: undefined }),
        editionDescriptor(10, { language_codes: [false] }),
        editionDescriptor(10, { related_items: [null] }),
        editionDescriptor(10, { related_items: [editionRecord({ item_id: '9' })] }),
        editionDescriptor(10, { related_items: [editionRecord({ item_id: 0 })] }),
        editionDescriptor(10, { related_items: [editionRecord({ relation: 'mystery' })] }),
        editionDescriptor(10, { related_items: [editionRecord({ slug: undefined })] }),
        editionDescriptor(10, { related_items: [editionRecord({ title: {} })] }),
        editionDescriptor(10, { related_items: [editionRecord({ edition_label: null })] }),
        editionDescriptor(10, { related_items: [editionRecord({ translators: ['Name', {}] })] }),
        editionDescriptor(10, { related_items: [editionRecord(), editionRecord()] }),
        editionDescriptor(10, {
            related_items: Array.from({ length: 51 }, (_, index) =>
                editionRecord({ item_id: index + 100 }),
            ),
        }),
    ].map((input) => ({ input })),
)(
    'refuses malformed or mismatched consumed data without a partial successful list',
    ({ input }) => {
        expect(() => readRelatedEditions(input, 10)).toThrow('Invalid related editions response.');
    },
);
