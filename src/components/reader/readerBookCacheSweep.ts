// Part of the entry script: it only schedules the sweep, which loads on its
// own once the page has settled, so the entry stays within its budget.

import { clearBookCaches } from './readerBookCacheNames';

/** Remove books kept for another person, or for nobody signed in, once per Library load. */
export const scheduleBookCacheSweep = (userId: unknown) => {
    const sweep = () =>
        void import('./readerBookCacheScope')
            .then(async ({ readBookCachePrincipal, reconcileBookCacheOwner, sweepBookCaches }) => {
                // The idle callback can run long after this tab loaded, so read
                // who is signed in now; the boot value is only for a page
                // without settings. A stale tab must not claim the browser for
                // the person it saw at load.
                const current =
                    typeof window === 'undefined'
                        ? userId
                        : (window.freeLibrarySettings?.user_id ?? userId);
                const principal = readBookCachePrincipal(current);
                await reconcileBookCacheOwner(principal);
                await sweepBookCaches(principal);
            })
            .catch(() => undefined);
    try {
        if (typeof window.requestIdleCallback === 'function')
            window.requestIdleCallback(sweep, { timeout: 10000 });
        else window.setTimeout(sweep, 3000);
    } catch {
        // The sweep is housekeeping; the Library loads without it.
    }
};

/** Whether a link signs the person out: WordPress's logout action, or a logout path. */
const isSignOutLink = (anchor: HTMLAnchorElement): boolean => {
    try {
        const url = new URL(anchor.href, anchor.ownerDocument.baseURI);
        return (
            url.origin === window.location.origin &&
            (url.searchParams.get('action') === 'logout' || /\/logout\/?$/.test(url.pathname))
        );
    } catch {
        return false;
    }
};

/**
 * Clear kept books as soon as a sign-out link on this page is used. The
 * indexes go synchronously before the browser navigates and the caches
 * follow; a load that finds no index removes them too. Signing out somewhere
 * else is reconciled at the next Library load by the recorded owner.
 *
 * @return A function that removes the listener.
 */
export const installBookCacheSignOutCleanup = (doc: Document = document): (() => void) => {
    const onClick = (event: Event) => {
        const mouse = event as MouseEvent;
        if (mouse.defaultPrevented || mouse.button !== 0) return;
        const anchor = mouse
            .composedPath()
            .find((node): node is HTMLAnchorElement => node instanceof HTMLAnchorElement);
        if (!anchor || !isSignOutLink(anchor)) return;
        // The first index removals run before the returned promise is awaited.
        void clearBookCaches();
    };
    doc.addEventListener('click', onClick, true);
    return () => doc.removeEventListener('click', onClick, true);
};
