import { describe, expect, it } from '@jest/globals';
import {
    configurationList,
    configurationText,
    mergeTypeConfiguration,
    readManagedTypeConfiguration,
    readManagedTypeRegistry,
    readTypeCommandAcknowledgment,
} from '../typeManagementModel';

const nativeType = () => ({
    id: '7',
    name: 'Book',
    slug: 'book',
    description: null,
    parent: '0',
    media_type: 'document',
    allowed_formats: 'pdf,epub',
    allowed_roles: null,
    is_subsidiary: '-1',
    show_in_catalogue: '0',
    logical_archetype: null,
    item_count: '0',
    type_config: { fields: {}, custom_fields: [] },
});

describe('managed type input ownership', () => {
    it('copies native IDs and metadata without inventing archetypes or narrowing integer flags', () => {
        const input = nativeType();
        const registry = readManagedTypeRegistry([input]);
        expect(registry.types[0]).toMatchObject({
            id: 7,
            parent: 0,
            is_subsidiary: -1,
            show_in_catalogue: 0,
            logical_archetype: null,
            allowed_roles: null,
            item_count: 0,
        });
        input.name = 'Changed elsewhere';
        expect(registry.types[0]?.name).toBe('Book');
        expect(Object.isFrozen(registry.types)).toBe(true);
    });

    it.each([
        { id: '07' },
        { id: true },
        { id: 0 },
        { id: Number.MAX_SAFE_INTEGER + 1 },
        { description: {} },
        { allowed_formats: [] },
        { allowed_roles: false },
        { parent: -1 },
        { item_count: '01' },
        { item_count: -1 },
        { is_subsidiary: true },
        { show_in_catalogue: ' 1' },
        { logical_archetype: {} },
        { type_config: { custom_fields: [{ key: 'edition', label: {} }] } },
    ])('refuses malformed native metadata: %p', (patch) => {
        expect(() => readManagedTypeRegistry([{ ...nativeType(), ...patch }])).toThrow();
    });

    it('refuses incomplete or ambiguous registries instead of exposing partial management choices', () => {
        const input: Record<string, unknown> = nativeType();
        delete input.type_config;
        expect(() => readManagedTypeRegistry([input])).toThrow();
        expect(() =>
            readManagedTypeRegistry([{ ...nativeType(), term_id: 7, id: undefined }]),
        ).toThrow();
        expect(() => readManagedTypeRegistry([nativeType(), nativeType()])).toThrow();
        expect(() =>
            readManagedTypeRegistry([nativeType(), { ...nativeType(), id: '8' }]),
        ).toThrow();
        expect(readManagedTypeRegistry([]).types).toEqual([]);
    });

    it('retains opaque extensions and descriptor properties through an owned configuration edit', () => {
        const input = {
            icon: 'book-alt',
            capabilities: ['read', 'custom-capability'],
            extension: { emptyObject: {}, emptyList: [], nested: [{ enabled: false }] },
            child_label: 'Old label',
            unit_mode: 'inline',
            fields: { publisher: { label: 'Publisher', vendor: { empty: {} } } },
            custom_fields: [{ key: 'edition', label: 'Edition', vendor: { empty: [] } }],
        };
        const before = JSON.stringify(input);
        const configuration = readManagedTypeConfiguration(input);
        const saved = mergeTypeConfiguration(configuration, {
            child_label: 'New label',
            fields: configuration.fields,
            custom_fields: configuration.customFields,
        });
        expect(saved).toMatchObject({
            icon: 'book-alt',
            capabilities: input.capabilities,
            extension: input.extension,
            child_label: 'New label',
            fields: input.fields,
            custom_fields: input.custom_fields,
        });
        expect(saved).not.toHaveProperty('unit_mode');
        expect(JSON.stringify(input)).toBe(before);
        input.extension.nested[0]!.enabled = true;
        expect(configuration.source.extension).toMatchObject({ nested: [{ enabled: false }] });
        expect(() =>
            Object.defineProperty(configuration.customFields[0], 'label', { value: 'Mutated' }),
        ).toThrow();
    });

    it('keeps prototype-looking opaque JSON keys as data without assigning an object prototype', () => {
        const configuration = readManagedTypeConfiguration(
            JSON.parse('{"__proto__":{"polluted":true},"extension":{}}'),
        );
        const saved = mergeTypeConfiguration(configuration, { child_label: 'Parts' });
        expect(Object.getPrototypeOf(saved)).toBe(Object.prototype);
        expect(Object.prototype).not.toHaveProperty('polluted');
        expect(Object.prototype.hasOwnProperty.call(saved, '__proto__')).toBe(true);
        expect(JSON.stringify(saved)).toContain('"__proto__":{"polluted":true}');
    });

    it('retains the finite enabled-fields source while presenting its supported field names', () => {
        const configuration = readManagedTypeConfiguration({
            enabled_fields: ['publisher', 'date', 'future_field'],
            custom_fields: [],
        });
        expect(configuration.fields).toEqual({
            publisher: { label: 'Publisher', type: 'text' },
            date_display: { label: 'Date', type: 'text' },
        });
        expect(
            mergeTypeConfiguration(configuration, { fields: configuration.fields }).enabled_fields,
        ).toEqual(['publisher', 'date', 'future_field']);
        expect(configurationList(configuration, 'enabled_fields')).toEqual([
            'publisher',
            'date',
            'future_field',
        ]);
    });

    it.each([null, '', [], '{}'])('admits a current empty configuration: %p', (value) => {
        expect(readManagedTypeConfiguration(value)).toEqual({
            source: {},
            fields: {},
            customFields: [],
        });
    });

    it('parses copied configuration once and retains arbitrary stored enum strings', () => {
        const configuration = readManagedTypeConfiguration(
            '{"display_style":"extension-layout","allowed_child_types":["part"],"fields":{},"custom_fields":[]}',
        );
        expect(configurationText(configuration, 'display_style', 'accordion')).toBe(
            'extension-layout',
        );
        expect(configurationText(configuration, 'title_template', 'Parts')).toBe('Parts');
        expect(configurationList(configuration, 'allowed_child_types')).toEqual(['part']);
    });

    it.each([
        'broken json',
        '0',
        true,
        [1],
        { display_style: {} },
        { supports_sub_units: 'false' },
        { allowed_child_types: ['part', 1] },
        { enabled_fields: 'publisher' },
        { fields: { publisher: null } },
        { fields: { publisher: { marc: 0 } } },
        { custom_fields: [{ key: 'edition' }, { key: 'edition' }] },
        { custom_fields: [{ key: '__proto__' }] },
    ])('does not turn malformed mutable settings into an empty configuration: %p', (value) => {
        expect(() => readManagedTypeConfiguration(value)).toThrow();
    });

    it('refuses non-JSON or cyclic opaque values without returning a shortened source', () => {
        const cycle: Record<string, unknown> = {};
        cycle.self = cycle;
        for (const extension of [undefined, NaN, () => null, new Date(), cycle, new Array(2)]) {
            expect(() => readManagedTypeConfiguration({ extension })).toThrow();
        }
    });
});

describe('type command acknowledgments', () => {
    it('accepts the native status, message and canonical created or matching target identity', () => {
        expect(
            readTypeCommandAcknowledgment('create', 0, 201, { id: '9', message: 'Created' }),
        ).toEqual({ id: 9, message: 'Created' });
        expect(
            readTypeCommandAcknowledgment('update', 7, 200, { id: 7, message: 'Updated' }),
        ).toEqual({ id: 7, message: 'Updated' });
        expect(
            readTypeCommandAcknowledgment('delete', 7, 200, { id: '7', message: 'Deleted' }),
        ).toEqual({ id: 7, message: 'Deleted' });
    });
    it.each([
        ['create', 0, 200, { id: 9, message: 'Created' }],
        ['update', 7, 200, { id: 8, message: 'Updated' }],
        ['delete', 7, 200, { id: '07', message: 'Deleted' }],
        ['create', 0, 201, { id: true, message: 'Created' }],
        ['update', 7, 200, { id: 7, message: '' }],
        ['update', 7, 500, { id: 7, message: 'Updated' }],
        ['delete', 7, 200, { success: true }],
    ] as const)('refuses an uncertain native response: %p', (kind, id, status, data) => {
        expect(() => readTypeCommandAcknowledgment(kind, id, status, data)).toThrow();
    });
});
