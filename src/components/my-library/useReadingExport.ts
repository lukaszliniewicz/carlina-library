import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';

export interface ReadingExportRequest {
    signal: AbortSignal;
    isCurrent: () => boolean;
    finish: () => void;
    markCopied: () => void;
}

/** Own the workspace/filter lifetime of a single copy or download preparation. */
export function useReadingExport({
    contextKey,
    enabled,
    captureReadGuard,
}: {
    contextKey: string;
    enabled: boolean;
    captureReadGuard: () => () => boolean;
}) {
    const scope = JSON.stringify([contextKey, enabled]);
    const context = useMemo(() => ({ scope, captureReadGuard }), [scope, captureReadGuard]);
    const committedContext = useRef<typeof context | null>(context);
    const active = useRef<{ controller: AbortController; pending: boolean } | null>(null);
    const copiedTimer = useRef<number | null>(null);
    const [state, setState] = useState({ context, preparing: false, copied: false });

    const clearCopiedTimer = useCallback(() => {
        if (copiedTimer.current !== null) window.clearTimeout(copiedTimer.current);
        copiedTimer.current = null;
    }, []);

    useEffect(() => {
        committedContext.current = context;
        setState({ context, preparing: false, copied: false });
        return () => {
            active.current?.controller.abort();
            active.current = null;
            committedContext.current = null;
            clearCopiedTimer();
        };
    }, [context, clearCopiedTimer]);

    const begin = useCallback((): ReadingExportRequest | null => {
        if (!enabled || committedContext.current !== context || active.current?.pending)
            return null;
        const workspaceIsCurrent = captureReadGuard();
        if (!workspaceIsCurrent()) return null;
        active.current?.controller.abort();
        clearCopiedTimer();
        const request = { controller: new AbortController(), pending: true };
        active.current = request;
        const isCurrent = () =>
            committedContext.current === context &&
            active.current === request &&
            !request.controller.signal.aborted &&
            workspaceIsCurrent();
        setState({ context, preparing: true, copied: false });
        return {
            signal: request.controller.signal,
            isCurrent,
            finish: () => {
                if (!isCurrent()) return;
                request.pending = false;
                setState((previous) => ({ ...previous, preparing: false }));
            },
            markCopied: () => {
                if (!isCurrent()) return;
                setState({ context, preparing: false, copied: true });
                clearCopiedTimer();
                copiedTimer.current = window.setTimeout(() => {
                    copiedTimer.current = null;
                    if (isCurrent()) setState({ context, preparing: false, copied: false });
                }, 2000);
            },
        };
    }, [enabled, context, captureReadGuard, clearCopiedTimer]);

    return {
        begin,
        isPreparing: state.context === context && state.preparing,
        copied: state.context === context && state.copied,
    };
}
