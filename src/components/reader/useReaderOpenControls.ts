import { useEffect, useRef } from '@wordpress/element';

// How long the reader controls stay in view after a book opens.
export const READER_OPEN_CONTROLS_MS = 5000;

/**
 * Show the reader controls for a while every time a book opens, once its
 * first page is on screen, then leave them to the usual auto-hide. A book is
 * revealed once: later page turns and re-renders do not bring them back.
 */
export const useReaderOpenControls = (
    book: object | null | undefined,
    shown: boolean,
    reveal: (hideAfterMs: number) => void,
) => {
    const revealedBook = useRef<object | null>(null);
    const latestReveal = useRef(reveal);
    latestReveal.current = reveal;
    useEffect(() => {
        if (!book || !shown || revealedBook.current === book) return;
        revealedBook.current = book;
        latestReveal.current(READER_OPEN_CONTROLS_MS);
    }, [book, shown]);
};
