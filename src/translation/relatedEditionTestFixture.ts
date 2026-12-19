export const editionRecord = (overrides: Record<string, unknown> = {}) => ({
    item_id: 9,
    slug: 'source-edition',
    relation: 'translation_of',
    title: 'Original work',
    language_codes: ['de'],
    translators: [],
    edition_label: '1854',
    ...overrides,
});
export const editionDescriptor = (itemId = 10, overrides: Record<string, unknown> = {}) => ({
    item_id: itemId,
    language_codes: ['fr'],
    related_items: [editionRecord()],
    ...overrides,
});
