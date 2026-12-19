/** Synthetic current native taxonomy row, shared by client behavior and HTTP fixtures. */
export const categoryFixture = (
    overrides: Record<string, unknown> = {},
): Record<string, unknown> => ({
    id: 1,
    name: 'History',
    slug: 'history',
    description: null,
    parent: 0,
    media_type: 'document',
    allowed_formats: null,
    allowed_roles: null,
    is_subsidiary: 0,
    show_in_catalogue: 1,
    logical_archetype: 'singular',
    type_config: null,
    item_count: 0,
    ...overrides,
});
