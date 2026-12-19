import { expect, it } from '@jest/globals';
import { readCatalogueLanguages, readCatalogueTypes } from '../catalogueMetadata';

const language = (patch: Record<string, unknown> = {}) => ({
    language_code: 'en',
    native_name: 'English',
    english_name: 'English',
    enabled: true,
    is_default: true,
    ...patch,
});
const type = (patch: Record<string, unknown> = {}) => ({
    slug: 'book',
    name: 'Books',
    media_type: 'document',
    logical_archetype: null,
    is_subsidiary: '0',
    show_in_catalogue: '1',
    type_config: null,
    ...patch,
});

it('copies enabled language choices from the native envelope without legacy aliases', () => {
    const row = language({ code: 'wrong', label: 'Wrong', unrelated: { private: true } });
    const result = readCatalogueLanguages({
        languages: [row, language({ language_code: 'de', enabled: false })],
    });
    row.native_name = 'Changed';
    expect(result).toEqual([{ code: 'en', label: 'English', isDefault: true }]);
    expect(readCatalogueLanguages({ languages: [] })).toEqual([]);
});

it.each([
    [{ native_name: null, english_name: 'English' }, 'English'],
    [{ native_name: false, english_name: 123 }, 'en'],
    [{ native_name: '', english_name: null, label: 'Legacy alias' }, 'en'],
])('does not stringify non-text language labels: %p', (patch, expected) => {
    expect(readCatalogueLanguages({ languages: [language(patch)] })[0]?.label).toBe(expected);
});

it.each([
    [],
    {},
    { languages: null },
    { languages: [language(), null] },
    { languages: [language(), language()] },
    { languages: [language({ language_code: undefined, code: 'en' })] },
    { languages: [language({ enabled: '1' })] },
    { languages: [language({ is_default: 1 })] },
])('refuses malformed language metadata as a whole: %p', (value) => {
    expect(() => readCatalogueLanguages(value)).toThrow('Invalid catalogue metadata');
});

it('retains native type flags, filters non-catalogue types and copies only consumed fields', () => {
    const icon = { icon: '  book  ', ignored: 'private' };
    const result = readCatalogueTypes([
        type({ type_config: icon, icon: 'legacy' }),
        type({ slug: 'hidden', show_in_catalogue: 0 }),
        type({ slug: 'child', is_subsidiary: 1 }),
        type({ slug: 'periodical-issue' }),
        type({
            slug: 'other',
            is_subsidiary: 2,
            show_in_catalogue: -1,
            type_config: '{"icon":"tickets-alt"}',
        }),
    ]);
    icon.icon = 'Changed';
    expect(result).toEqual([
        {
            slug: 'book',
            name: 'Books',
            media_type: 'document',
            logical_archetype: null,
            type_config: { icon: 'book' },
        },
        {
            slug: 'other',
            name: 'Books',
            media_type: 'document',
            logical_archetype: null,
            type_config: { icon: 'tickets-alt' },
        },
    ]);
    expect(readCatalogueTypes([])).toEqual([]);
});

it.each([null, '', '0', false, ['book'], { icon: 123 }, 'not-json'])(
    'ignores opaque or unconfigured icon cells without a top-level alias: %p',
    (configuration) => {
        expect(
            readCatalogueTypes([type({ type_config: configuration, icon: 'legacy' })])[0]
                ?.type_config,
        ).toBeNull();
    },
);

it.each([
    {},
    null,
    [type(), null],
    [type(), type()],
    [type({ slug: null })],
    [type({ media_type: {} })],
    [type({ is_subsidiary: false })],
    [type({ show_in_catalogue: '01' })],
    [type({ logical_archetype: {} })],
    [type({ type_config: undefined })],
])('refuses malformed type metadata as a whole: %p', (value) => {
    // Undefined is not a JSON cell, so a missing producer field is tested explicitly.
    if (Array.isArray(value) && value[0]?.type_config === undefined) delete value[0]?.type_config;
    expect(() => readCatalogueTypes(value)).toThrow('Invalid catalogue metadata');
});
