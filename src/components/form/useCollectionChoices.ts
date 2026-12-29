import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import {
    readEditorSession,
    isCurrentReadSession,
    readSessionHeaders,
} from '../../utils/editorSession';
import { libraryReadRequest, isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import { isRecord } from '../../utils/records';

interface CollectionChoice {
    readonly id: number;
    readonly title: string;
    readonly visibility: 'public' | 'private' | null;
}

/** How many collections one request brings, and how many requests are made at most. */
const PAGE = 100;
const PAGES = 20;

/** Only cells used by the selector, from one existing bounded collection page. */
export function readCollectionChoices(value: unknown): readonly CollectionChoice[] {
    if (!Array.isArray(value) || value.length > PAGE)
        throw new Error('Invalid collection choices.');
    const seen = new Set<number>();
    const rows: readonly unknown[] = value;
    return rows.map((row) => {
        if (!isRecord(row)) throw new Error('Invalid collection choice.');
        const id =
            typeof row.id === 'string' && /^[1-9]\d*$/.test(row.id) ? Number(row.id) : row.id;
        if (
            typeof id !== 'number' ||
            !Number.isSafeInteger(id) ||
            id <= 0 ||
            seen.has(id) ||
            typeof row.title !== 'string' ||
            (row.visibility !== null && row.visibility !== 'public' && row.visibility !== 'private')
        )
            throw new Error('Invalid collection choice.');
        seen.add(id);
        return { id, title: row.title, visibility: row.visibility };
    });
}

/** Captured GET ownership is independent of collection creation and item saving. */
export function useCollectionChoices(contextKey: string) {
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings.rest_url;
    const scope = useMemo(
        () => ({ contextKey, restUrl, isLoggedIn, userId, nonce }),
        [contextKey, restUrl, isLoggedIn, userId, nonce],
    );
    const committed = useRef<typeof scope | null>(null);
    const refused = useRef<typeof scope | null>(null);
    const active = useRef<{ scope: typeof scope; controller: AbortController } | null>(null);
    type Status = 'loading' | 'ready' | 'error' | 'session';
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        rows: readonly CollectionChoice[];
    }>({ scope, status: 'loading', rows: [] });
    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            committed.current = null;
            if (active.current?.scope === scope) active.current.controller.abort();
        };
    }, [scope]);
    const current = useCallback(
        () =>
            committed.current === scope &&
            refused.current !== scope &&
            isCurrentReadSession(scope) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const reload = useCallback(async () => {
        if (!current()) throw new Error('Collection context changed.');
        active.current?.controller.abort();
        const operation = { scope, controller: new AbortController() };
        active.current = operation;
        const owns = () =>
            committed.current === scope &&
            active.current === operation &&
            !operation.controller.signal.aborted;
        const publish = (status: Status, rows?: readonly CollectionChoice[]) => {
            if (!owns()) return;
            setRead((previous) =>
                owns()
                    ? {
                          scope,
                          status,
                          rows: rows ?? (previous.scope === scope ? previous.rows : []),
                      }
                    : previous,
            );
        };
        publish('loading');
        try {
            // By number: one may come twice when the list changes between two requests.
            const rows = new Map<number, CollectionChoice>();
            for (let page = 1; page <= PAGES; page += 1) {
                const value = await libraryReadRequest({
                    path: `collections?per_page=${PAGE}${page > 1 ? `&page=${page}` : ''}`,
                    restUrl: scope.restUrl,
                    headers: readSessionHeaders(scope),
                    signal: operation.controller.signal,
                });
                if (!owns()) return;
                if (!current()) throw new Error('Collection context changed.');
                const choices = readCollectionChoices(value);
                choices.forEach((choice) => rows.set(choice.id, choice));
                if (choices.length < PAGE) break;
            }
            publish('ready', [...rows.values()]);
        } catch (error: unknown) {
            if (!owns()) return;
            if (!current() || isLibraryReadSessionError(error)) {
                refused.current = scope;
                publish('session', []);
            } else publish('error');
            throw error;
        }
    }, [scope, current]);
    useEffect(() => {
        void reload().catch(() => undefined);
        return () => {
            if (active.current?.scope === scope) active.current.controller.abort();
        };
    }, [scope, reload]);
    const matching =
        refused.current !== scope &&
        isCurrentReadSession(scope) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl;
    return {
        rows: matching && read.scope === scope ? read.rows : [],
        status: !matching ? 'session' : read.scope === scope ? read.status : 'loading',
        current,
        reload,
    };
}
