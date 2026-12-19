import { describe, expect, test } from '@jest/globals';
import { readEditorMaterials } from '../editorTreeResponse';
import {
    editorChildPayload,
    editorVersionPayload,
    readEditorSaveResponse,
} from '../editorSavePayload';
import { nativeEditorMaterial, nativeEditorVersion } from '../test-fixtures/editorItemFixtures';
import { draftRowKey } from '../../../utils/draftRowIdentity';

describe('owned editable tree and canonical submission', () => {
    test('keeps child status, language, identities and credits while omitting response fields recursively', () => {
        const extra = [0, { source_type: 'printed label', sharing_token: 'opaque metadata' }];
        const sourceMetadata = { language: 'printed language', replaced_by: null };
        const child = nativeEditorMaterial({
            id: '45',
            title: 'Current child',
            status: 'draft',
            language_code: 'de',
            source_type: 'url',
            source_value: 'stale item alias',
            is_encrypted: '1',
            sharing_token: 'not an editable field',
            future_column: { private: true },
            extra_data: extra,
            authors: [
                {
                    id: '31',
                    name: 'Shared profile',
                    role: 'translator',
                    display_name: null,
                    bio: 'Must not replay',
                },
            ],
            versions: [
                nativeEditorVersion({
                    id: '71',
                    is_encrypted: '0',
                    language_code: null,
                    source_metadata: sourceMetadata,
                }),
            ],
            auxiliary: [
                nativeEditorMaterial({
                    id: '46',
                    title: 'Handout',
                    language_code: 'pl',
                    authors: [{ id: 32, name: 'Shared editor', role: 'editor', display_name: '0' }],
                }),
            ],
        });
        const before = JSON.stringify(child);
        const [draft] = readEditorMaterials([child]);
        if (!draft) throw new Error('Missing decoded child.');
        const identity = draftRowKey(draft);
        expect(draft).toMatchObject({
            id: 45,
            status: 'draft',
            language: 'de',
            source_type: 'file',
            source_value: 'public/items/document.pdf',
            is_encrypted: false,
        });
        expect(draft.auxiliary?.[0]?.language).toBe('pl');
        expect(draft.savedVersionIds).toEqual([71]);
        expect(draft.extra_data).toBe(extra);
        const payload = JSON.parse(JSON.stringify(editorChildPayload(draft)));
        expect(payload).toMatchObject({
            item_id: 45,
            title: 'Current child',
            status: 'draft',
            type_term_id: 9,
            type_slug: 'session',
            language_code: 'de',
            authors: [{ author_id: 31, role: 'translator', display_name: null }],
            versions: [
                {
                    id: 71,
                    is_encrypted: false,
                    language_code: null,
                    source_metadata: sourceMetadata,
                },
            ],
            delete_versions: [],
            auxiliary: [
                {
                    item_id: 46,
                    language_code: 'pl',
                    authors: [{ author_id: 32, role: 'editor', display_name: '0' }],
                },
            ],
        });
        expect(payload.authors).toEqual([
            { author_id: 31, role: 'translator', display_name: null },
        ]);
        for (const node of [payload, payload.auxiliary[0]]) {
            for (const key of [
                'id',
                'source_type',
                'source_value',
                'language',
                'sharing_token',
                'future_column',
                'savedVersionIds',
            ])
                expect(node).not.toHaveProperty(key);
        }
        expect(payload.versions[0]).not.toHaveProperty('item_id');
        expect(payload.versions[0]).not.toHaveProperty('date_created');
        expect(payload.extra_data).toEqual(extra);
        expect(editorChildPayload(draft).extra_data).toBe(extra);
        expect(draftRowKey(draft)).toBe(identity);
        expect(JSON.stringify(child)).toBe(before);
    });

    test('nested reused-item choices never become empty child records', () => {
        const payload = editorChildPayload({
            title: 'Unit',
            type_slug: 'session',
            source_type: 'file',
            source_value: '',
            auxiliary: [
                {
                    title: 'Linked target',
                    source_type: 'library_item',
                    source_value: '12',
                },
                {
                    title: 'Owned handout',
                    source_type: 'file',
                    source_value: '',
                },
            ],
        });
        expect(payload.auxiliary).toHaveLength(1);
        expect(payload.auxiliary[0]).toMatchObject({ title: 'Owned handout', item_id: 0 });
    });

    test('retains omission for new-child inheritance and only saved owning IDs become deletions', () => {
        const payload = editorChildPayload({
            title: 'New child',
            source_type: 'file',
            source_value: '',
            savedVersionIds: [71, 72],
            versions: [
                { id: 72, format: 'pdf', source_type: 'file', source_value: '' },
                { id: 99, format: 'pdf', source_type: 'file', source_value: '' },
            ],
        });
        const wire = JSON.parse(JSON.stringify(payload));
        expect(wire).toMatchObject({
            item_id: 0,
            delete_versions: [71],
            structure: [],
            auxiliary: [],
        });
        for (const field of ['authors', 'status', 'language_code', 'extra_data', 'date_end'])
            expect(wire).not.toHaveProperty(field);
    });

    test.each([
        'id',
        'title',
        'status',
        'type_term_id',
        'type_slug',
        'language_code',
        'versions',
        'authors',
        'structure',
        'auxiliary',
        'publisher',
        'extra_data',
    ])('refuses unobserved child %s instead of replaying a partial tree', (field) => {
        const child = nativeEditorMaterial({});
        delete child[field];
        expect(() => readEditorMaterials([child])).toThrow();
    });
    test.each([
        null,
        [],
        { id: '45tail' },
        { authors: {} },
        { language_code: {} },
        { structure: [null] },
        { auxiliary: [{ title: 'Incomplete descendant' }] },
        { date_end: [] },
    ])('refuses malformed consumed tree cells %j', (value) =>
        expect(() =>
            readEditorMaterials([
                value && typeof value === 'object' && !Array.isArray(value)
                    ? nativeEditorMaterial(value)
                    : value,
            ]),
        ).toThrow(),
    );
    test('never submits unowned per-version aliases or columns and preserves opaque metadata', () => {
        const metadata = { language: null, source_type: 'citation' };
        const version = Object.assign(
            { format: 'epub', source_type: 'file', source_value: '', source_metadata: metadata },
            { language: 'retired alias', future_column: true },
        );
        const payload = editorVersionPayload(version);
        expect(payload.file_type).toBe('epub');
        expect(payload.source_metadata).toBe(metadata);
        expect(payload).not.toHaveProperty('language');
        expect(payload).not.toHaveProperty('future_column');
    });
});

describe('save completion admission', () => {
    test('uses only a positive native identity and an observed status', () => {
        expect(
            readEditorSaveResponse({ id: 23, status: 'pending', permalink: 'ignored' }, 23),
        ).toEqual({ id: 23, status: 'pending' });
        expect(readEditorSaveResponse({ id: 71, status: 'draft' })).toEqual({
            id: 71,
            status: 'draft',
        });
    });
    test.each([
        null,
        [],
        {},
        { id: '23', status: 'publish' },
        { id: 24, status: 'publish' },
        { id: 23 },
        { id: 23, status: {} },
        { id: 23, status: '' },
    ])('does not infer completion from %j', (value) =>
        expect(readEditorSaveResponse(value, 23)).toBeNull(),
    );
});
