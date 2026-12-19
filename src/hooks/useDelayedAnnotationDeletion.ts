import { useCallback, useEffect, useRef } from '@wordpress/element';
import { useFlushOnPageLeave } from './useFlushOnPageLeave';

export interface DelayedAnnotationDeletionOptions<T extends { id: number }> {
    /** Delete for real; rejecting restores the hidden row through onFailure. */
    commitDeletion: (item: T) => Promise<void>;
    /** Hide the row while its Undo toast is available. */
    onHide: (item: T) => void;
    /** Undo restored the row. */
    onRestore: (item: T) => void;
    /** The delayed delete failed; the caller restores the row here. */
    onFailure: (item: T) => void;
    /** Send the delete without waiting, as on page hide or leave. */
    onFlushOnLeave: (item: T) => void;
    /** Show the Undo toast; onExpire runs when it closes without Undo. */
    showUndoToast: (message: string, onUndo: () => void, onExpire: () => void) => void;
    messageFor: (item: T) => string;
    /**
     * When this changes, a waiting deletion is flushed at once with the
     * credentials it was hidden under (a new book or session in the reader).
     */
    sessionKey?: unknown;
}

/**
 * One pending annotation deletion at a time: the row hides, an Undo toast
 * waits eight seconds, and only then is the delete committed. Starting a new
 * deletion commits the waiting one; leaving the page flushes it unsent-back.
 */
export function useDelayedAnnotationDeletion<T extends { id: number }>({
    commitDeletion,
    onHide,
    onRestore,
    onFailure,
    onFlushOnLeave,
    showUndoToast,
    messageFor,
    sessionKey,
}: DelayedAnnotationDeletionOptions<T>) {
    const pendingRef = useRef<{ item: T; onFlushOnLeave: (item: T) => void } | null>(null);
    const optionsRef = useRef({
        commitDeletion,
        onHide,
        onRestore,
        onFailure,
        onFlushOnLeave,
        showUndoToast,
        messageFor,
    });
    optionsRef.current = {
        commitDeletion,
        onHide,
        onRestore,
        onFailure,
        onFlushOnLeave,
        showUndoToast,
        messageFor,
    };

    const commit = useCallback(async (item: T) => {
        if (pendingRef.current?.item !== item) return;
        pendingRef.current = null;
        try {
            await optionsRef.current.commitDeletion(item);
        } catch {
            optionsRef.current.onFailure(item);
        }
    }, []);

    const deleteWithUndo = useCallback(
        (item: T) => {
            const waiting = pendingRef.current;
            if (waiting && waiting.item !== item) void commit(waiting.item);
            pendingRef.current = {
                item,
                onFlushOnLeave: optionsRef.current.onFlushOnLeave,
            };
            optionsRef.current.onHide(item);
            optionsRef.current.showUndoToast(
                optionsRef.current.messageFor(item),
                () => {
                    // Already sent (the page was hidden or left): nothing to undo.
                    if (pendingRef.current?.item !== item) return;
                    pendingRef.current = null;
                    optionsRef.current.onRestore(item);
                },
                () => void commit(item),
            );
        },
        [commit],
    );

    const flushPending = useCallback(() => {
        const pending = pendingRef.current;
        if (!pending) return;
        pendingRef.current = null;
        pending.onFlushOnLeave(pending.item);
    }, []);

    useFlushOnPageLeave(flushPending);

    const previousSessionKey = useRef(sessionKey);
    useEffect(() => {
        if (previousSessionKey.current === sessionKey) return;
        previousSessionKey.current = sessionKey;
        flushPending();
    }, [sessionKey, flushPending]);

    return { deleteWithUndo, flushPending };
}
