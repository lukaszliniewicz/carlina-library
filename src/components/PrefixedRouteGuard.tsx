import { useEffect } from '@wordpress/element';
import { useLocation, useNavigate, useNavigationType } from 'react-router-dom';
import { documentNavigation } from '../utils/documentNavigation';
import { bareRouterBase, prefixedPageHref } from '../utils/prefixedRoute';

/** The current address with its query in URLSearchParams form, for comparison. */
const currentAddress = () => {
    const query = new URLSearchParams(window.location.search).toString();
    const hash = window.location.hash === '#' ? '' : window.location.hash;
    return `${window.location.pathname}${query ? `?${query}` : ''}${hash}`;
};

/**
 * Keep a language-prefixed page in its own document.
 *
 * A routed move to another path opens that path's document: under this
 * page's prefix when the prefix serves one (the listing, an item, a reader,
 * My Library; see prefixedPageHref), anything else bare. A move that keeps
 * the path stays in memory, and its query and hash are written to the
 * address bar under the prefix, as their own history entry when the move
 * added one; Back and Forward between those entries move the memory router
 * with them. So a search, a filter, a page or a reading place can be shared
 * and reloaded.
 */
const PrefixedRouteGuard = ({
    initialPath,
    language = '',
}: {
    initialPath: string;
    language?: string;
}) => {
    const location = useLocation();
    const navigationType = useNavigationType();
    const navigate = useNavigate();

    useEffect(() => {
        if (!language) return undefined;
        const follow = () =>
            navigate(`${initialPath}${window.location.search}${window.location.hash}`, {
                replace: true,
            });
        window.addEventListener('popstate', follow);
        return () => window.removeEventListener('popstate', follow);
    }, [initialPath, language, navigate]);

    useEffect(() => {
        const basename = bareRouterBase();
        const path = location.pathname.startsWith('/')
            ? location.pathname
            : `/${location.pathname}`;
        const prefixed = prefixedPageHref(language, path, location.search, location.hash);
        // The same page with or without its trailing slash stays in this document.
        const samePath =
            location.pathname === initialPath ||
            location.pathname.replace(/\/+$/, '') === initialPath.replace(/\/+$/, '');
        if (samePath) {
            if (!prefixed || prefixed === currentAddress()) return;
            if (navigationType === 'PUSH') window.history.pushState(null, '', prefixed);
            else window.history.replaceState(null, '', prefixed);
            return;
        }
        const target =
            prefixed ||
            `${basename === '/' ? path : `${basename}${path}`}${location.search}${location.hash}`;
        documentNavigation.assign(new URL(target, window.location.origin).toString());
    }, [initialPath, language, navigationType, location.pathname, location.search, location.hash]);
    return null;
};

export default PrefixedRouteGuard;
