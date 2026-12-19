import { useRef, useCallback, useEffect } from '@wordpress/element';

/** Real pointer travel before a press becomes a drag; a click rarely moves this far. */
const DRAG_THRESHOLD = 8;
/** Content follows the pointer at double speed. */
const SCROLL_SPEED = 2;

export const useDraggableScroll = () => {
    const ref = useRef<HTMLDivElement>(null);

    // We use refs for internal tracking to avoid re-renders during high-frequency mouse events
    const isDown = useRef(false);
    const startX = useRef(0);
    const scrollLeft = useRef(0);
    const isDragging = useRef(false); // Distinguish between click and drag
    const detach = useRef<(() => void) | null>(null);

    const finish = useCallback(() => {
        isDown.current = false;
        detach.current?.();
        detach.current = null;
        if (ref.current) {
            ref.current.style.cursor = 'grab';
            ref.current.style.removeProperty('user-select');
        }

        // Suppress the click synthesized by this drag, then allow later keyboard
        // activation and clicks on controls (which do not start a new drag).
        window.setTimeout(() => {
            isDragging.current = false;
        }, 0);
    }, []);

    const onMouseDown = useCallback(
        (e: React.MouseEvent) => {
            if (!ref.current || e.button !== 0) return;
            isDragging.current = false;
            if ((e.target as HTMLElement).closest('button, input, select, textarea, [role=dialog]'))
                return;

            isDown.current = true;
            startX.current = e.pageX - ref.current.offsetLeft;
            scrollLeft.current = ref.current.scrollLeft;

            ref.current.style.cursor = 'grabbing';
            ref.current.style.userSelect = 'none';

            const onMouseMove = (event: MouseEvent) => {
                if (!isDown.current || !ref.current) return;
                // The release happened where we never saw it (outside the
                // window, a context menu, a system dialog): end the gesture
                // instead of leaving it stuck.
                if (event.buttons === 0) {
                    finish();
                    return;
                }

                event.preventDefault();
                const delta = event.pageX - ref.current.offsetLeft - startX.current;
                // Compare real travel with the threshold, and do not move the
                // track before it is crossed, so an ordinary click is not nudged.
                if (!isDragging.current && Math.abs(delta) <= DRAG_THRESHOLD) return;
                isDragging.current = true;
                ref.current.scrollLeft = scrollLeft.current - delta * SCROLL_SPEED;
            };
            const onMouseUp = () => finish();

            // Attach listeners to document to handle dragging outside the container
            document.addEventListener('mousemove', onMouseMove);
            document.addEventListener('mouseup', onMouseUp);
            // Alt-tabbing or a system dialog can swallow the mouseup entirely.
            window.addEventListener('blur', onMouseUp);
            detach.current = () => {
                document.removeEventListener('mousemove', onMouseMove);
                document.removeEventListener('mouseup', onMouseUp);
                window.removeEventListener('blur', onMouseUp);
            };
        },
        [finish],
    );

    // Intercept clicks. If we were dragging, kill the click event.
    const onClickCapture = useCallback((e: React.MouseEvent) => {
        if (isDragging.current) {
            e.preventDefault();
            e.stopPropagation();
        }
    }, []);

    // Cleanup listeners on unmount
    useEffect(() => {
        return () => detach.current?.();
    }, []);

    return {
        ref,
        events: {
            onMouseDown,
            onDragStart: (event: React.DragEvent) => event.preventDefault(),
            onClickCapture, // Important: Apply this to the container
        },
    };
};
