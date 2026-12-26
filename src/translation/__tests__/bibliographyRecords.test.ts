import { describe, expect, test } from '@jest/globals';
import {
    bibliographyPayload,
    readBibliography,
    readBibliographyLanguages,
    readSourceVersions,
} from '../bibliographyRecords';
import { emptyProvenance, emptyRelation } from '../resourceTranslation';
import { noRights } from '../../editions/rights';
const state = () => ({
    item_id: 11,
    expected_revision: 5,
    language_codes: ['en', 'fr'],
    relations: [{ ...emptyRelation(), source_item_id: 77, source_version_id: 5 }],
    provenance: emptyProvenance(),
    translation_group_id: 'unconsumed-group',
});
const descriptor = () => ({
    item_id: 77,
    metadata_only: false,
    versions: [
        {
            id: 5,
            label: 'Scan',
            file_type: 'pdf',
            language_codes: ['de'],
            reader_url: '/not-consumed',
            source_value: 'private-locator',
        },
    ],
});

describe('current bibliography input records', () => {
    test('copies only consumed fields, preserves external zero and admits no partial relation list', () => {
        const input = state();
        input.relations.push({
            ...emptyRelation(),
            source_item_id: 0,
            source_citation: 'Estate papers',
        });
        const result = readBibliography(input, 11);
        expect(result).toEqual({
            item_id: 11,
            expected_revision: 5,
            language_codes: ['en', 'fr'],
            relations: input.relations,
            provenance: emptyProvenance(),
            rights: noRights(),
        });
        input.language_codes[0] = 'changed';
        input.provenance.authorisation.basis = 'changed';
        input.relations[0] = emptyRelation();
        expect(result.language_codes).toEqual(['en', 'fr']);
        expect(result.relations[0]?.source_item_id).toBe(77);
        expect(result.provenance.authorisation.basis).toBe('');
        expect(result).not.toHaveProperty('translation_group_id');
    });
    test('does not add a read cap or silently truncate current relations', () => {
        const relations = Array.from({ length: 64 }, (_, index) => ({
            ...emptyRelation(),
            source_item_id: index + 1,
        }));
        expect(readBibliography({ ...state(), relations }, 11).relations).toEqual(relations);
    });
    test.each([
        null,
        [],
        {},
        { ...state(), item_id: 12 },
        { ...state(), item_id: '11' },
        { ...state(), expected_revision: '5' },
        { ...state(), expected_revision: true },
        { ...state(), language_codes: {} },
        { ...state(), language_codes: ['en', 2] },
        { ...state(), relations: {} },
        { ...state(), relations: [{ ...emptyRelation(), source_item_id: '77' }] },
        { ...state(), relations: [emptyRelation(), null] },
        { ...state(), relations: [{ ...emptyRelation(), relation_type: 'invented' }] },
        { ...state(), relations: [{ ...emptyRelation(), source_scope: 'chapter' }] },
        { ...state(), relations: [{ ...emptyRelation(), source_version_id: -1 }] },
        { ...state(), relations: [{ ...emptyRelation(), source_citation: {} }] },
        { ...state(), provenance: {} },
        { ...state(), provenance: { ...emptyProvenance(), authorisation: [] } },
        { ...state(), provenance: { ...emptyProvenance(), prepared_by: false } },
    ])('refuses malformed consumed values instead of coercing defaults: %#', (input) => {
        expect(() => readBibliography(input, 11)).toThrow();
    });
    test('PATCH serialization contains only the allowed fields and no draft identity', () => {
        const draft = { ...emptyRelation(), draftKey: 'client-only', unrelated: true };
        const payload = bibliographyPayload({ ...state(), relations: [draft], rights: null });
        expect(payload).toEqual({
            expected_revision: 5,
            language_codes: ['en', 'fr'],
            relations: [emptyRelation()],
            provenance: emptyProvenance(),
        });
        expect(JSON.stringify(payload)).not.toContain('client-only');
    });
    test('the stated rights are read, and sent only when they were changed', () => {
        const rights = { basis: 'permission', from: 'The estate', date: '', note: '' };
        expect(readBibliography(state(), 11).rights.basis).toBe('');
        expect(readBibliography({ ...state(), rights }, 11).rights).toEqual(rights);
        const changed = { basis: 'own' as const, from: 'left over', date: '1999', note: ' Ours ' };
        expect(bibliographyPayload({ ...state(), rights: changed }).rights).toEqual({
            basis: 'own',
            from: '',
            date: '',
            note: 'Ours',
        });
    });
});

describe('source version discovery records', () => {
    test('does not consume links/locators or infer another content grant', () => {
        const input = descriptor();
        const result = readSourceVersions(input, 77);
        expect(result).toEqual({
            itemId: 77,
            metadataOnly: false,
            versions: [{ id: 5, label: 'Scan', file_type: 'pdf', language_codes: ['de'] }],
        });
        input.versions[0]?.language_codes.push('changed');
        expect(result.versions[0]?.language_codes).toEqual(['de']);
    });
    test.each([true, false])(
        'an explicit empty discovery result stays empty: metadata_only=%s',
        (metadataOnly) => {
            expect(
                readSourceVersions({ item_id: 77, metadata_only: metadataOnly, versions: [] }, 77)
                    .versions,
            ).toEqual([]);
        },
    );
    test('a metadata-only source with link-only versions offers no pinnable version', () => {
        // The server shape for an item whose only main version is an external link.
        const result = readSourceVersions(
            {
                item_id: 77,
                metadata_only: true,
                versions: [
                    {
                        id: 5,
                        label: 'Publisher page',
                        file_type: 'url',
                        language_codes: ['en'],
                        reader_url: null,
                        download_url: null,
                        external_url: 'https://example.org/book',
                    },
                ],
            },
            77,
        );
        expect(result.metadataOnly).toBe(true);
        expect(result.versions).toEqual([]);
    });
    test.each([
        null,
        {},
        { ...descriptor(), item_id: 78 },
        { ...descriptor(), item_id: '77' },
        { ...descriptor(), metadata_only: 1 },
        { ...descriptor(), versions: null },
        {
            ...descriptor(),
            versions: [{ id: '5', label: 'Scan', file_type: 'pdf', language_codes: [] }],
        },
        { ...descriptor(), versions: [{ id: 5, label: {}, file_type: 'pdf', language_codes: [] }] },
        {
            ...descriptor(),
            versions: [{ id: 5, label: 'Scan', file_type: 'pdf', language_codes: ['en', {}] }],
        },
        { ...descriptor(), versions: [...descriptor().versions, ...descriptor().versions] },
    ])('never publishes malformed or ambiguous choices: %#', (input) => {
        expect(() => readSourceVersions(input, 77)).toThrow();
    });
});

describe('current language registry options', () => {
    test('uses the current envelope/code fields and nullable scalar names', () => {
        expect(
            readBibliographyLanguages({
                languages: [
                    { language_code: 'en', native_name: 'English', english_name: 'English' },
                    { language_code: 'pl', native_name: null, english_name: 'Polish' },
                    { language_code: 'fr', native_name: '', english_name: null },
                    { language_code: 'ab', native_name: 123, english_name: null },
                ],
            }),
        ).toEqual([
            { code: 'en', label: 'English' },
            { code: 'pl', label: 'Polish' },
            { code: 'fr', label: 'fr' },
            { code: 'ab', label: '123' },
        ]);
        expect(readBibliographyLanguages({ languages: [] })).toEqual([]);
    });
    test.each([
        [],
        {},
        { languages: ['en'] },
        { languages: [{ code: 'en', label: 'English' }] },
        { languages: [{ language: 'en', native_name: 'English', english_name: 'English' }] },
        { languages: [{ language_code: 'en', native_name: {}, english_name: 'English' }] },
        {
            languages: [
                { language_code: 'en_US', native_name: 'English', english_name: 'English' },
            ],
        },
        {
            languages: [
                { language_code: 'en', native_name: '', english_name: '' },
                { language_code: 'EN', native_name: '', english_name: '' },
            ],
        },
    ])('rejects malformed registry entries and unproduced aliases: %#', (input) => {
        expect(() => readBibliographyLanguages(input)).toThrow();
    });
});
