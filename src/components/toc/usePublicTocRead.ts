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
import {
    readPublicToc,
    readPublicTocReferences,
    type PublicToc,
    type PublicTocReference,
} from './publicToc';

interface LoadedToc {
    readonly reference: PublicTocReference;
    readonly toc: PublicToc;
}
type Status = 'idle' | 'loading' | 'ready' | 'error' | 'session';
const none: readonly LoadedToc[] = Object.freeze([]);
const maximumConcurrentReads = 4;

/** One complete public-copy read owner; concurrency bounds requests, never the outline. */
export function usePublicTocRead(versions: unknown, languageCode: string, shareToken: string) {
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings.rest_url;
    const [attempt, setAttempt] = useState(0);
    const references = useMemo(() => {
        try {
            return { valid: true, values: readPublicTocReferences(versions, languageCode) };
        } catch {
            return { valid: false, values: Object.freeze([]) };
        }
    }, [versions, languageCode]);
    const inputOwner = useMemo(
        () => ({
            references,
            restUrl,
            shareToken,
            session: { isLoggedIn, userId, nonce },
            selection: Symbol('public-toc-selection'),
        }),
        [references, restUrl, shareToken, isLoggedIn, userId, nonce],
    );
    const scope = useMemo(() => ({ ...inputOwner, attempt }), [inputOwner, attempt]);
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef<typeof scope | null>(null);
    const activeRequest = useRef<{ scope: typeof scope; controller: AbortController } | null>(null);
    const owns = useCallback(
        () =>
            owner.current === scope &&
            isCurrentReadSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(() => owns() && refused.current !== scope, [owns, scope]);
    const initialStatus: Status = !references.valid
        ? 'error'
        : references.values.length
          ? 'loading'
          : 'idle';
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        copies: readonly LoadedToc[];
        emptyCount: number;
        failures: number;
    }>({
        scope,
        status: initialStatus,
        copies: none,
        emptyCount: 0,
        failures: references.valid ? 0 : 1,
    });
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
            refused.current = scope;
            if (activeRequest.current?.scope === scope) activeRequest.current.controller.abort();
        }
    });
    useEffect(() => {
        const operation = new AbortController();
        const owned = { scope, controller: operation };
        const cleanup = () => {
            operation.abort();
            if (activeRequest.current === owned) activeRequest.current = null;
        };
        const active = () => current() && !operation.signal.aborted;
        if (!active()) return cleanup;
        activeRequest.current = owned;
        const values = scope.references.values;
        setRead((previous) =>
            active()
                ? {
                      scope,
                      status: !scope.references.valid
                          ? 'error'
                          : values.length
                            ? 'loading'
                            : 'idle',
                      copies: none,
                      emptyCount: 0,
                      failures: scope.references.valid ? 0 : 1,
                  }
                : previous,
        );
        if (!scope.references.valid || values.length === 0) return cleanup;
        const results: Array<LoadedToc | null | undefined> = new Array(values.length);
        let next = 0;
        let emptyCount = 0;
        let failures = 0;
        const worker = async () => {
            while (active() && next < values.length) {
                const index = next++;
                const reference = values[index];
                if (!reference) {
                    failures++;
                    continue;
                }
                try {
                    const value = await libraryReadRequest({
                        path: `tocs/versions/${reference.id}`,
                        restUrl: scope.restUrl,
                        headers: {
                            ...readSessionHeaders(scope.session),
                            ...shareTokenHeaders(scope.shareToken),
                        },
                        signal: operation.signal,
                    });
                    if (!active()) return;
                    const toc = readPublicToc(value, reference);
                    if (toc.entries.length) results[index] = Object.freeze({ reference, toc });
                    else {
                        results[index] = null;
                        emptyCount++;
                    }
                } catch (error: unknown) {
                    if (!active()) return;
                    if (isLibraryReadSessionError(error)) {
                        refused.current = scope;
                        setRead((previous) =>
                            owns()
                                ? {
                                      scope,
                                      status: 'session',
                                      copies: none,
                                      emptyCount: 0,
                                      failures: 0,
                                  }
                                : previous,
                        );
                        operation.abort();
                        return;
                    }
                    failures++;
                    results[index] = null;
                }
            }
        };
        void Promise.all(
            Array.from({ length: Math.min(maximumConcurrentReads, values.length) }, worker),
        ).then(() => {
            if (!active()) return;
            const copies = Object.freeze(results.flatMap((result) => (result ? [result] : [])));
            setRead((previous) =>
                active()
                    ? {
                          scope,
                          status: failures && copies.length === 0 ? 'error' : 'ready',
                          copies,
                          emptyCount,
                          failures,
                      }
                    : previous,
            );
        });
        return cleanup;
    }, [current, owns, scope]);
    const verified =
        isCurrentReadSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        refused.current !== scope;
    const visible = verified && read.scope === scope;
    return {
        selectionOwner: inputOwner.selection,
        status: !verified ? ('session' as const) : visible ? read.status : initialStatus,
        copies: visible ? read.copies : none,
        emptyCount: visible ? read.emptyCount : 0,
        failures: visible ? read.failures : 0,
        retry: () => {
            if (current() && read.scope === scope && read.failures > 0)
                setAttempt((previous) => previous + 1);
        },
    };
}
