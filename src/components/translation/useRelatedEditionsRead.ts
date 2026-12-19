import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import {
    isCurrentReadSession,
    readEditorSession,
    readSessionHeaders,
} from '../../utils/editorSession';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import { readRelatedEditions, type RelatedEditions } from '../../translation/relatedEditions';

type Status = 'loading' | 'ready' | 'error' | 'session';

/** One metadata read per item/session/token, separate from editor prefill and file authority. */
export function useRelatedEditionsRead(itemId: number | string, shareToken: string) {
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings.rest_url;
    const requestId =
        typeof itemId === 'string' && /^[1-9]\d*$/.test(itemId) ? Number(itemId) : itemId;
    const id =
        typeof requestId === 'number' && Number.isSafeInteger(requestId) && requestId > 0
            ? requestId
            : 0;
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({ id, restUrl, shareToken, session: { isLoggedIn, userId, nonce }, attempt }),
        [id, restUrl, shareToken, isLoggedIn, userId, nonce, attempt],
    );
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef<typeof scope | null>(null);
    const owns = useCallback(
        () =>
            owner.current === scope &&
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(() => owns() && refused.current !== scope, [owns, scope]);
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        model: RelatedEditions | null;
    }>({ scope, status: 'loading', model: null });
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useEffect(() => {
        const request = new AbortController();
        const active = () => current() && !request.signal.aborted;
        if (!current()) return () => request.abort();
        setRead((previous) =>
            active() ? { scope, status: scope.id ? 'loading' : 'error', model: null } : previous,
        );
        if (!scope.id) return () => request.abort();
        void libraryReadRequest({
            path: `items/${scope.id}/document-resource`,
            restUrl: scope.restUrl,
            signal: request.signal,
            headers: {
                ...readSessionHeaders(scope.session),
                ...shareTokenHeaders(scope.shareToken),
            },
        })
            .then((value) => {
                if (!active()) return;
                const model = readRelatedEditions(value, scope.id);
                setRead((previous) => (active() ? { scope, status: 'ready', model } : previous));
            })
            .catch((error: unknown) => {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) {
                    refused.current = scope;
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
        refused.current !== scope;
    const visible = verified && read.scope === scope;
    return {
        status: !verified ? ('session' as const) : visible ? read.status : ('loading' as const),
        model: visible ? read.model : null,
        current,
        retry: () => {
            if (current() && read.scope === scope && read.status === 'error')
                setAttempt((previous) => previous + 1);
        },
    };
}
