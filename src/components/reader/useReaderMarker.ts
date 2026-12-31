import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { heldBySpeech } from '../../speech/speaking';
import type { ReaderAnnotation } from './readerAnnotations';
import { sortBookmarks } from './readerAnnotationPresentation';
import type { ReaderMarker } from './ReaderMarkerSheet';
import { isSamePassage } from './readerHighlightOutbox';
import type { ReaderLocationState } from './readerNavigationTypes';
import { useReaderQuickHighlights } from './useReaderQuickHighlights';
import type { ReaderLoadOwner } from './useReaderPayload';

export type ReaderMarkerNews =
    | { is: 'saved' | 'kept'; annotation: ReaderAnnotation }
    | { is: 'known' | 'loading' | 'beside' }
    | { is: 'no-text'; on: ReaderLocationState | null };

type QuickOptions = Parameters<typeof useReaderQuickHighlights>[0];

interface Options extends Omit<QuickOptions, 'onSaved'> {
    owner: ReaderLoadOwner | null;
    setSaved: (update: (rows: ReaderAnnotation[]) => ReaderAnnotation[]) => void;
    remove: (
        annotation: ReaderAnnotation,
        accepted: () => boolean,
        errorMessage: string,
    ) => Promise<boolean>;
    forget: (annotationId: number) => void;
    writeNote: (annotation: ReaderAnnotation) => void;
}

/** The marker: whether it is on, and what became of the last box. */
export function useReaderMarker({ setSaved, remove, forget, writeNote, ...quick }: Options) {
    const { owner } = quick;
    const [turnedOnFor, setTurnedOnFor] = useState<ReaderLoadOwner | null>(null);
    const [news, setNews] = useState<{ id: number; news: ReaderMarkerNews } | null>(null);
    const count = useRef(0);
    const tell = useCallback((next: ReaderMarkerNews) => {
        count.current += 1;
        setNews({ id: count.current, news: next });
    }, []);
    const isOn = owner !== null && turnedOnFor === owner;
    const isOnNow = useRef(isOn);
    isOnNow.current = isOn;

    /** Only the last box is news. Older ones may arrive after it, and join the others without a word. */
    const lastDrawn = useRef<unknown>(null);
    const { save, retry, dismiss, waiting, refused } = useReaderQuickHighlights({
        ...quick,
        onSaved: (annotation) => {
            setSaved((rows) =>
                sortBookmarks([...rows.filter((row) => row.id !== annotation.id), annotation]),
            );
            if (isOnNow.current && isSamePassage(lastDrawn.current, annotation.locator))
                tell({ is: 'saved', annotation });
        },
    });

    // Trouble shows itself again when there is more of it, also after somebody has put it away.
    const troubles = waiting + refused.count;
    const [putAway, setPutAway] = useState(0);
    useEffect(() => setPutAway((seen) => Math.min(seen, troubles)), [troubles]);

    const turnOff = useCallback(() => {
        setTurnedOnFor(null);
        setNews(null);
        // What was refused is given up with this; what waits for a connection still goes out.
        dismiss();
        setPutAway(waiting);
    }, [dismiss, waiting]);
    const toggle = () => {
        if (heldBySpeech()) return;
        if (isOn) turnOff();
        else {
            setNews(null);
            setTurnedOnFor(owner);
        }
    };

    const marker = useMemo<ReaderMarker>(
        () => ({
            save: (selection) => {
                setNews(null);
                lastDrawn.current = selection.locator;
                const arrival = save(selection);
                if (!arrival) tell({ is: 'known' });
                return arrival;
            },
            miss: (why, on) => {
                lastDrawn.current = null;
                tell(why === 'no-text' ? { is: why, on } : { is: why });
            },
        }),
        [save, tell],
    );
    return {
        isOn,
        toggle,
        turnOff,
        marker: isOn && quick.enabled ? marker : null,
        news: isOn ? news : null,
        quiet: useCallback(() => setNews(null), []),
        /** A highlight was deleted elsewhere: nothing more is offered for it here. */
        drop: useCallback(
            (annotationId: number) =>
                setNews((now) =>
                    now && 'annotation' in now.news && now.news.annotation.id === annotationId
                        ? null
                        : now,
                ),
            [],
        ),
        trouble: troubles > putAway ? { waiting, refused } : null,
        retry,
        undo: (annotation: ReaderAnnotation) => {
            setNews(null);
            const stays = () => {
                if (isOnNow.current) tell({ is: 'kept', annotation });
            };
            void remove(
                annotation,
                () => {
                    forget(annotation.id);
                    return true;
                },
                __('Could not remove the highlight.', 'free-library'),
            ).then((isGone) => {
                if (!isGone) stays();
            }, stays);
        },
        addNote: (annotation: ReaderAnnotation) => {
            setNews(null);
            writeNote(annotation);
        },
    };
}
