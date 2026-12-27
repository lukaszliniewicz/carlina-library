import { useEffect } from '@wordpress/element';

const retainedTokens = new Map<string, string>();

const currentPath = () => (typeof window === 'undefined' ? '' : window.location.pathname);

/** The page that links open keeps its token in the address, so that it can be reloaded and bookmarked. */
export const onSharedPage = (): boolean =>
    typeof window !== 'undefined' && window.freeLibrarySettings?.shared === true;

let sharedToken = '';

/** `#fl_…` as the link has it, or `#share_token=fl_…` as the pages below it do. */
const readSharedToken = (): string => {
    const hash = window.location.hash.slice(1);
    const token = hash.startsWith('fl_') ? hash : new URLSearchParams(hash).get('share_token');
    if (token) sharedToken = token;
    return sharedToken;
};

/** Put the token back where a page has set an address without it. */
export const keepSharedToken = () => {
    if (!onSharedPage() || !sharedToken || window.location.hash) return;
    window.history.replaceState(
        window.history.state,
        '',
        `${window.location.pathname}${window.location.search}#share_token=${sharedToken}`,
    );
};

const readTokenFromLocation = () => {
    if (typeof window === 'undefined') return '';
    if (onSharedPage()) return readSharedToken();

    const queryToken = new URLSearchParams(window.location.search).get('share_token') || '';
    const hash = window.location.hash.startsWith('#') ? window.location.hash.slice(1) : '';
    const hashToken = hash.includes('=') ? new URLSearchParams(hash).get('share_token') || '' : '';
    const token = hashToken || queryToken;

    if (token) retainedTokens.set(currentPath(), token);
    return token || retainedTokens.get(currentPath()) || '';
};

const scrubTokenFromLocation = () => {
    if (typeof window === 'undefined' || onSharedPage()) return;

    const url = new URL(window.location.href);
    let changed = url.searchParams.has('share_token');
    url.searchParams.delete('share_token');
    const rawHash = url.hash.startsWith('#') ? url.hash.slice(1) : '';

    if (rawHash.includes('=')) {
        const hashParams = new URLSearchParams(rawHash);
        if (hashParams.has('share_token')) {
            hashParams.delete('share_token');
            url.hash = hashParams.toString() ? `#${hashParams.toString()}` : '';
            changed = true;
        }
    }

    if (changed) {
        window.history.replaceState(
            window.history.state,
            '',
            `${url.pathname}${url.search}${url.hash}`,
        );
        // React Router (BrowserRouter) keeps its own location in memory and
        // only re-reads the address on popstate, so a later setSearchParams
        // would otherwise copy the token back. Tell it the address changed.
        window.dispatchEvent(new PopStateEvent('popstate', { state: window.history.state }));
    }
};

/**
 * The share token the current page was opened with, read without touching the
 * address: a token already scrubbed from the URL stays in memory for this route.
 */
export const currentShareToken = (): string =>
    typeof window === 'undefined' || onPrefixedPage() ? '' : readTokenFromLocation();

export const withShareTokenFragment = (url: string, shareToken: string) => {
    if (!shareToken) return url;
    const withoutHash = url.split('#', 1)[0];
    return `${withoutHash}#share_token=${encodeURIComponent(shareToken)}`;
};

export const shareTokenHeaders = (
    shareToken: string,
    collection = false,
): Record<string, string> =>
    shareToken
        ? {
              [collection ? 'X-Free-Library-Collection-Share-Token' : 'X-Free-Library-Share-Token']:
                  shareToken,
          }
        : {};

/** A language-prefixed page is public-only and never uses a share credential. */
const onPrefixedPage = () =>
    typeof window !== 'undefined' &&
    typeof window.freeLibrarySettings?.content_language === 'string' &&
    window.freeLibrarySettings.content_language !== '';

/**
 * Reads legacy query-string and fragment share tokens, then removes them from
 * the visible URL. Tokens remain in memory for components mounted later on the
 * same route, but are never persisted to local/session storage. Prefixed
 * pages ignore tokens; they are still scrubbed from the address.
 */
const useShareToken = () => {
    const shareToken = onPrefixedPage() ? '' : readTokenFromLocation();

    useEffect(() => {
        scrubTokenFromLocation();
    }, [shareToken]);

    return shareToken;
};

export default useShareToken;
