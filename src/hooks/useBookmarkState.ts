import {
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from '@wordpress/element';
import {
    announceBookmarkChange,
    BOOKMARKS_CHANGED,
    isBookmarkChange,
    readBookmarkState,
    setBookmarkState,
} from '../services/bookmarks';

// Only in-flight reservations are shared. Duplicate card action views must not
// issue competing writes; settled state remains owned by each mounted view.
const pending = new Set<string>();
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

interface BookmarkOptions {
    itemId: number;
    /** null when the saved state could not be read: a change then checks it first. */
    initialIsBookmarked: boolean | null;
    userId: number;
    isLoggedIn: boolean;
    restNonce: string | undefined;
    onFailure: (recovered: boolean) => void;
}

/** Set a finite desired state; an uncertain response is read back, never toggled. */
export function useBookmarkState({
    itemId,
    initialIsBookmarked,
    userId,
    isLoggedIn,
    restNonce,
    onFailure,
}: BookmarkOptions) {
    const context = useMemo(
        () => ({ itemId, userId, isLoggedIn, restNonce, initialIsBookmarked }),
        [itemId, userId, isLoggedIn, restNonce, initialIsBookmarked],
    );
    const committed = useRef<typeof context | null>(context);
    const active = useRef<{ context: typeof context; controller: AbortController } | null>(null);
    const [state, setState] = useState<{ context: typeof context; value: boolean | null }>({
        context,
        value: initialIsBookmarked,
    });
    const value = state.context === context ? state.value : initialIsBookmarked;
    const key = `${userId}:${itemId}`;
    const isPending = useSyncExternalStore(
        subscribe,
        () => pending.has(key),
        () => false,
    );

    useEffect(() => {
        committed.current = context;
        setState({ context, value: initialIsBookmarked });
        const receive = (event: Event) => {
            const change: unknown = (event as CustomEvent<unknown>).detail;
            if (
                committed.current === context &&
                isBookmarkChange(change) &&
                change.userId === userId &&
                change.itemId === itemId
            ) {
                setState({ context, value: change.isBookmarked });
            }
        };
        window.addEventListener(BOOKMARKS_CHANGED, receive);
        return () => {
            window.removeEventListener(BOOKMARKS_CHANGED, receive);
            if (active.current?.context === context) active.current.controller.abort();
            if (committed.current === context) committed.current = null;
        };
    }, [context, initialIsBookmarked, userId, itemId]);

    const change = useCallback(async () => {
        if (
            !isLoggedIn ||
            !Number.isSafeInteger(userId) ||
            userId <= 0 ||
            !Number.isSafeInteger(itemId) ||
            itemId <= 0 ||
            committed.current !== context ||
            pending.has(key)
        )
            return;
        pending.add(key);
        changed();
        const request = { context, controller: new AbortController() };
        active.current = request;
        const isCurrent = () =>
            committed.current === context &&
            active.current === request &&
            !request.controller.signal.aborted;
        const announce = (isBookmarked: boolean | null) =>
            announceBookmarkChange({ userId, itemId, isBookmarked });
        try {
            const next =
                value === null
                    ? await readBookmarkState(userId, itemId, request.controller.signal)
                    : await setBookmarkState(itemId, !value, request.controller.signal);
            if (isCurrent()) announce(next);
        } catch {
            if (!isCurrent()) return;
            let recovered: boolean | null = null;
            if (value !== null) {
                try {
                    recovered = await readBookmarkState(userId, itemId, request.controller.signal);
                } catch {
                    /* Unknown remains visible until a successful explicit status check. */
                }
            }
            if (isCurrent()) {
                announce(recovered);
                onFailure(recovered !== null);
            }
        } finally {
            if (active.current === request) active.current = null;
            pending.delete(key);
            changed();
        }
    }, [context, isLoggedIn, userId, itemId, key, value, onFailure]);

    return { isBookmarked: value, isPending, change };
}
