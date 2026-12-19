import { createContext, useContext, useLayoutEffect, useMemo, useState } from '@wordpress/element';
import type { ReactNode } from 'react';
import { bindLibraryAppearanceBoundary } from '../utils/libraryAppearanceBoundary';
import type { LocaleContext } from '../utils/libraryAppearanceBoundary';
import { bindDisplayBoundary } from '../display/displayRuntime';

interface OwnerContext {
    owner: HTMLElement | null;
    localeContext?: LocaleContext | undefined;
}
const AppearanceContext = createContext<OwnerContext>({ owner: null });
export const useAppearanceOwner = () => useContext(AppearanceContext);
export function AppearanceProvider({
    owner,
    localeContext,
    children,
}: OwnerContext & { children: ReactNode }) {
    useLayoutEffect(
        () => (owner ? bindLibraryAppearanceBoundary(owner, owner, localeContext) : undefined),
        [owner, localeContext],
    );
    useLayoutEffect(() => (owner ? bindDisplayBoundary(owner) : undefined), [owner]);
    const value = useMemo(() => ({ owner, localeContext }), [owner, localeContext]);
    return <AppearanceContext.Provider value={value}>{children}</AppearanceContext.Provider>;
}

/** Follow the admitted owner's resolved mode, including host preference changes. */
export function useAppearanceMode(): 'light' | 'dark' {
    const { owner } = useAppearanceOwner();
    const [mode, setMode] = useState<'light' | 'dark'>(() =>
        owner?.getAttribute('data-iarf-mode') === 'dark' ? 'dark' : 'light',
    );
    useLayoutEffect(() => {
        const update = () =>
            setMode(owner?.getAttribute('data-iarf-mode') === 'dark' ? 'dark' : 'light');
        update();
        if (!owner) return;
        const observer = new MutationObserver(update);
        observer.observe(owner, { attributes: true, attributeFilter: ['data-iarf-mode'] });
        return () => observer.disconnect();
    }, [owner]);
    return mode;
}
