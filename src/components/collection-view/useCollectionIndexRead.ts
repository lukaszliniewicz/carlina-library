import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import {
    isCurrentReadSession,
    type EditorSession,
    readSessionHeaders,
} from '../../utils/editorSession';
import {
    COLLECTION_INDEX_PAGE_SIZE,
    readCollectionIndexPage,
    type CollectionIndexRecord,
} from './records';

interface IndexScope extends Readonly<EditorSession> {
    readonly restUrl: string;
}
interface IndexRead {
    scope: IndexScope;
    collections: CollectionIndexRecord[];
    page: number;
    hasMore: boolean;
    pending: boolean;
    failure: 'none' | 'read' | 'session';
}
interface Operation {
    scope: IndexScope;
    controller: AbortController;
    pending: boolean;
}
const emptyRead = (scope: IndexScope): IndexRead => ({
    scope,
    collections: [],
    page: 0,
    hasMore: true,
    pending: true,
    failure: 'none',
});

/** One bounded page per action; failed continuations retain the accepted cursor. */
export function useCollectionIndexRead(session: EditorSession, restUrl: string) {
    const { isLoggedIn, userId, nonce } = session;
    const scope = useMemo(
        () => ({ isLoggedIn, userId, nonce, restUrl }),
        [isLoggedIn, userId, nonce, restUrl],
    );
    const committed = useRef<IndexScope | null>(null);
    const operation = useRef<Operation | null>(null);
    const [read, setRead] = useState(() => emptyRead(scope));
    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            committed.current = null;
        };
    }, [scope]);
    const isCurrent = useCallback(
        () =>
            committed.current === scope &&
            isCurrentReadSession(scope) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const requestPage = useCallback(
        (page: number, afresh = false) => {
            if (!isCurrent() || (operation.current?.scope === scope && operation.current.pending))
                return;
            const owned = { scope, controller: new AbortController(), pending: true };
            operation.current = owned;
            const active = () =>
                isCurrent() && operation.current === owned && !owned.controller.signal.aborted;
            setRead((previous) =>
                active()
                    ? {
                          ...(previous.scope === scope ? previous : emptyRead(scope)),
                          pending: true,
                          failure: 'none',
                      }
                    : previous,
            );
            void (async () => {
                try {
                    const data = await libraryReadRequest({
                        restUrl: scope.restUrl,
                        path: `collections?page=${page}&per_page=${COLLECTION_INDEX_PAGE_SIZE}`,
                        signal: owned.controller.signal,
                        headers: readSessionHeaders(scope),
                    });
                    if (!active()) return;
                    const rows = readCollectionIndexPage(data);
                    setRead((previous) => {
                        if (!active()) return previous;
                        const current =
                            previous.scope === scope && !afresh ? previous : emptyRead(scope);
                        if (current.page !== page - 1) return previous;
                        const byId = new Map(current.collections.map((row) => [row.id, row]));
                        rows.forEach((row) => byId.set(row.id, row));
                        return {
                            scope,
                            collections: Array.from(byId.values()),
                            page,
                            hasMore: rows.length === COLLECTION_INDEX_PAGE_SIZE,
                            pending: false,
                            failure: 'none',
                        };
                    });
                } catch (error) {
                    const failure = isLibraryReadSessionError(error) ? 'session' : 'read';
                    setRead((previous) =>
                        active()
                            ? {
                                  ...(failure !== 'session' && !afresh && previous.scope === scope
                                      ? previous
                                      : emptyRead(scope)),
                                  pending: false,
                                  failure,
                              }
                            : previous,
                    );
                } finally {
                    // Keep the completion's identity through React's queued state write.
                    owned.pending = false;
                }
            })();
        },
        [scope, isCurrent],
    );
    useEffect(() => {
        requestPage(1);
        return () => {
            if (operation.current?.scope === scope) {
                operation.current.controller.abort();
                operation.current = null;
            }
        };
    }, [scope, requestPage]);

    const sessionCurrent =
        isCurrentReadSession(scope) && window.freeLibrarySettings?.rest_url === scope.restUrl;
    const visible = read.scope === scope && sessionCurrent;
    const loadMore = () => {
        if (visible && !read.pending && read.hasMore && read.failure === 'none')
            requestPage(read.page + 1);
    };
    const retry = () => {
        if (visible && !read.pending && read.failure === 'read') requestPage(read.page + 1);
    };
    /** Read the list afresh for somebody who has just changed it; what is shown stays until then. */
    const refresh = () => {
        if (!isCurrent()) return;
        operation.current?.controller.abort();
        operation.current = null;
        requestPage(1, true);
    };
    return {
        refresh,
        collections: visible ? read.collections : [],
        loaded: visible && read.page > 0,
        isLoading: sessionCurrent && (!visible || read.pending),
        error: !sessionCurrent || (visible && read.failure !== 'none'),
        requiresReload: !sessionCurrent || (visible && read.failure === 'session'),
        hasMore: visible && read.hasMore,
        loadMore,
        retry,
    };
}
