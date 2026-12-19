import LibraryLayout from '../../../src/components/layout/LibraryLayout';
import React from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter, Routes, Route, useNavigate } from 'react-router-dom';
import CatalogueLayout from '../../../src/components/layout/CatalogueLayout';
import CataloguePresentation from '../../../src/components/manage/CataloguePresentation';
import MyLibrary from '../../../src/components/MyLibrary';
import ItemView from '../../../src/components/ItemView';
import AppearanceSurface from '../../../src/components/appearance/AppearanceSurface';
import Browse from '../../../src/components/Browse';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
import { NotificationsProvider } from '../../../src/contexts/NotificationsContext';
import { fixture } from './api';

const query = new URLSearchParams(window.location.search);
const FixtureNavigation = () => {
    const navigate = useNavigate();
    React.useEffect(() => {
        Object.assign(window, { __highlightsNavigate: (path: string) => navigate(path) });
        return () => {
            Reflect.deleteProperty(window, '__highlightsNavigate');
        };
    }, [navigate]);
    return null;
};
fixture.editor = query.get('role') !== 'reader';
fixture.settings.enabled = query.get('enabled') !== '0';
if (query.get('empty') === '1') fixture.selected = [];
if (query.get('unavailable') === '1') fixture.selected.unshift(999);
const settings = {
    rest_url: window.location.origin + '/api/',
    rest_nonce: 'synthetic-only',
    is_logged_in: fixture.editor,
    is_editor_or_admin: fixture.editor,
    can_manage_settings: fixture.editor,
    user_id: fixture.editor ? 1 : 0,
    library_page_url: window.location.origin + '/',
    login_url: '/login',
    features: { localization: query.has('localization') },
    highlight_settings: { ...fixture.settings },
    presentation: {
        catalogue_name: 'Carlina Library',
        catalogue_summary: 'Books, conversations and ideas for a more open world.',
    },
};
(window as any).freeLibrarySettings = settings;
if (query.has('item')) {
    Object.assign(fixture.items[0], {
        identifier_1: '9780306922824',
    });
}
createRoot(document.getElementById('app')!).render(
    <SettingsProvider settings={settings as any}>
        <NotificationsProvider>
            <MemoryRouter
                initialEntries={[
                    query.get('route') ||
                        (query.has('workspace')
                            ? '/my-library'
                            : query.has('item')
                              ? '/item/item-1'
                              : '/'),
                ]}
            >
                <FixtureNavigation />
                {query.has('workspace') ? (
                    <AppearanceSurface className="h-full min-h-0 w-full">
                        <MyLibrary />
                    </AppearanceSurface>
                ) : query.has('item') ? (
                    <Routes>
                        <Route
                            path="/item/:slug"
                            element={
                                <AppearanceSurface className="fl-item-page">
                                    <ItemView />
                                </AppearanceSurface>
                            }
                        />
                    </Routes>
                ) : query.has('presentation') ? (
                    <CataloguePresentation onDirtyChange={() => {}} />
                ) : query.has('layout') ? (
                    <Routes>
                        <Route element={<LibraryLayout />}>
                            <Route element={<CatalogueLayout />}>
                                <Route path="/" element={<Browse />} />
                                <Route
                                    path="/recommendations"
                                    element={<Browse isRecommendationView />}
                                />
                            </Route>
                        </Route>
                    </Routes>
                ) : (
                    <Browse />
                )}
            </MemoryRouter>
        </NotificationsProvider>
    </SettingsProvider>,
);
