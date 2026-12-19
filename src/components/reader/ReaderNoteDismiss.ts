import { createContext, useCallback, useMemo, useRef } from '@wordpress/element';

/** A mounted note editor's way of guarding dismissal of its enclosing surface. */
export interface ReaderNoteDismissHandler {
    /**
     * Ask the editor to handle dismissal. Returns true when it has taken the
     * request (an inline discard prompt is shown or the editor is busy);
     * false when it is clean and the surface should close at once.
     */
    requestDismiss: (proceed: () => void) => boolean;
}

export type ReaderNoteDismissRegister = (handler: ReaderNoteDismissHandler) => () => void;

/** Provided by surfaces that can be dismissed around an embedded note editor. */
export const ReaderNoteDismissContext = createContext<ReaderNoteDismissRegister | null>(null);

/** Collects the editors inside a surface and routes surface dismissal through them. */
export function useReaderNoteDismissGuard() {
    const handlers = useRef(new Set<ReaderNoteDismissHandler>());
    const register = useCallback<ReaderNoteDismissRegister>((handler) => {
        handlers.current.add(handler);
        return () => {
            handlers.current.delete(handler);
        };
    }, []);
    const dismiss = useCallback((proceed: () => void): boolean => {
        for (const handler of Array.from(handlers.current)) {
            if (handler.requestDismiss(proceed)) return true;
        }
        proceed();
        return false;
    }, []);
    return useMemo(() => ({ register, dismiss }), [register, dismiss]);
}
