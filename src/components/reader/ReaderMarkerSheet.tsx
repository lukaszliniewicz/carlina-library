import { forwardRef, useEffect, useImperativeHandle, useRef } from '@wordpress/element';
import {
    createMarkerGlass,
    type MarkerGlass,
    type MarkerSource,
    type MarkerTap,
} from './readerMarkerGlass';
import type { ReaderLocationState } from './readerNavigationTypes';
import type { ReaderTextSelectionState } from './readerSelection';

/** What the reader does with what is marked. */
export interface ReaderMarker {
    /** Settles when it is saved. `null`: it was there already. */
    save: (selection: ReaderTextSelectionState) => Promise<void> | null;
    /** `on`: the page under the box, where that is another place than the reader's own. */
    miss: (why: 'loading' | 'no-text' | 'beside', on: ReaderLocationState | null) => void;
}

const CONTROLS = 'a[href],button,input,textarea,select,summary,[role="button"],audio,video';

/** Gives a tap to what lies under the glass, inside the frame of a chapter too. */
const passTap = (
    glass: HTMLElement,
    { x, y, pointerType, ...keys }: MarkerTap,
    savedAt: (x: number, y: number) => Element | null,
) => {
    // The reader may stand in a shadow tree, which its document does not look into.
    const root = glass.getRootNode();
    if (!('elementsFromPoint' in root)) return;
    let under = (root as Document | ShadowRoot)
        .elementsFromPoint(x, y)
        .find((element) => !glass.contains(element));
    let clientX = x;
    let clientY = y;
    if (under instanceof HTMLIFrameElement) {
        const { left, top } = under.getBoundingClientRect();
        const inside = under.contentDocument?.elementFromPoint(x - left, y - top);
        const isControl = Boolean(inside?.closest(CONTROLS));
        const saved = isControl ? null : savedAt(x, y);
        // Safari lets nobody listen inside a frame that may run no scripts. A saved highlight is drawn outside it, and
        // turning the page and showing the bars work there as well, so only a link has to get its tap inside. A mouse
        // also asks whether it stands on a word, which only the chapter knows.
        if (saved) under = saved;
        else if (inside && (isControl || pointerType === 'mouse')) {
            under = inside;
            clientX -= left;
            clientY -= top;
        }
    }
    // Events of its own window, or the listeners in a frame do not know them.
    const view = under?.ownerDocument.defaultView as (Window & typeof globalThis) | null;
    if (!under || !view) return;
    const event = {
        ...keys,
        bubbles: true,
        cancelable: true,
        composed: true,
        button: 0,
        clientX,
        clientY,
        view,
    };
    under.dispatchEvent(
        new view.PointerEvent('pointerdown', { ...event, isPrimary: true, pointerType }),
    );
    under.dispatchEvent(new view.MouseEvent('click', event));
};

/** The sheet of glass over a page while the marker is on. `drop` lets go of a box when the page moves. */
export const ReaderMarkerSheet = forwardRef<
    Pick<MarkerGlass, 'drop'>,
    {
        read: MarkerSource['read'];
        marker: ReaderMarker;
        /** A saved highlight that is drawn over the frame of a chapter here. */
        savedAt?: (x: number, y: number) => Element | null;
        /** The page that lies here, where several are in view. */
        placeAt?: (x: number, y: number) => ReaderLocationState | null;
        /** It is as large as what it lies in, and never lower than this. */
        minHeight?: number;
    }
>(function MarkerSheet({ read, marker, savedAt, placeAt, minHeight }, ref) {
    const sheet = useRef<HTMLDivElement | null>(null);
    const glass = useRef<MarkerGlass | null>(null);
    const latest = useRef({ read, marker, savedAt, placeAt });
    latest.current = { read, marker, savedAt, placeAt };
    useImperativeHandle(ref, () => ({ drop: () => glass.current?.drop() }), []);
    useEffect(() => {
        const element = sheet.current;
        if (!element) return undefined;
        const made = createMarkerGlass(element, {
            read: (begins) => latest.current.read(begins),
            mark: (words, page) => {
                const selection = page.select(words);
                return (selection && latest.current.marker.save(selection)) ?? Promise.resolve();
            },
            miss: (why, { x, y }) =>
                latest.current.marker.miss(why, latest.current.placeAt?.(x, y) ?? null),
            tap: (event) =>
                passTap(element, event, (x, y) => latest.current.savedAt?.(x, y) ?? null),
        });
        glass.current = made;
        // Before everybody else: nothing lies closer to the reader than the box in their hand.
        const escape = (event: KeyboardEvent) => {
            if (event.key !== 'Escape' || !made.giveUp()) return;
            event.preventDefault();
            event.stopPropagation();
        };
        window.addEventListener('keydown', escape, true);
        return () => {
            window.removeEventListener('keydown', escape, true);
            glass.current = null;
            made.detach();
        };
    }, []);
    return <div ref={sheet} aria-hidden="true" data-reader-marker-glass="" style={{ minHeight }} />;
});
