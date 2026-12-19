import { readEditorTypeRegistry } from '../editorTypeRegistry';

/** Mirrors current native taxonomy fields, without obsolete client aliases. */
export const nativeEditorType = (overrides: Record<string, unknown>) => ({
    id: 1,
    name: 'Book',
    slug: 'book',
    description: null,
    parent: 0,
    media_type: 'document',
    allowed_formats: null,
    allowed_roles: null,
    is_subsidiary: 0,
    show_in_catalogue: 1,
    logical_archetype: 'singular',
    type_config: null as unknown,
    item_count: 0,
    ...overrides,
});

export const editorType = (overrides: Record<string, unknown>) => {
    const type = readEditorTypeRegistry([nativeEditorType(overrides)])[0];
    if (!type) throw new Error('Missing editor type fixture.');
    return type;
};
