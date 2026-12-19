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
import { isLibraryReadSessionError, libraryReadRequest } from '../utils/libraryReadRequest';

type Status = 'idle' | 'loading' | 'ready' | 'error' | 'session';

type RegistryPath = 'languages' | 'taxonomies/type/terms' | 'taxonomies/content_category/terms';

/** Fixed metadata reads retain the qualified registry owner; no path-only cache. */
export function useLibraryRegistryRead<Model>(
    path: RegistryPath,
    parse: (value: unknown) => Model,
    enabled = true,
) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const restUrl = settings.rest_url;
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({ restUrl, session, attempt, enabled, path, parse }),
        [restUrl, session, attempt, enabled, path, parse],
    );
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef(false);
    const owns = useCallback(() => {
        if (owner.current !== scope) return false;
        if (!isCurrentReadSession(scope.session)) {
            refused.current = true;
            return false;
        }
        return window.freeLibrarySettings?.rest_url === scope.restUrl;
    }, [scope]);
    const current = useCallback(() => scope.enabled && owns() && !refused.current, [owns, scope]);
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        model: Model | null;
    }>({
        scope,
        status: enabled ? 'loading' : 'idle',
        model: null,
    });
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
        const request = new AbortController();
        const active = () => current() && !request.signal.aborted;
        if (!active()) return () => request.abort();
        setRead({ scope, status: 'loading', model: null });
        void libraryReadRequest({
            path: scope.path,
            restUrl: scope.restUrl,
            headers: readSessionHeaders(scope.session),
            signal: request.signal,
        })
            .then((value) => {
                if (!active()) return;
                const model = scope.parse(value);
                setRead((previous) => (active() ? { scope, status: 'ready', model } : previous));
            })
            .catch((error: unknown) => {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) {
                    refused.current = true;
                    setRead((previous) =>
                        owns() ? { scope, status: 'session', model: null } : previous,
                    );
                } else
                    setRead((previous) =>
                        active() ? { scope, status: 'error', model: null } : previous,
                    );
            });
        return () => request.abort();
    }, [current, owns, scope]);
    const verified =
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        !refused.current;
    const visible = verified && read.scope === scope;
    const status = !verified
        ? ('session' as const)
        : !enabled
          ? ('idle' as const)
          : visible
            ? read.status
            : ('loading' as const);
    return {
        status,
        model: visible ? read.model : null,
        current,
        restUrl,
        session,
        reload: () => {
            if (current()) setAttempt((previous) => previous + 1);
        },
    };
}
