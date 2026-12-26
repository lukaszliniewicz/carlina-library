import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { readBookmarkState } from '../../services/bookmarks';
import { readReadingProgressRecord, type ReadingProgress } from '../../services/readingRecords';

export interface ItemReaderState {
    /**
     * `ready` once both reads settled; `error` when either failed, so the
     * control can offer a retry instead of guessing.
     */
    readonly status: 'idle' | 'loading' | 'ready' | 'error';
    readonly progress: ReadingProgress | null;
    /** null while unknown: the save control waits or checks rather than guess. */
    readonly saved: boolean | null;
    /** The progress read failed: `progress` is unknown, not empty. */
    readonly progressFailed: boolean;
    /** The saved-state read failed: `saved` is unknown, not false. */
    readonly savedFailed: boolean;
    /** Runs the two reads again after a failure. */
    readonly retry: () => void;
}

const idle: Omit<ItemReaderState, 'retry'> = {
    status: 'idle',
    progress: null,
    saved: null,
    progressFailed: false,
    savedFailed: false,
};

/** Where somebody signed in was last in this item, in a text or a recording. */
export async function readItemPlace(
    itemId: number,
    shareToken: string,
    signal: AbortSignal,
): Promise<ReadingProgress | null> {
    const value = await apiFetch<unknown>({
        path: `reader/progress?item_id=${itemId}&with_recordings=1`,
        headers: shareTokenHeaders(shareToken),
        signal,
    });
    return value === null ? null : readReadingProgressRecord(value);
}

/**
 * A signed-in reader's place in this book and whether it is in My Books. Two
 * small reads, made only for a signed-in person on a book they may read.
 */
export function useItemReaderState(
    itemId: number,
    userId: number,
    enabled: boolean,
    shareToken = '',
): ItemReaderState {
    const [attempt, setAttempt] = useState(0);
    const [state, setState] = useState<{
        key: string;
        value: Omit<ItemReaderState, 'retry'>;
    }>({ key: '', value: idle });
    const retry = useCallback(() => setAttempt((value) => value + 1), []);
    const key = enabled && userId > 0 && itemId > 0 ? `${userId}:${itemId}:${attempt}` : '';

    useEffect(() => {
        if (!key) return undefined;
        const controller = new AbortController();
        setState({
            key,
            value: {
                status: 'loading',
                progress: null,
                saved: null,
                progressFailed: false,
                savedFailed: false,
            },
        });
        const progress = readItemPlace(itemId, shareToken, controller.signal)
            .then((value) => ({ ok: true, value }))
            .catch(() => ({ ok: false, value: null }));
        const saved = readBookmarkState(userId, itemId, controller.signal)
            .then((value) => ({ ok: true, value }))
            .catch(() => ({ ok: false, value: null }));
        void Promise.all([progress, saved]).then(([progressValue, savedValue]) => {
            if (controller.signal.aborted) return;
            setState({
                key,
                value: {
                    status: progressValue.ok && savedValue.ok ? 'ready' : 'error',
                    progress: progressValue.value,
                    saved: savedValue.value,
                    progressFailed: !progressValue.ok,
                    savedFailed: !savedValue.ok,
                },
            });
        });
        return () => controller.abort();
    }, [key, itemId, userId, shareToken]);

    return { ...(state.key === key ? state.value : idle), retry };
}
