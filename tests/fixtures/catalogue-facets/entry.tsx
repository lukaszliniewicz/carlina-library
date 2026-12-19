import './api';
import { createRoot } from '@wordpress/element';
import { BrowserRouter } from 'react-router-dom';
import Browse from '../../../src/components/Browse';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
const settings = { rest_url: '/api/', rest_nonce: 'synthetic', is_logged_in: false, user_id: 0, library_page_url: location.origin + '/', access_visibility: 'public', login_url: '/login', locale: 'en', features: { localization: true }, languages: ['en', 'de'] };
(window as any).freeLibrarySettings = settings;
createRoot(document.getElementById('app')!).render(<SettingsProvider settings={settings as any}><BrowserRouter><Browse isRecommendationView={location.pathname === '/recommendations'} /></BrowserRouter></SettingsProvider>);
