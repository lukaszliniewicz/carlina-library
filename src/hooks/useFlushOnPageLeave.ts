import { useEffect } from '@wordpress/element';

/**
 * Runs `flush` when the page is hidden (a phone switching apps freezes timers and may
 * discard the tab), when it is left, and when the caller unmounts or `flush` changes, so
 * work held back for an Undo still goes out. `flush` must be safe to call more than once.
 */
export function useFlushOnPageLeave(flush: () => void): void {
    useEffect(() => {
        const onVisibility = () => {
            if (document.visibilityState === 'hidden') flush();
        };
        window.addEventListener('pagehide', flush);
        document.addEventListener('visibilitychange', onVisibility);
        return () => {
            window.removeEventListener('pagehide', flush);
            document.removeEventListener('visibilitychange', onVisibility);
            flush();
        };
    }, [flush]);
}
