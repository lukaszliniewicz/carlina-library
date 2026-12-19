import type { RelatedMaterial } from './RelatedMaterials';
import { readEditorAuthors } from './editorAuthors';
import { readEditorVersions } from './editorMediaResponse';
import { selectEditorMain, versionIds } from '../../utils/editorMedia';

const invalid = (): never => {
    throw new Error('Invalid editable contents.');
};
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const id = (value: unknown): number => {
    const number =
        typeof value === 'string' && String(Number(value)) === value ? Number(value) : value;
    return typeof number === 'number' && Number.isSafeInteger(number) && number > 0
        ? number
        : invalid();
};
const list = (value: unknown): unknown[] => (Array.isArray(value) ? value : invalid());

/** Admit the owned child tree before applying any draft; aliases never choose its media. */
export function readEditorMaterials(rows: readonly unknown[]): RelatedMaterial[] {
    return Array.from(rows, (value) => {
        if (value === null || typeof value !== 'object' || Array.isArray(value)) return invalid();
        const row = value as Record<string, unknown>;
        const versions = readEditorVersions(list(row.versions));
        const main = selectEditorMain(versions);
        const metadata = {
            publisher: row.publisher,
            container_title: row.container_title,
            identifier_1: row.identifier_1,
            identifier_2: row.identifier_2,
            part_detail_1: row.part_detail_1,
            part_detail_2: row.part_detail_2,
            extent: row.extent,
            date_display: row.date_display,
            date_end: row.date_end,
        };
        if (Object.values(metadata).some((cell) => cell !== null && typeof cell !== 'string'))
            return invalid();
        if (row.extra_data !== null && typeof row.extra_data !== 'object') return invalid();
        return {
            id: id(row.id),
            title: text(row.title),
            status: text(row.status),
            description: text(row.description),
            type_term_id: id(row.type_term_id),
            type_slug: text(row.type_slug),
            ...metadata,
            extra_data: row.extra_data,
            language: text(row.language_code),
            authors: readEditorAuthors(list(row.authors)),
            source_type: main?.source_type || 'file',
            source_value: main?.source_value || '',
            file_name: main?.file_name || '',
            is_encrypted: Boolean(main?.is_encrypted),
            versions,
            savedVersionIds: versionIds(versions),
            structure: readEditorMaterials(list(row.structure)),
            auxiliary: readEditorMaterials(list(row.auxiliary)),
        };
    });
}
