import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { WORKSPACE_COLLECTION_PAGE_SIZE } from './workspaceCollections';
import { LIBRARY_ITEM_PAGE_SIZE, readLibraryItemPage } from '../../utils/itemListRecords';
import {
    readBookmarkIds,
    readReadingAnnotations,
    readReadingProgress,
    readWorkspaceCollections,
    readWorkspaceProfileSettings,
} from './workspaceRecords';

export const READING_PAGE_SIZE = 100;
/** Items and collections are read page by page, but never beyond this many pages. */
const WORKSPACE_MAX_PAGES = 20;
const BOOKMARK_BATCH_SIZE = 50;
const BOOKMARK_CONCURRENCY = 4;

interface WorkspaceRequest {
    targetUserId: number;
    isOwner: boolean;
    shareToken: string;
    /** Notes the workspace already shows; its refresh reads at least this many rows. */
    annotationRows?: number | undefined;
}

export type WorkspaceFamily =
    | 'bookmarks'
    | 'authoredItems'
    | 'sharedItems'
    | 'collections'
    | 'profileSettings'
    | 'drafts'
    | 'annotations'
    | 'progress';

export interface WorkspaceSnapshot {
    bookmarks: ReturnType<typeof readLibraryItemPage>;
    authoredItems: ReturnType<typeof readLibraryItemPage>;
    sharedItems: ReturnType<typeof readLibraryItemPage>;
    collections: ReturnType<typeof readWorkspaceCollections>;
    profileSettings: ReturnType<typeof readWorkspaceProfileSettings> | null;
    drafts: ReturnType<typeof readLibraryItemPage>;
    annotations: ReturnType<typeof readReadingAnnotations>;
    progress: ReturnType<typeof readReadingProgress>;
    /** Server totals for the reading lists; null when the reply carried none. */
    annotationsTotal: number | null;
    progressTotal: number | null;
    /** Families whose read failed; their arrays above are empty placeholders. */
    failedFamilies: WorkspaceFamily[];
    /** Paged families stopped at the page bound with more rows unfetched. */
    truncatedFamilies: WorkspaceFamily[];
}

const checkAbort = (signal: AbortSignal) => {
    if (signal.aborted) throw new DOMException('Aborted', 'AbortError');
};

async function readBookmarks(targetUserId: number, shareToken: string, signal: AbortSignal) {
    const ids = readBookmarkIds(
        await apiFetch<unknown>({
            path: `users/${targetUserId}/bookmarks`,
            headers: shareTokenHeaders(shareToken),
            signal,
        }),
    );
    checkAbort(signal);
    const batches = Math.ceil(ids.length / BOOKMARK_BATCH_SIZE);
    const results = new Array<ReturnType<typeof readLibraryItemPage>>(batches);
    let nextBatch = 0;
    const worker = async () => {
        while (nextBatch < batches) {
            checkAbort(signal);
            const index = nextBatch++;
            const chunk = ids.slice(index * BOOKMARK_BATCH_SIZE, (index + 1) * BOOKMARK_BATCH_SIZE);
            // Profile sharing opens the ID list; it never grants item delivery access.
            const items = readLibraryItemPage(
                await apiFetch<unknown>({
                    path: `items?include=${chunk.join(',')}&per_page=${LIBRARY_ITEM_PAGE_SIZE}&hierarchy=omit`,
                    signal,
                }),
            );
            checkAbort(signal);
            if (items.some((item) => !chunk.includes(item.id))) {
                throw new Error('Invalid bookmark response.');
            }
            results[index] = items;
        }
    };
    await Promise.all(Array.from({ length: Math.min(BOOKMARK_CONCURRENCY, batches) }, worker));
    return results.flat();
}

interface PagedReply {
    data: unknown;
    total: number | null;
    totalPages: number | null;
}

const countHeader = (value: string | null): number | null => {
    if (value === null || !/^(0|[1-9][0-9]*)$/.test(value)) return null;
    const count = Number(value);
    return Number.isSafeInteger(count) ? count : null;
};

const isPagedReply = (
    value: unknown,
): value is {
    ok: boolean;
    headers: { get: (name: string) => string | null };
    json: () => Promise<unknown>;
} =>
    typeof value === 'object' &&
    value !== null &&
    typeof (value as { json?: unknown }).json === 'function' &&
    typeof (value as { headers?: { get?: unknown } }).headers?.get === 'function';

/**
 * Read one raw reply page. A parsed body (no headers) is tolerated for replies
 * that carry no totals, matching the headers-absent empty shared list.
 */
async function readPagedReply(path: string, signal: AbortSignal): Promise<PagedReply> {
    checkAbort(signal);
    const reply: unknown = await apiFetch({ path, signal, parse: false });
    checkAbort(signal);
    if (!isPagedReply(reply)) {
        return { data: reply, total: null, totalPages: null };
    }
    if (reply.ok !== true) throw new Error('Invalid workspace response.');
    const data: unknown = await reply.json();
    checkAbort(signal);
    return {
        data,
        total: countHeader(reply.headers.get('X-WP-Total')),
        totalPages: countHeader(reply.headers.get('X-WP-TotalPages')),
    };
}

interface PagedResult<Row> {
    rows: Row[];
    truncated: boolean;
}

/** Read every page of one family by its totals, bounded at WORKSPACE_MAX_PAGES pages. */
async function readAllPages<Row extends { id: number | string }>(
    buildPath: (page: number) => string,
    pageSize: number,
    readPage: (value: unknown) => Row[],
    signal: AbortSignal,
): Promise<PagedResult<Row>> {
    const rows: Row[] = [];
    const seen = new Set<string>();
    let truncated = false;
    for (let page = 1; page <= WORKSPACE_MAX_PAGES; page++) {
        const reply = await readPagedReply(buildPath(page), signal);
        const pageRows = readPage(reply.data);
        for (const row of pageRows) {
            const key = String(row.id);
            if (seen.has(key)) continue;
            seen.add(key);
            rows.push(row);
        }
        let more: boolean;
        if (reply.totalPages !== null) {
            more = page < reply.totalPages;
        } else if (reply.total !== null) {
            more = rows.length < reply.total && pageRows.length > 0;
        } else {
            more = pageRows.length >= pageSize;
        }
        if (!more) break;
        if (page === WORKSPACE_MAX_PAGES) truncated = true;
    }
    return { rows, truncated };
}

/** Read reading pages by offset until the end, the page bound, or at least `minimumRows`. */
async function readAllReadingPages<Row extends { id: number }>(
    buildPath: (offset: number) => string,
    pageSize: number,
    readPage: (value: unknown) => Row[],
    signal: AbortSignal,
    minimumRows = Number.POSITIVE_INFINITY,
): Promise<ReadingPage<Row>> {
    const rows: Row[] = [];
    const seen = new Set<string>();
    let total: number | null = null;
    let truncated = false;
    let offset = 0;
    for (let page = 1; page <= WORKSPACE_MAX_PAGES; page++) {
        const reply = await readPagedReply(buildPath(offset), signal);
        if (total === null) total = reply.total;
        const pageRows = readPage(reply.data);
        for (const row of pageRows) {
            const key = String(row.id);
            if (seen.has(key)) continue;
            seen.add(key);
            rows.push(row);
        }
        offset += pageRows.length;
        if (pageRows.length < pageSize) break;
        if (rows.length >= minimumRows) break;
        let more: boolean;
        if (reply.totalPages !== null) {
            more = page < reply.totalPages;
        } else if (reply.total !== null) {
            more = offset < reply.total;
        } else {
            more = pageRows.length >= pageSize;
        }
        if (!more) break;
        if (page === WORKSPACE_MAX_PAGES) truncated = true;
    }
    return { rows, total, truncated };
}

type Settled<T> = { ok: true; value: T } | { ok: false };
const settled = async <T>(read: () => Promise<T>): Promise<Settled<T>> => {
    try {
        return { ok: true, value: await read() };
    } catch {
        return { ok: false };
    }
};

type ItemsPage = ReturnType<typeof readLibraryItemPage>;
type PagedItems = PagedResult<ItemsPage[number]>;
type PagedCollections = PagedResult<ReturnType<typeof readWorkspaceCollections>[number]>;
type ReadingPage<Row> = { rows: Row[]; total: number | null; truncated: boolean };

const emptyItemsPage = (): PagedItems => ({ rows: [], truncated: false });
const emptyCollectionsPage = (): PagedCollections => ({ rows: [], truncated: false });
const emptyReadingPage = <Row extends { id: number }>(): ReadingPage<Row> => ({
    rows: [],
    total: null,
    truncated: false,
});

/**
 * Read the eight families page by page. Families settle independently: a failed
 * or truncated family is reported in the snapshot instead of blanking the rest.
 * Only an abort, or every attempted family succeeding at nothing, rejects.
 */
export async function loadWorkspaceSnapshot(
    { targetUserId, isOwner, shareToken, annotationRows }: WorkspaceRequest,
    signal: AbortSignal,
): Promise<WorkspaceSnapshot> {
    checkAbort(signal);
    if (!Number.isSafeInteger(targetUserId) || targetUserId < 1) {
        throw new Error('Invalid workspace identity.');
    }
    const controller = new AbortController();
    const abort = () => controller.abort();
    signal.addEventListener('abort', abort, { once: true });
    const readSettings = async () =>
        isOwner
            ? readWorkspaceProfileSettings(
                  (await readPagedReply('users/me/settings', controller.signal)).data,
              )
            : null;

    try {
        const [bookmarks, authored, shared, collections, settings, drafts, annotations, progress] =
            await Promise.all([
                settled(() => readBookmarks(targetUserId, shareToken, controller.signal)),
                settled(() =>
                    readAllPages<ItemsPage[number]>(
                        (page) =>
                            `items?submitter=${targetUserId}&per_page=${LIBRARY_ITEM_PAGE_SIZE}&status=publish&hierarchy=omit&page=${page}`,
                        LIBRARY_ITEM_PAGE_SIZE,
                        readLibraryItemPage,
                        controller.signal,
                    ),
                ),
                settled(async () =>
                    isOwner
                        ? readAllPages<ItemsPage[number]>(
                              (page) =>
                                  `items/shared-with-me?per_page=${LIBRARY_ITEM_PAGE_SIZE}&hierarchy=omit&page=${page}`,
                              LIBRARY_ITEM_PAGE_SIZE,
                              readLibraryItemPage,
                              controller.signal,
                          )
                        : emptyItemsPage(),
                ),
                settled(async () =>
                    isOwner
                        ? readAllPages<PagedCollections['rows'][number]>(
                              (page) =>
                                  `collections?submitter=${targetUserId}&per_page=${WORKSPACE_COLLECTION_PAGE_SIZE}&include_item_ids=1&include_reading_summary=1&page=${page}`,
                              WORKSPACE_COLLECTION_PAGE_SIZE,
                              readWorkspaceCollections,
                              controller.signal,
                          )
                        : emptyCollectionsPage(),
                ),
                settled(readSettings),
                settled(async () =>
                    isOwner
                        ? readAllPages<ItemsPage[number]>(
                              (page) =>
                                  `items?status=draft&submitter=${targetUserId}&per_page=${LIBRARY_ITEM_PAGE_SIZE}&hierarchy=omit&page=${page}`,
                              LIBRARY_ITEM_PAGE_SIZE,
                              readLibraryItemPage,
                              controller.signal,
                          )
                        : emptyItemsPage(),
                ),
                settled(async () =>
                    isOwner
                        ? readAllReadingPages(
                              (offset) =>
                                  offset === 0
                                      ? `reader/annotations?limit=${READING_PAGE_SIZE}`
                                      : `reader/annotations?limit=${READING_PAGE_SIZE}&offset=${offset}`,
                              READING_PAGE_SIZE,
                              readReadingAnnotations,
                              controller.signal,
                              annotationRows ?? READING_PAGE_SIZE,
                          )
                        : emptyReadingPage<ReturnType<typeof readReadingAnnotations>[number]>(),
                ),
                settled(async () =>
                    isOwner
                        ? readAllReadingPages(
                              (offset) =>
                                  `reader/progress?limit=${READING_PAGE_SIZE}&offset=${offset}&with_recordings=1`,
                              READING_PAGE_SIZE,
                              readReadingProgress,
                              controller.signal,
                          )
                        : emptyReadingPage<ReturnType<typeof readReadingProgress>[number]>(),
                ),
            ]);
        checkAbort(controller.signal);

        const attempted: Settled<unknown>[] = isOwner
            ? [bookmarks, authored, shared, collections, settings, drafts, annotations, progress]
            : [bookmarks, authored];
        if (attempted.every((result) => !result.ok)) {
            throw new Error('Invalid workspace response.');
        }

        const paged = (result: Settled<PagedItems>): PagedItems =>
            result.ok ? result.value : emptyItemsPage();
        const pagedCollections = (result: Settled<PagedCollections>): PagedCollections =>
            result.ok ? result.value : emptyCollectionsPage();
        const reading = <Row extends { id: number }>(
            result: Settled<ReadingPage<Row>>,
        ): ReadingPage<Row> => (result.ok ? result.value : emptyReadingPage<Row>());
        const authoredPage = paged(authored);
        const sharedPage = paged(shared);
        const collectionsPage = pagedCollections(collections);
        const draftsPage = paged(drafts);
        const annotationsPage = reading(annotations);
        const progressPage = reading(progress);
        const failedFamilies: WorkspaceFamily[] = [
            ...(!bookmarks.ok ? (['bookmarks'] as const) : []),
            ...(!authored.ok ? (['authoredItems'] as const) : []),
            ...(!shared.ok ? (['sharedItems'] as const) : []),
            ...(!collections.ok ? (['collections'] as const) : []),
            ...(!settings.ok ? (['profileSettings'] as const) : []),
            ...(!drafts.ok ? (['drafts'] as const) : []),
            ...(!annotations.ok ? (['annotations'] as const) : []),
            ...(!progress.ok ? (['progress'] as const) : []),
        ];
        const truncatedFamilies: WorkspaceFamily[] = [
            ...(authoredPage.truncated ? (['authoredItems'] as const) : []),
            ...(sharedPage.truncated ? (['sharedItems'] as const) : []),
            ...(collectionsPage.truncated ? (['collections'] as const) : []),
            ...(draftsPage.truncated ? (['drafts'] as const) : []),
            ...(progressPage.truncated ? (['progress'] as const) : []),
        ];
        return {
            bookmarks: bookmarks.ok ? bookmarks.value : [],
            authoredItems: authoredPage.rows,
            sharedItems: sharedPage.rows,
            collections: collectionsPage.rows,
            profileSettings: settings.ok ? settings.value : null,
            drafts: draftsPage.rows,
            annotations: annotationsPage.rows,
            progress: progressPage.rows,
            annotationsTotal: annotationsPage.total,
            progressTotal: progressPage.total,
            failedFamilies,
            truncatedFamilies,
        };
    } catch (error) {
        controller.abort();
        throw error;
    } finally {
        signal.removeEventListener('abort', abort);
    }
}
