/** Synthetic current native taxonomy DTO; metadata remains independent of WP ownership. */
export const typeManagementFixture = (
    overrides: Record<string, unknown> = {},
): Record<string, unknown> => ({
    id: '7',
    name: 'Book',
    slug: 'book',
    description: null,
    parent: '0',
    media_type: 'document',
    allowed_formats: 'pdf,epub',
    allowed_roles: null,
    is_subsidiary: '0',
    show_in_catalogue: '0',
    logical_archetype: 'singular',
    item_count: '2',
    type_config: { fields: {}, custom_fields: [] },
    ...overrides,
});
