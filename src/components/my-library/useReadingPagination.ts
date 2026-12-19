import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { READING_PAGE_SIZE } from './workspaceRead';
import type { ReadingTypeCounts } from './readingSelectors';
import { isRecord } from '../../utils/records';

type Cursor = { offset: number; hasMore: boolean; total: number | null };
type Workspace = {
    enabled: boolean;
    captureReadGuard: () => () => boolean;
    initialOffset: number;
    initialTotal: number | null;
    base: Cursor;
};

const countHeader = (value: string | null): number | null => {
    if (value === null || !/^(0|[1-9][0-9]*)$/.test(value)) return null;
    const count = Number(value);
    return Number.isSafeInteger(count) ? count : null;
};

/** The reading list's X-WP-Type-Counts answer: every displayed type, or nothing. */
const typeCountHeader = (value: string | null): ReadingTypeCounts | null => {
    if (value === null) return null;
    let parsed: unknown;
    try {
        parsed = JSON.parse(value);
    } catch {
        return null;
    }
    if (!isRecord(parsed)) return null;
    const counts = {} as ReadingTypeCounts;
    for (const type of ['bookmark', 'citation', 'highlight', 'note'] as const) {
        const count = parsed[type];
        if (typeof count !== 'number' || !Number.isSafeInteger(count) || count < 0) return null;
        counts[type] = count;
    }
    return counts;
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

/** The base list knows its server total; the filtered list learns it from its first page. */
const baseCursor = (initialOffset: number, initialTotal: number | null): Cursor => ({
    offset: initialOffset,
    total: initialTotal,
    hasMore:
        initialTotal !== null ? initialOffset < initialTotal : initialOffset === READING_PAGE_SIZE,
});

/**
 * Read one reading-list reply, raw (`parse: false`) or already parsed, into its
 * body and the per-type counts the server sends with it.
 */
export async function readReadingReply(
    reply: unknown,
): Promise<{ body: unknown; typeCounts: ReadingTypeCounts | null }> {
    if (!isPagedReply(reply)) return { body: reply, typeCounts: null };
    if (reply.ok !== true) throw new Error('Invalid reading page.');
    const typeCounts = typeCountHeader(reply.headers.get('X-WP-Type-Counts'));
    return { body: await reply.json(), typeCounts };
}

/** Keep the base cursor and one replaceable filter cursor, independent of merged rows. */
export function useReadingPagination<Row extends { id: number }>({
    queryPath,
    unfiltered,
    enabled,
    initialOffset,
    initialTotal = null,
    captureReadGuard,
    readPage,
    setRows,
    onError,
    onTotal,
    onTypeCounts,
    excludedIds,
}: {
    queryPath: string;
    unfiltered: boolean;
    enabled: boolean;
    initialOffset: number;
    initialTotal?: number | null;
    captureReadGuard: () => () => boolean;
    readPage: (value: unknown) => Row[];
    setRows: (update: (previous: Row[]) => Row[]) => void;
    onError: () => void;
    /** Reports the unfiltered server total after each successful page. */
    onTotal?: (total: number) => void;
    /** Reports complete per-type counts when the server sends them with a page. */
    onTypeCounts?: (counts: ReadingTypeCounts) => void;
    /** Rows hidden locally (for example by a pending deletion) that a page must not re-add. */
    excludedIds?: () => ReadonlySet<number>;
}) {
    const scope = useMemo(
        () => ({ queryPath, unfiltered, enabled, initialOffset, initialTotal, captureReadGuard }),
        [queryPath, unfiltered, enabled, initialOffset, initialTotal, captureReadGuard],
    );
    const workspace = useRef<Workspace | null>(null);
    const active = useRef<{
        scope: typeof scope;
        cursor: Cursor;
        controller: AbortController | null;
    } | null>(null);
    const [state, setState] = useState({ scope, hasMore: false, loading: false });

    useEffect(() => {
        if (
            !workspace.current ||
            workspace.current.enabled !== enabled ||
            workspace.current.captureReadGuard !== captureReadGuard ||
            workspace.current.initialOffset !== initialOffset
        ) {
            workspace.current = {
                enabled,
                captureReadGuard,
                initialOffset,
                initialTotal,
                base: baseCursor(initialOffset, initialTotal),
            };
        } else if (workspace.current.initialTotal !== initialTotal) {
            // A learned or refreshed total updates the retained base cursor in place.
            workspace.current.initialTotal = initialTotal;
            if (initialTotal !== null) {
                workspace.current.base.total = initialTotal;
                workspace.current.base.hasMore = workspace.current.base.offset < initialTotal;
            }
        }
        const context = {
            scope,
            cursor: unfiltered ? workspace.current.base : { offset: 0, hasMore: true, total: null },
            controller: null as AbortController | null,
        };
        active.current = context;
        setState({ scope, hasMore: context.cursor.hasMore, loading: false });
        return () => {
            context.controller?.abort();
            if (active.current === context) active.current = null;
        };
    }, [scope, enabled, initialOffset, initialTotal, captureReadGuard, unfiltered]);

    const loadMore = useCallback(async () => {
        const context = active.current;
        if (!enabled || context?.scope !== scope || context.controller || !context.cursor.hasMore)
            return;
        const workspaceIsCurrent = captureReadGuard();
        if (!workspaceIsCurrent()) return;
        const controller = new AbortController();
        context.controller = controller;
        const isCurrent = () =>
            active.current === context && !controller.signal.aborted && workspaceIsCurrent();
        setState({ scope, hasMore: context.cursor.hasMore, loading: true });
        try {
            const [endpoint, query] = queryPath.split('?');
            const params = new URLSearchParams(query);
            params.set('offset', String(context.cursor.offset));
            const reply: unknown = await apiFetch({
                path: `${endpoint}?${params.toString()}`,
                signal: controller.signal,
                parse: false,
            });
            if (!isCurrent()) return;
            let body: unknown = reply;
            let total: number | null = null;
            let typeCounts: ReadingTypeCounts | null = null;
            if (isPagedReply(reply)) {
                if (reply.ok !== true) throw new Error('Invalid reading page.');
                total = countHeader(reply.headers.get('X-WP-Total'));
                typeCounts = typeCountHeader(reply.headers.get('X-WP-Type-Counts'));
                body = await reply.json();
                if (!isCurrent()) return;
            }
            const page = readPage(body);
            if (page.length > READING_PAGE_SIZE) throw new Error('Invalid reading page size.');
            const excluded = excludedIds?.();
            setRows((previous) => {
                const existing = new Set(previous.map((row) => row.id));
                return [
                    ...previous,
                    ...page.filter((row) => !existing.has(row.id) && !excluded?.has(row.id)),
                ];
            });
            context.cursor.offset += page.length;
            if (total !== null) context.cursor.total = total;
            context.cursor.hasMore =
                context.cursor.total !== null
                    ? context.cursor.offset < context.cursor.total
                    : page.length === READING_PAGE_SIZE;
            if (context.cursor.total !== null && context.scope.unfiltered) {
                onTotal?.(context.cursor.total);
            }
            if (typeCounts) onTypeCounts?.(typeCounts);
        } catch {
            if (isCurrent()) onError();
        } finally {
            if (isCurrent()) {
                context.controller = null;
                setState({ scope, hasMore: context.cursor.hasMore, loading: false });
            }
        }
    }, [
        enabled,
        scope,
        queryPath,
        captureReadGuard,
        readPage,
        setRows,
        onError,
        onTotal,
        onTypeCounts,
        excludedIds,
    ]);

    return {
        loadMore,
        hasMore: enabled && state.scope === scope && state.hasMore,
        isLoadingMore: state.scope === scope && state.loading,
    };
}
