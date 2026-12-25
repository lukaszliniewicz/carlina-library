import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { isCurrentEditorSession, type EditorSession } from '../../utils/editorSession';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import {
    AUTHOR_MANAGER_LIMIT,
    readManagedAuthors,
    type ManagedAuthor,
} from './authorManagerRecords';

export interface AuthorManagerContext {
    readonly restUrl: string;
    readonly session: Readonly<EditorSession>;
}
export type AuthorFilter = 'all' | 'unstructured' | 'probable';
export interface AuthorManagerScope {
    readonly context: AuthorManagerContext;
    readonly filter: AuthorFilter;
    readonly search: string;
}
interface Request {
    readonly scope: AuthorManagerScope;
    readonly attempt: number;
}
export interface AuthorManagerSnapshot {
    readonly request: Request;
    readonly authors: readonly ManagedAuthor[];
}
type Status = 'loading' | 'ready' | 'error' | 'session';
interface Read {
    request: Request;
    status: Status;
    snapshot: AuthorManagerSnapshot | null;
}

/** A list result owns its selections and dialog refreshes until explicitly retired. */
export function useAuthorManagerRead(scope: AuthorManagerScope, settledSearch: string) {
    const [attempt, setAttempt] = useState(0);
    const request = useMemo(() => ({ scope, attempt }), [scope, attempt]);
    const owner = useRef<Request | null>(null);
    const operation = useRef<AbortController | null>(null);
    const refused = useRef<AuthorManagerContext | null>(null);
    const context = scope.context;
    const matchesContext = useCallback(
        () =>
            refused.current !== context &&
            isCurrentEditorSession(context.session) &&
            window.freeLibrarySettings?.rest_url === context.restUrl,
        [context],
    );
    const [read, setRead] = useState<Read>({ request, status: 'loading', snapshot: null });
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
    const refuse = useCallback(() => {
        if (owner.current !== request) return;
        refused.current = context;
        retire();
        setRead({ request, status: 'session', snapshot: null });
    }, [context, request, retire]);

    useEffect(() => {
        const controller = new AbortController();
        operation.current = controller;
        const owns = () =>
            owner.current === request &&
            operation.current === controller &&
            !controller.signal.aborted;
        const cleanup = () => {
            controller.abort();
            if (operation.current === controller) operation.current = null;
        };
        if (!matchesContext()) {
            refuse();
            return cleanup;
        }
        if (scope.search !== settledSearch) return cleanup;
        setRead({ request, status: 'loading', snapshot: null });
        void (async () => {
            try {
                const query = new URLSearchParams({ per_page: String(AUTHOR_MANAGER_LIMIT) });
                if (scope.search) query.set('search', scope.search);
                else if (scope.filter === 'unstructured') query.set('is_structured', '0');
                else if (scope.filter === 'probable') query.set('certainty', 'probable');
                const raw = await libraryReadRequest({
                    restUrl: context.restUrl,
                    path: `authors?${query}`,
                    headers: { 'X-WP-Nonce': context.session.nonce },
                    signal: controller.signal,
                });
                if (!owns()) return;
                if (!matchesContext()) {
                    refuse();
                    return;
                }
                const snapshot = { request, authors: readManagedAuthors(raw) };
                setRead((previous) =>
                    owns() && matchesContext() ? { request, status: 'ready', snapshot } : previous,
                );
            } catch (error: unknown) {
                if (!owns()) return;
                if (!matchesContext() || isLibraryReadSessionError(error)) refuse();
                else setRead({ request, status: 'error', snapshot: null });
            }
        })();
        return cleanup;
    }, [context, matchesContext, refuse, request, scope, settledSearch]);

    const isCurrentSnapshot = useCallback(
        (candidate: AuthorManagerSnapshot | null) =>
            candidate !== null &&
            owner.current === request &&
            matchesContext() &&
            read.status === 'ready' &&
            read.snapshot === candidate &&
            candidate.request === request,
        [matchesContext, read, request],
    );
    const acceptSnapshot = useCallback(
        (candidate: AuthorManagerSnapshot | null) => {
            if (owner.current === request && !matchesContext()) refuse();
            return isCurrentSnapshot(candidate);
        },
        [isCurrentSnapshot, matchesContext, refuse, request],
    );
    const status: Status = !matchesContext()
        ? 'session'
        : read.request === request
          ? read.status
          : 'loading';
    return {
        status,
        snapshot: status === 'ready' ? read.snapshot : null,
        retire,
        isCurrentSnapshot,
        acceptSnapshot,
        refresh: (candidate: AuthorManagerSnapshot) => {
            if (!acceptSnapshot(candidate)) return false;
            retire();
            setAttempt((previous) => previous + 1);
            return true;
        },
        retry: () => {
            if (status !== 'error' || owner.current !== request) return;
            if (!matchesContext()) {
                refuse();
                return;
            }
            retire();
            setAttempt((previous) => previous + 1);
        },
    };
}
