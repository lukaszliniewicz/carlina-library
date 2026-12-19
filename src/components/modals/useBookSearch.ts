import { readImportedAuthor } from '../../utils/importedAuthor';
import { useCallback, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import {
    readBookImport,
    readBookSearchResults,
    type BookMetadata,
    type BookPrefill,
    type BookProvider,
    type BookSearchResults,
} from './bookSearchResults';

type SearchBy = 'all' | 'title' | 'author' | 'isbn';
type Criteria = { query: string; search_by: SearchBy; api: BookProvider | 'auto'; exact: string };
type SearchRequest = { criteria: Criteria; page: number };
interface Snapshot {
    owner: object;
    status: 'idle' | 'searching' | 'ready' | 'search-error' | 'selecting' | 'selection-error';
    result: BookSearchResults | null;
    request: SearchRequest | null;
    selecting: BookMetadata | null;
}
export function useBookSearch(isOpen: boolean, editorScope: string) {
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const owner = useMemo(
        () => ({ isOpen, editorScope, isLoggedIn, userId, nonce }),
        [isOpen, editorScope, isLoggedIn, userId, nonce],
    );
    const [query, setQuery] = useState('');
    const [searchBy, setSearchBy] = useState<SearchBy>('all');
    const [api, setApi] = useState<BookProvider | 'auto'>('auto');
    const [exact, setExact] = useState(false);
    const committed = useRef<object | null>(null);
    const active = useRef<{ owner: object; controller: AbortController } | null>(null);
    const delivered = useRef<{ owner: object; result: BookSearchResults } | null>(null);
    const selection = useRef<{
        owner: object;
        result: BookSearchResults;
        book: BookMetadata;
        metadata: BookMetadata;
        detailsUnavailable: boolean;
    } | null>(null);
    const [snapshot, setSnapshot] = useState<Snapshot>({
        owner,
        status: 'idle',
        result: null,
        request: null,
        selecting: null,
    });
    const visible: Snapshot =
        snapshot.owner === owner
            ? snapshot
            : {
                  owner,
                  status: 'idle',
                  result: null,
                  request: null,
                  selecting: null,
              };
    useLayoutEffect(() => {
        committed.current = owner;
        return () => {
            if (committed.current === owner) committed.current = null;
            if (active.current?.owner === owner) {
                active.current.controller.abort();
                active.current = null;
            }
            if (delivered.current?.owner === owner) delivered.current = null;
            if (selection.current?.owner === owner) selection.current = null;
        };
    }, [owner]);
    const sessionIsCurrent = useCallback(
        () => isCurrentEditorSession({ isLoggedIn, userId, nonce }),
        [isLoggedIn, userId, nonce],
    );

    const search = async (requested?: SearchRequest) => {
        if (committed.current !== owner || !isOpen || active.current) return;
        const request = requested ?? {
            criteria: { query: query.trim(), search_by: searchBy, api, exact: exact ? '1' : '0' },
            page: 1,
        };
        if (
            !request.criteria.query ||
            !Number.isSafeInteger(request.page) ||
            request.page < 1 ||
            request.page > 1000
        )
            return;
        const previous = requested ? visible.result : null;
        delivered.current = null;
        selection.current = null;
        if (!sessionIsCurrent()) {
            setSnapshot({ owner, status: 'search-error', result: null, request, selecting: null });
            return;
        }
        const operation = { owner, controller: new AbortController() };
        active.current = operation;
        setSnapshot({ owner, status: 'searching', result: previous, request, selecting: null });
        const current = () =>
            committed.current === owner &&
            active.current === operation &&
            !operation.controller.signal.aborted;
        try {
            const params = new URLSearchParams({ ...request.criteria, page: String(request.page) });
            const reply = await apiFetch<unknown>({
                path: `searches/books?${params.toString()}`,
                headers: { 'X-WP-Nonce': nonce },
                signal: operation.controller.signal,
            });
            if (!current()) return;
            if (!sessionIsCurrent()) throw new Error('Book lookup session changed.');
            const result = readBookSearchResults(
                reply,
                request.page,
                request.criteria.api === 'auto' ? undefined : request.criteria.api,
            );
            const pinned = { ...request, criteria: { ...request.criteria, api: result.provider } };
            delivered.current = { owner, result };
            setSnapshot({ owner, status: 'ready', result, request: pinned, selecting: null });
        } catch {
            if (!current()) return;
            const retained = sessionIsCurrent() ? previous : null;
            delivered.current = retained ? { owner, result: retained } : null;
            setSnapshot({
                owner,
                status: 'search-error',
                result: retained,
                request,
                selecting: null,
            });
        } finally {
            if (active.current === operation) active.current = null;
        }
    };

    const select = async (book: BookMetadata, apply: (prefill: BookPrefill) => void) => {
        if (
            committed.current !== owner ||
            !isOpen ||
            active.current ||
            delivered.current?.owner !== owner ||
            delivered.current.result !== visible.result ||
            !delivered.current.result.books.includes(book)
        )
            return;
        if (!sessionIsCurrent()) {
            delivered.current = null;
            selection.current = null;
            setSnapshot({
                owner,
                status: 'search-error',
                result: null,
                request: null,
                selecting: null,
            });
            return;
        }
        const result = delivered.current.result;
        const operation = { owner, controller: new AbortController() };
        active.current = operation;
        setSnapshot({ ...visible, status: 'selecting', selecting: book });
        const current = () =>
            committed.current === owner &&
            active.current === operation &&
            !operation.controller.signal.aborted;
        let prefill: BookPrefill | null = null;
        try {
            // Bound automatic matching, not stored author credits or the metadata DTO.
            if (book.author_names.length > 100)
                throw new Error('Automatic contributor budget exceeded.');
            let cached = selection.current;
            if (
                !cached ||
                cached.owner !== owner ||
                cached.result !== result ||
                cached.book !== book
            ) {
                let metadata = book;
                let detailsUnavailable = false;
                try {
                    const reply = await apiFetch<unknown>({
                        path: 'searches/books/import',
                        method: 'POST',
                        data: { isbn: book.isbn, source: book.provider },
                        headers: { 'X-WP-Nonce': nonce },
                        signal: operation.controller.signal,
                    });
                    if (!current()) return;
                    if (!sessionIsCurrent()) throw new Error('Book lookup session changed.');
                    metadata = readBookImport(reply, book);
                } catch {
                    if (!current()) return;
                    if (!sessionIsCurrent()) throw new Error('Book lookup session changed.');
                    detailsUnavailable = true;
                }
                cached = { owner, result, book, metadata, detailsUnavailable };
                // Enrichment may have created a cover. Author-read retries reuse this attempt.
                selection.current = cached;
            }
            if (cached.metadata.author_names.length > 100)
                throw new Error('Automatic contributor budget exceeded.');
            const authors: NonNullable<BookPrefill['authors']> = [];
            const resolved = new Map<string, NonNullable<BookPrefill['authors']>[number]>();
            // One read per distinct name, at most four at a time: a
            // multi-contributor volume no longer waits for each name in turn.
            const names = [...new Set(cached.metadata.author_names)];
            let nextName = 0;
            const resolveNames = async () => {
                while (nextName < names.length) {
                    const name = names[nextName++];
                    if (name === undefined) return;
                    if (!current()) return;
                    if (!sessionIsCurrent()) throw new Error('Book lookup session changed.');
                    const params = new URLSearchParams({
                        search: name,
                        per_page: '100',
                        page: '1',
                    });
                    const reply = await apiFetch({
                        path: `authors?${params.toString()}`,
                        parse: false,
                        headers: { 'X-WP-Nonce': nonce },
                        signal: operation.controller.signal,
                    });
                    if (!current()) return;
                    if (!sessionIsCurrent()) throw new Error('Book lookup session changed.');
                    resolved.set(name, await readImportedAuthor(reply, name));
                }
            };
            await Promise.all(
                Array.from({ length: Math.min(4, names.length) }, () => resolveNames()),
            );
            for (const name of cached.metadata.author_names) {
                const author = resolved.get(name);
                if (author) authors.push({ ...author });
            }
            if (!current()) return;
            if (!sessionIsCurrent()) throw new Error('Book lookup session changed.');
            prefill = {
                metadata: cached.metadata,
                authors: authors.length > 0 ? authors : null,
                detailsUnavailable: cached.detailsUnavailable,
            };
        } catch {
            if (!current()) return;
            const retained = sessionIsCurrent();
            if (!retained) {
                delivered.current = null;
                selection.current = null;
            }
            setSnapshot({
                ...visible,
                status: retained ? 'selection-error' : 'search-error',
                result: retained ? result : null,
                selecting: retained ? book : null,
            });
        } finally {
            if (active.current === operation) active.current = null;
        }
        if (
            !prefill ||
            committed.current !== owner ||
            !sessionIsCurrent() ||
            delivered.current?.result !== result
        )
            return;
        delivered.current = null;
        selection.current = null;
        apply(prefill);
    };
    const dismiss = () => {
        if (committed.current !== owner) return;
        committed.current = null;
        active.current?.controller.abort();
        active.current = null;
        delivered.current = null;
        selection.current = null;
        setSnapshot({ owner, status: 'idle', result: null, request: null, selecting: null });
    };
    return {
        query,
        setQuery,
        searchBy,
        setSearchBy,
        api,
        setApi,
        exact,
        setExact,
        result: visible.result,
        isBusy: visible.status === 'searching' || visible.status === 'selecting',
        isLoading: visible.status === 'searching',
        selecting: visible.status === 'selecting' ? visible.selecting : null,
        failedSelection: visible.status === 'selection-error' ? visible.selecting : null,
        hasError: visible.status === 'search-error' || visible.status === 'selection-error',
        isEmpty: visible.status === 'ready' && visible.result?.books.length === 0,
        search: () => search(),
        page: (page: number) => visible.request && search({ ...visible.request, page }),
        retry: () => visible.request && search(visible.request),
        select,
        dismiss,
    };
}
