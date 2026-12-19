import { expect, it, jest } from '@jest/globals';

jest.mock('@wordpress/i18n', () => ({
    __: (text: string) => (text === 'Edition' ? 'Wydanie' : text),
}));

import {
    readMetadataValue,
    readOwnMetadataValue,
    readMetadataSubjects,
    readParentMetadata,
} from '../metadataFields';
import { readItemStructure } from '../itemStructure';

it.each([undefined, null, '', 0, false, true, {}, [], NaN, Infinity])(
    'does not pass a nondisplay scalar %j to React or date formatting',
    (value) => {
        expect(readMetadataValue(value)).toBeNull();
        expect(readMetadataValue(value, true)).toBeNull();
    },
);
it.each(['0', '1908', 1908, 'An issue label'])('preserves an admitted value %j', (value) => {
    expect(readMetadataValue(value)).toBe(String(value));
    expect(readMetadataValue(value, true)).toBe(String(value));
});
it('requires an own value instead of reading inherited selectors', () => {
    const inherited = Object.create({ publisher: 'Inherited label' });
    expect(readOwnMetadataValue(inherited, 'publisher')).toBeNull();
    expect(readOwnMetadataValue({ publisher: 'Current label' }, 'publisher')).toBe('Current label');
});
it('admits only a complete canonical subject-name list', () => {
    expect(readMetadataSubjects([{ name: 'History' }, { name: 'Religion' }])).toBe(
        'History, Religion',
    );
    expect(readMetadataSubjects([{ name: 'History' }, 'Legacy subject'])).toBeNull();
    expect(readMetadataSubjects([{ name: {} }])).toBeNull();
    expect(readMetadataSubjects([])).toBeNull();
});
it('preserves explicit placement, empty parent labels and standard-before-custom order', () => {
    const result = readParentMetadata(
        {
            publisher: 'Current imprint',
            extra_data: { note: 'Custom value' },
            date_display: '1908',
            type_config: {
                fields: {
                    publisher: {
                        label: 'Imprint',
                        type: 'text',
                        is_public: false,
                        show_in_parent: 'primary',
                        parent_label: '',
                    },
                },
                custom_fields: [{ key: 'note', label: 'Note', show_in_parent: 'primary' }],
            },
        },
        true,
    );
    expect(result.primary.map(({ label, value }) => ({ label, value }))).toEqual([
        { label: '', value: 'Current imprint' },
        { label: 'Note', value: 'Custom value' },
    ]);
    expect(result.secondary).toEqual([]);
});
it('retains the distinct unconfigured curriculum and archive fallbacks', () => {
    const item = {
        date_display: '1908',
        extra_data: { visible: 'Shown', hidden: 'Hidden' },
        type_config: {
            custom_fields: [
                { key: 'visible', label: 'Note' },
                { key: 'hidden', label: 'Hidden', is_public: false },
            ],
        },
    };
    expect(readParentMetadata(item).secondary.map((entry) => entry.value)).toEqual(['1908']);
    expect(readParentMetadata(item, true).secondary.map((entry) => entry.value)).toEqual([
        '1908',
        'Shown',
    ]);
});
it('skips malformed values without mutating configuration or inventing a date', () => {
    const config = Object.freeze({
        fields: Object.freeze({
            publisher: Object.freeze({ label: 'Imprint', show_in_parent: 'primary', type: 'date' }),
        }),
    });
    const item = Object.freeze({
        publisher: { invalid: true },
        type_config: config,
        date_display: '1908',
    });
    expect(() => readParentMetadata(item, true)).not.toThrow();
    expect(readParentMetadata(item, true)).toEqual({ primary: [], secondary: [] });
    expect(item.type_config).toBe(config);
});
it('keeps column and repeated custom keys distinct without silently dropping entries', () => {
    const result = readParentMetadata({
        publisher: 'Column',
        extra_data: { publisher: 'Custom' },
        type_config: {
            fields: { publisher: { label: 'Imprint', show_in_parent: 'primary' } },
            custom_fields: [
                { key: 'publisher', label: 'First', show_in_parent: 'primary' },
                { key: 'publisher', label: 'Second', show_in_parent: 'primary' },
            ],
        },
    });
    expect(result.primary.map((entry) => entry.value)).toEqual(['Column', 'Custom', 'Custom']);
    expect(new Set(result.primary.map((entry) => entry.key)).size).toBe(3);
});
it('reads parent metadata from the public projection a nested child row carries', () => {
    const child = {
        id: 2,
        title: 'Session',
        slug: 'session',
        type_config: {
            fields: {},
            custom_fields: [
                {
                    key: 'room',
                    label: 'Room',
                    type: 'text',
                    is_public: true,
                    show_in_parent: 'primary',
                },
                {
                    key: 'contact',
                    label: 'Contact',
                    type: 'text',
                    is_public: false,
                    show_in_parent: 'primary',
                },
                { key: 'internal', label: 'Internal', type: 'text', is_public: true },
            ],
        },
        // Contract shape from the item read service: extra_data is an object
        // holding only public fields shown in the parent. The private contact
        // and the unshown internal field are absent, not redacted in place.
        extra_data: { room: 'Main hall' },
    };
    const model = readItemStructure({
        id: 1,
        title: 'Course',
        hierarchy_included: true,
        structure: [child],
    });
    const node = model.nodes[0];
    if (!node) throw new Error('Missing nested structure fixture.');
    const parent = readParentMetadata(node.source);
    expect(parent.primary.map(({ label, value }) => ({ label, value }))).toEqual([
        { label: 'Room', value: 'Main hall' },
    ]);
    expect(parent.secondary).toEqual([]);
});

it('translates a seeded label on the unconfigured parent path', () => {
    const result = readParentMetadata(
        {
            extra_data: { edition: 'Second' },
            type_config: { custom_fields: [{ key: 'edition', label: 'Edition' }] },
        },
        true,
    );
    expect(result.secondary.map((entry) => entry.label)).toEqual(['Wydanie']);
});
