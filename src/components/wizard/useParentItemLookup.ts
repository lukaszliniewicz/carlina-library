import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import {
    readParentItem,
    readParentItemChoices,
    readParentItemId,
    type ParentItemChoice,
} from './parentItemRecords';

/** The current type, parent and original session own both catalogue and title reads. */
export function useParentItemLookup(
    typeKey: string,
    parentId: string | number,
    onChange: (item: ParentItemChoice | null) => void,
) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const [restUrl] = useState(() => settings.rest_url);
    const parentKey = String(parentId);
    const id = readParentItemId(parentId);
    const hasParent = id !== 0;
    const [draft, setDraft] = useState({ typeKey, parentKey, value: '' });
    const query = draft.typeKey === typeKey && draft.parentKey === parentKey ? draft.value : '';
    const term = query.trim();
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({ typeKey, parentKey, query, attempt }),
        [typeKey, parentKey, query, attempt],
    );
    type Read = {
        scope: typeof scope;
        status: 'loading' | 'ready' | 'error';
        rows: readonly ParentItemChoice[];
    };
    const [read, setRead] = useState<Read | null>(null);
    const owner = useRef<typeof scope | null>(null);
    const request = useRef<AbortController | null>(null);
    const delivered = useRef<Read | null>(null);
    const callback = useRef(onChange);
    const refused = useRef(false);
    const [expired, setExpired] = useState(false);
    const currentSession = useCallback(
        () => isCurrentEditorSession(session) && window.freeLibrarySettings?.rest_url === restUrl,
        [session, restUrl],
    );
    const refuse = useCallback(() => {
        refused.current = true;
        delivered.current = null;
        request.current?.abort();
        setExpired(true);
    }, []);
    useLayoutEffect(() => {
        callback.current = onChange;
    }, [onChange]);
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
            request.current?.abort();
            delivered.current = null;
        };
    }, [scope]);
    useLayoutEffect(() => {
        if (!currentSession()) refuse();
    });
    useLayoutEffect(() => {
        delivered.current = read?.scope === scope && read.status === 'ready' ? read : null;
        return () => {
            if (delivered.current === read) delivered.current = null;
        };
    }, [read, scope]);
    useEffect(() => {
        const controller = new AbortController();
        request.current = controller;
        const current = () =>
            owner.current === scope && !controller.signal.aborted && !refused.current;
        if (id === null || (!hasParent && term.length < 2) || !current()) return;
        if (!currentSession()) {
            refuse();
            return;
        }
        const load = () => {
            if (!current()) return;
            if (!currentSession()) {
                refuse();
                return;
            }
            setRead({ scope, status: 'loading', rows: [] });
            const path = hasParent
                ? `items/${id}?hierarchy=omit`
                : `items?search=${encodeURIComponent(term)}&per_page=10&hierarchy=omit`;
            void libraryRestTransport({
                restUrl,
                path,
                method: 'GET',
                headers: { 'X-WP-Nonce': session.nonce },
                signal: controller.signal,
            })
                .then((response) => {
                    if (!current()) return;
                    if (
                        !currentSession() ||
                        (response.status === 403 && isLibraryReadSessionError(response.data))
                    ) {
                        refuse();
                        return;
                    }
                    if (!response.ok || response.status !== 200)
                        throw new Error('Parent read failed.');
                    const rows = hasParent
                        ? [readParentItem(response.data, id)]
                        : readParentItemChoices(response.data);
                    setRead({ scope, status: 'ready', rows });
                })
                .catch(() => {
                    if (!current()) return;
                    if (!currentSession()) refuse();
                    else setRead({ scope, status: 'error', rows: [] });
                });
        };
        const timer = hasParent ? null : setTimeout(load, 300);
        if (hasParent) load();
        return () => {
            if (timer !== null) clearTimeout(timer);
            controller.abort();
        };
    }, [scope, id, hasParent, term, session, restUrl, currentSession, refuse]);

    const unavailable = expired || !currentSession();
    const visible = read?.scope === scope ? read : null;
    const status = unavailable
        ? 'session'
        : id === null
          ? 'error'
          : !hasParent && term.length < 2
            ? 'idle'
            : (visible?.status ?? 'loading');
    const rows = status === 'ready' ? (visible?.rows ?? []) : [];
    const change = (item: ParentItemChoice | null) => {
        if (owner.current !== scope || refused.current) return;
        if (!currentSession()) {
            refuse();
            return;
        }
        if (item !== null && (hasParent || !delivered.current?.rows.includes(item))) return;
        delivered.current = null;
        request.current?.abort();
        setDraft({ typeKey, parentKey, value: '' });
        callback.current(item);
    };
    return {
        query,
        rows,
        hasParent,
        invalidParent: id === null,
        status,
        setQuery: (value: string) => setDraft({ typeKey, parentKey, value }),
        change,
        retry: () => {
            if (!currentSession()) refuse();
            else if (!refused.current) setAttempt((previous) => previous + 1);
        },
    };
}
