import React, { useState } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route, Link } from 'react-router-dom';
import apiFetch from '@wordpress/api-fetch';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
import { AppearanceProvider } from '../../../src/contexts/AppearanceContext';
import { libraryCanvasSource } from '../../../src/utils/libraryCanvas';
import {
    NotificationsProvider,
    useNotifications,
} from '../../../src/contexts/NotificationsContext';
import AppearanceSurface from '../../../src/components/appearance/AppearanceSurface';
import AppearanceControl from '../../../src/components/appearance/AppearanceControl';
import Browse from '../../../src/components/Browse';
import ReaderView from '../../../src/components/reader/ReaderView';
import Modal from '../../../src/components/Modal';
import InstallationSetup from '../../../src/components/manage/InstallationSetup';
import EmbedCollection from '../../../src/components/EmbedCollection';
import '../../../src/display/bootstrap';
import pdfTextLayerCss from 'react-pdf/dist/Page/TextLayer.css';
import pdfAnnotationLayerCss from 'react-pdf/dist/Page/AnnotationLayer.css';

const settings = window.freeLibrarySettings;
apiFetch.use(apiFetch.createRootURLMiddleware(location.origin + '/api/'));
function Samples() {
    const [open, setOpen] = useState(false);
    const { notify } = useNotifications();
    return (
        <AppearanceSurface>
            <div className="p-5 flex flex-wrap items-center gap-4">
                <Link to="/">Catalogue</Link>
                <Link to="/reader/1">EPUB reader</Link>
                <Link to="/reader/2">PDF reader</Link>
                <Link to="/setup">Setup</Link>
                <Link to="/embed">Collection embed</Link>
                <button
                    className="rounded border fl-border-control-border fl-bg-surface px-3"
                    onClick={() => setOpen(true)}
                >
                    Open sample dialog
                </button>
                <button
                    className="rounded border fl-border-control-border fl-bg-surface px-3"
                    onClick={() => notify('Saved successfully', { kind: 'success' })}
                >
                    Show notification
                </button>
                <AppearanceControl />
                <Modal title="Library dialog" isOpen={open} onClose={() => setOpen(false)}>
                    <p className="fl-text-muted">Secondary information remains readable.</p>
                    <a href="#inline-link-sample" className="underline">
                        Inline link sample
                    </a>
                    <button
                        className="button"
                        onClick={() =>
                            notify(
                                'A longer notification keeps wrapped text aligned with its close button, including a reference: synthetic-abcdefghijklmnopqrstuvwxyz0123456789abcdefghijklmnopqrstuvwxyz0123456789.',
                                { kind: 'info' },
                            )
                        }
                    >
                        Show long notification
                    </button>
                    <button disabled>Unavailable inline action</button>
                    <button disabled className="button">
                        Unavailable action
                    </button>
                    <input
                        className="border fl-border-control-border fl-bg-surface p-2"
                        aria-label="Sample field"
                        placeholder="Search collection"
                    />
                    <textarea aria-label="Prose field" />
                    <textarea aria-label="Code field" className="font-mono" />
                    <p role="alert">A meaningful error remains visible.</p>
                </Modal>
            </div>
        </AppearanceSurface>
    );
}
const host = document.getElementById('free-library-app-root')!;
host.dataset.iarfAppearance = 'v1';
host.dataset.iarfProduct = 'free-library';
host.dataset.freeLibraryProduct = 'free-library';
const shadow = host.attachShadow({ mode: 'open' });
const style = document.createElement('link');
style.rel = 'stylesheet';
style.href = new URLSearchParams(location.search).has('setupOnly') ? '/setup.css' : '/style.css';
shadow.append(style);
const reset = document.createElement('style');
reset.textContent =
    ':host{display:block} :host(.free-library-reader-host){height:100%;width:100%;overflow:hidden}:host(.free-library-reader-host) .free-library-app-scope{height:100%;min-height:0;width:100%}:host(.free-library-reader-host) .react-pdf__Page{display:inline-block!important;position:relative!important;overflow:hidden!important}:host(.free-library-reader-host) .react-pdf__Page__canvas{display:block!important}' +
    pdfTextLayerCss +
    pdfAnnotationLayerCss;
shadow.append(reset);
const root = document.createElement('div');
root.dataset.iarfAppearance = 'v1';
root.dataset.iarfProduct = 'free-library';
root.dataset.freeLibraryProduct = 'free-library';
// As in src/index.tsx: the page paints the dark canvas only under a document owner.
root.dataset.freeLibraryCanvas = libraryCanvasSource();
root.className = 'free-library-app-scope';
if (new URLSearchParams(location.search).get('uiFont') === 'serif') {
    root.style.setProperty('--free-library-theme-font-body', 'Georgia, serif');
    root.style.fontFamily = 'Georgia, serif';
}
shadow.append(root);
createRoot(root).render(
    <SettingsProvider settings={settings}>
        <AppearanceProvider owner={root}>
            <div className="free-library-react-app free-library-app font-sans fl-bg-surface free-library-app-scope">
                <NotificationsProvider>
                    <BrowserRouter
                        basename={location.pathname.startsWith('/cms/') ? '/cms' : undefined}
                    >
                        <Routes>
                            <Route
                                path="/reader/:versionId"
                                element={
                                    <AppearanceSurface className="h-full">
                                        <ReaderView />
                                    </AppearanceSurface>
                                }
                            />
                            <Route
                                path="/setup"
                                element={
                                    <>
                                        <Samples />
                                        <AppearanceSurface>
                                            <InstallationSetup />
                                        </AppearanceSurface>
                                    </>
                                }
                            />
                            <Route
                                path="/embed"
                                element={
                                    <>
                                        <Samples />
                                        <AppearanceSurface>
                                            <EmbedCollection id={1} display="carousel" />
                                        </AppearanceSurface>
                                    </>
                                }
                            />
                            <Route
                                path="/"
                                element={
                                    <>
                                        <Samples />
                                        <AppearanceSurface>
                                            <Browse />
                                        </AppearanceSurface>
                                    </>
                                }
                            />
                        </Routes>
                    </BrowserRouter>
                </NotificationsProvider>
            </div>
        </AppearanceProvider>
    </SettingsProvider>,
);
