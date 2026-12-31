/**
 * The sheet of glass that lies over a page while the marker is on. A drag draws a box and lights up the words it means;
 * a tap goes on to what lies beneath. It keeps no list of words between two touches, because pages scroll, turn and load late.
 */
import { type BoxPage, type DrawnBox, wordsInBox } from './readerBoxWords';
import type { ReaderTextSelectionState } from './readerSelection';

export interface MarkerPage extends BoxPage {
    /** Lines run from top to bottom. Left and top have changed places in all numbers of this page. */
    isVertical?: boolean;
    /** The highlight that these words make. */
    select: (words: number[]) => ReaderTextSelectionState | null;
}

/** One strip of light for each line that these words stand on, as it lies on the screen. */
export const stripsOf = (
    words: readonly number[],
    page: MarkerPage,
): Array<Pick<DOMRect, 'left' | 'top' | 'right' | 'bottom'>> => {
    const strips = new Map<number, { left: number; right: number }>();
    for (const index of words) {
        const word = page.words[index];
        for (const { left, right, line } of word ? [word, ...(word.rest ?? [])] : []) {
            if (line < 0) continue;
            const strip = strips.get(line);
            if (strip) {
                strip.left = Math.min(strip.left, left);
                strip.right = Math.max(strip.right, right);
            } else strips.set(line, { left, right });
        }
    }
    return [...strips].map(([line, { left, right }]) => {
        const { top, bottom } = page.lines[line] ?? { top: 0, bottom: 0 };
        return page.isVertical
            ? { left: top, top: left, right: bottom, bottom: right }
            : { left, top, right, bottom };
    });
};

/** Keys that are held down go along: with them a click means something else. */
export interface MarkerTap extends Pick<MouseEvent, 'ctrlKey' | 'metaKey' | 'shiftKey' | 'altKey'> {
    x: number;
    y: number;
    pointerType: string;
}

export interface MarkerSource {
    /** The page as it stands now, for a box that begins here, or why there is nothing to mark on it. */
    read: (begins: { x: number; y: number }) => MarkerPage | 'loading' | 'no-text';
    /** Words to be saved. They stay lit until this is settled. */
    mark: (words: number[], page: MarkerPage) => Promise<unknown>;
    /** A box in which there is no text, and where it began. */
    miss: (why: 'loading' | 'no-text' | 'beside', begins: { x: number; y: number }) => void;
    tap: (event: MarkerTap) => void;
}

export interface MarkerGlass {
    /** The page has moved: whatever is being drawn on it is dropped. */
    drop: () => void;
    /** Gives up the box that is being drawn, if there is one. Letting go of it saves nothing then. */
    giveUp: () => boolean;
    detach: () => void;
}

/** From here on a touch is a drag. A mouse is steadier than a finger. */
const DRAG_FROM = { mouse: 4, other: 9 };
const LONGEST_TAP = 500;
/** Kept from whatever listens around the page: it turns pages at a swipe and closes things at a press. */
const KEPT = ['pointerdown', 'pointerup', 'mousedown', 'mouseup', 'click', 'dblclick'] as const;
const KEPT_TOUCHES = ['touchstart', 'touchmove', 'touchend', 'touchcancel'] as const;

interface Drag {
    id: number;
    pointerType: string;
    since: number;
    box: DrawnBox;
    /** Read when the drag begins, not at every touch: most touches are taps. */
    page: MarkerPage | 'loading' | 'no-text' | null;
    words: number[];
}

export const createMarkerGlass = (glass: HTMLElement, source: MarkerSource): MarkerGlass => {
    const doc = glass.ownerDocument;
    const view = doc.defaultView;
    const layer = (name: string) => {
        const element = doc.createElement('div');
        element.setAttribute(`data-reader-marker-${name}`, '');
        glass.append(element);
        return element;
    };
    const drawn = layer('box');
    drawn.hidden = true;
    let light = layer('light');
    let drag: Drag | null = null;
    let tapped: { pointerType: string } | null = null;
    let frame = 0;
    /** After a second finger nothing is drawn until all are gone. */
    const fingers = new Set<number>();
    let spoilt = false;

    const place = (
        element: HTMLElement,
        left: number,
        top: number,
        right: number,
        bottom: number,
        at = glass.getBoundingClientRect(),
    ) => {
        element.style.transform = `translate(${left - at.left}px, ${top - at.top}px)`;
        element.style.width = `${right - left}px`;
        element.style.height = `${bottom - top}px`;
    };

    const shine = (words: number[], page: MarkerPage) => {
        const strips = stripsOf(words, page);
        while (light.childElementCount > strips.length) light.lastElementChild?.remove();
        while (light.childElementCount < strips.length) light.append(doc.createElement('i'));
        // Measured once: after each strip the browser would lay out the whole page again.
        const at = glass.getBoundingClientRect();
        strips.forEach(({ left, top, right, bottom }, nth) => {
            const strip = light.children[nth];
            if (strip instanceof HTMLElement) place(strip, left, top, right, bottom, at);
        });
    };

    const draw = () => {
        frame = 0;
        if (!drag?.page) return;
        const { startX, startY, endX, endY } = drag.box;
        drawn.hidden = false;
        place(
            drawn,
            Math.min(startX, endX),
            Math.min(startY, endY),
            Math.max(startX, endX),
            Math.max(startY, endY),
        );
        if (typeof drag.page === 'string') return;
        const words = wordsInBox(
            drag.page,
            drag.page.isVertical
                ? { startX: startY, startY: startX, endX: endY, endY: endX }
                : drag.box,
        );
        if (words.join() === drag.words.join()) return;
        drag.words = words;
        shine(words, drag.page);
    };

    const drop = () => {
        if (frame) view?.cancelAnimationFrame(frame);
        frame = 0;
        drag = null;
        drawn.hidden = true;
        light.replaceChildren();
    };

    const down = (event: PointerEvent) => {
        fingers.add(event.pointerId);
        if (fingers.size > 1) spoilt = true;
        tapped = null;
        drop();
        if (spoilt || (event.pointerType === 'mouse' && event.button !== 0)) return;
        glass.setPointerCapture?.(event.pointerId);
        drag = {
            id: event.pointerId,
            pointerType: event.pointerType,
            since: event.timeStamp,
            box: {
                startX: event.clientX,
                startY: event.clientY,
                endX: event.clientX,
                endY: event.clientY,
            },
            page: null,
            words: [],
        };
    };

    const move = (event: PointerEvent) => {
        if (!drag || event.pointerId !== drag.id) return;
        drag.box = { ...drag.box, endX: event.clientX, endY: event.clientY };
        if (!drag.page) {
            const far = Math.hypot(
                event.clientX - drag.box.startX,
                event.clientY - drag.box.startY,
            );
            if (far < (drag.pointerType === 'mouse' ? DRAG_FROM.mouse : DRAG_FROM.other)) return;
            drag.page = source.read({ x: drag.box.startX, y: drag.box.startY });
        }
        if (!frame) frame = view?.requestAnimationFrame(draw) ?? 0;
    };

    const leave = (event: PointerEvent) => {
        fingers.delete(event.pointerId);
        if (!fingers.size) spoilt = false;
    };

    const up = (event: PointerEvent) => {
        const done = drag;
        leave(event);
        if (!done || event.pointerId !== done.id) return;
        if (!done.page) {
            drop();
            if (event.timeStamp - done.since < LONGEST_TAP)
                tapped = { pointerType: done.pointerType };
            return;
        }
        // The last move may still wait for its frame.
        draw();
        const { page, words } = done;
        if (typeof page === 'string' || !words.length) {
            drop();
            source.miss(typeof page === 'string' ? page : 'beside', {
                x: done.box.startX,
                y: done.box.startY,
            });
            return;
        }
        // This light stays where it is until the words are saved; the next box gets one of its own.
        const saved = light;
        light = layer('light');
        drop();
        const out = () => saved.remove();
        source.mark(words, page).then(out, out);
    };

    const cancel = (event: PointerEvent) => {
        leave(event);
        drop();
    };

    // The tap goes on with the browser's own click, as without the glass. Any earlier, and that click would still
    // follow and land on what the tap has just opened.
    const click = (event: MouseEvent) => {
        const tap = tapped;
        tapped = null;
        const { clientX: x, clientY: y, ctrlKey, metaKey, shiftKey, altKey } = event;
        if (tap) source.tap({ x, y, ctrlKey, metaKey, shiftKey, altKey, ...tap });
    };

    // The browser would take a fast box for the start of scrolling, and the next tap for the end of it, without a click.
    const claim = (event: TouchEvent) => {
        if (drag && event.touches.length === 1 && event.cancelable) event.preventDefault();
    };

    const keep = (event: Event) => event.stopPropagation();
    // A long press must not open the phone's own menu over the page.
    const noMenu = (event: Event) => event.preventDefault();

    glass.addEventListener('pointerdown', down);
    glass.addEventListener('pointermove', move);
    glass.addEventListener('pointerup', up);
    glass.addEventListener('pointercancel', cancel);
    glass.addEventListener('click', click);
    glass.addEventListener('contextmenu', noMenu);
    glass.addEventListener('touchmove', claim, { passive: false });
    KEPT.forEach((name) => glass.addEventListener(name, keep));
    KEPT_TOUCHES.forEach((name) => glass.addEventListener(name, keep, { passive: true }));

    return {
        drop: () => {
            drop();
            glass.querySelectorAll('[data-reader-marker-light]').forEach((element) => {
                if (element !== light) element.remove();
            });
        },
        giveUp: () => {
            const isDrawing = drag !== null;
            drop();
            return isDrawing;
        },
        detach: () => {
            drop();
            glass.removeEventListener('pointerdown', down);
            glass.removeEventListener('pointermove', move);
            glass.removeEventListener('pointerup', up);
            glass.removeEventListener('pointercancel', cancel);
            glass.removeEventListener('click', click);
            glass.removeEventListener('contextmenu', noMenu);
            glass.removeEventListener('touchmove', claim);
            KEPT.forEach((name) => glass.removeEventListener(name, keep));
            KEPT_TOUCHES.forEach((name) => glass.removeEventListener(name, keep));
            glass.replaceChildren();
        },
    };
};
