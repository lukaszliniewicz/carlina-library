import type { ResponsiveImageData } from '../../types';
import {
    readLibraryItemPage,
    readLibraryThumbnail,
    type LibraryListItem,
} from '../../utils/itemListRecords';

interface CollectionSummary {
    id: number;
    title: string;
    slug: string;
    description: string;
    preview_images: ResponsiveImageData[];
    thumbnail_image: ResponsiveImageData | null;
    thumbnail_url: string | null;
}

export interface CollectionRecord extends CollectionSummary {
    display_mode: string | null;
    visibility: string | null;
    item_count: number;
    /** IDs from the authorized item summaries, not the optional raw item_ids field. */
    itemIds: number[];
    subcollections: CollectionSummary[];
    capabilities: { manage: boolean; share: boolean };
}

export interface CollectionIndexRecord extends CollectionSummary {
    item_count: number;
}

export const COLLECTION_INDEX_PAGE_SIZE = 100;

const invalid = () => new Error('Invalid collection response.');
const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

function readId(value: unknown): number {
    if (typeof value === 'number' && Number.isSafeInteger(value) && value > 0) return value;
    if (typeof value === 'string' && /^[1-9]\d*$/.test(value)) {
        const id = Number(value);
        if (Number.isSafeInteger(id) && id > 0) return id;
    }
    throw invalid();
}

function nullableText(value: unknown): string | null {
    if (value === undefined || value === null) return null;
    if (typeof value === 'string') return value;
    throw invalid();
}

/** A missing or malformed optional image keeps the existing icon fallback. */
function optionalImage(value: unknown): ResponsiveImageData | null {
    try {
        return readLibraryThumbnail(value);
    } catch {
        return null;
    }
}

function readSummary(value: unknown): CollectionSummary {
    if (
        !isRecord(value) ||
        typeof value.title !== 'string' ||
        typeof value.slug !== 'string' ||
        value.slug.trim() === ''
    )
        throw invalid();
    const preview =
        Array.isArray(value.preview_images) && value.preview_images.length <= 4
            ? value.preview_images.flatMap((image: unknown) => {
                  const admitted = optionalImage(image);
                  return admitted ? [admitted] : [];
              })
            : [];
    return {
        id: readId(value.id),
        title: value.title,
        slug: value.slug,
        description: nullableText(value.description) ?? '',
        preview_images: preview,
        thumbnail_image: optionalImage(value.thumbnail_image),
        thumbnail_url: typeof value.thumbnail_url === 'string' ? value.thumbnail_url : null,
    };
}

function readMemberIds(value: unknown): number[] {
    if (!Array.isArray(value)) throw invalid();
    const seen = new Set<number>();
    return value.map((summary: unknown) => {
        if (!isRecord(summary)) throw invalid();
        const id = readId(summary.id);
        if (seen.has(id)) throw invalid();
        seen.add(id);
        return id;
    });
}

function readCount(value: unknown): number {
    if (typeof value !== 'number' || !Number.isSafeInteger(value) || value < 0) throw invalid();
    return value;
}

/** Canonical list summaries; neither SEO rows nor WordPress rendered-post objects. */
export function readCollectionIndexPage(value: unknown): CollectionIndexRecord[] {
    if (!Array.isArray(value) || value.length > COLLECTION_INDEX_PAGE_SIZE) throw invalid();
    const seen = new Set<number>();
    return value.map((row: unknown) => {
        if (!isRecord(row)) throw invalid();
        const summary = readSummary(row);
        if (seen.has(summary.id)) throw invalid();
        seen.add(summary.id);
        return { ...summary, item_count: readCount(row.item_count) };
    });
}

/** Normal collection detail, distinct from navigation-only and direct-scope reads. */
export function readCollectionRecord(value: unknown): CollectionRecord {
    if (
        !isRecord(value) ||
        value.item_scope !== undefined ||
        !isRecord(value.capabilities) ||
        typeof value.capabilities.manage !== 'boolean' ||
        typeof value.capabilities.share !== 'boolean' ||
        typeof value.item_count !== 'number' ||
        !Number.isSafeInteger(value.item_count) ||
        value.item_count < 0
    )
        throw invalid();
    const displayMode = nullableText(value.display_mode);
    const children = displayMode === 'subcollections' ? (value.subcollections ?? []) : [];
    if (!Array.isArray(children)) throw invalid();
    const childIds = new Set<number>();
    const subcollections = children.map((row: unknown) => {
        const child = readSummary(row);
        if (childIds.has(child.id)) throw invalid();
        childIds.add(child.id);
        return child;
    });
    const itemIds = readMemberIds(value.items);
    if (displayMode !== 'subcollections' && value.item_count !== itemIds.length) throw invalid();
    return {
        ...readSummary(value),
        display_mode: displayMode,
        visibility: nullableText(value.visibility),
        item_count: value.item_count,
        itemIds,
        subcollections,
        capabilities: { manage: value.capabilities.manage, share: value.capabilities.share },
    };
}

/** Direct root membership has its own existing request/echo contract. */
export function readDirectCollectionItemIds(value: unknown, expectedId: number): number[] {
    if (!isRecord(value) || readId(value.id) !== expectedId || value.item_scope !== 'direct') {
        throw invalid();
    }
    const ids = readMemberIds(value.items);
    if (readCount(value.item_count) !== ids.length) throw invalid();
    return ids;
}

export function readCollectionItemBatch(
    value: unknown,
    requestedIds: readonly number[],
): LibraryListItem[] {
    const items = readLibraryItemPage(value);
    const requested = new Set(requestedIds);
    if (items.some((item) => !requested.has(item.id))) throw invalid();
    return items;
}

/** Missing/inaccessible members may be omitted; returned members keep collection order. */
export function orderCollectionItems(
    memberIds: readonly number[],
    items: readonly LibraryListItem[],
): LibraryListItem[] {
    const byId = new Map(items.map((item) => [item.id, item]));
    return memberIds.flatMap((id) => {
        const item = byId.get(id);
        return item ? [item] : [];
    });
}

/** A first-page SSR payload is not proof of complete collection membership. */
export function readCollectionSeed(
    value: unknown,
): { collection: CollectionRecord; items: LibraryListItem[] } | null {
    try {
        if (!isRecord(value)) return null;
        const collection = readCollectionRecord(value.collection);
        if (collection.display_mode === 'subcollections') return null;
        const items = readCollectionItemBatch(value.items, collection.itemIds);
        if (items.length !== collection.itemIds.length) return null;
        return { collection, items: orderCollectionItems(collection.itemIds, items) };
    } catch {
        return null;
    }
}
