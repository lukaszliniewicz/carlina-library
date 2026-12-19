import { useCallback, useEffect, useRef } from '@wordpress/element';
import type { RefObject } from 'react';

/** Which physical edges of a horizontal scroller have content beyond them. */
type OverflowEdges = 'none' | 'left' | 'right' | 'both';

export function readOverflowEdges(track: HTMLElement): OverflowEdges {
    const max = track.scrollWidth - track.clientWidth;
    if (max <= 1) return 'none';
    // Chromium, Firefox and Safari all report RTL scroll positions from 0
    // towards negative values; the magnitude is the distance from the start.
    const travelled = Math.abs(track.scrollLeft);
    const rtl = getComputedStyle(track).direction === 'rtl';
    const left = rtl ? travelled < max - 1 : travelled > 1;
    const right = rtl ? travelled > 1 : travelled < max - 1;
    return left && right ? 'both' : left ? 'left' : right ? 'right' : 'none';
}

/**
 * Keep `data-overflow` on a horizontal scroller current, and bring the element
 * matching `activeSelector` fully into view whenever `activeKey` changes. The
 * application paints hidden until its first view is ready, so a scroll that
 * finds no layout waits for the first resize that gives the row a width.
 */
export function useOverflowEdges(
    ref: RefObject<HTMLElement | null>,
    activeSelector: string,
    activeKey: string,
) {
    const pendingReveal = useRef(true);

    const revealActive = useCallback(
        (track: HTMLElement) => {
            const active = track.querySelector<HTMLElement>(activeSelector);
            if (!active || track.clientWidth === 0) return;
            pendingReveal.current = false;
            // Scroll the track only, never the page: scrollIntoView could move
            // the document when the row is partly off screen.
            const trackBox = track.getBoundingClientRect();
            const activeBox = active.getBoundingClientRect();
            const margin = 24;
            if (activeBox.left < trackBox.left)
                track.scrollLeft -= trackBox.left - activeBox.left + margin;
            else if (activeBox.right > trackBox.right)
                track.scrollLeft += activeBox.right - trackBox.right + margin;
        },
        [activeSelector],
    );

    useEffect(() => {
        const track = ref.current;
        if (!track) return;
        const update = () => {
            if (pendingReveal.current) revealActive(track);
            track.dataset.overflow = readOverflowEdges(track);
        };
        update();
        track.addEventListener('scroll', update, { passive: true });
        const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(update) : null;
        observer?.observe(track);
        window.addEventListener('resize', update);
        return () => {
            track.removeEventListener('scroll', update);
            observer?.disconnect();
            window.removeEventListener('resize', update);
        };
    }, [ref, revealActive]);

    useEffect(() => {
        const track = ref.current;
        if (!track) return;
        pendingReveal.current = true;
        revealActive(track);
        track.dataset.overflow = readOverflowEdges(track);
    }, [ref, revealActive, activeKey]);
}
