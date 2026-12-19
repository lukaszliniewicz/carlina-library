import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { loadWorkspaceSnapshot, WorkspaceSnapshot } from './workspaceRead';

interface WorkspaceReadRequest {
    targetUserId: number;
    userId: number;
    restNonce: string;
    isOwner: boolean;
    shareToken: string;
    /** Notes the workspace already shows; its refresh reads at least this many rows. */
    annotationRows?: () => number;
    onLoaded: (snapshot: WorkspaceSnapshot) => void;
    /** A quiet refresh failed; the previous snapshot stays on screen. */
    onRefreshFailure?: () => void;
}

type ReadState = {
    scope: string;
    status: 'loading' | 'ready' | 'error';
    error: string | null;
    generation: ActiveRead | null;
};
type ActiveRead = { scope: string; controller: AbortController; ready: boolean };

/** Own one workspace context and its replaceable refresh generation. */
export function useWorkspaceRead({
    targetUserId,
    userId,
    restNonce,
    isOwner,
    shareToken,
    annotationRows,
    onLoaded,
    onRefreshFailure,
}: WorkspaceReadRequest) {
    // Credentials remain in memory; this identity is never returned or logged.
    const scope = JSON.stringify([targetUserId, userId, restNonce, isOwner, shareToken]);
    const committedScope = useRef<string | null>(scope);
    const active = useRef<ActiveRead | null>(null);
    const readyGeneration = useRef<ActiveRead | null>(null);
    const refreshFailure = useRef(onRefreshFailure);
    refreshFailure.current = onRefreshFailure;
    // The loaded row count changes as pages arrive; reading it at request time
    // keeps it out of the read scope.
    const annotationRowsRef = useRef(annotationRows);
    annotationRowsRef.current = annotationRows;
    const [result, setResult] = useState<ReadState>({
        scope,
        status: 'loading',
        error: null,
        generation: null,
    });

    const runRead = useCallback(
        async (quiet: boolean) => {
            if (committedScope.current !== scope) return;
            const previous = active.current;
            // A quiet refresh keeps the last ready data on screen until its
            // replacement arrives, even when another quiet refresh is still in
            // flight; only a first read has nothing to keep.
            const keepPrevious =
                quiet && readyGeneration.current !== null && readyGeneration.current.ready;
            previous?.controller.abort();
            const request = { scope, controller: new AbortController(), ready: false };
            active.current = request;
            if (!keepPrevious) {
                readyGeneration.current = null;
                setResult({ scope, status: 'loading', error: null, generation: null });
            }
            try {
                const snapshot = await loadWorkspaceSnapshot(
                    {
                        targetUserId,
                        isOwner,
                        shareToken,
                        annotationRows: annotationRowsRef.current?.(),
                    },
                    request.controller.signal,
                );
                if (active.current !== request || request.controller.signal.aborted) return;
                onLoaded(snapshot);
                request.ready = true;
                readyGeneration.current = request;
                setResult({ scope, status: 'ready', error: null, generation: request });
            } catch {
                if (active.current !== request || request.controller.signal.aborted) return;
                if (keepPrevious) {
                    // Keep the old data and its generation; only say so. The
                    // aborted generation stays revoked, so a write that resolved
                    // during the refresh is never revived as if it had resumed.
                    refreshFailure.current?.();
                    return;
                }
                setResult({
                    scope,
                    status: 'error',
                    error: __('The library could not be loaded. Please try again.', 'free-library'),
                    generation: null,
                });
            }
        },
        [scope, targetUserId, isOwner, shareToken, onLoaded],
    );

    const reload = useCallback(() => runRead(false), [runRead]);
    const refreshQuietly = useCallback(() => runRead(true), [runRead]);

    useEffect(() => {
        committedScope.current = scope;
        void reload();
        return () => {
            if (active.current?.scope === scope) active.current.controller.abort();
            if (committedScope.current === scope) committedScope.current = null;
        };
    }, [scope, reload]);

    const captureReadGuard = useCallback(() => {
        const request = active.current;
        return () =>
            request !== null &&
            result.generation === request &&
            committedScope.current === scope &&
            active.current === request &&
            request.ready &&
            !request.controller.signal.aborted;
    }, [scope, result.generation]);

    return {
        reload,
        refreshQuietly,
        captureReadGuard,
        isLoading: result.scope !== scope || result.status === 'loading',
        error: result.scope === scope ? result.error : null,
    };
}
