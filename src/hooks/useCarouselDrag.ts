import { useCallback, useEffect, useRef } from '@wordpress/element';

/**
 * Horizontal mouse-drag threshold in pixels. Smaller movements keep their
 * ordinary click so links are never broken by a shaky hand.
 */
const CAROUSEL_DRAG_THRESHOLD = 8;
/** Presentational affordance class; the component adds it, the hook never removes it. */
export const CAROUSEL_DRAGGABLE_CLASS = 'is-draggable';
/** Active-drag class toggled only between threshold-crossing and release. */
const CAROUSEL_DRAGGING_CLASS = 'is-carousel-dragging';

/**
 * Elements that keep their own behavior: a drag never starts on them, so
 * buttons, inputs and other controls stay clickable inside the carousel.
 * Anchors are deliberately absent: dragging may start on a card link, and the
 * click it would synthesize is suppressed only once the drag passes threshold.
 */
const INTERACTIVE_SELECTOR =
    'button, input, select, textarea, [contenteditable="true"], [contenteditable=""], audio, video, [data-no-drag]';

interface CarouselDragOptions {
    threshold?: number;
}

interface InlineRestore {
    userSelect: string;
    scrollSnapType: string;
    scrollBehavior: string;
}

interface GestureState {
    pointerId: number;
    startX: number;
    startY: number;
    startScroll: number;
    dragged: boolean;
    restore: InlineRestore;
    cleanup: () => void;
}

const restoreInline = (element: HTMLElement, property: string, previous: string) => {
    if (previous) element.style.setProperty(property, previous);
    else element.style.removeProperty(property);
};

/**
 * Desktop click-hold-drag for a horizontal carousel track.
 *
 * Pointer Events based, mouse only: touch and pen pointers are ignored so the
 * browser keeps its native swipe/scroll handling. Keyboard focus, arrow
 * controls and ordinary clicks are untouched; only the click synthesized by a
 * real drag (movement past threshold) is swallowed, in the capture phase.
 *
 * Pointer capture is requested only after the threshold is crossed. Capturing
 * on pointerdown would retarget the compatibility click from the anchor under
 * the pointer to the track, breaking ordinary link activation.
 *
 * The scroll mapping is direction-agnostic (`startScroll - dx`), matching
 * native drag semantics in both LTR and modern negative-model RTL scrolling:
 * content follows the pointer. While dragging, snap and smooth scrolling are
 * parked inline (smooth would lag direct scrollLeft writes) and the exact
 * preexisting inline values are restored on release. Blur, pointercancel,
 * lost capture and button-less moves all end the gesture so it can never get
 * stuck when the pointer is released outside the window.
 */
export function useCarouselDrag<T extends HTMLElement = HTMLUListElement>(
    options: CarouselDragOptions = {},
) {
    const threshold = options.threshold ?? CAROUSEL_DRAG_THRESHOLD;
    const ref = useRef<T | null>(null);
    const gesture = useRef<GestureState | null>(null);
    const suppressClick = useRef(false);
    const suppressTimer = useRef<number | null>(null);

    useEffect(
        () => () => {
            if (suppressTimer.current !== null) window.clearTimeout(suppressTimer.current);
            gesture.current?.cleanup();
            gesture.current = null;
        },
        [],
    );

    const onPointerDown = useCallback(
        (event: React.PointerEvent<T>) => {
            const native = event.nativeEvent as PointerEvent;
            const pointerType = (native.pointerType ??
                (event as unknown as { pointerType?: string }).pointerType) as string | undefined;
            if (pointerType === 'touch' || pointerType === 'pen') return;
            if (native.isPrimary === false) return;
            if (event.button !== 0) return;
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const track = ref.current;
            if (!track || gesture.current) return;
            const target = event.target as HTMLElement | null;
            if (
                target &&
                typeof target.closest === 'function' &&
                target.closest(INTERACTIVE_SELECTOR)
            )
                return;
            const pointerId = typeof native.pointerId === 'number' ? native.pointerId : -1;
            // Pin the element for this gesture: nested handlers below cannot
            // rely on narrowing of ref.current, and the gesture must keep
            // acting on the node it started on.
            const element: T = track;
            const state: GestureState = {
                pointerId,
                startX: event.clientX,
                startY: event.clientY,
                startScroll: element.scrollLeft,
                dragged: false,
                restore: {
                    userSelect: element.style.getPropertyValue('user-select'),
                    scrollSnapType: element.style.getPropertyValue('scroll-snap-type'),
                    scrollBehavior: element.style.getPropertyValue('scroll-behavior'),
                },
                cleanup: () => undefined,
            };

            function detach() {
                window.removeEventListener('pointermove', onMove);
                window.removeEventListener('pointerup', onUp);
                window.removeEventListener('pointercancel', onCancel);
                window.removeEventListener('blur', onBlur);
                element.removeEventListener('lostpointercapture', onLostCapture);
                if (pointerId >= 0) {
                    try {
                        if (element.hasPointerCapture?.(pointerId))
                            element.releasePointerCapture(pointerId);
                    } catch {
                        /* The capture was already released. */
                    }
                }
                restoreInline(element, 'user-select', state.restore.userSelect);
                restoreInline(element, 'scroll-snap-type', state.restore.scrollSnapType);
                restoreInline(element, 'scroll-behavior', state.restore.scrollBehavior);
                element.classList.remove(CAROUSEL_DRAGGING_CLASS);
            }

            function onMove(moveEvent: PointerEvent) {
                if (moveEvent.isPrimary === false) return;
                if (moveEvent.pointerId !== state.pointerId) return;
                if (moveEvent.buttons === 0) {
                    // The button came up where no pointerup reaches us
                    // (released outside the window): drop the gesture rather
                    // than leaving it stuck.
                    detach();
                    gesture.current = null;
                    return;
                }
                const dx = moveEvent.clientX - state.startX;
                const dy = moveEvent.clientY - state.startY;
                if (!state.dragged) {
                    if (Math.abs(dy) > threshold && Math.abs(dy) > Math.abs(dx)) {
                        detach();
                        gesture.current = null;
                        return;
                    }
                    if (Math.abs(dx) < threshold) return;
                    state.dragged = true;
                    if (pointerId >= 0) {
                        try {
                            element.setPointerCapture?.(pointerId);
                        } catch {
                            /* Window listeners already track the gesture. */
                        }
                    }
                    element.classList.add(CAROUSEL_DRAGGING_CLASS);
                    element.style.setProperty('user-select', 'none');
                    element.style.setProperty('scroll-snap-type', 'none');
                    element.style.setProperty('scroll-behavior', 'auto');
                }
                if (moveEvent.cancelable) moveEvent.preventDefault();
                element.scrollLeft = state.startScroll - dx;
            }

            function onUp(upEvent: PointerEvent) {
                if (upEvent.pointerId !== state.pointerId) return;
                const wasDragged = state.dragged;
                detach();
                gesture.current = null;
                if (wasDragged) {
                    suppressClick.current = true;
                    if (suppressTimer.current !== null) window.clearTimeout(suppressTimer.current);
                    suppressTimer.current = window.setTimeout(() => {
                        suppressClick.current = false;
                        suppressTimer.current = null;
                    }, 0);
                }
            }

            function onCancel(cancelEvent: PointerEvent) {
                if (cancelEvent.pointerId !== state.pointerId) return;
                detach();
                gesture.current = null;
            }

            function onBlur() {
                detach();
                gesture.current = null;
            }

            function onLostCapture(lossEvent: PointerEvent) {
                if (lossEvent.pointerId !== state.pointerId) return;
                if (gesture.current !== state) return;
                detach();
                gesture.current = null;
            }

            state.cleanup = detach;
            gesture.current = state;
            window.addEventListener('pointermove', onMove, { passive: false });
            window.addEventListener('pointerup', onUp);
            window.addEventListener('pointercancel', onCancel);
            window.addEventListener('blur', onBlur);
            element.addEventListener('lostpointercapture', onLostCapture);
        },
        [threshold],
    );

    const onClickCapture = useCallback((event: React.MouseEvent<T>) => {
        // Keyboard-synthesized clicks carry detail 0 and must always pass.
        if (suppressClick.current && event.detail !== 0) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, []);

    const onDragStart = useCallback((event: React.DragEvent<T>) => {
        event.preventDefault();
    }, []);

    return { ref, events: { onPointerDown, onClickCapture, onDragStart } };
}
