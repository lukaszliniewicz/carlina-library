import { useEffect, useMemo, useState, useSyncExternalStore } from 'react';
import type { Dispatch, SetStateAction } from 'react';
import { getDisplayStore } from './displayRuntime';
import { resolveDisplayPolicy } from './displayPolicy';

export function useLibraryDisplay() {
    const store = getDisplayStore();
    return useSyncExternalStore(store.subscribe, store.getSnapshot, store.getSnapshot);
}

export function useDisplayPolicy() {
    const { preference } = useLibraryDisplay();
    const [reducedMotion, setReducedMotion] = useState(
        () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false,
    );
    useEffect(() => {
        const media = window.matchMedia?.('(prefers-reduced-motion: reduce)');
        if (!media) return undefined;
        const update = () => setReducedMotion(media.matches);
        update();
        media.addEventListener?.('change', update);
        return () => media.removeEventListener?.('change', update);
    }, []);
    return useMemo(
        () => resolveDisplayPolicy(preference, reducedMotion),
        [preference, reducedMotion],
    );
}

/** E-ink layout choices are visit-local; normal persisted preferences are untouched. */
export function useDisplayVariant<T>(
    standard: T,
    setStandard: Dispatch<SetStateAction<T>>,
    initialEink: T,
): [T, Dispatch<SetStateAction<T>>] {
    const { preference } = useLibraryDisplay();
    const [eink, setEink] = useState(initialEink);
    return preference === 'eink' ? [eink, setEink] : [standard, setStandard];
}
