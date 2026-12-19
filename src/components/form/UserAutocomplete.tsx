import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { readNetworkUserResults, type NetworkUserResult } from '../../utils/networkUserResults';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import Icon from '../Icon';

interface UserAutocompleteProps {
    onSelect: (user: NetworkUserResult) => void;
}
interface Results {
    owner: object;
    status: 'searching' | 'ready' | 'error' | 'session';
    users: NetworkUserResult[];
}

const UserAutocomplete = ({ onSelect }: UserAutocompleteProps) => {
    const [query, setQuery] = useState('');
    const term = query.trim();
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings?.rest_url;
    const context = useMemo(
        () => ({ isLoggedIn, userId, nonce, restUrl }),
        [isLoggedIn, userId, nonce, restUrl],
    );
    const owner = useMemo(() => ({ term, ...context }), [term, context]);
    const refused = useRef<object | null>(null);
    const committed = useRef<object | null>(null);
    const active = useRef<AbortController | null>(null);
    const delivered = useRef<Results | null>(null);
    const callback = useRef(onSelect);
    const [retry, setRetry] = useState(0);
    const [result, setResult] = useState<Results | null>(null);
    const visible = result?.owner === owner ? result : null;
    const current = useCallback(
        () =>
            committed.current === owner &&
            refused.current !== context &&
            isCurrentEditorSession(owner) &&
            window.freeLibrarySettings?.rest_url === owner.restUrl,
        [context, owner],
    );
    useLayoutEffect(() => {
        callback.current = onSelect;
    }, [onSelect]);
    useLayoutEffect(() => {
        committed.current = owner;
        return () => {
            if (committed.current === owner) committed.current = null;
            active.current?.abort();
            active.current = null;
            delivered.current = null;
        };
    }, [owner]);
    useEffect(() => {
        if (term.length < 3) return undefined;
        if (!current()) {
            refused.current = context;
            setResult({ owner, status: 'session', users: [] });
            return undefined;
        }
        const operation = new AbortController();
        active.current = operation;
        delivered.current = null;
        setResult({ owner, status: 'searching', users: [] });
        const ownsRead = () =>
            current() && active.current === operation && !operation.signal.aborted;
        const timer = setTimeout(() => {
            void (async () => {
                try {
                    if (!ownsRead()) throw new Error('Unavailable user search.');
                    const raw = await libraryReadRequest({
                        restUrl: owner.restUrl ?? '',
                        path: `searches/users?term=${encodeURIComponent(term)}`,
                        signal: operation.signal,
                        headers: { 'X-WP-Nonce': nonce },
                    });
                    const users = readNetworkUserResults(raw);
                    if (!ownsRead()) throw new Error('Unavailable user search.');
                    const next: Results = { owner, status: 'ready', users };
                    delivered.current = next;
                    setResult(next);
                } catch (failure: unknown) {
                    if (
                        committed.current === owner &&
                        active.current === operation &&
                        !operation.signal.aborted
                    ) {
                        const sessionFailed = !current() || isLibraryReadSessionError(failure);
                        if (sessionFailed) refused.current = context;
                        setResult({
                            owner,
                            status: sessionFailed ? 'session' : 'error',
                            users: [],
                        });
                    }
                } finally {
                    if (active.current === operation) active.current = null;
                }
            })();
        }, 300);
        return () => {
            clearTimeout(timer);
            operation.abort();
            if (active.current === operation) active.current = null;
            delivered.current = null;
        };
    }, [context, current, nonce, owner, retry, term]);

    const select = (user: NetworkUserResult) => {
        if (
            !visible ||
            visible.status !== 'ready' ||
            delivered.current !== visible ||
            !visible.users.includes(user)
        )
            return;
        if (!current()) {
            delivered.current = null;
            refused.current = context;
            setResult({ owner, status: 'session', users: [] });
            return;
        }
        delivered.current = null;
        setQuery('');
        setResult(null);
        callback.current(user);
    };
    return (
        <div className="relative">
            <input
                type="text"
                value={query}
                disabled={refused.current === context}
                onChange={(event) => setQuery(event.target.value)}
                placeholder={__('Search user...', 'free-library')}
                aria-label={__('Search user...', 'free-library')}
                className="w-full p-2 border fl-border-control-border rounded fl-text-text"
            />
            {visible?.status === 'session' && (
                <div>
                    <p role="alert" className="text-sm fl-text-danger">
                        {__(
                            'Your session could not be verified. Reload the library to continue.',
                            'free-library',
                        )}
                    </p>
                    <button
                        type="button"
                        className="button button-small"
                        onClick={() => window.location.reload()}
                    >
                        {__('Reload library', 'free-library')}
                    </button>
                </div>
            )}
            {visible?.status === 'searching' && (
                <p role="status" className="text-sm fl-text-muted">
                    <Icon name="update" className="animate-spin" />{' '}
                    {__('Searching users...', 'free-library')}
                </p>
            )}
            {visible?.status === 'error' && (
                <div>
                    <p role="alert" className="text-sm fl-text-danger">
                        {__('Users could not be loaded. Please try again.', 'free-library')}
                    </p>
                    <button
                        type="button"
                        className="button button-small"
                        onClick={() => setRetry((previous) => previous + 1)}
                    >
                        {__('Retry user search', 'free-library')}
                    </button>
                </div>
            )}
            {visible?.status === 'ready' && visible.users.length === 0 && (
                <p role="status" className="text-sm fl-text-muted">
                    {__('No users found.', 'free-library')}
                </p>
            )}
            {visible?.status === 'ready' && visible.users.length > 0 && (
                <ul className="free-library-user-autocomplete-results absolute z-10 m-0 mt-1 max-h-48 w-full list-none overflow-y-auto rounded border fl-border-border fl-bg-surface p-0 text-left shadow-lg">
                    {visible.users.map((user) => (
                        <li
                            key={user.id}
                            className="m-0 list-none border-b fl-border-border p-0 last:border-0"
                        >
                            <button
                                type="button"
                                className="w-full p-2 hover:fl-bg-sunken cursor-pointer flex items-center gap-2 text-left"
                                onClick={() => select(user)}
                            >
                                {user.avatar && (
                                    <img
                                        src={user.avatar}
                                        className="w-6 h-6 rounded-full"
                                        alt=""
                                        loading="lazy"
                                        decoding="async"
                                        width={24}
                                        height={24}
                                    />
                                )}
                                <span className="fl-text-text font-medium">{user.name}</span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
};
export default UserAutocomplete;
