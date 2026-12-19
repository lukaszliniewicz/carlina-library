import { useCallback, useEffect, useRef } from '@wordpress/element';

const STORAGE_KEY = 'freeLibraryMyLibraryScroll';

const readSaved = (): { address: string; top: number } | null => {
    try {
        const saved: unknown = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) || 'null');
        window.sessionStorage.removeItem(STORAGE_KEY);
        if (typeof saved !== 'object' || saved === null) return null;
        const { address, top } = saved as Record<string, unknown>;
        return typeof address === 'string' && typeof top === 'number' && Number.isFinite(top)
            ? { address, top }
            : null;
    } catch {
        return null;
    }
};

/**
 * Keep the list where the member left it for a trip to a book and back. Following a
 * link inside the workspace records the list's scroll position; the next time this
 * same list address is shown, and only then, it opens there. Session storage also
 * covers a reader that opens as a separate page.
 */
export function useListScrollMemory(address: string, ready: boolean) {
    const list = useRef<HTMLElement | null>(null);
    const restored = useRef(false);

    useEffect(() => {
        if (!ready || restored.current) return;
        restored.current = true;
        const saved = readSaved();
        if (saved && saved.address === address && list.current) list.current.scrollTop = saved.top;
    }, [address, ready]);

    const remember = useCallback(
        (event: { target: EventTarget | null }) => {
            if (!(event.target instanceof Element) || !event.target.closest('a[href]')) return;
            if (!list.current) return;
            try {
                window.sessionStorage.setItem(
                    STORAGE_KEY,
                    JSON.stringify({ address, top: list.current.scrollTop }),
                );
            } catch {
                // Without storage the list simply opens at the top.
            }
        },
        [address],
    );

    return { list, remember };
}
