import { expect, it } from '@jest/globals';
import { readItemTypeConfiguration } from '../typeConfiguration';

it.each([undefined, null, false, 42, [], 'null', '[]', '{broken', '"scalar"'])(
    'contains absent or malformed optional configuration %j',
    (value) => {
        const result = readItemTypeConfiguration(value);
        expect(result.display_style).toBe('accordion');
        expect(result.fields).toEqual({});
        expect(result.custom_fields).toEqual([]);
        expect(result.hasMetadataConfiguration).toBe(false);
    },
);

it('admits the same consumed configuration from decoded and JSON root values', () => {
    const value = {
        display_style: 'grid',
        label_structure: 'Issues',
        label_auxiliary: 'Resources',
        sub_unit_label: 'Meetings',
        child_sort_field: 'chronology',
        child_sort_order: 'asc',
        child_sort_year_field: 'published_year',
        child_sort_issue_field: 'issue_number',
        child_sort_volume_field: 'volume_number',
        fields: {
            publisher: {
                label: 'Imprint',
                type: 'text',
                is_public: false,
                show_in_parent: 'primary',
                parent_label: '',
            },
        },
        custom_fields: [
            { key: 'summary', label: 'Summary', type: 'textarea', show_in_parent: 'secondary' },
        ],
    };
    const decoded = readItemTypeConfiguration(value);
    expect(readItemTypeConfiguration(JSON.stringify(value))).toEqual(decoded);
    expect(decoded).toMatchObject({
        ...value,
        hasMetadataConfiguration: true,
        hasParentConfiguration: true,
    });
    expect(decoded.fields.publisher?.parent_label).toBe('');
    expect(value.custom_fields[0]).not.toHaveProperty('is_public');
});

it('omits invalid descriptors without activating an explicitly configured default grid or parent fallback', () => {
    const result = readItemTypeConfiguration({
        fields: { publisher: null, extent: { label: {}, show_in_parent: 'primary' } },
        custom_fields: [null, { key: 1, label: 'Bad key' }],
    });
    expect(result.fields).toEqual({});
    expect(result.custom_fields).toEqual([]);
    expect(result.hasMetadataConfiguration).toBe(true);
    expect(result.hasParentConfiguration).toBe(true);
});

it('retains independent display flags and empty labels without passing objects to React', () => {
    const result = readItemTypeConfiguration({
        label_structure: { invalid: true },
        child_sort_order: 'invalid',
        fields: {
            publisher: {
                label: '',
                is_public: false,
                show_in_parent: 'secondary',
                parent_label: { invalid: true },
            },
        },
    });
    expect(result.label_structure).toBe('');
    expect(result).not.toHaveProperty('child_sort_order');
    expect(result.fields.publisher).toEqual({
        label: '',
        type: 'text',
        is_public: false,
        show_in_parent: 'secondary',
    });
});

it('does not mutate or add defaults to the canonical response configuration', () => {
    const value = Object.freeze({ fields: Object.freeze({}), custom_fields: Object.freeze([]) });
    expect(() => readItemTypeConfiguration(value)).not.toThrow();
    expect(value).toEqual({ fields: {}, custom_fields: [] });
});
