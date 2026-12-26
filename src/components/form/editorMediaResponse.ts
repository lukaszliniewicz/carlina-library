import type { FileFormat } from './FileFormats';
import type { ContentCover } from '../wizard/ContentStep';
import { readOrigin } from './origins';
import { isEditionRecord } from '../../editions/edition';

const invalid = (): never => {
    throw new Error('Invalid editable media.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();
const text = (value: unknown): string =>
    value === null ? '' : typeof value === 'string' ? value : invalid();
const integer = (value: unknown): number => {
    const number =
        typeof value === 'string' && String(Number(value)) === value ? Number(value) : value;
    return typeof number === 'number' && Number.isSafeInteger(number) ? number : invalid();
};
const flag = (value: unknown): boolean =>
    value === null ? false : typeof value === 'boolean' ? value : integer(value) !== 0;

/** Read-only cover paths are distinct from attachment IDs returned by an import. */
export function readEditorCover(value: unknown): ContentCover | undefined {
    const row = record(value);
    const path = text(row.thumbnail_path);
    const image = text(row.image_url);
    const thumbnail = text(row.thumbnail_url);
    return path ? { id: path, path, url: image || thumbnail } : undefined;
}

/** Admit consumed native cells, retaining history and opaque metadata without response spreads. */
export function readEditorVersions(rows: readonly unknown[]): FileFormat[] {
    return Array.from(rows, (value) => {
        const row = record(value);
        const id = integer(row.id);
        if (id <= 0) return invalid();
        const filename =
            row.source_media_filename === undefined ? '' : text(row.source_media_filename);
        if (row.source_metadata === undefined) return invalid();
        const origin = readOrigin(row.origin);
        return {
            id,
            format: text(row.file_type),
            file_type: text(row.file_type),
            source_type: text(row.source_type),
            source_value: text(row.source_value),
            ...(row.file_state === 'gone' ? { file_gone: true } : {}),
            original_filename: text(row.original_filename),
            file_name: filename || text(row.original_filename),
            is_encrypted: flag(row.is_encrypted),
            language_code: row.language_code === null ? null : text(row.language_code),
            variant_label: text(row.variant_label),
            version_role: text(row.version_role),
            is_primary: Number(flag(row.is_primary)),
            timeline_group: text(row.timeline_group),
            source_metadata: row.source_metadata,
            readiness_status: text(row.readiness_status),
            playback_compatible: Number(flag(row.playback_compatible)),
            provider_managed: Number(flag(row.provider_managed)),
            ...(origin ? { origin } : {}),
            ...(isEditionRecord(row.edition) ? { edition: row.edition } : {}),
        };
    });
}
