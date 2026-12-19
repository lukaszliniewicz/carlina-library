import { createContext, useContext, useLayoutEffect } from '@wordpress/element';

// Only the first render uses this handoff; subsequent navigation is client-owned.
export const InitialViewReadyContext = createContext<() => void>(() => {});

export const useInitialViewReady = (ready = true) => {
    const reveal = useContext(InitialViewReadyContext);
    useLayoutEffect(() => {
        if (ready) reveal();
    }, [ready, reveal]);
};
