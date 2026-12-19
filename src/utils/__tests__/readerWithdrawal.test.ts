import { describe, expect, it } from '@jest/globals';
import type { FileFormat } from '../../components/form/FileFormats';
import { draftRowKey } from '../draftRowIdentity';
import { markEditorReaderWithdrawal, replaceEditorMain, selectEditorVideo } from '../editorMedia';
import {
    createFileCommandKey,
    isWithdrawnFromReaders,
    readVersionMetadata,
    withReaderWithdrawal,
} from '../readerWithdrawal';

const marker = { schema_version: 1, withdrawn_at: '2026-11-25 12:00:00', withdrawn_by: 8 };

describe('reader withdrawal marker', () => {
    it('reads the marker from stored JSON text or decoded metadata', () => {
        expect(
            isWithdrawnFromReaders({
                source_metadata: JSON.stringify({ reader_withdrawal_v1: marker }),
            }),
        ).toBe(true);
        expect(isWithdrawnFromReaders({ source_metadata: { reader_withdrawal_v1: marker } })).toBe(
            true,
        );
        expect(
            isWithdrawnFromReaders({ source_metadata: '{"epub_replacement":{"replaced_by":2}}' }),
        ).toBe(false);
        expect(isWithdrawnFromReaders({ source_metadata: '' })).toBe(false);
        expect(isWithdrawnFromReaders({})).toBe(false);
    });

    it('treats a damaged marker as withdrawn and broken metadata as empty, like the server', () => {
        expect(
            isWithdrawnFromReaders({ source_metadata: '{"reader_withdrawal_v1":"damaged"}' }),
        ).toBe(true);
        expect(isWithdrawnFromReaders({ source_metadata: '{not json' })).toBe(false);
        expect(readVersionMetadata('[1,2]')).toEqual({});
    });

    it('mirrors a commit in the stored shape and keeps other markers', () => {
        const text = '{"epub_replacement":{"replaced_by":2}}';
        const withdrawn = withReaderWithdrawal(text, '2026-11-25 12:00:00');
        expect(typeof withdrawn).toBe('string');
        expect(JSON.parse(withdrawn as string)).toEqual({
            epub_replacement: { replaced_by: 2 },
            reader_withdrawal_v1: { schema_version: 1, withdrawn_at: '2026-11-25 12:00:00' },
        });
        expect(JSON.parse(withReaderWithdrawal(withdrawn, null) as string)).toEqual({
            epub_replacement: { replaced_by: 2 },
        });
        expect(withReaderWithdrawal({ reader_withdrawal_v1: 'damaged', keep: true }, null)).toEqual(
            { keep: true },
        );
    });

    it('creates command keys the file commands accept', () => {
        const first = createFileCommandKey();
        expect(first).toMatch(/^[\x20-\x7E]{16,128}$/);
        expect(createFileCommandKey()).not.toBe(first);
    });
});

describe('editor media and withdrawn files', () => {
    const primary: FileFormat = {
        id: 20,
        format: 'epub',
        source_type: 'file',
        source_value: '',
        version_role: 'main',
        is_primary: 1,
    };
    const withdrawn: FileFormat = {
        id: 10,
        format: 'epub',
        source_type: 'file',
        source_value: '',
        version_role: 'main',
        is_primary: 0,
        source_metadata: JSON.stringify({ reader_withdrawal_v1: marker }),
    };

    it('never selects or promotes a withdrawn file, though it stays in the draft', () => {
        const replacement: FileFormat = {
            format: 'pdf',
            source_type: 'file',
            source_value: '',
            version_role: 'main',
        };
        const next = replaceEditorMain([withdrawn, primary], replacement);
        expect(next.map((row) => row.id)).toEqual([10, undefined]);
        expect(next[0]).toBe(withdrawn);
        expect(Number(next[0]!.is_primary)).toBe(0);
        expect(Number(next[1]!.is_primary)).toBe(1);
        const video: FileFormat = {
            ...withdrawn,
            format: 'MP4',
            source_type: 'google_drive',
            source_value: 'x',
        };
        expect(selectEditorVideo([video], 'archive')).toBeUndefined();
    });

    it('marks only the committed row and keeps its draft identity', () => {
        const rows = [primary, { ...withdrawn, source_metadata: '' }];
        const marked = markEditorReaderWithdrawal(rows, 10, '2026-11-25 12:00:00');
        expect(marked[0]).toBe(primary);
        expect(isWithdrawnFromReaders(marked[1]!)).toBe(true);
        expect(draftRowKey(marked[1]!)).toBe(draftRowKey(rows[1]!));
        expect(isWithdrawnFromReaders(markEditorReaderWithdrawal(marked, 10, null)[1]!)).toBe(
            false,
        );
    });
});
