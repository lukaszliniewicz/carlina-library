import { isRecord as record } from '../../utils/records';
import { readItemFileLinks } from './itemFileLinks';
import { canReadLibraryItemContent } from '../../utils/libraryAccess';

interface ItemResource {
    readonly id: number;
    readonly title: string;
    readonly description: string;
    readonly readContent: boolean;
    readonly downloads: ReturnType<typeof readItemFileLinks>;
}

/** A single canonical resource bucket; no hierarchy or delivery aliases are inferred. */
export function readItemResources(value: unknown): {
    resources: readonly ItemResource[];
    unavailable: boolean;
} {
    if (value === undefined) return { resources: [], unavailable: false };
    const unavailable = { resources: [], unavailable: true } as const;
    if (!Array.isArray(value)) return unavailable;
    const resources: ItemResource[] = [];
    const seen = new Set<number>();
    const rows: readonly unknown[] = value;
    for (const row of rows) {
        if (!record(row)) return unavailable;
        const candidate: unknown = row.id;
        const id =
            typeof candidate === 'string' && /^[1-9]\d*$/.test(candidate)
                ? Number(candidate)
                : candidate;
        if (typeof id !== 'number' || !Number.isSafeInteger(id) || id <= 0 || seen.has(id))
            return unavailable;
        if (typeof row.title !== 'string') return unavailable;
        if (
            row.description !== null &&
            row.description !== undefined &&
            typeof row.description !== 'string'
        )
            return unavailable;
        seen.add(id);
        const readContent = canReadLibraryItemContent(row);
        resources.push({
            id,
            title: row.title,
            description: readContent ? row.description || '' : '',
            readContent,
            downloads: readContent
                ? readItemFileLinks(row, 'resource')
                : { files: [], unavailable: false },
        });
    }
    return { resources, unavailable: false };
}
