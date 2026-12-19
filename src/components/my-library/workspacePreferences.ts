export const LIBRARY_SIDEBAR_DEFAULT_WIDTH = 288;
export const LIBRARY_SIDEBAR_MIN_WIDTH = 240;
export const LIBRARY_SIDEBAR_MAX_WIDTH = 420;

const LIBRARY_SIDEBAR_WIDTH_KEY = 'freeLibraryWorkspaceSidebarWidth';

export const clampLibrarySidebarWidth = (value: number) =>
    Math.min(
        LIBRARY_SIDEBAR_MAX_WIDTH,
        Math.max(
            LIBRARY_SIDEBAR_MIN_WIDTH,
            Number.isFinite(value) ? value : LIBRARY_SIDEBAR_DEFAULT_WIDTH,
        ),
    );

export const readLibrarySidebarWidth = (): number => {
    try {
        if (typeof window === 'undefined') return LIBRARY_SIDEBAR_DEFAULT_WIDTH;
        const storedWidth = window.localStorage?.getItem(LIBRARY_SIDEBAR_WIDTH_KEY);
        if (storedWidth === null || storedWidth === undefined || storedWidth.trim() === '') {
            return LIBRARY_SIDEBAR_DEFAULT_WIDTH;
        }
        return clampLibrarySidebarWidth(Number(storedWidth));
    } catch {
        // Storage can be unavailable in embeds and privacy-restricted browsers.
        return LIBRARY_SIDEBAR_DEFAULT_WIDTH;
    }
};

export const persistLibrarySidebarWidth = (value: number): void => {
    try {
        if (typeof window === 'undefined') return;
        window.localStorage?.setItem(
            LIBRARY_SIDEBAR_WIDTH_KEY,
            String(clampLibrarySidebarWidth(value)),
        );
    } catch {
        // Resizing still works for this visit when persistence is unavailable.
    }
};
