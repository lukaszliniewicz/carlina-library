import { describe, expect, it } from '@jest/globals';
import { readEditorReferenceAdditions } from '../editorReferences';
import type { RelatedMaterial } from '../../components/form/RelatedMaterials';
const reuse = (source: string): RelatedMaterial => ({
    title: 'Selected resource',
    source_type: 'library_item',
    source_value: source,
});
describe('reused item draft admission', () => {
    it('preserves selected order, deduplicates and does not infer a stored family', () => {
        const rows = [
            reuse('12'),
            { title: 'Normal child', source_type: 'file' as const, source_value: '' },
            reuse('11'),
            reuse('12'),
        ];
        const before = JSON.stringify(rows);
        expect(readEditorReferenceAdditions(rows)).toEqual({ ok: true, ids: [12, 11] });
        expect(JSON.stringify(rows)).toBe(before);
        expect(readEditorReferenceAdditions([])).toEqual({ ok: true, ids: [] });
    });
    it.each(['', '0', '-1', '01', '12junk', ' 12', '12\n', '1e2', '2.5', '9007199254740992'])(
        'refuses an unfinished or malformed selection before any partial additions %#',
        (value) => {
            expect(readEditorReferenceAdditions([reuse('11'), reuse(value)])).toEqual({
                ok: false,
                reason: 'choice',
            });
        },
    );
    it('bounds raw draft additions rather than silently truncating or hiding duplicate work', () => {
        expect(
            readEditorReferenceAdditions(Array.from({ length: 500 }, () => reuse('11'))),
        ).toEqual({ ok: true, ids: [11] });
        expect(
            readEditorReferenceAdditions(Array.from({ length: 501 }, () => reuse('11'))),
        ).toEqual({ ok: false, reason: 'limit' });
    });
});
