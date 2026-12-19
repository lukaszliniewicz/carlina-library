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
    isCurrentReadSession,
    readEditorSession,
    readSessionHeaders,
    type EditorSession,
} from '../../utils/editorSession';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import { noPlayerLanguages, readPlayerLanguages, type PlayerLanguages } from './playerLanguages';

interface SharedRead {
    promise: Promise<PlayerLanguages>;
    controller: AbortController;
    consumers: number;
    settled: boolean;
}

/**
 * One registry read per captured session while any player needs it: a unit with
 * several YouTube occurrences shares the reply instead of asking once per player.
 * The key holds the credentials, so a changed session never reuses an old reply.
 */
const sharedReads = new Map<string, SharedRead>();

const readKey = (restUrl: string, session: EditorSession) =>
    JSON.stringify([restUrl, session.isLoggedIn, session.userId, session.nonce]);

/** Credential drift retires the captured read instead of leaving it running. */
const abandonRegistryRead = (restUrl: string, session: EditorSession) => {
    const key = readKey(restUrl, session);
    const read = sharedReads.get(key);
    if (!read) return;
    sharedReads.delete(key);
    read.controller.abort();
};

const acquireRegistryRead = (restUrl: string, session: EditorSession) => {
    const key = readKey(restUrl, session);
    let read = sharedReads.get(key);
    if (!read) {
        const controller = new AbortController();
        const created: SharedRead = {
            controller,
            consumers: 0,
            settled: false,
            promise: Promise.resolve(noPlayerLanguages),
        };
        created.promise = libraryReadRequest({
            path: 'languages',
            restUrl,
            headers: readSessionHeaders(session),
            signal: controller.signal,
        })
            .then((value) => readPlayerLanguages(value))
            .catch((error: unknown) => {
                // A failed read is not remembered; a later player may retry it,
                // and a refused session leaves its transport aborted.
                sharedReads.delete(key);
                controller.abort();
                throw error;
            })
            .finally(() => {
                created.settled = true;
            });
        sharedReads.set(key, created);
        read = created;
    }
    read.consumers++;
    const entry = read;
    return {
        promise: entry.promise,
        release: () => {
            entry.consumers--;
            // The last player leaving is the only one that aborts the read.
            if (entry.consumers > 0) return;
            if (!entry.settled) entry.controller.abort();
            if (sharedReads.get(key) === entry) sharedReads.delete(key);
        },
    };
};

/** Optional enrichment is local to this active context, never a path-only global cache. */
export function usePlayerLanguages(enabled: boolean) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const [restUrl] = useState(() => settings.rest_url);
    const scope = useMemo(() => ({ enabled, session, restUrl }), [enabled, session, restUrl]);
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef(false);
    const [read, setRead] = useState<{
        scope: typeof scope;
        registry: PlayerLanguages;
        sessionError: boolean;
        settled: boolean;
    }>({ scope, registry: noPlayerLanguages, sessionError: false, settled: false });
    const owns = useCallback(
        () =>
            owner.current === scope &&
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(() => owns() && !refused.current, [owns]);
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
        };
    }, [scope]);
    useLayoutEffect(() => {
        if (
            !isCurrentReadSession(scope.session) ||
            window.freeLibrarySettings?.rest_url !== scope.restUrl
        ) {
            refused.current = true;
            abandonRegistryRead(scope.restUrl, scope.session);
        }
    });
    useEffect(() => {
        const controller = new AbortController();
        const active = () => current() && !controller.signal.aborted;
        if (!scope.enabled || !active()) return () => controller.abort();
        const shared = acquireRegistryRead(scope.restUrl, scope.session);
        let released = false;
        const release = () => {
            if (released) return;
            released = true;
            shared.release();
        };
        void shared.promise
            .then((registry) => {
                if (!active()) return;
                setRead((previous) =>
                    active() ? { scope, registry, sessionError: false, settled: true } : previous,
                );
            })
            .catch((error: unknown) => {
                if (!active()) return;
                if (isLibraryReadSessionError(error)) {
                    refused.current = true;
                    setRead((previous) =>
                        owns()
                            ? {
                                  scope,
                                  registry: noPlayerLanguages,
                                  sessionError: true,
                                  settled: true,
                              }
                            : previous,
                    );
                } else
                    setRead((previous) =>
                        active()
                            ? {
                                  scope,
                                  registry: noPlayerLanguages,
                                  sessionError: false,
                                  settled: true,
                              }
                            : previous,
                    );
            })
            .finally(release);
        return () => {
            controller.abort();
            // A transport that ignores the abort still must not pin the shared read.
            release();
        };
    }, [current, owns, scope]);
    const verified =
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        !refused.current;
    return {
        current,
        sessionError: !verified || (read.scope === scope && read.sessionError),
        /** The registry read for this context finished (or there is nothing to read). */
        settled: !enabled || (read.scope === scope && read.settled),
        registry: enabled && verified && read.scope === scope ? read.registry : noPlayerLanguages,
    };
}
