import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { useSettings } from '../contexts/SettingsContext';
import {
    isCurrentReadSession,
    readEditorSession,
    readSessionHeaders,
} from '../utils/editorSession';
import { isLibraryReadSessionError, libraryReadResponse } from '../utils/libraryReadRequest';

type Status = 'idle' | 'loading' | 'ready' | 'error' | 'session';
type ReadParser<Model> = (value: unknown, headers: Readonly<Pick<Headers, 'get'>>) => Model;

/**
 * The catalogue GETs share a captured owner, without global nonce refresh or path-only cache.
 * An anonymous first read may start from the server's preload (`initial`), never a signed-in one.
 */
export function useCatalogueRead<Model>(
    resource: 'items' | 'items/facets' | 'tocs/entries',
    query: string,
    parse: ReadParser<Model>,
    enabled = true,
    initial?: () => Model | null,
) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const restUrl = settings.rest_url;
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({ resource, query, parse, enabled, session, restUrl, attempt }),
        [resource, query, parse, enabled, session, restUrl, attempt],
    );
    const [firstScope] = useState(scope);
    const [seed] = useState(() =>
        !session.isLoggedIn &&
        session.userId === 0 &&
        isCurrentReadSession(session) &&
        window.freeLibrarySettings?.rest_url === restUrl
            ? (initial?.() ?? null)
            : null,
    );
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef(false);
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        model: Model | null;
        modelQuery: string;
    }>({
        scope,
        status: enabled ? (seed === null ? 'loading' : 'ready') : 'idle',
        model: seed,
        modelQuery: query,
    });
    const sameContext = useCallback(
        () =>
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(
        () => scope.enabled && owner.current === scope && sameContext() && !refused.current,
        [scope, sameContext],
    );
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useLayoutEffect(() => {
        if (!isCurrentReadSession(scope.session)) refused.current = true;
    });
    useEffect(() => {
        const controller = new AbortController();
        const owns = () => owner.current === scope && !controller.signal.aborted;
        const refuse = () => {
            refused.current = true;
            if (owns()) setRead({ scope, status: 'session', model: null, modelQuery: scope.query });
        };
        if (!scope.enabled) return () => controller.abort();
        if (!sameContext() || refused.current) {
            refuse();
            return () => controller.abort();
        }
        if (scope === firstScope && seed !== null) return () => controller.abort();
        const publish = (status: Status, model?: Model) => {
            if (!owns()) return;
            setRead((previous) => {
                if (!owns()) return previous;
                const retained =
                    previous.scope.restUrl === scope.restUrl &&
                    previous.scope.resource === scope.resource
                        ? previous.model
                        : null;
                return {
                    scope,
                    status,
                    model: model === undefined ? retained : model,
                    modelQuery:
                        model === undefined && retained !== null
                            ? previous.modelQuery
                            : scope.query,
                };
            });
        };
        publish('loading');
        void (async () => {
            try {
                const response = await libraryReadResponse({
                    path: `${scope.resource}?${scope.query}`,
                    restUrl: scope.restUrl,
                    headers: readSessionHeaders(scope.session),
                    signal: controller.signal,
                });
                if (!owns()) return;
                if (!sameContext()) {
                    refuse();
                    return;
                }
                const model = scope.parse(response.data, response.headers);
                if (!owns()) return;
                if (!sameContext()) {
                    refuse();
                    return;
                }
                publish('ready', model);
            } catch (error: unknown) {
                if (!owns()) return;
                if (!sameContext() || isLibraryReadSessionError(error)) refuse();
                else publish('error');
            }
        })();
        return () => controller.abort();
    }, [scope, firstScope, seed, sameContext]);
    const verified = sameContext() && !refused.current;
    const status: Status = !verified
        ? 'session'
        : !enabled
          ? 'idle'
          : read.scope === scope
            ? read.status
            : 'loading';
    const visible =
        verified && enabled && read.scope.restUrl === restUrl && read.scope.resource === resource;
    return {
        status,
        model: visible ? read.model : null,
        modelQuery: visible ? read.modelQuery : query,
        current,
        session,
        restUrl,
        retry: () => {
            if (current() && enabled) setAttempt((value) => value + 1);
        },
    };
}
