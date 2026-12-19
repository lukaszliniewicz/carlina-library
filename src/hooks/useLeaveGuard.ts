import { useEffect, useRef } from '@wordpress/element';
import type { MutableRefObject } from 'react';
import { useHref, useLocation } from 'react-router-dom';

interface HistoryPoint {
    href: string;
    index: number | null;
    state: unknown;
}

const historyPoint = (): HistoryPoint => {
    const state = window.history.state as { idx?: unknown } | null;
    return {
        href: window.location.href,
        index: typeof state?.idx === 'number' ? state.idx : null,
        state,
    };
};

const sameEntry = (left: HistoryPoint, right: HistoryPoint): boolean =>
    left.index !== null && right.index !== null
        ? left.index === right.index
        : left.href === right.href;

const appBasePath = (href: string): string => {
    try {
        return new URL(href, window.location.origin).pathname.replace(/\/+$/, '') || '/';
    } catch {
        return '/';
    }
};

export interface LeaveGuardOptions {
    /**
     * Set before a history move the caller has already confirmed: the next
     * intercepted move is allowed without asking again, then the flag clears.
     */
    bypass?: MutableRefObject<boolean>;
}

/**
 * Ask before in-app links or browser history leave the current screen while
 * `active`, and ask the browser before the page unloads. Full-page links
 * outside the router basename stay with the page's own beforeunload prompt.
 */
export function useLeaveGuard(
    confirmLeave: () => Promise<boolean>,
    active: boolean,
    options: LeaveGuardOptions = {},
): void {
    const bypass = options.bypass;
    const location = useLocation();
    const basename = appBasePath(useHref('/'));
    const pinned = useRef<HistoryPoint | null>(null);
    const expectedRestores = useRef(0);
    const expectedReplay = useRef<HistoryPoint | null>(null);
    const syntheticPopState = useRef(false);
    const confirmOpen = useRef(false);
    const bypassClick = useRef(false);

    // Closing or reloading the page with unsaved work gets the browser's own prompt.
    useEffect(() => {
        if (!active) return undefined;
        const beforeUnload = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = '';
        };
        window.addEventListener('beforeunload', beforeUnload);
        return () => window.removeEventListener('beforeunload', beforeUnload);
    }, [active]);

    useEffect(() => {
        pinned.current = active ? historyPoint() : null;
        expectedRestores.current = 0;
        expectedReplay.current = null;
    }, [active, location.key, location.pathname, location.search, location.hash]);

    useEffect(() => {
        if (!active) return undefined;
        const restoreToPinned = () => {
            const target = pinned.current;
            if (!target) return;
            const current = historyPoint();
            if (sameEntry(current, target)) return;
            if (target.index !== null && current.index !== null) {
                const delta = target.index - current.index;
                if (delta !== 0) {
                    expectedRestores.current += 1;
                    window.history.go(delta);
                    return;
                }
            }
            window.history.pushState(target.state, '', target.href);
        };
        const handleClick = (event: MouseEvent) => {
            if (bypassClick.current || event.defaultPrevented || event.button !== 0) return;
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const anchor = event
                .composedPath()
                .find((node): node is HTMLAnchorElement => node instanceof HTMLAnchorElement);
            if (!anchor || anchor.hasAttribute('download')) return;
            const target = anchor.getAttribute('target');
            if (target && target !== '_self') return;
            const href = anchor.getAttribute('href');
            if (!href || href.startsWith('#') || /^\s*javascript:/i.test(href)) return;
            let destination: URL;
            try {
                destination = new URL(anchor.href, document.baseURI);
            } catch {
                return;
            }
            if (destination.origin !== window.location.origin) return;
            const insideApp =
                basename === '/'
                    ? destination.pathname.startsWith('/')
                    : destination.pathname === basename ||
                      destination.pathname.startsWith(`${basename}/`);
            if (!insideApp) return;
            if (destination.href === window.location.href) return;
            event.preventDefault();
            event.stopPropagation();
            void (async () => {
                if (confirmOpen.current) return;
                confirmOpen.current = true;
                let allowed = false;
                try {
                    allowed = await confirmLeave();
                } finally {
                    confirmOpen.current = false;
                }
                if (!allowed) return;
                bypassClick.current = true;
                try {
                    anchor.click();
                } finally {
                    bypassClick.current = false;
                }
            })();
        };
        const handlePopState = (event: PopStateEvent) => {
            if (bypass?.current) {
                bypass.current = false;
                return;
            }
            if (syntheticPopState.current) return;
            const current = historyPoint();
            if (expectedReplay.current) {
                const replay = expectedReplay.current;
                expectedReplay.current = null;
                if (sameEntry(current, replay)) return;
            }
            const guarded = pinned.current;
            if (expectedRestores.current > 0 && guarded && sameEntry(current, guarded)) {
                expectedRestores.current -= 1;
                return;
            }
            if (!guarded || sameEntry(current, guarded)) return;
            event.stopImmediatePropagation();
            if (confirmOpen.current) {
                restoreToPinned();
                return;
            }
            confirmOpen.current = true;
            const target = current;
            void (async () => {
                let allowed = false;
                try {
                    allowed = await confirmLeave();
                } finally {
                    confirmOpen.current = false;
                }
                if (!allowed) {
                    restoreToPinned();
                    return;
                }
                const latest = historyPoint();
                if (!sameEntry(latest, target)) {
                    if (target.index !== null && latest.index !== null) {
                        const delta = target.index - latest.index;
                        if (delta !== 0) {
                            expectedReplay.current = target;
                            window.history.go(delta);
                            return;
                        }
                    }
                    window.history.pushState(target.state, '', target.href);
                }
                syntheticPopState.current = true;
                try {
                    window.dispatchEvent(
                        new PopStateEvent('popstate', { state: window.history.state }),
                    );
                } finally {
                    syntheticPopState.current = false;
                }
            })();
        };
        document.addEventListener('click', handleClick, true);
        window.addEventListener('popstate', handlePopState, true);
        return () => {
            document.removeEventListener('click', handleClick, true);
            window.removeEventListener('popstate', handlePopState, true);
        };
    }, [active, basename, bypass, confirmLeave]);
}
