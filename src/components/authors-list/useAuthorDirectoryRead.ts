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
import { isLibraryReadSessionError, libraryReadResponse } from '../../utils/libraryReadRequest';
import { AUTHOR_DIRECTORY_PAGE_SIZE, readDirectoryAuthors, readDirectoryTotal } from './records';

export interface DirectoryScope {
    readonly query: string;
    readonly order: 'name' | 'works';
    readonly restUrl: string;
    readonly session: Readonly<EditorSession>;
}
interface DirectoryRequest {
    scope: DirectoryScope;
    page: number;
    attempt: number;
}
interface DirectorySnapshot {
    scope: DirectoryScope;
    page: number;
    authors: ReturnType<typeof readDirectoryAuthors>;
    total: number;
}
type DirectoryStatus = 'loading' | 'ready' | 'error' | 'session';
interface DirectoryRead {
    request: DirectoryRequest;
    snapshot: DirectorySnapshot | null;
    status: DirectoryStatus;
}

/** A confirmed page survives continuation failure only within its query/viewer owner. */
export function useAuthorDirectoryRead(scope: DirectoryScope, settledQuery: string) {
    const [intent, setIntent] = useState<DirectoryRequest>({ scope, page: 1, attempt: 0 });
    const request = useMemo(
        () => (intent.scope === scope ? intent : { scope, page: 1, attempt: 0 }),
        [scope, intent],
    );
    const owner = useRef<DirectoryRequest | null>(null);
    const operation = useRef<AbortController | null>(null);
    const refused = useRef<DirectoryScope | null>(null);
    const ownsRequest = useCallback(
        () =>
            owner.current === request &&
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [request, scope],
    );
    const current = useCallback(
        () => ownsRequest() && refused.current !== scope,
        [ownsRequest, scope],
    );
    const [read, setRead] = useState<DirectoryRead>({
        request,
        snapshot: null,
        status: 'loading',
    });
    useLayoutEffect(() => {
        owner.current = request;
        return () => {
            if (owner.current === request) owner.current = null;
        };
    }, [request]);
    const retire = useCallback(() => {
        if (owner.current !== request) return;
        owner.current = null;
        operation.current?.abort();
    }, [request]);
    const startPage = useCallback(
        (page: number) => {
            if (!current() || !Number.isSafeInteger(page) || page < 1) return;
            retire();
            setIntent({ scope, page, attempt: request.attempt + 1 });
        },
        [current, request, retire, scope],
    );
    useEffect(() => {
        const controller = new AbortController();
        operation.current = controller;
        const active = () => current() && !controller.signal.aborted;
        const cleanup = () => {
            controller.abort();
            if (operation.current === controller) operation.current = null;
        };
        if (!current() || scope.query !== settledQuery) return cleanup;
        setRead((previous) => (active() ? { ...previous, request, status: 'loading' } : previous));
        void (async () => {
            try {
                const query = new URLSearchParams({
                    context: 'directory',
                    per_page: String(AUTHOR_DIRECTORY_PAGE_SIZE),
                    page: String(request.page),
                });
                if (scope.query) query.set('search', scope.query);
                if (scope.order === 'works') query.set('orderby', 'works');
                const response = await libraryReadResponse({
                    path: `authors?${query}`,
                    restUrl: scope.restUrl,
                    headers: readSessionHeaders(scope.session),
                    signal: controller.signal,
                });
                if (!active()) return;
                const authors = readDirectoryAuthors(response.data);
                const offset = (request.page - 1) * AUTHOR_DIRECTORY_PAGE_SIZE;
                if (!Number.isSafeInteger(offset)) throw new Error('Invalid directory offset.');
                const total = readDirectoryTotal(
                    response.headers.get('X-WP-Total'),
                    authors.length ? offset + authors.length : 0,
                );
                if (!authors.length && request.page > 1 && offset >= total) {
                    // Concurrent removals can make a formerly valid page disappear.
                    startPage(1);
                    return;
                }
                if (!authors.length && total > offset)
                    throw new Error('Inconsistent directory count.');
                setRead((previous) =>
                    active()
                        ? {
                              request,
                              status: 'ready',
                              snapshot: { scope, page: request.page, authors, total },
                          }
                        : previous,
                );
            } catch (error) {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) {
                    refused.current = scope;
                    setRead((previous) =>
                        ownsRequest() ? { request, status: 'session', snapshot: null } : previous,
                    );
                } else
                    setRead((previous) =>
                        active() ? { ...previous, request, status: 'error' } : previous,
                    );
            }
        })();
        return cleanup;
    }, [current, ownsRequest, request, scope, settledQuery, startPage]);

    const verified =
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        refused.current !== scope;
    const snapshot = verified && read.snapshot?.scope === scope ? read.snapshot : null;
    const status: DirectoryStatus = !verified
        ? 'session'
        : read.request === request && scope.query === settledQuery
          ? read.status
          : 'loading';
    return {
        authors: snapshot?.authors ?? [],
        total: snapshot?.total ?? null,
        page: snapshot?.page ?? 1,
        status,
        retire,
        retry: () => startPage(request.page),
        previous: () => {
            if (status !== 'loading' && snapshot && snapshot.page > 1) startPage(snapshot.page - 1);
        },
        next: () => {
            if (
                status !== 'loading' &&
                snapshot &&
                snapshot.page < Math.ceil(snapshot.total / AUTHOR_DIRECTORY_PAGE_SIZE)
            )
                startPage(snapshot.page + 1);
        },
    };
}
