import { useCallback, useEffect, useMemo, useRef, useSyncExternalStore } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

type Phase = 'idle' | 'confirming' | 'deleting' | 'unverified' | 'deleted';
type Failure = 'confirmation' | 'unverified' | 'followup' | 'view';
interface Entry {
    phase: Phase;
    mounts: number;
    pending: boolean;
}

// A card's menu and utility buttons share one operation. Settled outcomes live
// only while a view is mounted; a fresh loaded view can establish current truth.
const entries = new Map<string, Entry>();
const listeners = new Set<() => void>();
const subscribe = (listener: () => void) => {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
};
const changed = () => {
    for (const listener of listeners) listener();
};
const isRecord = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);
const isCommittedDeletion = (error: unknown, itemId: number) =>
    isRecord(error) &&
    (error.code === 'item_activity_cleanup_failed' ||
        error.code === 'item_cache_invalidation_failed') &&
    isRecord(error.data) &&
    error.data.status === 500 &&
    error.data.item_id === itemId &&
    error.data.catalogue_deleted === true;

/** Confirm an exact current item and retain uncertainty instead of repeating DELETE. */
export function useCatalogueItemDeletion({
    itemId,
    title,
    userId,
    isLoggedIn,
    restNonce,
    allowed,
    confirm,
    onDeleted,
    onFailure,
}: {
    itemId: number;
    title: string;
    userId: number;
    isLoggedIn: boolean;
    restNonce: string | undefined;
    allowed: boolean;
    confirm: () => Promise<boolean>;
    onDeleted: () => void;
    onFailure: (failure: Failure) => void;
}) {
    const context = useMemo(
        () => ({ itemId, title, userId, isLoggedIn, restNonce, allowed }),
        [itemId, title, userId, isLoggedIn, restNonce, allowed],
    );
    const enabled =
        isLoggedIn &&
        allowed &&
        Number.isSafeInteger(userId) &&
        userId > 0 &&
        Number.isSafeInteger(itemId) &&
        itemId > 0;
    const key = `${userId}:${itemId}`;
    const committed = useRef<typeof context | null>(null);
    const active = useRef<{ context: typeof context; controller: AbortController } | null>(null);
    const callbacks = useRef({ confirm, onDeleted, onFailure });
    useEffect(() => {
        callbacks.current = { confirm, onDeleted, onFailure };
    }, [confirm, onDeleted, onFailure]);
    const phase = useSyncExternalStore(
        subscribe,
        () => entries.get(key)?.phase ?? 'idle',
        () => 'idle' as Phase,
    );
    useEffect(() => {
        committed.current = context;
        return () => {
            if (active.current?.context === context) active.current.controller.abort();
            if (committed.current === context) committed.current = null;
        };
    }, [context]);
    useEffect(() => {
        const entry = entries.get(key) ?? { phase: 'idle' as Phase, mounts: 0, pending: false };
        entries.set(key, entry);
        entry.mounts++;
        changed();
        return () => {
            entry.mounts--;
            if (entry.mounts === 0 && !entry.pending) entries.delete(key);
            changed();
        };
    }, [key]);

    const remove = useCallback(async () => {
        const entry = entries.get(key);
        if (!enabled || committed.current !== context || !entry || entry.phase !== 'idle') return;
        const request = { context, controller: new AbortController() };
        active.current = request;
        entry.pending = true;
        entry.phase = 'confirming';
        changed();
        const isCurrent = () =>
            committed.current === context &&
            active.current === request &&
            !request.controller.signal.aborted;
        let writeStarted = false;
        try {
            if ((await callbacks.current.confirm()) !== true || !isCurrent()) return;
            entry.phase = 'deleting';
            changed();
            writeStarted = true;
            let followupFailed = false;
            try {
                const response = await apiFetch<unknown>({
                    path: `items/${itemId}`,
                    method: 'DELETE',
                    data: { force: true },
                    signal: request.controller.signal,
                });
                if (!isCurrent()) return;
                if (!isRecord(response) || response.id !== itemId)
                    throw new Error('Invalid deletion response.');
            } catch (error) {
                if (!isCurrent()) return;
                if (!isCommittedDeletion(error, itemId)) {
                    entry.phase = 'unverified';
                    callbacks.current.onFailure('unverified');
                    return;
                }
                followupFailed = true;
            }
            entry.phase = 'deleted';
            changed();
            if (followupFailed) callbacks.current.onFailure('followup');
            try {
                callbacks.current.onDeleted();
            } catch {
                if (isCurrent()) callbacks.current.onFailure('view');
            }
        } catch {
            if (isCurrent())
                callbacks.current.onFailure(writeStarted ? 'unverified' : 'confirmation');
        } finally {
            if (entry.phase === 'confirming' || entry.phase === 'deleting') {
                entry.phase = writeStarted ? 'unverified' : 'idle';
            }
            entry.pending = false;
            if (active.current === request) active.current = null;
            if (entry.mounts === 0) entries.delete(key);
            changed();
        }
    }, [context, key, itemId, enabled]);

    // The synchronous reservation blocks repeat activation during confirmation.
    // Keep the native opener focusable so the dialog can restore focus on cancel.
    return { phase, remove, disabled: !enabled || (phase !== 'idle' && phase !== 'confirming') };
}
