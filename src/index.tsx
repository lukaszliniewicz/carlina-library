import { AppearanceProvider } from './contexts/AppearanceContext';
import './index.css';
import { createRoot, lazy, Suspense, Component, useMemo } from '@wordpress/element';
import type { ErrorInfo } from 'react';
import { InitialViewReadyContext, useInitialViewReady } from './hooks/useInitialViewReady';
import ScrollToTop from './components/ScrollToTop';
import apiFetch from '@wordpress/api-fetch';
import {
    BrowserRouter,
    Link,
    MemoryRouter,
    Navigate,
    Routes,
    Route,
    useLocation,
} from 'react-router-dom';
import CatalogueLayout from './components/layout/CatalogueLayout';
import AppearanceSurface from './components/appearance/AppearanceSurface';
import { __, sprintf } from '@wordpress/i18n';
import { primaryButtonClass, secondaryButtonClass } from './components/ui/buttonStyles';
import { ListenView, ReaderView } from './components/readingViews';

// Lazy Load Components
const LibraryLayout = lazy(() => import('./components/layout/LibraryLayout'));
const Browse = lazy(() => import('./components/Browse'));
const PublicCollectionsList = lazy(() => import('./components/PublicCollectionsList'));
const FoldersPage = lazy(() => import('./components/FoldersPage'));
const ItemView = lazy(() => import('./components/ItemView'));
const ItemForm = lazy(() => import('./components/ItemForm'));
const AuthorProfile = lazy(() => import('./components/AuthorProfile'));
const AuthorsList = lazy(() => import('./components/AuthorsList'));
const CollectionView = lazy(() => import('./components/CollectionView'));
const Manage = lazy(() => import('./components/Manage'));
const MyLibrary = lazy(() => import('./components/MyLibrary'));
const SharedPage = lazy(() => import('./components/sharing/SharedPage'));
const InvitedPage = lazy(() => import('./components/invitations/InvitedPage'));
const EmbedItem = lazy(() => import('./components/EmbedItem'));
const EmbedCollection = lazy(() => import('./components/EmbedCollection'));

import { SettingsProvider } from './contexts/SettingsContext';
import { libraryCanvasSource } from './utils/libraryCanvas';
import { NotificationsProvider } from './contexts/NotificationsContext';
import PrefixedRouteGuard from './components/PrefixedRouteGuard';
import { normalizeBasename, prefixedInitialEntry, relativeToBasename } from './utils/prefixedRoute';
import { productName } from './utils/productName';
import { managementEntry } from './utils/managementEntry';
import { recommendationsAreUsed } from './utils/recommendationsUse';
import Icon from './components/Icon';
import { LoadingStatus } from './components/ui/LoadingStatus';
import { ReaderLoading } from './components/reader/ReaderLoading';
import { releaseReaderShell } from './components/reader/readerShell';
import {
    installBookCacheSignOutCleanup,
    scheduleBookCacheSweep,
} from './components/reader/readerBookCacheSweep';
import { currentShareToken, shareTokenHeaders } from './hooks/useShareToken';

// --- Global API Configuration ---
const settings = window.freeLibrarySettings;
if (settings) {
    // Books kept for another person, or for nobody signed in, go on every load. The page of a link
    // takes everybody for a visitor, so it does not know whose the kept books are.
    if (!settings.shared && !settings.invited) scheduleBookCacheSweep(settings.user_id);
    // A sign-out link on this page clears the kept books before it navigates.
    installBookCacheSignOutCleanup();
    // A visitor's page has none: with an empty one WordPress would refuse every request.
    if (settings.rest_nonce) apiFetch.use(apiFetch.createNonceMiddleware(settings.rest_nonce));
    else
        apiFetch.use((options, next) => {
            const headers = { ...options.headers };
            if (!headers['X-WP-Nonce']) delete headers['X-WP-Nonce'];
            return next({ ...options, headers });
        });

    // Fix for relative paths vs absolute REST URL
    apiFetch.use((options, next) => {
        if (typeof options.path === 'string') {
            const path = options.path;
            if (!/^https?:\/\//i.test(path)) {
                const restRoot = settings.rest_url.replace(/\/?$/, '/');
                const cleanPath = path.replace(/^\/+/, '');
                const requestPath = restRoot.includes('?')
                    ? cleanPath.replace('?', '&')
                    : cleanPath;
                const requestOptions = {
                    ...options,
                    url: `${restRoot}${requestPath}`,
                };
                delete requestOptions.path;
                return next(requestOptions);
            }
        }
        return next(options);
    });
}

// --- Error Boundary ---
class ErrorBoundary extends Component<{ children: React.ReactNode }, { hasError: boolean }> {
    constructor(props: { children: React.ReactNode }) {
        super(props);
        this.state = { hasError: false };
    }

    static getDerivedStateFromError() {
        return { hasError: true };
    }

    componentDidCatch(error: Error, errorInfo: ErrorInfo) {
        console.error('Free Library UI Error:', error, errorInfo);
        // A reader address is served laid out for the reader. If the reader
        // never started, the message below needs the site around it.
        releaseReaderShell();
    }

    render() {
        if (this.state.hasError) {
            const reloadLibrary = () => {
                const configuredLibraryUrl = String(settings?.library_page_url || '').trim();
                if (configuredLibraryUrl) {
                    window.location.href = configuredLibraryUrl;
                    return;
                }
                window.location.reload();
            };

            return (
                <div className="p-8 text-center text-red-600">
                    <InitialViewReady />
                    <h3>{__('Something went wrong.', 'free-library')}</h3>
                    <p>{__('Please refresh the page or try a different view.', 'free-library')}</p>
                    <button className={`${secondaryButtonClass} mt-4`} onClick={reloadLibrary}>
                        {__('Reload Library', 'free-library')}
                    </button>
                </div>
            );
        }
        return this.props.children;
    }
}

const InitialViewReady = () => {
    useInitialViewReady();
    return null;
};

const PendingCatalogueNotice = () => {
    if (
        String(settings?.library_page_url || '').trim() ||
        !settings?.can_manage_settings ||
        !settings?.settings_url
    ) {
        return null;
    }

    return (
        <div
            className="mx-auto mb-6 max-w-5xl rounded-lg border fl-border-border fl-bg-info-surface px-4 py-3 text-sm fl-text-info"
            role="status"
        >
            <span>
                {sprintf(
                    /* translators: %s: Library name. */
                    __(
                        'The catalogue page is not configured yet. Configure it in %s Settings to enable canonical sharing links.',
                        'free-library',
                    ),
                    productName(),
                )}
            </span>{' '}
            <a
                href={settings.settings_url}
                className="font-semibold underline hover:no-underline fl-text-link"
            >
                {__('Open Settings', 'free-library')}
            </a>
        </div>
    );
};

const AppRoutes = ({
    getInitialData,
    myLibraryUserId,
    scopedRoute,
}: {
    getInitialData: (routeKey: string) => unknown;
    myLibraryUserId?: number | undefined;
    scopedRoute?: 'my-library' | undefined;
}) => {
    const location = useLocation();
    const reveal =
        Boolean(scopedRoute) ||
        !/^\/(?:item\/|author\/|collection\/|authors\/?$|collections\/?$|recommendations\/?$|$)/.test(
            location.pathname,
        );
    const isReaderRoute = location.pathname.startsWith('/reader/');
    const isWorkspaceRoute =
        Boolean(scopedRoute) || isReaderRoute || location.pathname.startsWith('/my-library');

    return (
        <>
            <PendingCatalogueNotice />
            <ScrollToTop />
            <ErrorBoundary>
                <Suspense
                    fallback={
                        isReaderRoute ? (
                            // The sheet the server painted and the reader shows next.
                            <AppearanceSurface className="h-full min-h-0 w-full">
                                <ReaderLoading status={__('Loading reader...', 'free-library')} />
                            </AppearanceSurface>
                        ) : (
                            <AppearanceSurface
                                className={`free-library-loader text-center p-10 ${isWorkspaceRoute ? 'min-h-screen' : ''}`}
                            >
                                <Icon
                                    name="update"
                                    className="animate-spin text-4xl fl-text-muted"
                                />
                            </AppearanceSurface>
                        )
                    }
                >
                    {reveal && <InitialViewReady />}
                    <Routes>
                        {scopedRoute === 'my-library' && (
                            <Route
                                path="/"
                                element={
                                    <AppearanceSurface className="h-full min-h-0 w-full">
                                        <MyLibrary
                                            userId={myLibraryUserId}
                                            routeBaseUrl={settings?.library_page_url}
                                        />
                                    </AppearanceSurface>
                                }
                            />
                        )}
                        <Route element={<LibraryLayout />}>
                            <Route element={<CatalogueLayout />}>
                                <Route
                                    path="/"
                                    element={<Browse initialData={getInitialData('catalogue')} />}
                                />
                                <Route
                                    path="/recommendations"
                                    element={
                                        recommendationsAreUsed(settings) ? (
                                            <Browse
                                                isRecommendationView={true}
                                                initialData={getInitialData('recommendations')}
                                            />
                                        ) : (
                                            <Navigate to="/" replace />
                                        )
                                    }
                                />
                                <Route path="/authors" element={<AuthorsList />} />
                                <Route path="/collections" element={<PublicCollectionsList />} />
                                <Route
                                    path="/folders"
                                    element={
                                        settings.source_folders ? (
                                            <FoldersPage />
                                        ) : (
                                            <Navigate to="/" replace />
                                        )
                                    }
                                />
                            </Route>

                            {/* Note: The exact paths must match the PHP rewrite rules */}
                            <Route
                                path="/item/:slug"
                                element={
                                    <AppearanceSurface className="fl-item-page">
                                        <ItemView />
                                    </AppearanceSurface>
                                }
                            />
                            <Route
                                path="/author/:slug"
                                element={
                                    <AppearanceSurface>
                                        <AuthorProfile />
                                    </AppearanceSurface>
                                }
                            />
                            <Route
                                path="/collection/:slug"
                                element={
                                    <AppearanceSurface>
                                        <CollectionView
                                            initialData={getInitialData('collection')}
                                        />
                                    </AppearanceSurface>
                                }
                            />
                            <Route
                                path="/listen/:versionId"
                                element={
                                    <AppearanceSurface className="fl-item-page">
                                        <ListenView />
                                    </AppearanceSurface>
                                }
                            />
                            <Route
                                path="/manage"
                                element={
                                    <AppearanceSurface>
                                        <Manage />
                                    </AppearanceSurface>
                                }
                            />
                            <Route
                                path="/add-item"
                                element={
                                    <AppearanceSurface>
                                        <ItemForm />
                                    </AppearanceSurface>
                                }
                            />
                            <Route
                                path="/edit-item/:id"
                                element={
                                    <AppearanceSurface>
                                        <ItemForm />
                                    </AppearanceSurface>
                                }
                            />
                        </Route>
                        <Route
                            path="/reader/:versionId"
                            element={
                                <AppearanceSurface className="h-full min-h-0 w-full">
                                    <ReaderView />
                                </AppearanceSurface>
                            }
                        />
                        <Route
                            path="/my-library"
                            element={
                                <AppearanceSurface className="h-full min-h-0 w-full">
                                    <MyLibrary userId={myLibraryUserId} />
                                </AppearanceSurface>
                            }
                        />
                        <Route
                            path="*"
                            element={
                                <div className="mx-auto max-w-2xl p-10 text-center">
                                    <h1 className="mb-3 text-3xl font-bold fl-text-text">
                                        {__('Page not found', 'free-library')}
                                    </h1>
                                    <p className="mb-6 fl-text-muted">
                                        {__(
                                            'This Library address does not match an available view.',
                                            'free-library',
                                        )}
                                    </p>
                                    <Link className={primaryButtonClass} to="/">
                                        {__('Return to the Library', 'free-library')}
                                    </Link>
                                </div>
                            }
                        />
                    </Routes>
                </Suspense>
            </ErrorBoundary>
        </>
    );
};

// --- Shadow DOM Mounter ---
const applyFreeLibraryBoundary = (element: HTMLElement, kind = 'react-shadow') => {
    element.classList.add(
        'iarf-app',
        'iarf-app--free-library',
        'free-library-app',
        'free-library-app--free-library',
    );
    // Explicit v1 owner marker: the root self-bind in AppearanceProvider must
    // see an admitted owner, otherwise it falls back to the unowned legacy
    // path and the outer chrome first-paints white in dark mode.
    element.setAttribute('data-iarf-appearance', 'v1');
    element.setAttribute('data-iarf-product', 'free-library');
    element.setAttribute('data-iarf-app', 'free-library');
    element.setAttribute('data-iarf-product-kind', kind);
    element.setAttribute('data-free-library-product', 'free-library');
    element.setAttribute('data-free-library-app', 'free-library');
    element.setAttribute('data-free-library-product-kind', kind);
    element.setAttribute('data-free-library-canvas', libraryCanvasSource());
};

const mountWithShadow = (container: HTMLElement, routeComponent: React.ReactNode) => {
    if (container.classList.contains('mounted') || container.shadowRoot) return;

    // The failure replaces the loading skeleton with its own element, so the
    // status and the alert are never the same node.
    const showBootstrapError = () => {
        releaseReaderShell();
        container.querySelectorAll('.free-library-loading').forEach((node) => node.remove());
        if (container.querySelector('.free-library-boot-error')) return;
        const notice = document.createElement('p');
        notice.className = 'free-library-boot-error';
        notice.setAttribute('role', 'alert');
        notice.textContent = __(
            'The Library could not be loaded. Reload this page to try again.',
            'free-library',
        );
        container.appendChild(notice);
        container.setAttribute('aria-busy', 'false');
    };

    // Grab existing stylesheets injected by WordPress
    const appCss = document.getElementById('free-library-react-css') as HTMLLinkElement;
    const mediaelementCss = document.getElementById('wp-mediaelement-css') as HTMLLinkElement;

    if (!settings || !appCss) {
        showBootstrapError();
        return;
    }

    applyFreeLibraryBoundary(container);
    container.setAttribute('aria-busy', 'true');

    const shadow = container.attachShadow({ mode: 'open' });
    if (settings.is_logged_in) {
        // A members-only download link refused after its capability ran out gets a fresh address.
        // Its own small chunk: it is needed only by signed-in readers, and only on a late click.
        void import('./utils/freshDownloadLinks')
            .then(({ installFreshDownloadLinks }) =>
                installFreshDownloadLinks(shadow, {
                    shareToken: currentShareToken,
                    requestLink: ({ type, id }, shareToken) =>
                        apiFetch({
                            path: `downloads/${type}/${id}/link`,
                            ...(shareToken ? { headers: shareTokenHeaders(shareToken) } : {}),
                        }),
                }),
            )
            // Without the helper, links behave as they always have.
            .catch(() => undefined);
    }
    // Project only the loading placeholder until CSS and the first complete
    // view are ready. A shadow <link> alone does not block painting.
    const fallback = document.createElement('slot');
    shadow.appendChild(fallback);
    let stylesReady = false;
    let viewReady =
        container.id !== 'free-library-app-root' &&
        !container.classList.contains('free-library-embedded-collection');
    let revealed = false;
    const reveal = () => {
        if (revealed || !stylesReady || !viewReady) return;
        revealed = true;
        reactRoot.hidden = false;
        fallback.remove();
        container.classList.add('mounted');
        container.setAttribute('aria-busy', 'false');
    };
    const markViewReady = () => {
        viewReady = true;
        reveal();
    };

    const stylesheetLoads = [appCss, mediaelementCss].filter(Boolean).map(
        (stylesheet) =>
            new Promise<void>((resolve, reject) => {
                const link = stylesheet.cloneNode() as HTMLLinkElement;
                link.removeAttribute('id');
                link.addEventListener('load', () => resolve(), { once: true });
                link.addEventListener(
                    'error',
                    () => reject(new Error('Library stylesheet could not be loaded.')),
                    { once: true },
                );
                shadow.appendChild(link);
            }),
    );

    // Base reset to ensure predictable sizing inside the shadow root
    const resetStyle = document.createElement('style');
    resetStyle.textContent = `
        :host > [hidden] { display: none !important; }
        :host { display: block; font-size: 16px; }
        :host(.free-library-reader-host),
        :host(.free-library-library-workspace-host) {
            display: block;
            height: 100%;
            overflow: hidden;
            width: 100%;
        }
        :host(.free-library-reader-host) .free-library-app-scope,
        :host(.free-library-reader-host) .free-library-react-app,
        :host(.free-library-library-workspace-host) .free-library-app-scope,
        :host(.free-library-library-workspace-host) .free-library-react-app {
            height: 100%;
            min-height: 0;
            width: 100%;
        }
        :host(.free-library-reader-host) .react-pdf__Page {
            display: inline-block !important;
            overflow: hidden !important;
            position: relative !important;
        }
        :host(.free-library-reader-host) .react-pdf__Page__canvas {
            display: block !important;
            user-select: none;
        }
        :host(.free-library-reader-host) .react-pdf__Page__textContent,
        :host(.free-library-reader-host) .react-pdf__Page__annotations,
        :host(.free-library-reader-host) .textLayer,
        :host(.free-library-reader-host) .annotationLayer {
            height: 100% !important;
            inset: 0 !important;
            position: absolute !important;
            transform-origin: 0 0 !important;
            width: 100% !important;
        }
        :host(.free-library-reader-host) .react-pdf__Page__textContent,
        :host(.free-library-reader-host) .textLayer {
            forced-color-adjust: none;
            line-height: 1;
            overflow: hidden;
            text-align: initial;
            text-size-adjust: none;
            z-index: 2 !important;
        }
        :host(.free-library-reader-host) .textLayer :is(span, br) {
            color: transparent;
            cursor: text;
            margin: 0;
            position: absolute;
            transform-origin: 0 0;
            white-space: pre;
        }
        :host(.free-library-reader-host) .textLayer :is(span, br)::selection {
            background: rgba(37, 99, 235, 0.2);
            color: transparent;
            -webkit-text-fill-color: transparent;
        }
        :host(.free-library-reader-host) .textLayer span.markedContent {
            height: 0;
            top: 0;
        }
        :host(.free-library-reader-host) .textLayer br::selection {
            background: transparent;
        }
        :host(.free-library-reader-host) .textLayer .endOfContent {
            cursor: default;
            display: block;
            inset: 100% 0 0;
            position: absolute;
            user-select: none;
            z-index: -1;
        }
        :host(.free-library-reader-host) .textLayer.selecting .endOfContent {
            top: 0;
        }
        :host(.free-library-reader-host) .react-pdf__Page__annotations,
        :host(.free-library-reader-host) .annotationLayer {
            pointer-events: none;
            z-index: 3 !important;
        }
        :host(.free-library-reader-host) .annotationLayer section {
            box-sizing: border-box;
            margin: 0;
            pointer-events: auto;
            position: absolute;
            text-align: initial;
            transform-origin: 0 0;
        }
        :host(.free-library-reader-host) .annotationLayer canvas,
        :host(.free-library-reader-host) .annotationLayer .linkAnnotation > a {
            height: 100%;
            left: 0;
            position: absolute;
            top: 0;
            width: 100%;
        }
        :host(.free-library-reader-host) .hiddenCanvasElement {
            display: none;
            height: 0;
            left: 0;
            position: absolute;
            top: 0;
            width: 0;
        }
    `;
    shadow.appendChild(resetStyle);

    const reactRoot = document.createElement('div');
    reactRoot.hidden = true;
    reactRoot.className = 'free-library-app-scope'; // Scope for our internal Tailwind resets
    applyFreeLibraryBoundary(reactRoot);
    shadow.appendChild(reactRoot);

    const root = createRoot(reactRoot);
    root.render(
        <SettingsProvider settings={settings}>
            <AppearanceProvider
                owner={reactRoot}
                localeContext={settings?.localeContext ?? undefined}
            >
                <NotificationsProvider>
                    <InitialViewReadyContext.Provider value={markViewReady}>
                        {routeComponent}
                    </InitialViewReadyContext.Provider>
                </NotificationsProvider>
            </AppearanceProvider>
        </SettingsProvider>,
    );

    Promise.all(stylesheetLoads)
        .then(() => {
            stylesReady = true;
            reveal();
        })
        .catch((error) => {
            console.error(error);
            root.unmount();
            reactRoot.remove();
            showBootstrapError();
        });
};

const App = ({
    scopedRoute,
    routerBasename,
}: {
    scopedRoute?: 'my-library' | undefined;
    routerBasename?: string | undefined;
}) => {
    const initialState = window.freeLibraryInitialState;
    const configuredRouterBase = String(
        routerBasename || settings?.app_base_path || settings?.library_page_url || '',
    ).trim();
    const hasCanonicalBase = Boolean(configuredRouterBase);
    const basename = normalizeBasename(configuredRouterBase || '/');
    const contentLanguage =
        typeof settings?.content_language === 'string' && settings.content_language !== ''
            ? settings.content_language
            : '';
    const prefixedEntry = useMemo(
        () => (contentLanguage ? prefixedInitialEntry(contentLanguage) : ''),
        [contentLanguage],
    );
    const prefixedInitialPath = relativeToBasename(prefixedEntry.split(/[?#]/)[0] || '/', basename);

    // Server-side route mapping to Client-side initial data
    const getInitialData = (routeKey: string) => {
        // Handle specific Edit Item case from PHP rewrite
        if (routeKey === 'edit-item' || routeKey === 'add-item') {
            return undefined; // Let the component fetch data to ensure freshness on edit
        }
        if (initialState && initialState.route === routeKey) {
            return initialState.data;
        }
        return undefined;
    };

    const myLibraryUserId =
        initialState?.route === 'my-library' ? initialState.params?.user_id : undefined;

    if (settings?.invited) {
        return (
            <div className="free-library-react-app free-library-app font-sans fl-text-text fl-bg-surface free-library-app-scope">
                <InitialViewReady />
                <ErrorBoundary>
                    <Suspense fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}>
                        <InvitedPage home={settings.catalogue_url || settings.library_page_url} />
                    </Suspense>
                </ErrorBoundary>
            </div>
        );
    }

    if (settings?.shared) {
        return (
            <div className="free-library-react-app free-library-app font-sans fl-text-text fl-bg-surface free-library-app-scope">
                <BrowserRouter basename={basename}>
                    <InitialViewReady />
                    <ErrorBoundary>
                        <Suspense
                            fallback={<LoadingStatus label={__('Loading…', 'free-library')} />}
                        >
                            <SharedPage />
                        </Suspense>
                    </ErrorBoundary>
                </BrowserRouter>
            </div>
        );
    }

    if (settings?.management_entry) {
        return (
            <MemoryRouter initialEntries={[managementEntry(window.location.search)]}>
                <InitialViewReady />
                <div className="free-library-react-app free-library-app font-sans fl-text-text fl-bg-surface free-library-app-scope">
                    {settings.library_page_url && (
                        <div className="mx-auto max-w-7xl px-4 pt-6 sm:px-6 lg:px-8">
                            <a
                                href={settings.library_page_url}
                                className="text-sm font-semibold fl-text-link hover:underline"
                            >
                                {__('Return to the Library', 'free-library')}
                            </a>
                        </div>
                    )}
                    <ErrorBoundary>
                        <Suspense
                            fallback={
                                <LoadingStatus
                                    className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8"
                                    label={__('Loading Library Management…', 'free-library')}
                                />
                            }
                        >
                            <AppearanceSurface>
                                <Manage />
                            </AppearanceSurface>
                        </Suspense>
                    </ErrorBoundary>
                </div>
            </MemoryRouter>
        );
    }

    return (
        <div className="free-library-react-app free-library-app font-sans fl-text-text fl-bg-surface free-library-app-scope">
            {hasCanonicalBase ? (
                contentLanguage ? (
                    <MemoryRouter basename={basename} initialEntries={[prefixedEntry]}>
                        <PrefixedRouteGuard
                            initialPath={prefixedInitialPath}
                            language={contentLanguage}
                        />
                        <AppRoutes
                            getInitialData={getInitialData}
                            myLibraryUserId={myLibraryUserId}
                            scopedRoute={scopedRoute}
                        />
                    </MemoryRouter>
                ) : (
                    <BrowserRouter basename={basename}>
                        <AppRoutes
                            getInitialData={getInitialData}
                            myLibraryUserId={myLibraryUserId}
                            scopedRoute={scopedRoute}
                        />
                    </BrowserRouter>
                )
            ) : (
                <MemoryRouter initialEntries={['/']}>
                    <AppRoutes
                        getInitialData={getInitialData}
                        myLibraryUserId={myLibraryUserId}
                        scopedRoute={scopedRoute}
                    />
                </MemoryRouter>
            )}
        </div>
    );
};

// An embed shows one card outline while its chunk loads. The full skeleton
// set lives with the lazy views, which keeps it out of the entry bundle.
const EmbedLoading = () => (
    <div aria-busy="true" className="max-w-2xl py-2">
        <p role="status" className="sr-only">
            {__('Loading…', 'free-library')}
        </p>
        <span aria-hidden="true" className="fl-skeleton h-48 rounded-xl" />
    </div>
);

const mountFreeLibrary = () => {
    // 1. Mount Main App
    const container = document.getElementById('free-library-app-root');
    if (container && !container.classList.contains('mounted')) {
        const scopedRoute =
            container.dataset.freeLibraryRoute === 'my-library' ? 'my-library' : undefined;
        const routerBasename = container.dataset.freeLibraryRouterBase;
        mountWithShadow(
            container,
            <App scopedRoute={scopedRoute} routerBasename={routerBasename} />,
        );
    }

    // 2. Mount Embedded Items
    const embedItems = document.querySelectorAll('.free-library-embedded-item:not(.mounted)');
    embedItems.forEach((el) => {
        const itemId = parseInt((el as HTMLElement).dataset.itemId || '0', 10);
        const shareToken = (el as HTMLElement).dataset.shareToken || '';
        if (itemId) {
            mountWithShadow(
                el as HTMLElement,
                <Suspense fallback={<EmbedLoading />}>
                    <ErrorBoundary>
                        <BrowserRouter>
                            <AppearanceSurface>
                                <EmbedItem id={itemId} shareToken={shareToken} />
                            </AppearanceSurface>
                        </BrowserRouter>
                    </ErrorBoundary>
                </Suspense>,
            );
        }
    });

    // 3. Mount Embedded Collections
    const embedCollections = document.querySelectorAll(
        '.free-library-embedded-collection:not(.mounted), #free-library-collection:not(.mounted)',
    );
    embedCollections.forEach((el) => {
        const mountEl = el as HTMLElement;
        const collectionId = parseInt(mountEl.dataset.collectionId || '0', 10);
        const shareToken = mountEl.dataset.shareToken || '';
        const rawDisplay = mountEl.dataset.display || mountEl.dataset.displayMode || 'list';
        const display = rawDisplay === 'default' ? 'list' : rawDisplay;
        const view = mountEl.dataset.view || mountEl.dataset.viewMode || 'default';
        const showHeader = mountEl.dataset.showHeader !== 'false';

        if (collectionId) {
            mountWithShadow(
                mountEl,
                <Suspense fallback={<EmbedLoading />}>
                    <ErrorBoundary>
                        <BrowserRouter>
                            <AppearanceSurface>
                                <EmbedCollection
                                    id={collectionId}
                                    shareToken={shareToken}
                                    display={display}
                                    view={view}
                                    showHeader={showHeader}
                                    host={mountEl}
                                    width={mountEl.dataset.width}
                                    limit={mountEl.dataset.limit}
                                    itemIds={mountEl.dataset.itemIds}
                                />
                            </AppearanceSurface>
                        </BrowserRouter>
                    </ErrorBoundary>
                </Suspense>,
            );
        }
    });
};

// Execute immediately if DOM is ready, otherwise wait
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountFreeLibrary);
} else {
    mountFreeLibrary();
}

// Expose to window for manual triggering if needed
window.mountFreeLibrary = mountFreeLibrary;
