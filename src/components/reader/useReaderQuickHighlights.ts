import { useCallback, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import type { ReaderAnnotation } from './readerAnnotations';
import {
    type HighlightOutbox,
    highlightOutbox,
    isSamePassage,
    type OutboxState,
} from './readerHighlightOutbox';
import type { ReaderPayload } from './readerPayload';
import type { ReaderTextSelectionState } from './readerSelection';
import type { ReaderLoadOwner, readReaderSession } from './useReaderPayload';

const QUIET: OutboxState = { waiting: 0, refused: { count: 0, reason: '' } };

interface Options {
    owner: ReaderLoadOwner | null;
    payload: ReaderPayload | null;
    session: ReturnType<typeof readReaderSession>;
    shareToken: string;
    /** Signed in, and the saved ones are here. */
    enabled: boolean;
    saved: readonly ReaderAnnotation[];
    withChapter: (locator: unknown) => unknown;
    onSaved: (annotation: ReaderAnnotation) => void;
}

/** Highlights that are saved at once and out of sight, as many as come. */
export function useReaderQuickHighlights({
    owner,
    payload,
    session: { userId, nonce, isLoggedIn },
    shareToken,
    enabled,
    saved,
    withChapter,
    onSaved,
}: Options) {
    const [state, setState] = useState(QUIET);
    const outbox = useRef<HighlightOutbox | null>(null);
    const latest = useRef({ owner, saved, withChapter, onSaved });
    useLayoutEffect(() => {
        latest.current = { owner, saved, withChapter, onSaved };
    });
    const itemId = payload?.item.id ?? 0;
    const versionId = payload?.version.id ?? 0;
    const format = payload?.format;

    useEffect(() => {
        if (!enabled || !isLoggedIn || !owner?.isCurrent() || !itemId || !versionId || !format)
            return undefined;
        const own = highlightOutbox({ userId, itemId, versionId, format, nonce, shareToken });
        outbox.current = own;
        const leave = own.listen({
            saved: (annotation) => {
                // Another book may have been opened in this very moment. Its list is none of this one's business.
                if (latest.current.owner === owner) latest.current.onSaved(annotation);
            },
            changed: setState,
        });
        return () => {
            outbox.current = null;
            leave();
            setState(QUIET);
        };
    }, [enabled, isLoggedIn, owner, itemId, versionId, format, userId, nonce, shareToken]);

    /** Settles when the server has it. `null`: these words are highlighted already. */
    const save = useCallback((selection: ReaderTextSelectionState): Promise<void> | null => {
        const own = outbox.current;
        const locator = latest.current.withChapter(selection.locator);
        if (!own || !locator || typeof locator !== 'object') return Promise.resolve();
        const isThere =
            own.holds(locator) ||
            latest.current.saved.some(
                (annotation) =>
                    annotation.annotation_type === 'highlight' &&
                    isSamePassage(annotation.locator, locator),
            );
        if (isThere) return null;
        return own.add({
            locator: { ...locator },
            selected_text: selection.selected_text,
            color: '#fef08a',
        });
    }, []);
    const retry = useCallback(() => outbox.current?.retry(), []);
    const dismiss = useCallback(() => outbox.current?.dismiss(), []);
    return { ...state, save, retry, dismiss };
}
