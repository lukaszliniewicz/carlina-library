type Direction = 'previous' | 'next';

type NavigationOptions = {
    enabled?: () => boolean;
    bounds: () => DOMRect;
    toggleControls?: () => void;
    selectionActive?: () => boolean;
    isPaginationContainer?: (element: Element) => boolean;
    // Something drawn over the page that opens on a tap, such as a saved EPUB
    // highlight outside the chapter document. x and y are in bounds() space.
    opensAt?: (x: number, y: number) => boolean;
    // Pages progress right to left: the left side and a rightward swipe go on.
    rightToLeft?: () => boolean;
    // A page wider or taller than the view: a horizontal swipe pans it while
    // it can, and a swipe that continues past its edge turns the page.
    panScroller?: () => HTMLElement | null;
    turn: (direction: Direction) => void | Promise<unknown>;
};

type ReaderTapZone = Direction | 'controls';

// The outer thirds turn the page; the middle, which holds a spread's spine,
// shows or hides the controls.
export const getReaderTapZone = (fraction: number, rightToLeft = false): ReaderTapZone => {
    if (fraction >= 0.35 && fraction <= 0.65) return 'controls';
    return fraction < 0.35 === rightToLeft ? 'next' : 'previous';
};

// A press held this long is a long press (text selection), not a tap.
const LONG_PRESS_MS = 500;

type HorizontalScroller = Pick<HTMLElement, 'scrollLeft' | 'scrollWidth' | 'clientWidth'>;

// Whether a swipe towards `direction` still pans the scroller. A swipe to the
// next page moves the finger left, which reveals content on the right.
export const canPanTowards = (scroller: HorizontalScroller, direction: Direction, rtl = false) => {
    const range = scroller.scrollWidth - scroller.clientWidth;
    if (range <= 2) return false;
    // Right-to-left scrollLeft runs from -range at the left edge to 0.
    const fromLeft = rtl ? range + scroller.scrollLeft : scroller.scrollLeft;
    return direction === 'next' ? fromLeft < range - 2 : fromLeft > 2;
};

const controls =
    'a,button,input,textarea,select,summary,[contenteditable]:not([contenteditable="false"]),[role="button"],[role="link"],[role="slider"],[role="dialog"],[role="toolbar"],[role="search"],audio,video';
// Embedded objects handle their own pointer input.
const interactive = `${controls},object,embed`;

const hasSelection = (doc: Document, target: Element) => {
    const root = target.getRootNode() as ShadowRoot & { getSelection?: () => Selection | null };
    return Boolean((root.getSelection?.() || doc.getSelection())?.toString());
};

const containsPoint = (rect: DOMRect, x: number, y: number) =>
    rect.width > 0 &&
    rect.height > 0 &&
    x >= rect.left &&
    x <= rect.right &&
    y >= rect.top &&
    y <= rect.bottom;

// Whether a tap here belongs to the content rather than to page turning.
// A finger or pen tap in a side zone turns the page on text, pictures and
// scans alike; a long press still selects. A mouse click on a text line is
// left alone, so it can start a selection or the first click of a double-click.
// Element boxes include paragraph whitespace, so the rendered line boxes count.
const holdsReaderTap = (target: Element, x: number, y: number, pointerType = 'mouse') => {
    if (target.closest(interactive)) return true;
    if (pointerType !== 'mouse') return false;
    const textLayer = target.closest('.react-pdf__Page')?.querySelector('.textLayer');
    const root = textLayer || target;
    const doc = target.ownerDocument;
    const walker = doc.createTreeWalker(root, 4 /* SHOW_TEXT */);
    const range = doc.createRange();
    let node = walker.nextNode();
    while (node) {
        if (node.textContent?.trim()) {
            range.selectNodeContents(node);
            if (Array.from(range.getClientRects()).some((rect) => containsPoint(rect, x, y)))
                return true;
        }
        node = walker.nextNode();
    }
    return false;
};

const hasScrollableAncestor = (
    target: Element,
    surface: HTMLElement | Document,
    isPaginationContainer?: (element: Element) => boolean,
) => {
    let element: Element | null = target;
    while (element) {
        const css = element.ownerDocument.defaultView?.getComputedStyle(element);
        // PDF inline canvas baselines can add a few pixels even at Fit page.
        const overflowTolerance = element === surface ? 8 : 2;
        if (
            !isPaginationContainer?.(element) &&
            css &&
            ((/(auto|scroll)/.test(css.overflowY) &&
                element.scrollHeight > element.clientHeight + overflowTolerance) ||
                (/(auto|scroll)/.test(css.overflowX) &&
                    element.scrollWidth > element.clientWidth + overflowTolerance))
        )
            return true;
        if (element === surface) break;
        element = element.parentElement;
    }
    return false;
};

// One controller spans both the EPUB host and its chapter documents, so a wheel
// gesture cannot acquire another turn merely by crossing an iframe/chapter edge.
export const createReaderPageNavigation = (options: NavigationOptions) => {
    const hasActiveSelection = (doc: Document, target: Element) =>
        Boolean(options.selectionActive?.() || hasSelection(doc, target));
    let lastWheel = -Infinity;
    let wheelTotal = 0;
    let wheelTurned = false;
    let pending = false;
    const turn = (direction: Direction) => {
        if (pending) return;
        pending = true;
        Promise.resolve()
            .then(() => options.turn(direction))
            .catch(() => undefined)
            .finally(() => {
                pending = false;
            });
    };

    return (surface: HTMLElement | Document, frame?: Element | null) => {
        const doc = surface.nodeType === 9 ? (surface as Document) : surface.ownerDocument!;
        let pointer: {
            x: number;
            y: number;
            started: number;
            type: string;
            protected: boolean;
            content: boolean;
        } | null = null;
        const targetOf = (event: Event) => {
            const target = event.target as Element | null;
            return target?.nodeType === 1 ? target : null;
        };
        const onPointerDown = (event: PointerEvent) => {
            const target = targetOf(event);
            const type = event.pointerType || 'mouse';
            pointer =
                target && event.isPrimary !== false && event.button === 0
                    ? {
                          x: event.clientX,
                          y: event.clientY,
                          started: performance.now(),
                          type,
                          // A tap that only ends a selection never turns the page.
                          protected:
                              hasActiveSelection(doc, target) || Boolean(target.closest(controls)),
                          content: holdsReaderTap(target, event.clientX, event.clientY, type),
                      }
                    : null;
        };
        const onPointerCancel = () => {
            pointer = null;
        };
        const onClick = (event: MouseEvent) => {
            const start = pointer;
            pointer = null;
            const target = targetOf(event);
            if (
                !start ||
                start.protected ||
                !target ||
                event.defaultPrevented ||
                event.button !== 0 ||
                event.detail > 1 ||
                event.ctrlKey ||
                event.metaKey ||
                event.altKey ||
                event.shiftKey ||
                Math.hypot(event.clientX - start.x, event.clientY - start.y) > 4 ||
                performance.now() - start.started >= LONG_PRESS_MS ||
                hasActiveSelection(doc, target) ||
                target.closest(controls)
            )
                return;
            const bounds = options.bounds();
            const x = event.clientX + (frame?.getBoundingClientRect().left || 0);
            const y = event.clientY + (frame?.getBoundingClientRect().top || 0);
            if (!containsPoint(bounds, x, y) || options.opensAt?.(x, y)) return;
            const zone = getReaderTapZone(
                (x - bounds.left) / bounds.width,
                Boolean(options.rightToLeft?.()),
            );
            // The middle includes the spine in a spread. Reserve it even when
            // controls are always visible, and allow ordinary text taps here.
            if (zone === 'controls') {
                if (options.toggleControls) {
                    event.preventDefault();
                    event.stopPropagation();
                    options.toggleControls();
                }
                return;
            }
            if (
                options.enabled?.() === false ||
                start.content ||
                holdsReaderTap(target, event.clientX, event.clientY, start.type)
            )
                return;
            event.preventDefault();
            event.stopPropagation();
            turn(zone);
        };
        const onWheel = (event: WheelEvent) => {
            const target = targetOf(event);
            if (
                !target ||
                options.enabled?.() === false ||
                event.defaultPrevented ||
                event.ctrlKey ||
                event.metaKey ||
                event.altKey ||
                event.shiftKey ||
                target.closest(controls) ||
                hasScrollableAncestor(target, surface, options.isPaginationContainer)
            )
                return;
            const delta =
                Math.abs(event.deltaY) >= Math.abs(event.deltaX) ? event.deltaY : event.deltaX;
            if (!delta) return;
            event.preventDefault();
            const now = performance.now();
            if (now - lastWheel > 180) {
                wheelTotal = 0;
                wheelTurned = false;
            }
            lastWheel = now;
            if (wheelTurned || pending) return;
            const scale =
                event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? options.bounds().height : 1;
            wheelTotal += delta * scale;
            if (Math.abs(wheelTotal) < 40) return;
            wheelTurned = true;
            turn(wheelTotal < 0 ? 'previous' : 'next');
        };
        let touch: {
            x: number;
            y: number;
            started: number;
            horizontal: boolean;
            scroller: HTMLElement | null;
            rtl: boolean;
        } | null = null;
        const onTouchStart = (event: TouchEvent) => {
            const target = targetOf(event);
            const point = event.touches[0];
            const scroller = options.panScroller?.() || null;
            touch = null;
            if (
                event.touches.length !== 1 ||
                !point ||
                !target ||
                options.enabled?.() === false ||
                event.defaultPrevented ||
                target.closest(controls) ||
                hasActiveSelection(doc, target) ||
                hasScrollableAncestor(
                    target,
                    surface,
                    (element) =>
                        element === scroller || Boolean(options.isPaginationContainer?.(element)),
                )
            )
                return;
            touch = {
                x: point.clientX,
                y: point.clientY,
                started: performance.now(),
                horizontal: false,
                scroller,
                rtl:
                    scroller?.ownerDocument.defaultView?.getComputedStyle(scroller).direction ===
                    'rtl',
            };
        };
        const onTouchMove = (event: TouchEvent) => {
            const target = targetOf(event);
            if (!touch) return;
            const point = event.touches[0];
            if (
                event.touches.length !== 1 ||
                !point ||
                !target ||
                hasActiveSelection(doc, target)
            ) {
                touch = null;
                return;
            }
            const moveX = point.clientX - touch.x;
            if (
                touch.scroller &&
                !touch.horizontal &&
                moveX &&
                canPanTowards(touch.scroller, moveX < 0 ? 'next' : 'previous', touch.rtl)
            ) {
                // The browser pans natively. A swipe is measured from where the
                // pan stops, so only movement past the edge can turn the page.
                touch.x = point.clientX;
                touch.y = point.clientY;
                touch.started = performance.now();
                return;
            }
            if (performance.now() - touch.started > 600) {
                touch = null;
                return;
            }
            const dx = Math.abs(moveX);
            const dy = Math.abs(point.clientY - touch.y);
            // Commit only clearly horizontal gestures. Once a native vertical
            // pan or long press starts, never reinterpret its ending as a swipe.
            if (!touch.horizontal && dy > 12 && dy >= dx) {
                touch = null;
                return;
            }
            if (dx > 12 && dx > dy * 1.5) {
                // A pan that reached its edge is already native scrolling, so
                // its moves can no longer be cancelled; the swipe still counts.
                if (!event.cancelable && !touch.scroller) {
                    touch = null;
                    return;
                }
                touch.horizontal = true;
                if (event.cancelable) event.preventDefault();
            }
        };
        const onTouchEnd = (event: TouchEvent) => {
            const start = touch;
            touch = null;
            if (!start?.horizontal) return;
            pointer = null;
            const target = targetOf(event);
            const end = event.changedTouches[0];
            if (
                !target ||
                !end ||
                event.touches.length ||
                hasActiveSelection(doc, target) ||
                options.enabled?.() === false ||
                performance.now() - start.started > 600
            )
                return;
            const dx = end.clientX - start.x;
            const dy = end.clientY - start.y;
            if (Math.abs(dx) < 48 || Math.abs(dx) <= Math.abs(dy) * 1.5) return;
            if (event.cancelable) event.preventDefault();
            // A leftward swipe brings in the page on the right.
            turn(dx < 0 === Boolean(options.rightToLeft?.()) ? 'previous' : 'next');
        };
        const onTouchCancel = () => {
            touch = null;
            pointer = null;
        };
        // Native non-passive wheel listeners are needed inside EPUB documents too.
        surface.addEventListener('touchstart', onTouchStart as EventListener, { passive: true });
        surface.addEventListener('touchmove', onTouchMove as EventListener, { passive: false });
        surface.addEventListener('touchend', onTouchEnd as EventListener, { passive: false });
        surface.addEventListener('touchcancel', onTouchCancel);
        surface.addEventListener('pointerdown', onPointerDown as EventListener);
        surface.addEventListener('pointercancel', onPointerCancel);
        surface.addEventListener('click', onClick as EventListener);
        surface.addEventListener('wheel', onWheel as EventListener, { passive: false });
        return () => {
            surface.removeEventListener('touchstart', onTouchStart as EventListener);
            surface.removeEventListener('touchmove', onTouchMove as EventListener);
            surface.removeEventListener('touchend', onTouchEnd as EventListener);
            surface.removeEventListener('touchcancel', onTouchCancel);
            surface.removeEventListener('pointerdown', onPointerDown as EventListener);
            surface.removeEventListener('pointercancel', onPointerCancel);
            surface.removeEventListener('click', onClick as EventListener);
            surface.removeEventListener('wheel', onWheel as EventListener);
        };
    };
};
