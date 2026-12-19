import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { Link, MemoryRouter, Route, Routes } from 'react-router-dom';
import AuthorProfile from '../../../src/components/AuthorProfile';
import AuthorsList from '../../../src/components/AuthorsList';
import { NotificationsProvider } from '../../../src/contexts/NotificationsContext';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
import { InitialViewReadyContext } from '../../../src/hooks/useInitialViewReady';
import type { FreeLibrarySettings } from '../../../src/types';

const fixture = (window as any).__authorLmsFixture;
const initialSlug: string = fixture.initialSlug;
const directoryWidth = typeof fixture.directoryWidth === 'number' ? fixture.directoryWidth : null;
const settings: FreeLibrarySettings = {
    rest_url: `${location.origin}/api/${new URLSearchParams(location.search).has('fail_items') ? '?fail_items=1' : ''}`,
    rest_nonce: 'author-browser-session',
    pdfjs_wasm_url: '',
    library_page_url: `${location.origin}/`,
    login_url: `${location.origin}/login`,
    access_visibility: 'public',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    is_logged_in: false,
    user_id: 0,
    ...(fixture.settings ?? {}),
    is_editor_or_admin: false,
};
window.freeLibrarySettings = settings;
(window as any).authorLmsRequests = [];
apiFetch.use(apiFetch.createNonceMiddleware('synthetic-different-global-nonce'));
const nativeFetch = window.fetch.bind(window);
window.fetch = async (input, options) => {
    const url = new URL(input instanceof Request ? input.url : String(input), location.origin);
    if (url.pathname.startsWith('/api/')) {
        const request = url.pathname.slice(5) + url.search;
        (window as any).authorLmsRequests.push(request);
        const slug = url.pathname.startsWith('/api/authors/')
            ? decodeURIComponent(url.pathname.slice('/api/authors/'.length))
            : null;
        const delays = (window as any).__authorLmsDelays ?? {};
        await new Promise((resolve) =>
            setTimeout(resolve, Number(delays[slug ? `authors/${slug}` : 'items'] ?? 20)),
        );
    }
    return nativeFetch(input, options);
};
const FixtureNav = () => (
    <nav aria-label="Fixture authors">
        {Object.keys(fixture.authors).map((slug) => (
            <span key={slug}>
                <Link to={`/author/${slug}`}>{fixture.authors[slug].name}</Link>{' '}
            </span>
        ))}
    </nav>
);

createRoot(document.getElementById('app')!).render(
    <SettingsProvider settings={(window as any).freeLibrarySettings}>
        <NotificationsProvider>
            <InitialViewReadyContext.Provider value={() => {}}>
                <MemoryRouter
                    initialEntries={[directoryWidth ? '/authors' : `/author/${initialSlug}`]}
                >
                    <FixtureNav />
                    <Routes>
                        <Route
                            path="/authors"
                            element={
                                <div
                                    data-directory-host
                                    style={{ width: directoryWidth ?? '100%', maxWidth: '100%' }}
                                >
                                    <AuthorsList />
                                </div>
                            }
                        />
                        <Route path="/author/:slug" element={<AuthorProfile />} />
                    </Routes>
                </MemoryRouter>
            </InitialViewReadyContext.Provider>
        </NotificationsProvider>
    </SettingsProvider>,
);
