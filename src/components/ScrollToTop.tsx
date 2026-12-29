import { useEffect, useRef } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { useLocation, useNavigationType } from 'react-router-dom';
import { productName } from '../utils/productName';

type Scope = Document | ShadowRoot;

interface TitleSuffix {
    separator: string;
    suffix: string;
}

const TITLE_SEPARATORS = [' – ', ' — ', ' | '];
const ENTITY_ROUTE = /^\/(?:item|author|collection|folders|reader|listen)(?:\/|$)/;
const READER_ROUTE = /^\/reader(?:\/|$)/;
const ROUTE_WATCH_TIMEOUT_MS = 3000;

const readScope = (node: HTMLElement | null): Scope | null => {
    if (!node) return null;
    const root = node.getRootNode();
    if (typeof ShadowRoot !== 'undefined' && root instanceof ShadowRoot) return root;
    if (typeof Document !== 'undefined' && root instanceof Document) return root;
    return node.ownerDocument;
};

const readTitleSuffix = (title: string): TitleSuffix | null => {
    for (const separator of TITLE_SEPARATORS) {
        const index = title.lastIndexOf(separator);
        if (index <= 0) continue;
        const suffix = title.slice(index + separator.length).trim();
        if (suffix) return { separator, suffix };
    }
    return null;
};

const normalizeText = (value: string | null | undefined): string =>
    (value || '').replace(/\s+/g, ' ').trim();

const headingIn = (scope: Scope, selector: string): { node: HTMLElement; text: string } | null => {
    const node = scope.querySelector<HTMLElement>(selector);
    if (!node || node.hidden) return null;
    const text = normalizeText(node.textContent);
    return text ? { node, text } : null;
};

const activeElementIn = (scope: Scope): Element | null => {
    let active: Element | null = scope.activeElement;
    if (!active && scope instanceof Document) active = scope.body;
    while (active?.shadowRoot?.activeElement) active = active.shadowRoot.activeElement;
    return active;
};

const routeLabel = (pathname: string): string => {
    const path = pathname.replace(/\/+$/, '') || '/';
    if (path === '/')
        return window.freeLibrarySettings?.presentation?.catalogue_name?.trim() || productName();
    const segment = path.replace(/^\/+/, '').split('/')[0];
    switch (segment) {
        case 'recommendations':
            return __('Recommendations', 'free-library');
        case 'authors':
            return __('Authors', 'free-library');
        case 'collections':
            return __('Collections', 'free-library');
        case 'folders':
            return __('Folders', 'free-library');
        case 'item':
            return __('Item', 'free-library');
        case 'author':
            return __('Author', 'free-library');
        case 'collection':
            return __('Collection', 'free-library');
        case 'reader':
            return _x('Reader', 'page on which a work is read', 'free-library');
        case 'listen':
            return __('Recording', 'free-library');
        case 'my-library':
            return __('My Library', 'free-library');
        case 'manage':
            return __('Library Management', 'free-library');
        case 'add-item':
            return __('Add New Item', 'free-library');
        case 'edit-item':
            return __('Edit Item', 'free-library');
        default:
            return __('Page not found', 'free-library');
    }
};

const setDocumentTitle = (label: string, suffix: TitleSuffix | null) => {
    const next = suffix ? `${label}${suffix.separator}${suffix.suffix}` : label;
    if (document.title !== next) document.title = next;
};

const focusElement = (node: HTMLElement) => {
    if (!node.hasAttribute('tabindex')) node.setAttribute('tabindex', '-1');
    node.focus({ preventScroll: true });
};

const focusStillAtNavigation = (
    active: Element | null,
    trigger: Element | null,
    appRoot: HTMLElement | null,
): boolean => {
    if (!active) return true;
    if (active === active.ownerDocument?.body || active === active.ownerDocument?.documentElement)
        return true;
    if (appRoot && !appRoot.contains(active)) return true;
    return trigger !== null && active === trigger;
};

const ScrollToTop = () => {
    const { pathname, search } = useLocation();
    const navigationType = useNavigationType();
    // Read, not watched: a new filter on the same page is no new page, whatever kind of navigation it is.
    const latestType = useRef(navigationType);
    latestType.current = navigationType;
    const params = new URLSearchParams(search);
    const page = params.get('fl_page');
    const language = params.get('lang');
    // Each folder is a page of its own, though only its query differs.
    const folder = /^\/folders\/?$/.test(pathname)
        ? `${params.get('source') ?? ''}/${params.get('folder') ?? ''}`
        : null;
    const anchorRef = useRef<HTMLSpanElement>(null);
    const mounted = useRef(false);
    const capturedTitle = useRef(false);
    const titleSuffix = useRef<TitleSuffix | null>(null);
    const shown = useRef({ pathname, language });

    if (!capturedTitle.current && typeof document !== 'undefined') {
        capturedTitle.current = true;
        titleSuffix.current = readTitleSuffix(document.title);
    }

    useEffect(() => {
        const scope = readScope(anchorRef.current);
        if (!scope) return;
        // Instant scroll to top on route change
        if (latestType.current !== 'POP') window.scrollTo(0, 0);
        if (!mounted.current) {
            mounted.current = true;
            return;
        }

        const path = pathname.replace(/\/+$/, '') || '/';
        const entityRoute = ENTITY_ROUTE.test(path);
        const readerRoute = READER_ROUTE.test(path);
        const fallback = routeLabel(pathname);
        const applyTitle = (label: string) => setDocumentTitle(label, titleSuffix.current);
        applyTitle(fallback);

        const initialActive = activeElementIn(scope);
        const trigger =
            initialActive && initialActive.closest('a[href], button') ? initialActive : null;
        const appRoot = anchorRef.current?.parentElement ?? null;
        let titleReady = !entityRoute;
        // The reader owns its own focus management; only its title is updated here.
        let focusSettled = readerRoute;
        let stopped = false;
        let observer: MutationObserver | null = null;
        let timeoutId: number | null = null;
        let focusListenerAttached = false;

        const onFocusIn = (event: FocusEvent) => {
            if (stopped || focusSettled) return;
            const target = event.target;
            if (!(target instanceof Element)) return;
            if (target === trigger) return;
            if (appRoot?.contains(target)) focusSettled = true;
        };

        const stopWatching = () => {
            stopped = true;
            observer?.disconnect();
            observer = null;
            if (timeoutId !== null) {
                window.clearTimeout(timeoutId);
                timeoutId = null;
            }
            if (focusListenerAttached && appRoot) {
                appRoot.removeEventListener('focusin', onFocusIn, true);
                focusListenerAttached = false;
            }
        };

        const refresh = (): boolean => {
            if (stopped) return true;
            if (!focusSettled && !focusStillAtNavigation(activeElementIn(scope), trigger, appRoot))
                focusSettled = true;
            if (entityRoute && !titleReady) {
                const heading = headingIn(scope, 'h1');
                if (heading) {
                    applyTitle(heading.text);
                    titleReady = true;
                }
            }
            if (!focusSettled) {
                const heading = headingIn(scope, 'h1');
                const main = heading
                    ? null
                    : scope.querySelector<HTMLElement>('main, [role="main"]');
                const subheading = heading || main ? null : headingIn(scope, 'h2');
                const target = heading?.node ?? main ?? subheading?.node ?? null;
                if (target) {
                    focusElement(target);
                    focusSettled = true;
                }
            }
            return focusSettled && (titleReady || !entityRoute);
        };

        if (!refresh()) {
            if (appRoot) {
                appRoot.addEventListener('focusin', onFocusIn, true);
                focusListenerAttached = true;
            }
            observer = new MutationObserver(() => {
                if (refresh()) stopWatching();
            });
            observer.observe(scope, {
                childList: true,
                subtree: true,
                characterData: true,
            });
            timeoutId = window.setTimeout(() => {
                timeoutId = null;
                focusSettled = true;
                stopWatching();
            }, ROUTE_WATCH_TIMEOUT_MS);
        }

        return stopWatching;
    }, [pathname, page, folder]);

    // The same item in another language is no new page, but its title changes when the translation arrives.
    useEffect(() => {
        const before = shown.current;
        shown.current = { pathname, language };
        const scope = readScope(anchorRef.current);
        if (
            !scope ||
            before.language === language ||
            before.pathname !== pathname ||
            !ENTITY_ROUTE.test(pathname)
        )
            return undefined;
        const earlier = headingIn(scope, 'h1')?.text;
        const observer = new MutationObserver(() => {
            const text = headingIn(scope, 'h1')?.text;
            if (!text || text === earlier) return;
            setDocumentTitle(text, titleSuffix.current);
            observer.disconnect();
        });
        observer.observe(scope, { childList: true, subtree: true, characterData: true });
        const timer = window.setTimeout(() => observer.disconnect(), ROUTE_WATCH_TIMEOUT_MS);
        return () => {
            observer.disconnect();
            window.clearTimeout(timer);
        };
    }, [pathname, language]);

    return <span ref={anchorRef} hidden aria-hidden="true" />;
};

export default ScrollToTop;
