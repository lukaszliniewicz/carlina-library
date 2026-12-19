import { isRecord } from '../../utils/records';
import { readCataloguePageCounts } from '../../utils/cataloguePageRead';

interface PendingSubmission {
    readonly id: number;
    readonly title: string;
    readonly slug: string;
    readonly description: string;
    readonly ownerId: number;
    readonly submitterName: string;
    readonly createdAt: string;
}
export interface ModerationQueuePage {
    readonly items: readonly PendingSubmission[];
    readonly total: number;
    readonly pages: number;
}
const invalid = (): never => {
    throw new Error('Invalid pending-submission page.');
};
const integer = (value: unknown): number => {
    if (typeof value !== 'string' && typeof value !== 'number') return invalid();
    const number = Number(value);
    return Number.isSafeInteger(number) && number >= 0 && String(number) === String(value)
        ? number
        : invalid();
};

/** A non-editor pending query can return published roots: refuse those rows as a whole. */
export function readModerationQueue(
    value: unknown,
    headers: Readonly<Pick<Headers, 'get'>>,
): ModerationQueuePage {
    if (!Array.isArray(value) || value.length > 100) return invalid();
    const seen = new Set<number>();
    const rows: readonly unknown[] = value;
    const items = rows.map((row): PendingSubmission => {
        if (
            !isRecord(row) ||
            typeof row.id !== 'number' ||
            !Number.isSafeInteger(row.id) ||
            row.id <= 0 ||
            seen.has(row.id) ||
            row.parent_id !== 0 ||
            row.status !== 'pending' ||
            typeof row.title !== 'string' ||
            typeof row.slug !== 'string' ||
            (row.description !== null && typeof row.description !== 'string') ||
            typeof row.date_created !== 'string'
        )
            return invalid();
        seen.add(row.id);
        const ownerId = integer(row.author_id);
        const submitter = row.submitter;
        let submitterName = '';
        if (submitter !== null) {
            if (
                !isRecord(submitter) ||
                typeof submitter.id !== 'number' ||
                submitter.id !== ownerId ||
                ownerId <= 0 ||
                typeof submitter.name !== 'string'
            )
                return invalid();
            submitterName = submitter.name;
        }
        return {
            id: row.id,
            title: row.title,
            slug: row.slug,
            description: row.description || '',
            ownerId,
            submitterName,
            createdAt: row.date_created,
        };
    });
    return { items, ...readCataloguePageCounts(headers) };
}
