import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import {
    isCurrentReadSession,
    type EditorSession,
    readSessionHeaders,
} from '../../utils/editorSession';
import {
    isLibraryReadSessionError,
    libraryReadRequest,
    libraryReadResponse,
} from '../../utils/libraryReadRequest';
import {
    LIBRARY_ITEM_PAGE_SIZE,
    readLibraryItemPage,
    type LibraryListItem,
} from '../../utils/itemListRecords';
import { readAuthorProfileRecord, type AuthorProfileRecord } from './records';

export interface ProfileScope {
    readonly slug: string | undefined;
    readonly session: Readonly<EditorSession>;
    readonly restUrl: string;
    readonly attempt: number;
}
type ProfileStatus = 'loading' | 'ready' | 'missing' | 'error' | 'session';
interface ProfileRead {
    scope: ProfileScope;
    author: AuthorProfileRecord | null;
    items: LibraryListItem[];
    /** Complete attributed-resource count reported by X-WP-Total. */
    total: number;
    status: ProfileStatus;
}
const emptyRead = (scope: ProfileScope, status: ProfileStatus): ProfileRead => ({
    scope,
    author: null,
    items: [],
    total: 0,
    status,
});
/** Admit only the native decimal count header; anything else keeps the known count. */
const readTotal = (value: string | null, fallback: number): number => {
    if (value === null || !/^(?:0|[1-9]\d*)$/.test(value)) return fallback;
    const total = Number(value);
    return Number.isSafeInteger(total) ? total : fallback;
};
const sessionCurrent = (scope: ProfileScope) =>
    isCurrentReadSession(scope.session) && window.freeLibrarySettings?.rest_url === scope.restUrl;
const missing = (error: unknown) =>
    typeof error === 'object' &&
    error !== null &&
    'code' in error &&
    error.code === 'rest_author_not_found' &&
    'data' in error &&
    typeof error.data === 'object' &&
    error.data !== null &&
    'status' in error.data &&
    error.data.status === 404;

/** Commit a checked current profile/resource pair, never an unproved SEO seed. */
export function useAuthorProfileRead(
    scope: ProfileScope,
    owner: { readonly current: ProfileScope | null },
) {
    const refused = useRef<ProfileScope | null>(null);
    const ownsScope = useCallback(
        () => owner.current === scope && sessionCurrent(scope),
        [owner, scope],
    );
    const current = useCallback(() => ownsScope() && refused.current !== scope, [ownsScope, scope]);
    const [read, setRead] = useState(() => emptyRead(scope, 'loading'));
    const [loadingMore, setLoadingMore] = useState(false);
    const [moreExhausted, setMoreExhausted] = useState(false);
    const moreOperation = useRef<AbortController | null>(null);
    // Explicit page ownership: item count is deduplicated and can shrink, so it
    // cannot say which page comes next. Zero means a page added nothing.
    const nextPage = useRef(1);
    const readRef = useRef(read);
    readRef.current = read;
    const invalidateSession = useCallback(() => {
        if (!current()) return;
        refused.current = scope;
        // The refusal blocks callbacks immediately; the guarded queued write clears metadata.
        setRead((previous) => (ownsScope() ? emptyRead(scope, 'session') : previous));
    }, [current, ownsScope, scope]);
    useEffect(() => {
        const operation = new AbortController();
        const active = () => current() && !operation.signal.aborted;
        const request = async (path: string) => {
            if (!active()) throw new DOMException('Aborted', 'AbortError');
            const value = await libraryReadRequest({
                path,
                restUrl: scope.restUrl,
                signal: operation.signal,
                headers: readSessionHeaders(scope.session),
            });
            if (!active()) throw new DOMException('Aborted', 'AbortError');
            return value;
        };
        const requestResponse = async (path: string) => {
            if (!active()) throw new DOMException('Aborted', 'AbortError');
            const value = await libraryReadResponse({
                path,
                restUrl: scope.restUrl,
                signal: operation.signal,
                headers: readSessionHeaders(scope.session),
            });
            if (!active()) throw new DOMException('Aborted', 'AbortError');
            return value;
        };
        if (!current()) return () => operation.abort();
        if (!scope.slug) {
            setRead((previous) => (active() ? emptyRead(scope, 'missing') : previous));
            return () => operation.abort();
        }
        const slug = scope.slug;
        setRead((previous) => (active() ? emptyRead(scope, 'loading') : previous));
        void (async () => {
            try {
                const author = readAuthorProfileRecord(
                    await request(`authors/${encodeURIComponent(slug)}`),
                );
                const resources = await requestResponse(
                    `items?bibliographic_author_ids[]=${author.id}&per_page=${LIBRARY_ITEM_PAGE_SIZE}&hierarchy=omit`,
                );
                const items = readLibraryItemPage(resources.data);
                const total = readTotal(resources.headers.get('X-WP-Total'), items.length);
                nextPage.current = 2;
                setRead((previous) =>
                    active() ? { scope, author, items, total, status: 'ready' } : previous,
                );
            } catch (error) {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) invalidateSession();
                else
                    setRead((previous) =>
                        active()
                            ? emptyRead(scope, missing(error) ? 'missing' : 'error')
                            : previous,
                    );
            }
        })();
        return () => operation.abort();
    }, [current, invalidateSession, scope]);
    useEffect(
        () => () => {
            moreOperation.current?.abort();
            // The aborted request's own completion no longer owns these, so the
            // next scope starts idle instead of inheriting a stuck spinner.
            moreOperation.current = null;
            nextPage.current = 1;
            setLoadingMore(false);
            setMoreExhausted(false);
        },
        [scope],
    );

    /** Append the next resource page without replacing what is already shown. */
    const loadMore = () => {
        const snapshot = read;
        if (
            !current() ||
            loadingMore ||
            moreExhausted ||
            nextPage.current < 1 ||
            snapshot.scope !== scope ||
            snapshot.status !== 'ready' ||
            !snapshot.author ||
            snapshot.items.length >= snapshot.total
        )
            return;
        const page = nextPage.current;
        const operation = new AbortController();
        moreOperation.current?.abort();
        moreOperation.current = operation;
        setLoadingMore(true);
        void (async () => {
            try {
                const response = await libraryReadResponse({
                    path: `items?bibliographic_author_ids[]=${snapshot.author?.id}&per_page=${LIBRARY_ITEM_PAGE_SIZE}&hierarchy=omit&page=${page}`,
                    restUrl: scope.restUrl,
                    signal: operation.signal,
                    headers: readSessionHeaders(scope.session),
                });
                if (!current() || operation.signal.aborted) return;
                const items = readLibraryItemPage(response.data);
                const total = readTotal(response.headers.get('X-WP-Total'), snapshot.total);
                const latest = readRef.current;
                const seen = new Set(latest.items.map((item) => item.id));
                if (items.every((item) => seen.has(item.id))) {
                    // A repeated page adds nothing: stop instead of requesting it forever.
                    nextPage.current = 0;
                    setMoreExhausted(true);
                } else {
                    nextPage.current = page + 1;
                }
                setRead((previous) => {
                    if (!current() || previous.scope !== scope || previous.status !== 'ready')
                        return previous;
                    const currentSeen = new Set(previous.items.map((item) => item.id));
                    return {
                        ...previous,
                        items: [
                            ...previous.items,
                            ...items.filter((item) => !currentSeen.has(item.id)),
                        ],
                        total,
                    };
                });
            } catch (error) {
                if (!current() || operation.signal.aborted) return;
                if (isLibraryReadSessionError(error)) invalidateSession();
            } finally {
                if (moreOperation.current === operation) {
                    moreOperation.current = null;
                    setLoadingMore(false);
                }
            }
        })();
    };

    const applySavedAuthor = (author: AuthorProfileRecord) => {
        setRead((previous) =>
            current() &&
            previous.scope === scope &&
            previous.status === 'ready' &&
            previous.author?.id === author.id
                ? {
                      ...previous,
                      author: {
                          ...author,
                          lms_courses: author.lms_courses ?? previous.author.lms_courses ?? [],
                      },
                  }
                : previous,
        );
    };
    const applyResourceItems = (items: LibraryListItem[]) => {
        setRead((previous) =>
            current() && previous.scope === scope && previous.status === 'ready'
                ? { ...previous, items }
                : previous,
        );
    };
    const verified = sessionCurrent(scope) && refused.current !== scope;
    const visible = read.scope === scope && verified;
    return {
        author: visible ? read.author : null,
        items: visible ? read.items : [],
        total: visible ? read.total : 0,
        status: !verified ? 'session' : visible ? read.status : 'loading',
        hasMore: visible && !moreExhausted && read.items.length < read.total,
        loadingMore,
        loadMore,
        current,
        applySavedAuthor,
        applyResourceItems,
        invalidateSession,
    };
}
