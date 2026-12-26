import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import {
    checkReaderProgressAcknowledgement,
    isPendingReaderProgress,
    readerProgressStorageKey,
    validReaderProgressContext,
    type PendingReaderProgress,
} from './readerProgressRecords';

const writers = new Map<string, ReturnType<typeof createProgressWriter>>();
const store = (key: string, value: PendingReaderProgress | null) => {
    if (!key) return;
    try {
        if (value) sessionStorage.setItem(key, JSON.stringify(value));
        else sessionStorage.removeItem(key);
    } catch {
        /* Optional, tab-scoped recovery. */
    }
};

export const isReaderProgressSessionCurrent = (userId: number, nonce: string) =>
    typeof window !== 'undefined' &&
    Number.isSafeInteger(userId) &&
    userId > 0 &&
    window.freeLibrarySettings?.is_logged_in === true &&
    window.freeLibrarySettings.user_id === userId &&
    nonce !== '' &&
    window.freeLibrarySettings.rest_nonce === nonce;

// One serial writer per user/book prevents an older response from winning over
// a later page turn, including when the reader unmounts and immediately reopens.
export function createProgressWriter(
    send: (value: PendingReaderProgress) => Promise<void>,
    persist: (value: PendingReaderProgress | null) => void,
    notify: (failed: boolean) => void,
) {
    type Entry = {
        value: PendingReaderProgress;
        send: typeof send;
        persist: typeof persist;
        notify: typeof notify;
    };
    let pending: Entry | null = null;
    let running = false;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let firstQueued = 0;
    const flush = async () => {
        clearTimeout(timer);
        if (running || !pending) return;
        running = true;
        const value = pending;
        try {
            await value.send(value.value);
            if (pending === value) {
                pending = null;
                value.persist(null);
                firstQueued = 0;
            }
            value.notify(false);
        } catch {
            value.notify(true);
        } finally {
            running = false;
            if (pending && pending !== value) void flush();
        }
    };
    return {
        configure(nextSend: typeof send, nextPersist: typeof persist, nextNotify: typeof notify) {
            send = nextSend;
            persist = nextPersist;
            notify = nextNotify;
        },
        idle: () => !running && !pending,
        update(value: PendingReaderProgress) {
            pending = { value, send, persist, notify };
            persist(value);
            if (!firstQueued) firstQueued = Date.now();
            clearTimeout(timer);
            timer = setTimeout(
                () => void flush(),
                Math.max(0, Math.min(2500, 5000 - (Date.now() - firstQueued))),
            );
        },
        flush,
    };
}

type ProgressPlace = Omit<PendingReaderProgress, 'item_id' | 'version_id'>;

/**
 * The queue of one person's place in one file. The function it returns also works while the
 * page is being left, when a change of state would come too late; `leaving` sends at once.
 */
export function useProgressWriter({
    item,
    version,
    enabled,
    shareToken,
    userId,
    nonce,
    onError,
}: {
    item: number;
    version: number;
    enabled: boolean;
    shareToken: string;
    userId: number;
    nonce: string;
    onError: (failed: boolean) => void;
}) {
    const errorRef = useRef(onError);
    errorRef.current = onError;
    useLayoutEffect(() => {
        const context = { userId, itemId: item, versionId: version };
        if (
            !enabled ||
            !validReaderProgressContext(context) ||
            !isReaderProgressSessionCurrent(userId, nonce)
        )
            return;
        let active = true;
        const key = readerProgressStorageKey(context);
        // One principal/book queue survives reopen and nonce rotation. Each entry
        // retains its own transport/credential proof and callback lifetime.
        const mapKey = key;
        const current = () => isReaderProgressSessionCurrent(userId, nonce);
        const send = async (value: PendingReaderProgress) => {
            if (!current()) throw new Error('Reader progress session changed.');
            const response = await apiFetch<unknown>({
                path: 'reader/progress',
                method: 'PUT',
                keepalive: true,
                headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
                data: {
                    expected_user_id: userId,
                    item_id: value.item_id,
                    version_id: value.version_id,
                    format: value.format,
                    locator: value.locator,
                    progress_percent: value.progress_percent,
                },
            });
            if (!current()) throw new Error('Reader progress session changed.');
            checkReaderProgressAcknowledgement(response, context, value);
        };
        const notify = (failed: boolean) => {
            if (active && current()) errorRef.current(failed);
        };
        const persist = (value: PendingReaderProgress | null) => {
            if (current()) store(key, value);
        };
        let writer = writers.get(mapKey);
        if (!writer) {
            writer = createProgressWriter(send, persist, notify);
            writers.set(mapKey, writer);
        } else writer.configure(send, persist, notify);
        if (writers.size > 32)
            for (const [oldKey, oldWriter] of writers) {
                if (oldKey !== mapKey && oldWriter.idle()) writers.delete(oldKey);
            }
        const flush = () => {
            void writer.flush();
        };
        const hide = () => {
            if (document.visibilityState === 'hidden') flush();
        };
        window.addEventListener('pagehide', flush);
        window.addEventListener('online', flush);
        document.addEventListener('visibilitychange', hide);
        return () => {
            active = false;
            flush();
            window.removeEventListener('pagehide', flush);
            window.removeEventListener('online', flush);
            document.removeEventListener('visibilitychange', hide);
        };
    }, [enabled, item, version, shareToken, userId, nonce]);
    return useCallback(
        (place: ProgressPlace, leaving = false) => {
            const context = { userId, itemId: item, versionId: version };
            const writer = writers.get(readerProgressStorageKey(context));
            if (!enabled || !writer || !isReaderProgressSessionCurrent(userId, nonce)) return;
            const value = {
                item_id: item,
                version_id: version,
                format: place.format,
                locator: place.locator,
                progress_percent: place.progress_percent,
                observed_at: place.observed_at,
            };
            if (!isPendingReaderProgress(value, context)) {
                errorRef.current(true);
                return;
            }
            writer.update(value);
            if (leaving) void writer.flush();
        },
        [enabled, item, version, userId, nonce],
    );
}

export function useReaderProgress({
    payload,
    location,
    enabled,
    loading,
    readyAt,
    savedProgressUnavailable,
    shareToken,
    userId,
    nonce,
    onError,
}: {
    payload: { item: { id: number }; version: { id: number } } | null;
    location: (ProgressPlace & { key: string; user_initiated?: boolean }) | null;
    enabled: boolean;
    loading: boolean;
    readyAt: { current: number };
    /**
     * True while the saved progress read has failed: the engines still emit
     * their opening location, and without the saved place to compare it must
     * not overwrite one. Only a member's own turn may be written then.
     */
    savedProgressUnavailable?: boolean;
    shareToken: string;
    userId: number;
    nonce: string;
    onError: (failed: boolean) => void;
}) {
    const item = Number(payload?.item.id),
        version = Number(payload?.version.id);
    const write = useProgressWriter({
        item,
        version,
        enabled,
        shareToken,
        userId,
        nonce,
        onError,
    });
    // A member's page turn made while saved progress loads must survive even
    // though it was observed before readiness. Engine-only updates (the
    // opening chapter, a reflow key) carry no user_initiated flag and are not
    // turns: they must never overwrite the saved place.
    const preReadyTurnRef = useRef<{
        item: number;
        version: number;
        key: string;
        turned: boolean;
    } | null>(null);
    useEffect(() => {
        if (loading) {
            if (!location?.key) return;
            const seen = preReadyTurnRef.current;
            if (!seen || seen.item !== item || seen.version !== version) {
                preReadyTurnRef.current = {
                    item,
                    version,
                    key: location.key,
                    turned: location.user_initiated === true,
                };
                return;
            }
            if (location.user_initiated === true) seen.turned = true;
            if (seen.turned) seen.key = location.key;
            return;
        }
        const turnedBeforeReady = Boolean(
            preReadyTurnRef.current?.item === item &&
            preReadyTurnRef.current?.version === version &&
            preReadyTurnRef.current?.turned &&
            preReadyTurnRef.current?.key === location?.key,
        );
        if (
            !enabled ||
            readyAt.current <= 0 ||
            !isReaderProgressSessionCurrent(userId, nonce) ||
            !location?.key ||
            ((location.observed_at < readyAt.current ||
                (savedProgressUnavailable === true && location.user_initiated !== true)) &&
                !turnedBeforeReady)
        )
            return;
        if (turnedBeforeReady) preReadyTurnRef.current = null;
        write(location);
    }, [
        enabled,
        loading,
        location,
        item,
        version,
        readyAt,
        savedProgressUnavailable,
        userId,
        nonce,
        shareToken,
        write,
    ]);
}
