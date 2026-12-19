import { describe, expect, it } from '@jest/globals';
import { updateEditorImportedLink } from '../editorMedia';
import { draftRowKey, inheritDraftRow } from '../draftRowIdentity';
import type { FileFormat } from '../../components/form/FileFormats';
const link = (source: string): FileFormat => ({
    format: 'other',
    source_type: 'url',
    source_value: source,
});
describe('metadata source ownership', () => {
    it('composes successive queued imports and preserves nonserialized logical identity', () => {
        const first = link('https://publisher.example/first'),
            second = link('https://publisher.example/second');
        const initial = updateEditorImportedLink([], first, null);
        expect(initial).toEqual([first]);
        const next = updateEditorImportedLink(initial, second, first);
        expect(next).toEqual([second]);
        expect(draftRowKey(second)).toBe(draftRowKey(first));
        expect(Object.keys(second)).toEqual(['format', 'source_type', 'source_value']);
    });
    it('retains an intentional projection but never a changed value or newly-created lookalike', () => {
        const first = link('https://publisher.example/a'),
            candidate = link('https://publisher.example/b');
        const projected = inheritDraftRow(first, { ...first, language_code: 'pl' });
        expect(updateEditorImportedLink([projected], candidate, first)).toEqual([candidate]);
        const changed = inheritDraftRow(first, {
            ...first,
            source_value: 'https://manual.example/a',
        });
        expect(
            updateEditorImportedLink([changed], link('https://publisher.example/c'), first),
        ).toEqual([changed]);
        const lookalike = { ...first };
        expect(
            updateEditorImportedLink([lookalike], link('https://publisher.example/c'), first),
        ).toEqual([lookalike]);
    });
    it('a blocked import never gains ownership of a later manually added identical URL', () => {
        const file: FileFormat = { id: 42, format: 'epub', source_type: 'file', source_value: '' };
        const blocked = link('https://publisher.example/a');
        expect(updateEditorImportedLink([file], blocked, null)).toEqual([file]);
        const manual = link('https://publisher.example/a');
        expect(
            updateEditorImportedLink([manual], link('https://publisher.example/b'), blocked),
        ).toEqual([manual]);
    });
    it('retains saved identities, multiple rows, history and unowned empty URLs', () => {
        const original = link('https://publisher.example/a');
        const saved = { ...original, id: 42, source_metadata: { opaque: [0, false, null] } };
        const history: FileFormat = {
            ...link('https://publisher.example/history'),
            id: 43,
            readiness_status: 'quarantined',
        };
        for (const rows of [[saved], [original, history], [link('')]]) {
            expect(
                updateEditorImportedLink(rows, link('https://publisher.example/b'), original),
            ).toBe(rows);
        }
    });
});
