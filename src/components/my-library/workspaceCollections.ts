interface WorkspaceCollectionReadingSummary {
    progress_count: number;
    saved_count: number;
    annotation_counts: Record<'bookmark' | 'highlight' | 'note' | 'citation', number>;
    latest_activity_at: string;
}

export const WORKSPACE_COLLECTION_PAGE_SIZE = 100;

/** Only the canonical fields consumed by the workspace collection view. */
export interface WorkspaceCollection {
    id: number | string;
    title: string;
    slug: string;
    description: string;
    visibility: 'public' | 'private' | null;
    display_mode: 'items' | 'subcollections';
    permalink: string;
    sharing_token?: string | null;
    date_created: string | null;
    date_modified: string | null;
    item_count: number;
    item_ids: number[];
    reading_summary: WorkspaceCollectionReadingSummary;
}

const invalid = () => new Error('Invalid workspace collection response.');
const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const isCollectionId = (value: unknown): value is number | string =>
    isId(value) || (typeof value === 'string' && /^[1-9]\d*$/.test(value) && isId(Number(value)));
const isVisibility = (value: unknown): value is WorkspaceCollection['visibility'] =>
    value === null || value === 'public' || value === 'private';
const isCount = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0;
const isNullableString = (value: unknown): value is string | null =>
    value === null || typeof value === 'string';

function readItemIds(value: unknown): number[] {
    if (!Array.isArray(value) || !value.every(isId) || new Set(value).size !== value.length) {
        throw invalid();
    }
    return [...value];
}

function readSummary(value: unknown): WorkspaceCollectionReadingSummary {
    if (
        !isRecord(value) ||
        !isCount(value.progress_count) ||
        !isCount(value.saved_count) ||
        typeof value.latest_activity_at !== 'string' ||
        !isRecord(value.annotation_counts)
    ) {
        throw invalid();
    }
    const counts = value.annotation_counts;
    if (
        !isCount(counts.bookmark) ||
        !isCount(counts.highlight) ||
        !isCount(counts.note) ||
        !isCount(counts.citation)
    ) {
        throw invalid();
    }
    return {
        progress_count: value.progress_count,
        saved_count: value.saved_count,
        latest_activity_at: value.latest_activity_at,
        annotation_counts: {
            bookmark: counts.bookmark,
            highlight: counts.highlight,
            note: counts.note,
            citation: counts.citation,
        },
    };
}

function readCollection(value: unknown): WorkspaceCollection {
    if (
        !isRecord(value) ||
        !isCollectionId(value.id) ||
        typeof value.title !== 'string' ||
        typeof value.slug !== 'string' ||
        !isNullableString(value.description) ||
        !isVisibility(value.visibility) ||
        (value.display_mode !== 'items' && value.display_mode !== 'subcollections') ||
        typeof value.permalink !== 'string' ||
        !isNullableString(value.date_created) ||
        !isNullableString(value.date_modified) ||
        !isCount(value.item_count) ||
        (value.sharing_token !== undefined && !isNullableString(value.sharing_token))
    ) {
        throw invalid();
    }
    return {
        id: value.id,
        title: value.title,
        slug: value.slug,
        description: value.description ?? '',
        visibility: value.visibility,
        display_mode: value.display_mode,
        permalink: value.permalink,
        ...(value.sharing_token === undefined ? {} : { sharing_token: value.sharing_token }),
        date_created: value.date_created,
        date_modified: value.date_modified,
        item_count: value.item_count,
        item_ids: readItemIds(value.item_ids),
        reading_summary: readSummary(value.reading_summary),
    };
}

/** Admit the list requested with canonical item IDs and reading summaries. */
export function readWorkspaceCollections(value: unknown): WorkspaceCollection[] {
    if (!Array.isArray(value) || value.length > WORKSPACE_COLLECTION_PAGE_SIZE) throw invalid();
    const ids = new Set<string>();
    return value.map((row) => {
        const collection = readCollection(row);
        const key = String(collection.id);
        if (ids.has(key)) throw invalid();
        ids.add(key);
        return collection;
    });
}

/** Reading filters consume the explicit ID projection, never embedded content. */
export function readWorkspaceCollectionItemIds(value: unknown, expectedId: string): number[] {
    if (!isRecord(value) || !isCollectionId(value.id) || String(value.id) !== expectedId) {
        throw invalid();
    }
    return readItemIds(value.item_ids);
}
