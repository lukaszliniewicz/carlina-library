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
import { readItemLookupResults, type ItemLookupSelection } from './itemLookupRecords';

const EMPTY_EXCLUDED_IDS: readonly number[] = [];
const exclusions = (ids: readonly number[]): string | null =>
    ids.every((id) => Number.isSafeInteger(id) && id > 0)
        ? [...new Set(ids)].sort((a, b) => a - b).join(',')
        : null;

/** One logical selection target and the original principal own every delivered result. */
export function useItemLookup(
    targetKey: string | number,
    onSelect: (item: ItemLookupSelection) => void,
    excludeIds: readonly number[] = EMPTY_EXCLUDED_IDS,
) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const [restUrl] = useState(() => settings.rest_url);
    const [draft, setDraft] = useState({ targetKey, value: '' });
    const query = draft.targetKey === targetKey ? draft.value : '';
    const term = query.trim();
    const excluded = exclusions(excludeIds);
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({ query, excluded, targetKey, attempt }),
        [query, excluded, targetKey, attempt],
    );
    type Read = {
        scope: typeof scope;
        status: 'loading' | 'ready' | 'error';
        rows: readonly ItemLookupSelection[];
    };
    const [read, setRead] = useState<Read | null>(null);
    const owner = useRef<typeof scope | null>(null);
    const request = useRef<AbortController | null>(null);
    const delivered = useRef<Read | null>(null);
    const callback = useRef(onSelect);
    const refused = useRef(false);
    const [expired, setExpired] = useState(false);
    const currentSession = useCallback(
        () => isCurrentEditorSession(session) && window.freeLibrarySettings?.rest_url === restUrl,
        [session, restUrl],
    );
    const refuse = useCallback(() => {
        refused.current = true;
        request.current?.abort();
        delivered.current = null;
        setExpired(true);
    }, []);

    useLayoutEffect(() => {
        callback.current = onSelect;
    }, [onSelect]);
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
        if (term.length < 3 || excluded === null || !current()) return;
        if (!currentSession()) {
            refuse();
            return;
        }
        const timer = setTimeout(() => {
            if (!current()) return;
            if (!currentSession()) {
                refuse();
                return;
            }
            setRead({ scope, status: 'loading', rows: [] });
            const ids = excluded ? excluded.split(',') : [];
            const path =
                `searches/items?term=${encodeURIComponent(term)}` +
                ids.map((id) => `&exclude[]=${id}`).join('');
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
                    if (!response.ok || response.status !== 200) throw new Error('Lookup failed.');
                    const rows = readItemLookupResults(response.data);
                    if (rows.some((row) => ids.includes(String(row.id))))
                        throw new Error('Excluded item returned.');
                    setRead({ scope, status: 'ready', rows });
                })
                .catch(() => {
                    if (!current()) return;
                    if (!currentSession()) refuse();
                    else setRead({ scope, status: 'error', rows: [] });
                });
        }, 300);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [scope, term, excluded, session, restUrl, currentSession, refuse]);

    const unavailable = expired || !currentSession();
    const visible = read?.scope === scope ? read : null;
    const eligible = term.length >= 3;
    const rows =
        !unavailable && excluded !== null && visible?.status === 'ready' ? visible.rows : [];
    const status = unavailable
        ? 'session'
        : excluded === null
          ? 'error'
          : !eligible
            ? 'idle'
            : (visible?.status ?? 'loading');
    return {
        query,
        rows,
        status,
        setQuery: (value: string) => setDraft({ targetKey, value }),
        retry: () => {
            if (!currentSession()) refuse();
            else if (!refused.current) setAttempt((previous) => previous + 1);
        },
        select: (item: ItemLookupSelection) => {
            if (owner.current !== scope || refused.current) return;
            if (!currentSession()) {
                refuse();
                return;
            }
            const result = delivered.current;
            if (result?.scope !== scope || !result.rows.includes(item)) return;
            delivered.current = null;
            request.current?.abort();
            setDraft({ targetKey, value: '' });
            callback.current(item);
        },
    };
}
