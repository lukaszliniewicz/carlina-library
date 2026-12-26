import type { FileFormat } from '../components/form/FileFormats';
import type { EditionRecord } from '../editions/edition';
import { draftRowKey, inheritDraftRow } from './draftRowIdentity';
import {
    READER_WITHDRAWAL_KEY,
    readVersionMetadata,
    withReaderWithdrawal,
} from './readerWithdrawal';

export interface VideoMediaChanges {
    youtube_id?: string;
    file_id?: number | undefined;
    file_name?: string | undefined;
}

export type EditorTextTrack = Partial<FileFormat> & { language: string };
export type EditorTextRole = 'subtitle' | 'transcript';

export const isYoutubeIdentity = (value: string): boolean =>
    /^[A-Za-z0-9_-]{11}$/.test(value.trim());

export const versionIds = (versions: readonly FileFormat[]): number[] =>
    versions
        .map((version) => Number(version.id))
        .filter((id) => Number.isSafeInteger(id) && id > 0);

/** Only saved item-owned identities can become full-form deletion requests. */
export const removedVersionIds = (
    savedIds: readonly number[],
    versions: readonly FileFormat[],
): number[] => {
    const retained = new Set(versionIds(versions));
    return [...new Set(savedIds)].filter((id) => !retained.has(id));
};

/** Withdrawn files stay in the draft but are never selected or made primary here. */
const isCurrent = (version: FileFormat): boolean => {
    if ((version.readiness_status || 'ready') !== 'ready' || Number(version.superseded_by) > 0)
        return false;
    const metadata = readVersionMetadata(version.source_metadata);
    if (READER_WITHDRAWAL_KEY in metadata) return false;
    const replacement = metadata.pdf_replacement;
    if (replacement && typeof replacement === 'object' && 'replaced_by' in replacement)
        return !(Number(replacement.replaced_by) > 0);
    return true;
};

const isMain = (version: FileFormat): boolean => (version.version_role || 'main') === 'main';

/** Mirror a committed withdraw (timestamp) or reinstate (null) into the saved row's draft. */
export const markEditorReaderWithdrawal = (
    versions: readonly FileFormat[],
    versionId: number,
    withdrawnAt: string | null,
): FileFormat[] =>
    versions.map((version) =>
        Number(version.id) === versionId
            ? inheritDraftRow(version, {
                  ...version,
                  source_metadata: withReaderWithdrawal(version.source_metadata, withdrawnAt),
              })
            : version,
    );

/** An edition that waited is offered to readers now. */
export const adoptPublishedEdition = (
    versions: readonly FileFormat[],
    versionId: number,
    edition: EditionRecord,
): FileFormat[] =>
    versions.map((version) =>
        Number(version.id) === versionId
            ? inheritDraftRow(version, { ...version, readiness_status: 'ready', edition })
            : version,
    );

/** Put a file that was copied into the Library in the place of the one read from its source. */
export const adoptEditorCopy = (
    versions: readonly FileFormat[],
    copied: FileFormat,
): FileFormat[] =>
    versions.map((version) =>
        Number(version.id) === copied.id
            ? inheritDraftRow(version, {
                  // What somebody has typed into the row and not saved yet stays.
                  ...version,
                  source_type: copied.source_type,
                  source_value: copied.source_value,
                  is_encrypted: copied.is_encrypted ?? false,
                  provider_managed: copied.provider_managed ?? true,
                  source_metadata: copied.source_metadata,
              })
            : version,
    );

export const selectEditorTextTracks = (
    versions: readonly FileFormat[],
    role: EditorTextRole,
): EditorTextTrack[] =>
    versions
        .filter((version) => version.version_role === role && isCurrent(version))
        .map((version) =>
            inheritDraftRow(version, {
                ...version,
                language: version.language_code || 'und',
                file_name: version.file_name || version.original_filename,
            }),
        );

/** Uploaded file IDs replace a source; language edits preserve its saved identity. */
export const replaceEditorTextTracks = (
    versions: readonly FileFormat[],
    role: EditorTextRole,
    tracks: readonly EditorTextTrack[],
): FileFormat[] => {
    const editable = versions.filter(
        (version) => version.version_role === role && isCurrent(version),
    );
    const editableSet = new Set(editable);
    const byId = new Map(editable.map((version) => [Number(version.id), version]));
    const retained = versions.filter((version) => !editableSet.has(version));
    return [
        ...retained,
        ...tracks.map((track): FileFormat => {
            const id = Number(track.id);
            const existing = id > 0 ? byId.get(id) : undefined;
            const filename = track.file_name || track.original_filename;
            const format =
                role === 'subtitle'
                    ? 'vtt'
                    : filename?.split('.').pop()?.toLowerCase() || 'document';
            return inheritDraftRow(track, {
                ...(existing || {
                    format,
                    file_type: role === 'subtitle' ? 'text/vtt' : format,
                    source_type: 'file' as const,
                    source_value: '',
                    timeline_group: 'original',
                }),
                id: Number.isSafeInteger(id) && id > 0 ? id : undefined,
                file_name: track.file_name,
                original_filename: track.file_name || existing?.original_filename,
                version_role: role,
                language_code: track.language || 'und',
            });
        }),
    ];
};

const priority = (left: FileFormat, right: FileFormat): number =>
    Number(Boolean(Number(right.is_primary))) - Number(Boolean(Number(left.is_primary))) ||
    (Number(left.id) || Number.MAX_SAFE_INTEGER) - (Number(right.id) || Number.MAX_SAFE_INTEGER);

/** Recommendations edit a current main URL, never an arbitrary first media row. */
export const selectEditorRecommendationLink = (
    versions: readonly FileFormat[],
): FileFormat | undefined =>
    versions
        .filter((version) => isMain(version) && isCurrent(version) && version.source_type === 'url')
        .sort(priority)[0];

/** Syntactic admission only; WordPress retains public-URL and write authority. */
export const isRecommendationUrl = (value: string): boolean => {
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password;
    } catch {
        return false;
    }
};

export const selectEditorVideo = (
    versions: readonly FileFormat[],
    channel: 'youtube' | 'archive',
): FileFormat | undefined =>
    versions
        .filter((version) => {
            if (!isMain(version) || !isCurrent(version)) return false;
            if (channel === 'youtube')
                return (
                    version.source_type === 'youtube' &&
                    /^[A-Za-z0-9_-]{6,32}$/.test(version.source_value)
                );
            if (version.source_type === 'youtube') return false;
            const format = String(version.file_type || version.format).toLowerCase();
            return (
                (format === 'mp4' || format === 'video' || format.startsWith('video/')) &&
                Boolean(version.source_value || Number(version.id) > 0)
            );
        })
        .sort(priority)[0];

/** Main-file controls preserve all unrelated formats, variants and history. */
export const selectEditorMain = (versions: readonly FileFormat[]): FileFormat | undefined =>
    versions.filter((version) => isMain(version) && isCurrent(version)).sort(priority)[0];

const prefer = (versions: FileFormat[], selected: FileFormat | undefined): FileFormat[] =>
    !selected
        ? versions
        : versions.map((version) =>
              isCurrent(version) && ['main', 'dub'].includes(version.version_role || 'main')
                  ? inheritDraftRow(version, {
                        ...version,
                        is_primary: version === selected ? 1 : 0,
                    })
                  : version,
          );

/** Metadata imports may update only the exact untouched local row they created. */
export const updateEditorImportedLink = (
    versions: FileFormat[],
    candidate: FileFormat,
    previous: FileFormat | null,
): FileFormat[] => {
    if (versions.length === 0) return [candidate];
    const [current] = versions;
    return versions.length === 1 &&
        current &&
        previous &&
        !current.id &&
        current.source_type === 'url' &&
        current.format === 'other' &&
        draftRowKey(current) === draftRowKey(previous) &&
        current.source_value === previous.source_value
        ? [inheritDraftRow(current, candidate)]
        : versions;
};

/** Saved source identities are immutable; retain old rows until explicit deletion. */
export const updateEditorRecommendationLink = (
    versions: readonly FileFormat[],
    value: string,
    language: string,
): FileFormat[] => {
    const selected = selectEditorRecommendationLink(versions);
    const source = value.trim();
    const exact = versions
        .filter(
            (version) =>
                isMain(version) &&
                isCurrent(version) &&
                version.source_type === 'url' &&
                version.source_value === source,
        )
        .sort(priority)[0];
    let next = versions.filter(
        (version) => version !== selected || selected?.id || version === exact,
    );
    const chosen =
        exact ||
        (selected && !selected.id
            ? inheritDraftRow(selected, { ...selected, source_value: source })
            : {
                  format: 'url',
                  source_type: 'url' as const,
                  source_value: source,
                  version_role: 'main' as const,
                  timeline_group: 'original',
                  language_code: language || 'und',
              });
    if (!next.includes(chosen)) next = [...next, chosen];
    // The selected URL leads member admission too; remaining rows retain their relative order.
    return prefer([chosen, ...next.filter((version) => version !== chosen)], chosen);
};

export const replaceEditorMain = (
    versions: readonly FileFormat[],
    replacement?: FileFormat,
): FileFormat[] => {
    const selected = selectEditorMain(versions);
    const retained = versions.filter((version) => version !== selected);
    if (!replacement) return [...retained];
    return prefer(
        [
            ...retained.filter(
                (version) => Number(version.id) !== Number(replacement.id) || !replacement.id,
            ),
            replacement,
        ],
        replacement,
    );
};

/** Source identity changes require new rows; a saved ID cannot be repurposed. */
export const updateVideoVersions = (
    versions: readonly FileFormat[],
    changes: VideoMediaChanges,
    language: string,
): FileFormat[] => {
    let next = [...versions];
    if (changes.youtube_id !== undefined) {
        const value = changes.youtube_id.trim();
        if (!value) {
            const selected = selectEditorVideo(next, 'youtube');
            next = next.filter((version) => version !== selected);
            next = prefer(
                next,
                selectEditorVideo(next, 'archive') || selectEditorVideo(next, 'youtube'),
            );
        } else if (isYoutubeIdentity(value)) {
            const existing = next.find(
                (version) =>
                    isMain(version) &&
                    isCurrent(version) &&
                    version.source_type === 'youtube' &&
                    version.source_value === value,
            );
            const selected: FileFormat = existing || {
                format: 'video',
                file_type: 'video',
                source_type: 'youtube',
                source_value: value,
                version_role: 'main',
                language_code: language || 'und',
                timeline_group: 'original',
                readiness_status: 'ready',
                provider_managed: 0,
            };
            if (!existing) {
                // A draft replacement must not accumulate unsaved source rows.
                const previous = selectEditorVideo(next, 'youtube');
                if (previous && !previous.id) next = next.filter((version) => version !== previous);
                next.push(selected);
            }
            next = prefer(next, selected);
        }
    }
    if (changes.file_id || (changes.file_id === undefined && changes.file_name === '')) {
        const selected = selectEditorVideo(next, 'archive');
        next = next.filter((version) => version !== selected);
        if (changes.file_id) {
            const replacement: FileFormat = {
                id: changes.file_id,
                format: 'MP4',
                file_type: 'video',
                source_type: 'file',
                source_value: '',
                file_name: changes.file_name,
                original_filename: changes.file_name,
                version_role: 'main',
                language_code: language || 'und',
            };
            next = next.filter((version) => Number(version.id) !== changes.file_id);
            next.push(replacement);
            next = prefer(next, selectEditorVideo(next, 'youtube') || replacement);
        } else {
            next = prefer(
                next,
                selectEditorVideo(next, 'youtube') || selectEditorVideo(next, 'archive'),
            );
        }
    }
    return next;
};
