import { useCallback, useLayoutEffect, useMemo, useRef } from '@wordpress/element';
import type { MouseEvent as ReactMouseEvent } from 'react';

interface SidebarResizeOptions {
    width: number;
    onWidthChange: (width: number) => void;
    clampWidth: (width: number) => number;
    enabled: boolean;
    owner: unknown;
    isCurrent?: () => boolean;
}

/** One drag owns its listeners and the body styles it temporarily replaces. */
export function useSidebarResize({
    width,
    onWidthChange,
    clampWidth,
    enabled,
    owner,
    isCurrent,
}: SidebarResizeOptions) {
    const lifetime = useMemo(() => ({ owner, enabled, isCurrent }), [owner, enabled, isCurrent]);
    const committed = useRef<typeof lifetime | null>(null);
    const activeSession = useRef<(() => void) | null>(null);
    const stopResize = useCallback(() => activeSession.current?.(), []);

    // Width renders keep the drag; owner/availability changes release it at commit.
    useLayoutEffect(() => {
        committed.current = lifetime;
        return () => {
            if (committed.current !== lifetime) return;
            committed.current = null;
            stopResize();
        };
    }, [lifetime, stopResize]);

    return useCallback(
        (event: ReactMouseEvent<HTMLElement>) => {
            const ownsDrag = () =>
                committed.current === lifetime && enabled && (isCurrent?.() ?? true);
            if (!ownsDrag() || event.button !== 0) return;
            event.preventDefault();
            stopResize();

            const startX = event.clientX;
            const previousCursor = document.body.style.cursor;
            const previousUserSelect = document.body.style.userSelect;
            const move = (moveEvent: MouseEvent) => {
                if (activeSession.current !== stop) return;
                if (!ownsDrag()) {
                    stop();
                    return;
                }
                onWidthChange(clampWidth(width + moveEvent.clientX - startX));
            };
            const stop = () => {
                if (activeSession.current !== stop) return;
                activeSession.current = null;
                window.removeEventListener('mousemove', move);
                window.removeEventListener('mouseup', stop);
                window.removeEventListener('blur', stop);
                document.body.style.cursor = previousCursor;
                document.body.style.userSelect = previousUserSelect;
            };

            activeSession.current = stop;
            document.body.style.cursor = 'col-resize';
            document.body.style.userSelect = 'none';
            window.addEventListener('mousemove', move);
            window.addEventListener('mouseup', stop);
            window.addEventListener('blur', stop);
        },
        [lifetime, enabled, isCurrent, width, onWidthChange, clampWidth, stopResize],
    );
}
