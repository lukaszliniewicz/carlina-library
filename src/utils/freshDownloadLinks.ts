/**
 * Download links whose media capability has run out get a fresh address when clicked.
 *
 * A Library download link carries a capability that expires a few minutes after the page was
 * read. A link opened in the browser sends no REST nonce, so for a members-only file the
 * download route then refuses a signed-in member who clicks late. The application still holds
 * a nonce, so on such a click it asks `downloads/{type}/{id}/link` for a new address and opens
 * that instead. Visitors are left alone: public files download without a capability.
 */

/** Seconds of capability left below which a click asks for a fresh address. */
const STALE_MARGIN_SECONDS = 20;

const DOWNLOAD_PATH = /\/free-library\/v1\/downloads\/(item|translation|version)\/([1-9]\d*)\/?$/;

export interface LibraryDownload {
    type: 'item' | 'translation' | 'version';
    id: number;
}

/** The download a Library URL names, or null when it names none. */
export const readLibraryDownload = (href: string, origin: string): LibraryDownload | null => {
    let url: URL;
    try {
        url = new URL(href, origin);
    } catch {
        return null;
    }
    if (url.origin !== origin) return null;
    // Pretty permalinks put the route in the path; plain ones in `rest_route`.
    const route = url.searchParams.get('rest_route') ?? url.pathname;
    const match = DOWNLOAD_PATH.exec(route);
    if (!match) return null;
    return { type: match[1] as LibraryDownload['type'], id: Number(match[2]) };
};

/** When the link's media capability expires, in seconds since the epoch, or null without one. */
export const capabilityExpiry = (href: string, origin: string): number | null => {
    let token: string | null;
    try {
        token = new URL(href, origin).searchParams.get('media_cap');
    } catch {
        return null;
    }
    const payload = token?.split('.')[0];
    if (!payload) return null;
    try {
        const json = atob(payload.replace(/-/g, '+').replace(/_/g, '/'));
        const exp = (JSON.parse(json) as { exp?: unknown }).exp;
        return typeof exp === 'number' && Number.isFinite(exp) ? exp : null;
    } catch {
        return null;
    }
};

/** Whether a click on this link should ask for a fresh address first. */
export const needsFreshDownload = (
    href: string,
    origin: string,
    nowSeconds: number,
): LibraryDownload | null => {
    const download = readLibraryDownload(href, origin);
    if (!download) return null;
    const exp = capabilityExpiry(href, origin);
    return exp !== null && exp - nowSeconds < STALE_MARGIN_SECONDS ? download : null;
};

export interface FreshDownloadOptions {
    /**
     * Reads `downloads/{type}/{id}/link` with the application's nonce. The
     * page's share token is passed along because the issued link is bound to it.
     */
    requestLink: (download: LibraryDownload, shareToken: string) => Promise<unknown>;
    /** The share token the current page was opened with, if any. */
    shareToken?: () => string;
    now?: () => number;
    openWindow?: (url: string) => Window | null;
    assign?: (url: string) => void;
}

/**
 * Watch clicks inside the application and refresh expired download links on the way out.
 *
 * Only a plain primary click is handled; a modified or middle click keeps the browser's own
 * behaviour. A link meant for a new tab opens the tab during the click, so no pop-up blocker
 * stops it, and is pointed at the fresh address when it arrives; where no tab can be opened,
 * the address opens in this one. If no fresh address comes, the original link is opened.
 *
 * Staleness is judged by the reader's clock, so a clock running minutes slow can still send an
 * expired link; the download route then refuses it as it did before.
 *
 * @return A function that removes the listener.
 */
export const installFreshDownloadLinks = (
    root: Document | ShadowRoot,
    options: FreshDownloadOptions,
): (() => void) => {
    const now = options.now ?? (() => Date.now() / 1000);
    const shareToken = options.shareToken ?? (() => '');
    const openWindow = options.openWindow ?? ((url: string) => window.open(url, '_blank'));
    const assign = options.assign ?? ((url: string) => window.location.assign(url));
    const origin = window.location.origin;

    const onClick = (event: Event) => {
        const mouse = event as MouseEvent;
        if (
            mouse.defaultPrevented ||
            mouse.button !== 0 ||
            mouse.metaKey ||
            mouse.ctrlKey ||
            mouse.shiftKey ||
            mouse.altKey
        ) {
            return;
        }
        const anchor = mouse
            .composedPath()
            .find(
                (node): node is HTMLAnchorElement =>
                    node instanceof HTMLAnchorElement && node.hasAttribute('href'),
            );
        if (!anchor || anchor.hasAttribute('download')) return;
        const href = anchor.href;
        const download = needsFreshDownload(href, origin, now());
        if (!download) return;

        event.preventDefault();
        const newTab = anchor.target === '_blank';
        const tab = newTab ? openWindow('about:blank') : null;
        if (tab) tab.opener = null;
        // Without a tab (a blocked pop-up), opening one later would be blocked too: use this tab.
        const go = (url: string) => {
            if (tab) tab.location.href = url;
            else assign(url);
        };
        options
            .requestLink(download, shareToken())
            .then((body) => {
                const fresh =
                    typeof (body as { url?: unknown })?.url === 'string'
                        ? (body as { url: string }).url
                        : '';
                const same = fresh ? readLibraryDownload(fresh, origin) : null;
                go(same && same.type === download.type && same.id === download.id ? fresh : href);
            })
            .catch(() => go(href));
    };

    root.addEventListener('click', onClick, true);
    return () => root.removeEventListener('click', onClick, true);
};
