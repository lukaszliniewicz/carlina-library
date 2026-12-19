import { expect, test } from '@jest/globals';
import {
    isAuxiliaryEditorType,
    readEditorTypeConfiguration,
    readEditorTypeRegistry,
} from '../editorTypeRegistry';
import { nativeEditorType } from '../test-fixtures/editorTypeFixtures';

test('copies native identities, nullable settings and nonboolean flag values without aliases', () => {
    const configuration = {
        allowed_child_types: ['session'],
        fields: { publisher: { label: 'Imprint' } },
    };
    const input = [
        nativeEditorType({
            id: '7',
            term_id: 999,
            is_subsidiary: '-2',
            logical_archetype: null,
            allowed_roles: null,
            type_config: configuration,
        }),
    ];
    const output = readEditorTypeRegistry(input);
    expect(output[0]).toMatchObject({
        id: 7,
        is_subsidiary: -2,
        logical_archetype: null,
        allowed_roles: null,
    });
    expect(output[0]).not.toHaveProperty('term_id');
    configuration.allowed_child_types.push('other');
    configuration.fields.publisher.label = 'Changed';
    expect(output[0]?.type_config.allowed_child_types).toEqual(['session']);
    expect(output[0]?.type_config.fields.publisher?.label).toBe('Imprint');
});

test.each([
    null,
    {},
    [null],
    [nativeEditorType({ id: 0 })],
    [nativeEditorType({ id: '07' })],
    [nativeEditorType({ id: true })],
    [nativeEditorType({ id: 1.2 })],
    [nativeEditorType({ id: '9007199254740992' })],
    [nativeEditorType({ is_subsidiary: false })],
    [nativeEditorType({ allowed_roles: [] })],
    [nativeEditorType({ logical_archetype: {} })],
    [nativeEditorType({ name: {} })],
    [nativeEditorType({ media_type: null })],
    [nativeEditorType({ id: undefined, term_id: 7 })],
    [nativeEditorType({ id: 7 }), nativeEditorType({ id: '7' })],
])('refuses a malformed registry as one unavailable read: %j', (input) => {
    expect(() => readEditorTypeRegistry(input)).toThrow();
});

test('admits an empty registry and native nullable configurations', () => {
    expect(readEditorTypeRegistry([])).toEqual([]);
    expect(readEditorTypeRegistry([nativeEditorType({})])[0]?.type_config.fields).toEqual({});
    const { type_config: discarded, ...missing } = nativeEditorType({});
    expect(discarded).toBeNull();
    expect(() => readEditorTypeRegistry([missing])).toThrow();
});

test.each([null, [], 0, false, '0', '', 'null', '[]', '{broken', '"scalar"'])(
    'contains optional native nonobject settings %j',
    (input) => {
        expect(readEditorTypeConfiguration(input)).toEqual(readEditorTypeConfiguration(null));
    },
);

test('copies only consumed settings, retaining text metadata, structure and configuration strings', () => {
    const raw = {
        icon: 'book',
        group: '__proto__',
        desc: 'Description',
        display_style: 'parts',
        unit_mode: 'standalone',
        supports_sub_units: true,
        child_label: 'Sessions',
        sub_unit_label: 'Meetings',
        label_auxiliary: 'Materials',
        media_type: 'video',
        capabilities: ['has_parent', false],
        allowed_child_types: ['session', {}],
        allowed_grandchild_types: ['occurrence'],
        allowed_auxiliary_types: ['handout'],
        fields: { date_end: { label: 'End date', type: 'date', marc: '264$c' }, broken: null },
        custom_fields: [
            null,
            { key: 'notes', label: 'Notes', type: 'textarea' },
            { key: {}, label: 'Bad' },
        ],
        unrelated: { hidden: 'raw settings' },
    };
    const output = readEditorTypeConfiguration(JSON.stringify(raw));
    const { unrelated: unused, ...consumed } = raw;
    expect(unused).toBeDefined();
    expect(output).toMatchObject({
        ...consumed,
        capabilities: ['has_parent'],
        allowed_child_types: ['session'],
        fields: { date_end: { label: 'End date', type: 'date', marc: '264$c' } },
        custom_fields: [{ key: 'notes', label: 'Notes', type: 'textarea', marc: '' }],
    });
    expect(output.fields).not.toHaveProperty('broken');
    expect(output).not.toHaveProperty('unrelated');
    expect(readEditorTypeConfiguration(raw)).toEqual(output);
});

test.each(['transcript', 'presentation-slides', 'handout', 'related-reading'])(
    'keeps finite seed compatibility for %s until stored conversion',
    (slug) => {
        const type = readEditorTypeRegistry([
            nativeEditorType({ slug, logical_archetype: null }),
        ])[0];
        if (!type) throw new Error('Missing admitted type');
        expect(isAuxiliaryEditorType(type)).toBe(true);
    },
);
