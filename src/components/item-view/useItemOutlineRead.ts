import { readSessionHeaders } from '../../utils/editorSession';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import { readItemOutlinePage, type ItemOutlinePage, type ItemOutlineRequest } from './itemOutline';

interface PageScope {
    readonly request: ItemOutlineRequest;
    readonly cursor: string;
    readonly perPage: number;
    readonly attempt: number;
}

interface PageRead {
    readonly scope: PageScope;
    readonly status: 'loading' | 'ready' | 'error';
    readonly page: ItemOutlinePage | null;
}

const outputRefused = (error: unknown) =>
    typeof error === 'object' &&
    error !== null &&
    'code' in error &&
    error.code === 'catalogue_output_limit' &&
    'data' in error &&
    typeof error.data === 'object' &&
    error.data !== null &&
    'status' in error.data &&
    error.data.status === 413;

/** Keep one current page; parent ownership covers route, language and captured credentials. */
export function useItemOutlineRead(request: ItemOutlineRequest) {
    const [position, setPosition] = useState<PageScope>({
        request,
        cursor: '',
        perPage: 25,
        attempt: 0,
    });
    const selected = position.request === request;
    const cursor = selected ? position.cursor : '';
    const perPage = selected ? position.perPage : 25;
    const attempt = selected ? position.attempt : 0;
    const scope = useMemo<PageScope>(
        () => ({ request, cursor, perPage, attempt }),
        [request, cursor, perPage, attempt],
    );
    const owner = useRef<PageScope | null>(null);
    const refused = useRef<PageScope | null>(null);
    const [read, setRead] = useState<PageRead>({ scope, status: 'loading', page: null });
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useEffect(() => {
        const operation = new AbortController();
        const active = () =>
            owner.current === scope &&
            refused.current !== scope &&
            scope.request.current() &&
            !operation.signal.aborted;
        if (!active()) return () => operation.abort();
        setRead((previous) => (active() ? { scope, status: 'loading', page: null } : previous));
        const params = new URLSearchParams({ per_page: String(scope.perPage) });
        if (scope.cursor) params.set('cursor', scope.cursor);
        if (scope.request.language) params.set('lang', scope.request.language);
        void libraryReadRequest({
            path: `items/${scope.request.id}/outline?${params.toString()}`,
            restUrl: scope.request.restUrl,
            signal: operation.signal,
            headers: {
                ...readSessionHeaders(scope.request.session),
                ...shareTokenHeaders(scope.request.shareToken),
            },
        })
            .then((value) => {
                if (!active()) return;
                const page = readItemOutlinePage(value, scope.request.id, scope.perPage);
                if (page.nextCursor !== null && page.nextCursor === scope.cursor)
                    throw new Error('Item outline continuation did not advance.');
                setRead((previous) => (active() ? { scope, status: 'ready', page } : previous));
            })
            .catch((error: unknown) => {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) {
                    refused.current = scope;
                    setRead((previous) =>
                        owner.current === scope ? { scope, status: 'error', page: null } : previous,
                    );
                    scope.request.refuseSession();
                } else if (scope.perPage > 1 && outputRefused(error)) {
                    owner.current = null;
                    setPosition({ ...scope, perPage: 1, attempt: scope.attempt + 1 });
                } else {
                    setRead((previous) =>
                        active() ? { scope, status: 'error', page: null } : previous,
                    );
                }
            });
        return () => operation.abort();
    }, [scope]);

    const verified = request.current() && refused.current !== scope;
    const visible = verified && read.scope === scope;
    const status = !verified ? 'session' : visible ? read.status : 'loading';
    const page = visible && read.status === 'ready' ? read.page : null;
    const next = () => {
        if (
            !request.current() ||
            refused.current === scope ||
            owner.current !== scope ||
            !page?.nextCursor
        )
            return;
        owner.current = null;
        setPosition({ ...scope, cursor: page.nextCursor });
    };
    const restart = () => {
        if (
            !request.current() ||
            refused.current === scope ||
            owner.current !== scope ||
            status === 'loading'
        )
            return;
        owner.current = null;
        setPosition({ request, cursor: '', perPage: 25, attempt: scope.attempt + 1 });
    };
    return { status, page, next, restart };
}
