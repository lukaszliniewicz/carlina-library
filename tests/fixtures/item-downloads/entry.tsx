import { createRoot } from '@wordpress/element';
import { BrowserRouter } from 'react-router-dom';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
import { NotificationsProvider } from '../../../src/contexts/NotificationsContext';
import ItemSidebarActions from '../../../src/components/item-view/ItemSidebarActions';
import DownloadSection from '../../../src/components/item-view/DownloadSection';

const params = new URLSearchParams(location.search);
const restricted = params.has('restricted');
const variantCase = params.has('variants');
const settings = { rest_url: '/api/', rest_nonce: 'fixture-only', is_logged_in: !restricted, user_id: restricted ? 0 : 5, is_editor_or_admin: false, library_page_url: location.origin + '/', access_visibility: 'public', login_url: '/login', locale: 'en', iso_languages: { en: 'English' } };
(window as any).freeLibrarySettings = settings;
const epub = { id: 102, version_role: 'main', file_type: 'application/epub+zip', source_type: 'local_file', url: '/files/book.epub', original_filename: 'book.epub', variant_label: 'EPUB', is_primary: true };
const pdf = { id: 101, version_role: 'main', file_type: 'application/pdf', source_type: 'local_file', url: '/files/book.pdf', original_filename: 'book.pdf', variant_label: 'PDF', is_primary: true };
const printPdf = { id: 103, version_role: 'main', file_type: 'application/pdf', source_type: 'local_file', url: '/files/book-print.pdf', original_filename: 'book-print.pdf', variant_label: 'Large print edition' };
const assets = variantCase ? [epub, pdf, printPdf] : [epub, pdf];
const item = { id: 9, title: 'Two-format book', description: '', media_type: 'document', permalink: location.origin + '/item/book/', visibility: 'public', access_level: restricted ? 'members_only' : 'public', is_recommendation: false, capabilities: { read_content: !restricted }, assets };

createRoot(document.getElementById('app')!).render(
    <SettingsProvider settings={settings as any}>
        <NotificationsProvider>
            <BrowserRouter>
                <h1>Two-format book</h1>
                <div className="fixture-layout">
                    <aside aria-label="Book actions"><ItemSidebarActions item={item as any} /></aside>
                    <section aria-label="Download resources"><DownloadSection item={item} mainFiles={item.assets} translatedFiles={{}} /></section>
                </div>
            </BrowserRouter>
        </NotificationsProvider>
    </SettingsProvider>
);
