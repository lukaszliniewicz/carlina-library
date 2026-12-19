import { describe, expect, test } from '@jest/globals';
import { readEditorItemEnvelope } from '../editorItemEnvelope';
import { nativeEditorItem } from '../test-fixtures/editorItemFixtures';

describe('observed item edit envelope', () => {
    test('uses canonical term identities and preserves source order, duplicates and opaque rows', () => {
        const author = { id: '12', name: 'A contributor' };
        const version = { id: '40', source_metadata: { retained: [0, false, null] } };
        const child = { id: '55', extra_data: { untouched: false } };
        const source = nativeEditorItem(5, {
            content_revision: '7',
            parent_id: '9',
            status: 'draft',
            terms: {
                type: [{ term_id: '5' }, { term_id: 7 }],
                content_category: [{ term_id: '8' }, { term_id: 2 }, { term_id: '8' }],
            },
            collections: ['4', 1, '4'],
            authors: [author],
            versions: [version],
            structure: [child],
            type_term_id: 999,
            taxonomies: { type: 999, content_category: [999] },
        });
        const before = JSON.stringify(source);
        const result = readEditorItemEnvelope(source, 23);
        expect(result).toMatchObject({
            revision: 7,
            parentId: 9,
            status: 'draft',
            typeId: '5',
            categories: [8, 2, 8],
            collections: [4, 1, 4],
        });
        expect(result.authors).not.toBe(source.authors);
        expect(result.authors[0]).toBe(author);
        expect(result.versions[0]).toBe(version);
        expect(result.structure[0]).toBe(child);
        expect(JSON.stringify(source)).toBe(before);
    });

    test('admits the native empty PHP term map and observed empty families', () => {
        expect(readEditorItemEnvelope(nativeEditorItem(null, {}), 23)).toEqual({
            revision: 7,
            parentId: '',
            status: 'publish',
            typeId: '',
            categories: [],
            collections: [],
            authors: [],
            versions: [],
            structure: [],
            auxiliary: [],
        });
    });
    test.each([false, 'false', null])(
        'refuses an explicitly omitted or malformed hierarchy marker %j before creating a draft',
        (hierarchyIncluded) => {
            const source = nativeEditorItem(5, { hierarchy_included: hierarchyIncluded });
            const before = JSON.stringify(source);
            expect(() => readEditorItemEnvelope(source, 23)).toThrow();
            expect(JSON.stringify(source)).toBe(before);
        },
    );
    test.each([
        'parent_id',
        'status',
        'terms',
        'collections',
        'authors',
        'versions',
        'structure',
        'auxiliary',
    ])('refuses an unobserved %s family or selector', (key) => {
        const source = nativeEditorItem(5, {});
        delete source[key];
        expect(() => readEditorItemEnvelope(source, 23)).toThrow();
    });
    test.each(['collections', 'authors', 'versions', 'structure', 'auxiliary'])(
        'refuses a malformed %s container',
        (key) =>
            expect(() => readEditorItemEnvelope(nativeEditorItem(5, { [key]: {} }), 23)).toThrow(),
    );
    test.each([null, 'terms', [{ term_id: 5 }]])('refuses a malformed term map %j', (terms) =>
        expect(() => readEditorItemEnvelope(nativeEditorItem(5, { terms }), 23)).toThrow(),
    );
    test.each([undefined, null, '', ' ', [], {}, true])(
        'refuses an unavailable status %j',
        (status) =>
            expect(() => readEditorItemEnvelope(nativeEditorItem(5, { status }), 23)).toThrow(),
    );
    test.each([0, '0', 12, '12'])('admits an exact parent identity %j', (parentId) =>
        expect(
            readEditorItemEnvelope(nativeEditorItem(5, { parent_id: parentId }), 23).parentId,
        ).toBe(Number(parentId) || ''),
    );
    test.each([null, '', true, false, '12tail', '012', -1, 1.5, {}])(
        'refuses an unsupported parent identity %j',
        (parentId) =>
            expect(() =>
                readEditorItemEnvelope(nativeEditorItem(5, { parent_id: parentId }), 23),
            ).toThrow(),
    );
    test.each([true, false, 0, -1, 1.5, ' 7 ', '7tail', {}, null, undefined])(
        'keeps the existing no-save revision outcome for %j',
        (revision) =>
            expect(
                readEditorItemEnvelope(nativeEditorItem(5, { content_revision: revision }), 23)
                    .revision,
            ).toBeNull(),
    );
    test.each([
        0,
        '0',
        '01',
        ' 1',
        '1\n',
        '1e2',
        '1tail',
        true,
        false,
        [],
        {},
        Number.MAX_SAFE_INTEGER + 1,
    ])('rejects a lossy or nonpositive collection identity %j', (id) =>
        expect(() =>
            readEditorItemEnvelope(nativeEditorItem(5, { collections: [id] }), 23),
        ).toThrow(),
    );
    test.each([
        { type: [{ id: 5 }] },
        { type: [{ term_id: 5 }, { term_id: '7tail' }] },
        { type: { term_id: 5 } },
        { content_category: [4] },
        { content_category: [{ term_id: '4tail' }] },
        { content_category: null },
    ])('rejects malformed consumed term identities %j', (terms) =>
        expect(() => readEditorItemEnvelope(nativeEditorItem(5, { terms }), 23)).toThrow(),
    );
    test.each([24, '23', null, true])('refuses a wrong root identity %j', (id) =>
        expect(() => readEditorItemEnvelope(nativeEditorItem(5, { id }), 23)).toThrow(),
    );
});
