import { useEffect, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { useSettings } from '../contexts/SettingsContext';
import { shareTokenHeaders } from './useShareToken';
import {
    readEditorSession,
    isCurrentReadSession,
    readSessionHeaders,
} from '../utils/editorSession';
import { libraryReadRequest, isLibraryReadSessionError } from '../utils/libraryReadRequest';
import { readItemCardPresentation } from '../utils/itemCardPresentation';

type Status = 'loading' | 'ready' | 'missing' | 'error' | 'session';
const missing = (value: unknown) =>
    value !== null &&
    typeof value === 'object' &&
    'code' in value &&
    value.code === 'rest_item_not_found' &&
    'data' in value &&
    value.data !== null &&
    typeof value.data === 'object' &&
    'status' in value.data &&
    value.data.status === 404;

/** One committed embedded-item read. It never replays a seed or a previous request. */
export function useEmbeddedItemRead(id: number, shareToken: string) {
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings.rest_url;
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({ id, shareToken, restUrl, session: { isLoggedIn, userId, nonce }, attempt }),
        [id, shareToken, restUrl, isLoggedIn, userId, nonce, attempt],
    );
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef<typeof scope | null>(null);
    const [read, setRead] = useState<{ scope: typeof scope; status: Status; item: unknown }>({
        scope,
        status: 'loading',
        item: null,
    });
    const validId = Number.isSafeInteger(id) && id > 0;
    const matches = () =>
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl;

    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);

    useEffect(() => {
        const controller = new AbortController();
        const owns = () => owner.current === scope && !controller.signal.aborted;
        const sameContext = () =>
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl;
        const publish = (status: Status, item: unknown = null) => {
            if (owns()) setRead((previous) => (owns() ? { scope, status, item } : previous));
        };
        const refuse = () => {
            refused.current = scope;
            publish('session');
        };
        if (!Number.isSafeInteger(scope.id) || scope.id <= 0) {
            publish('error');
            return () => controller.abort();
        }
        if (!sameContext()) {
            refuse();
            return () => controller.abort();
        }
        publish('loading');
        const load = async () => {
            try {
                const value = await libraryReadRequest({
                    path: `items/${scope.id}?hierarchy=omit`,
                    restUrl: scope.restUrl,
                    signal: controller.signal,
                    headers: {
                        ...readSessionHeaders(scope.session),
                        ...shareTokenHeaders(scope.shareToken),
                    },
                });
                if (!owns()) return;
                if (!sameContext()) {
                    refuse();
                    return;
                }
                if (readItemCardPresentation(value).id !== scope.id)
                    throw new Error('Unexpected embedded item identity.');
                publish('ready', value);
            } catch (error: unknown) {
                if (!owns()) return;
                if (!sameContext() || isLibraryReadSessionError(error)) refuse();
                else publish(missing(error) ? 'missing' : 'error');
            }
        };
        void load();
        return () => controller.abort();
    }, [scope]);

    const matching = matches();
    const status: Status = !validId
        ? 'error'
        : !matching || refused.current === scope
          ? 'session'
          : read.scope === scope
            ? read.status
            : 'loading';
    return {
        status,
        item: status === 'ready' ? read.item : null,
        retry: () => {
            if (owner.current === scope && refused.current !== scope && matches())
                setAttempt((value) => value + 1);
        },
    };
}
