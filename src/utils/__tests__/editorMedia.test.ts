import { describe, expect, it } from '@jest/globals';
import type { FileFormat } from '../../components/form/FileFormats';
import { draftRowKey, inheritDraftRow } from '../draftRowIdentity';
import {
    removedVersionIds,
    replaceEditorMain,
    replaceEditorTextTracks,
    selectEditorTextTracks,
    selectEditorVideo,
    updateVideoVersions,
    versionIds,
} from '../editorMedia';

const youtube: FileFormat = {
    id: 10,
    format: 'video',
    source_type: 'youtube',
    source_value: 'abcdefghijk',
    version_role: 'main',
    is_primary: 1,
};
const archive: FileFormat = {
    id: 20,
    format: 'MP4',
    source_type: 'google_drive',
    source_value: 'archive',
    version_role: 'main',
};
const subtitle: FileFormat = {
    id: 30,
    format: 'vtt',
    source_type: 'file',
    source_value: 'captions',
    version_role: 'subtitle',
};
const history: FileFormat = { ...archive, id: 40, superseded_by: 20, is_primary: 1 };
const dub: FileFormat = { ...youtube, id: 50, version_role: 'dub' };
const failed: FileFormat = { ...archive, id: 60, readiness_status: 'failed', is_primary: 1 };

function present<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing native editor-media fixture row');
    return value;
}

describe('canonical editor media intent', () => {
    it('retains local ownership through track projections and canonical replacement without serializing it', () => {
        const key = draftRowKey(subtitle);
        const track = present(selectEditorTextTracks([subtitle], 'subtitle')[0]);
        expect(draftRowKey(track)).toBe(key);
        const edited = inheritDraftRow(track, { ...track, language: 'de' });
        const row = present(replaceEditorTextTracks([subtitle], 'subtitle', [edited])[0]);
        expect(draftRowKey(row)).toBe(key);
        expect(draftRowKey(present(selectEditorTextTracks([row], 'subtitle')[0]))).toBe(key);
        expect(Object.getOwnPropertySymbols(row)).toEqual([]);
        expect(JSON.stringify(row)).not.toContain('draft-row-');
        const external = present(selectEditorTextTracks([{ ...subtitle }], 'subtitle')[0]);
        expect(draftRowKey(external)).not.toBe(key);
    });

    it('retains the local owner when a channel preference copies an existing row', () => {
        const key = draftRowKey(archive);
        const next = updateVideoVersions([archive], { youtube_id: 'AbCdEf_1-23' }, 'en');
        expect(draftRowKey(present(selectEditorVideo(next, 'archive')))).toBe(key);
    });

    it('edits caption language without changing source identity or retained history', () => {
        const original = {
            ...subtitle,
            language_code: 'en',
            source_hash: 'checked-byte-identity',
            source_version_id: 12,
            timeline_group: 'original-edit',
            source_metadata: { provenance: 'retained' },
        };
        const older = { ...subtitle, id: 31, superseded_by: 30 };
        const failedCaption = { ...subtitle, id: 32, readiness_status: 'quarantined' };
        const versions = [youtube, original, older, failedCaption, history];
        const tracks = selectEditorTextTracks(versions, 'subtitle');
        expect(tracks).toHaveLength(1);
        const result = replaceEditorTextTracks(versions, 'subtitle', [
            { ...present(tracks[0]), language: 'de' },
        ]);
        expect(result.find((version) => version.id === 30)).toMatchObject({
            ...original,
            language_code: 'de',
        });
        expect(result.find((version) => version.id === 30)).not.toHaveProperty('language');
        expect(result).toEqual(expect.arrayContaining([youtube, older, failedCaption, history]));
        expect(removedVersionIds([10, 30, 31, 32, 40], result)).toEqual([]);
        expect(original.language_code).toBe('en');
    });

    it('replaces or clears caption uploads without reusing the old source or deleting staged IDs', () => {
        const tracks = selectEditorTextTracks([subtitle], 'subtitle');
        const replaced = replaceEditorTextTracks([archive, subtitle, history], 'subtitle', [
            {
                ...present(tracks[0]),
                id: 99,
                file_name: 'new.vtt',
            },
        ]);
        expect(replaced.find((version) => version.id === 99)).toMatchObject({
            source_type: 'file',
            source_value: '',
            version_role: 'subtitle',
            file_type: 'text/vtt',
        });
        expect(removedVersionIds([20, 30, 40], replaced)).toEqual([30]);
        const cleared = replaceEditorTextTracks(replaced, 'subtitle', [
            {
                ...present(selectEditorTextTracks(replaced, 'subtitle')[0]),
                id: undefined,
                file_name: '',
            },
        ]);
        expect(cleared.find((version) => version.version_role === 'subtitle')).toMatchObject({
            id: undefined,
            source_type: 'file',
            source_value: '',
        });
        expect(removedVersionIds([20, 30, 40], cleared)).toEqual([30]);
        const removed = replaceEditorTextTracks(cleared, 'subtitle', []);
        expect(removed).toEqual([archive, history]);
    });

    it('keeps transcript uploads distinct from subtitle and main media', () => {
        const result = replaceEditorTextTracks([archive, subtitle, history], 'transcript', [
            {
                id: 98,
                language: 'fr',
                file_name: 'transcript.pdf',
            },
        ]);
        expect(result.find((version) => version.id === 98)).toMatchObject({
            version_role: 'transcript',
            file_type: 'pdf',
            language_code: 'fr',
            source_type: 'file',
        });
        expect(result).toEqual(expect.arrayContaining([archive, subtitle, history]));
        expect(removedVersionIds([20, 30, 40], result)).toEqual([]);
    });

    it('selects the separate ready nonsuperseded archive even when YouTube is primary', () => {
        expect(selectEditorVideo([youtube, history, failed, archive, dub], 'archive')).toBe(
            archive,
        );
        expect(selectEditorVideo([dub, youtube], 'youtube')).toBe(youtube);
        expect(
            selectEditorVideo(
                [
                    {
                        ...archive,
                        source_metadata: JSON.stringify({ pdf_replacement: { replaced_by: 99 } }),
                    },
                ],
                'archive',
            ),
        ).toBeUndefined();
    });

    it('replaces a source identity with a new row and explicitly changes the preferred primary', () => {
        const result = updateVideoVersions(
            [youtube, archive, subtitle, history, dub, failed],
            { youtube_id: 'ZYXWVUTSRQP' },
            'ja',
        );
        expect(result.find((v) => v.id === 10)).toMatchObject({
            source_value: 'abcdefghijk',
            is_primary: 0,
        });
        expect(result.find((v) => v.source_value === 'ZYXWVUTSRQP')).toMatchObject({
            language_code: 'ja',
            is_primary: 1,
            readiness_status: 'ready',
        });
        expect(result.find((v) => v.source_value === 'ZYXWVUTSRQP')?.id).toBeUndefined();
        expect(result.find((v) => v.id === 50)?.is_primary).toBe(0);
        expect(result).toEqual(expect.arrayContaining([subtitle, history, failed]));
        expect(removedVersionIds([10, 20, 30, 40, 50, 60], result)).toEqual([]);
    });

    it('preserves an incomplete manual draft and does not accumulate unsaved YouTube replacements', () => {
        expect(updateVideoVersions([youtube, archive], { youtube_id: 'abc' }, 'und')).toEqual([
            youtube,
            archive,
        ]);
        const first = updateVideoVersions([youtube], { youtube_id: 'ZYXWVUTSRQP' }, 'und');
        const second = updateVideoVersions(first, { youtube_id: '12345678901' }, 'und');
        expect(second.map((v) => v.source_value)).toEqual(['abcdefghijk', '12345678901']);
    });

    it('clears only the selected stream, preserves other roles/history and records exact saved deletion', () => {
        const result = updateVideoVersions(
            [youtube, archive, subtitle, history, dub, failed],
            { youtube_id: '' },
            'und',
        );
        expect(result).toEqual(expect.arrayContaining([subtitle, history, failed]));
        expect(result.find((v) => v.id === 50)).toMatchObject({ version_role: 'dub' });
        expect(selectEditorVideo(result, 'archive')?.is_primary).toBe(1);
        expect(removedVersionIds([10, 20, 30, 40, 50, 60], result)).toEqual([10]);
    });

    it('replaces both channels without losing subtitles or making staged IDs item deletion targets', () => {
        const saved = versionIds([youtube, archive, subtitle]);
        const first = updateVideoVersions(
            [youtube, archive, subtitle],
            { youtube_id: 'ZYXWVUTSRQP', file_id: 70, file_name: 'first.mp4' },
            'en',
        );
        const second = updateVideoVersions(first, { file_id: 80, file_name: 'second.mp4' }, 'en');
        expect(second).toContain(subtitle);
        expect(selectEditorVideo(second, 'youtube')?.source_value).toBe('ZYXWVUTSRQP');
        expect(selectEditorVideo(second, 'archive')?.id).toBe(80);
        expect(removedVersionIds(saved, second)).toEqual([20]);
        const cleared = updateVideoVersions(second, { file_name: '' }, 'en');
        expect(removedVersionIds(saved, cleared)).toEqual([20]);
        expect(cleared.some((v) => v.id === 70 || v.id === 80)).toBe(false);
    });

    it('deduplicates an archive reselected by ID and cancels deletion when a saved row is re-added', () => {
        const result = updateVideoVersions(
            [youtube, archive, subtitle],
            { file_id: 20, file_name: 'same.mp4' },
            'und',
        );
        expect(result.filter((v) => v.id === 20)).toHaveLength(1);
        expect(removedVersionIds([10, 20, 20, 30], result)).toEqual([]);
    });

    it('auxiliary replacement preserves unrelated versions and clearing an unsaved row removes it', () => {
        const replacement: FileFormat = {
            format: 'pdf',
            source_type: 'url',
            source_value: 'https://example.test/new.pdf',
            version_role: 'main',
        };
        const result = replaceEditorMain([archive, subtitle, history], replacement);
        expect(result).toEqual([subtitle, history, { ...replacement, is_primary: 1 }]);
        expect(removedVersionIds([20, 30, 40], result)).toEqual([20]);
        expect(replaceEditorMain([replacement, subtitle])).toEqual([subtitle]);
    });
});
