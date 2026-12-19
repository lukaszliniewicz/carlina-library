import { useCallback, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import {
    readArticleSearchResults,
    type ArticleMetadata,
    type ArticleSearchResults,
} from './articleSearchResults';

type SearchBy = 'title' | 'author' | 'doi';
interface Snapshot {
    owner: object;
    status: 'idle' | 'loading' | 'ready' | 'error';
    result: ArticleSearchResults | null;
    requestedPage: number;
}

export function useArticleSearch(isOpen: boolean, editorScope: string) {
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const [query, setQuery] = useState('');
    const [searchBy, setSearchBy] = useState<SearchBy>('title');
    const owner = useMemo(
        () => ({ isOpen, editorScope, query, searchBy, isLoggedIn, userId, nonce }),
        [isOpen, editorScope, query, searchBy, isLoggedIn, userId, nonce],
    );
    const committed = useRef<object | null>(null);
    const active = useRef<{ owner: object; controller: AbortController } | null>(null);
    const delivered = useRef<{ owner: object; result: ArticleSearchResults } | null>(null);
    const [snapshot, setSnapshot] = useState<Snapshot>({
        owner,
        status: 'idle',
        result: null,
        requestedPage: 1,
    });
    const visible: Snapshot =
        snapshot.owner === owner
            ? snapshot
            : { owner, status: 'idle', result: null, requestedPage: 1 };

    useLayoutEffect(() => {
        committed.current = owner;
        return () => {
            if (committed.current === owner) committed.current = null;
            if (active.current?.owner === owner) {
                active.current.controller.abort();
                active.current = null;
            }
            if (delivered.current?.owner === owner) delivered.current = null;
        };
    }, [owner]);

    const sessionIsCurrent = useCallback(
        () => isCurrentEditorSession({ isLoggedIn, userId, nonce }),
        [isLoggedIn, userId, nonce],
    );

    const search = useCallback(
        async (page = 1) => {
            if (
                committed.current !== owner ||
                !isOpen ||
                active.current ||
                !query.trim() ||
                !Number.isSafeInteger(page) ||
                page < 1 ||
                page > 1000
            )
                return;
            delivered.current = null;
            if (!sessionIsCurrent()) {
                setSnapshot({ owner, status: 'error', result: null, requestedPage: page });
                return;
            }
            const previous = snapshot.owner === owner ? snapshot.result : null;
            const operation = { owner, controller: new AbortController() };
            active.current = operation;
            setSnapshot({ owner, status: 'loading', result: previous, requestedPage: page });
            const current = () =>
                committed.current === owner &&
                active.current === operation &&
                !operation.controller.signal.aborted;
            try {
                const params = new URLSearchParams({
                    query: query.trim(),
                    search_by: searchBy,
                    page: String(page),
                });
                const reply = await apiFetch<unknown>({
                    path: `searches/articles?${params.toString()}`,
                    headers: { 'X-WP-Nonce': nonce },
                    signal: operation.controller.signal,
                });
                if (!current()) return;
                if (!sessionIsCurrent()) {
                    setSnapshot({ owner, status: 'error', result: null, requestedPage: page });
                    return;
                }
                const result = readArticleSearchResults(reply, page);
                delivered.current = { owner, result };
                setSnapshot({ owner, status: 'ready', result, requestedPage: page });
            } catch {
                if (!current()) return;
                const retained = sessionIsCurrent() ? previous : null;
                delivered.current = retained ? { owner, result: retained } : null;
                setSnapshot({ owner, status: 'error', result: retained, requestedPage: page });
            } finally {
                if (active.current === operation) active.current = null;
            }
        },
        [owner, isOpen, query, searchBy, nonce, sessionIsCurrent, snapshot],
    );

    const takeArticle = (article: ArticleMetadata): ArticleMetadata | null => {
        if (committed.current !== owner || !isOpen || active.current) return null;
        if (!sessionIsCurrent()) {
            delivered.current = null;
            setSnapshot({ owner, status: 'error', result: null, requestedPage: 1 });
            return null;
        }
        if (
            delivered.current?.owner !== owner ||
            delivered.current.result !== visible.result ||
            !delivered.current.result.articles.includes(article)
        )
            return null;
        delivered.current = null;
        return article;
    };

    const dismiss = () => {
        if (committed.current !== owner) return;
        active.current?.controller.abort();
        active.current = null;
        delivered.current = null;
        setSnapshot({ owner, status: 'idle', result: null, requestedPage: 1 });
    };

    return {
        query,
        setQuery,
        searchBy,
        setSearchBy,
        result: visible.result,
        isLoading: visible.status === 'loading',
        hasError: visible.status === 'error',
        isEmpty: visible.status === 'ready' && visible.result?.articles.length === 0,
        search,
        retry: () => search(visible.requestedPage),
        takeArticle,
        dismiss,
    };
}
