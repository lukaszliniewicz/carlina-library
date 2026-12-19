import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import {
    readAuthorSearchResult,
    readAuthorSearchResults,
    type AuthorSearchResult,
    type AuthorSelection,
} from '../../utils/authorRecords';

type Creation = { owner: object; query: string };
type Result = {
    owner: object;
    query: string;
    status: 'idle' | 'searching' | 'ready' | 'error' | 'verification-error';
    authors: AuthorSearchResult[];
};

export function useAuthorPicker(isOpen: boolean, selectionScope: string, initialQuery: string) {
    const { isLoggedIn: loggedIn, userId, nonce } = readEditorSession(useSettings());
    const owner = useMemo(
        () => ({ isOpen, selectionScope, initialQuery, loggedIn, userId, nonce }),
        [isOpen, selectionScope, initialQuery, loggedIn, userId, nonce],
    );
    const committed = useRef<object | null>(null);
    const active = useRef<{ owner: object; controller: AbortController } | null>(null);
    const delivered = useRef<Result | null>(null);
    const creation = useRef<Creation | null>(null);
    const [creating, setCreating] = useState<Creation | null>(null);
    const [queryState, setQueryState] = useState({ owner, value: initialQuery });
    const [retry, setRetry] = useState<{ owner: object; query: string } | null>(null);
    const query = queryState.owner === owner ? queryState.value : initialQuery;
    const term = query.trim();
    const [result, setResult] = useState<Result>({
        owner,
        query: term,
        status: 'idle',
        authors: [],
    });
    const visible: Result =
        result.owner === owner && result.query === term
            ? result
            : { owner, query: term, status: 'idle', authors: [] };

    const current = useCallback(
        () =>
            committed.current === owner &&
            owner.isOpen &&
            isCurrentEditorSession({
                isLoggedIn: owner.loggedIn,
                userId: owner.userId,
                nonce: owner.nonce,
            }),
        [owner],
    );
    const cancelRead = () => {
        active.current?.controller.abort();
        active.current = null;
        delivered.current = null;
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
            if (creation.current?.owner === owner) creation.current = null;
        };
    }, [owner]);

    useEffect(() => {
        const searchTerm = query.trim();
        const explicitRetry = retry?.owner === owner && retry.query === query;
        if (!owner.isOpen || !searchTerm || (searchTerm.length < 2 && !explicitRetry))
            return undefined;
        const operation = { owner, controller: new AbortController() };
        active.current = operation;
        delivered.current = null;
        setResult({ owner, query: searchTerm, status: 'searching', authors: [] });
        const ownsRead = () =>
            current() && active.current === operation && !operation.controller.signal.aborted;
        const timer = setTimeout(() => {
            const run = async () => {
                try {
                    if (!ownsRead()) throw new Error('Unavailable author search.');
                    const reply = await apiFetch<unknown>({
                        path: `authors?search=${encodeURIComponent(searchTerm)}&per_page=10`,
                        signal: operation.controller.signal,
                        headers: { 'X-WP-Nonce': owner.nonce },
                    });
                    const authors = readAuthorSearchResults(reply, 10);
                    if (!ownsRead()) throw new Error('Unavailable author search.');
                    const next: Result = { owner, query: searchTerm, status: 'ready', authors };
                    delivered.current = next;
                    setResult(next);
                } catch {
                    if (
                        committed.current === owner &&
                        active.current === operation &&
                        !operation.controller.signal.aborted
                    )
                        setResult({ owner, query: searchTerm, status: 'error', authors: [] });
                } finally {
                    if (active.current === operation) active.current = null;
                }
            };
            void run();
        }, 250);
        return () => {
            clearTimeout(timer);
            operation.controller.abort();
            if (active.current === operation) active.current = null;
        };
    }, [owner, query, retry, current]);

    const setQuery = (value: string) => {
        if (committed.current !== owner || value === query) return;
        cancelRead();
        creation.current = null;
        setCreating(null);
        setRetry(null);
        setQueryState({ owner, value });
        setResult({
            owner,
            query: value.trim(),
            status: value.trim().length < 2 ? 'idle' : 'searching',
            authors: [],
        });
    };
    const dismiss = () => {
        if (committed.current !== owner) return;
        cancelRead();
        creation.current = null;
        committed.current = null;
        setCreating(null);
        setResult({ owner, query: term, status: 'idle', authors: [] });
    };
    const apply = (author: AuthorSelection, callback: (value: AuthorSelection) => void) => {
        dismiss();
        callback(author);
    };
    const ownsResult = () =>
        current() && !creation.current && delivered.current === visible && !active.current;
    const ownsShortName = () =>
        current() &&
        !creation.current &&
        !active.current &&
        visible.status === 'idle' &&
        term.length === 1;
    return {
        query,
        result: visible,
        creating: creating?.owner === owner ? creating : null,
        setQuery,
        dismiss,
        retry: () => {
            if (!current() || creation.current || active.current) return;
            delivered.current = null;
            setResult({ owner, query: term, status: 'searching', authors: [] });
            setRetry({ owner, query });
        },
        select: (author: AuthorSearchResult, callback: (value: AuthorSelection) => void) => {
            if (ownsResult() && visible.authors.includes(author)) apply(author, callback);
        },
        quickAdd: (callback: (value: AuthorSelection) => void) => {
            if (
                ownsShortName() ||
                (ownsResult() && visible.authors.length === 0 && term.length >= 2)
            )
                apply({ id: 0, name: term, author_type: 'custom' }, callback);
        },
        startCreation: () => {
            if (!ownsShortName() && !ownsResult()) return;
            const next = { owner, query: term };
            delivered.current = null;
            creation.current = next;
            setCreating(next);
        },
        closeCreation: (token: Creation) => {
            if (!current() || creation.current !== token) return;
            creation.current = null;
            setCreating(null);
            setResult({
                owner,
                query: term,
                status: term.length < 2 ? 'idle' : 'searching',
                authors: [],
            });
            setRetry(term.length < 2 ? null : { owner, query });
        },
        acceptCreation: (
            token: Creation,
            value: unknown,
            callback: (value: AuthorSelection) => void,
        ) => {
            if (!current() || creation.current !== token) return;
            let author: AuthorSearchResult;
            try {
                author = readAuthorSearchResult(value);
            } catch {
                creation.current = null;
                setCreating(null);
                setResult({ owner, query: term, status: 'verification-error', authors: [] });
                return;
            }
            apply(author, callback);
        },
    };
}
