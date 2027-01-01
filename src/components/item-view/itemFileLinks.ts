import { isRecord as record } from '../../utils/records';
import {
    asReadableFormat,
    getDownloadFormatLabel,
    getDownloadSecondaryLabel,
    isListenableFormat,
    type ReadableLibraryFormat,
} from '../../utils/libraryFiles';
import { readMediaDeliveryUrl } from '../../utils/mediaDeliveryUrl';
import { type MadeByMachine, readMadeByMachine } from '../../editions/edition';

interface ItemFileLink {
    readonly id: number;
    readonly url: string;
    readonly kind: 'download' | 'view' | 'subtitle' | 'translation' | 'transcript';
    readonly format: string;
    readonly variant: string;
    readonly languageCode: string;
    readonly languageLabel: string;
    readonly isPrimary: boolean;
    readonly external: boolean;
    readonly readerFormat: ReadableLibraryFormat | '';
    /** Opens in the Library's player. An encrypted file cannot be played from the middle. */
    readonly listenable: boolean;
    /** How long a recording is, in seconds, and how many files it has; null where nobody measured it. */
    readonly recording: { readonly files: number; readonly seconds: number } | null;
    readonly machine: MadeByMachine | null;
}
interface ItemFileLinks {
    readonly files: readonly ItemFileLink[];
    readonly unavailable: boolean;
}
const invalid = (): never => {
    throw new Error('Invalid item file-link projection.');
};
const identity = (value: unknown): number => {
    const id = typeof value === 'string' && /^[1-9]\d*$/.test(value) ? Number(value) : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : invalid();
};
const readMeasure = (value: unknown): ItemFileLink['recording'] =>
    record(value) && typeof value.files === 'number' && typeof value.duration === 'number'
        ? { files: value.files, seconds: value.duration }
        : null;
const optionalText = (value: unknown): string =>
    value === null || value === undefined ? '' : typeof value === 'string' ? value : invalid();
const sources = new Set([
    'media_library_id',
    'local_file',
    'google_drive',
    'source_object',
    'url',
    'youtube',
]);

/** Active buckets only: unknown delivery never manufactures a provider or historical URL. */
export function readItemFileLinks(
    value: unknown,
    scope: 'curriculum' | 'resource' | 'root' = 'curriculum',
): ItemFileLinks {
    const files: ItemFileLink[] = [];
    let unavailable = false;
    try {
        if (!record(value)) return invalid();
        const inheritedLanguage = optionalText(value.language_code);
        const seen = new Set<number>();
        const buckets: readonly ('assets' | 'subtitles' | 'translations')[] =
            scope === 'root'
                ? ['assets', 'translations']
                : scope === 'resource'
                  ? ['assets', 'subtitles', 'translations']
                  : ['assets', 'subtitles'];
        for (const bucket of buckets) {
            const rows = value[bucket] === undefined ? [] : value[bucket];
            if (!Array.isArray(rows)) return invalid();
            for (const row of rows) {
                if (
                    !record(row) ||
                    typeof row.file_type !== 'string' ||
                    typeof row.source_type !== 'string'
                )
                    return invalid();
                const id = identity(row.id);
                if (seen.has(id)) return invalid();
                seen.add(id);
                const role = row.version_role;
                if (bucket === 'assets' && role !== 'main' && role !== 'dub') return invalid();
                if (bucket === 'subtitles' && role !== 'subtitle') return invalid();
                if (
                    bucket === 'translations' &&
                    role !== 'translated_document' &&
                    role !== 'transcript'
                )
                    return invalid();
                if (scope === 'root' && bucket === 'translations' && role !== 'translated_document')
                    return invalid();
                const originalFilename = optionalText(row.original_filename);
                const variantLabel = optionalText(row.variant_label);
                const languageCode =
                    row.language_code === null || row.language_code === undefined
                        ? inheritedLanguage
                        : optionalText(row.language_code);
                const languageLabel = optionalText(row.language_label);
                if (row.readiness_status !== undefined && typeof row.readiness_status !== 'string')
                    return invalid();
                // Missing readiness retains the current child producer's explicit default.
                if (
                    (row.readiness_status !== undefined && row.readiness_status !== 'ready') ||
                    !sources.has(row.source_type)
                ) {
                    unavailable = true;
                    continue;
                }
                if (row.source_type === 'youtube') continue;
                const url = readMediaDeliveryUrl(row.url);
                if (url === null) {
                    unavailable = true;
                    continue;
                }
                const labelInput = {
                    file_type: row.file_type,
                    original_filename: originalFilename,
                    variant_label: variantLabel,
                };
                const format = getDownloadFormatLabel(labelInput);
                files.push({
                    id,
                    url,
                    kind:
                        bucket === 'subtitles'
                            ? 'subtitle'
                            : bucket === 'translations'
                              ? role === 'transcript'
                                  ? 'transcript'
                                  : 'translation'
                              : row.source_type === 'url'
                                ? 'view'
                                : 'download',
                    format,
                    variant: getDownloadSecondaryLabel(labelInput, format),
                    languageCode,
                    languageLabel,
                    isPrimary:
                        row.is_primary === true || row.is_primary === 1 || row.is_primary === '1',
                    external: row.source_type === 'url',
                    readerFormat: row.source_type === 'url' ? '' : asReadableFormat(format),
                    listenable:
                        row.source_type !== 'url' &&
                        isListenableFormat(format) &&
                        row.is_encrypted !== true &&
                        Number(row.is_encrypted ?? 0) !== 1,
                    recording: readMeasure(row.recording),
                    machine: readMadeByMachine(row.edition),
                });
            }
        }
        return { files, unavailable };
    } catch {
        return { files: [], unavailable: true };
    }
}

/** Whether a recording lies in several files, none of which is the whole. */
export const isInFiles = (file: Pick<ItemFileLink, 'recording'>): boolean =>
    (file.recording?.files ?? 1) > 1;
