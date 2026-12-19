import { createRoot } from '@wordpress/element';
import { BrowserRouter } from 'react-router-dom';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
import { NotificationsProvider } from '../../../src/contexts/NotificationsContext';
import ItemCard from '../../../src/components/ItemCard';
import { ItemCover } from '../../../src/components/item-view/HeroSection';
import type { LibraryItem } from '../../../src/types';

const titles = [
    ['The Art of Paying Attention', 'Simone Example', '1942'],
    ['Collected Essays on Freedom, Conscience, and the Astonishing Complexity of Being Human', 'A. Writer and B. Thinker', '1908-05-03'],
    ['Über die Würde des Menschen', 'Erika Beispiel', '1931'],
    ['О назначении человека', 'Николай Пример', '1931'],
    ['كتاب الحرية والضمير', 'كاتب مثال', '1950'],
];
const items = titles.map(([title, author, date], index) => ({
    id: index + 10, title, item_author: author, date_display: date,
    slug: `book-${index}`, permalink: `/item/book-${index}`, description: '',
    media_type: 'document', terms: {}, visibility: 'public', is_recommendation: false,
    versions: [], assets: [],
})) as LibraryItem[];
const settings = { rest_url: '/api/', is_logged_in: false, user_id: 0, library_page_url: '/', features: {} };
(window as any).freeLibrarySettings = settings;
const App = () => <SettingsProvider settings={settings as any}><NotificationsProvider><BrowserRouter>
    <h1>Typographic covers</h1>
    <section className="samples">{items.map(item => <ItemCard key={item.id} item={item} catalogueCard isEmbedded />)}</section>
    <h2>Compact and missing metadata</h2>
    <section className="compact">{items.slice(0, 2).map(item => <ItemCard key={item.id} item={item} viewMode="compact" isEmbedded />)}<ItemCard item={{ ...items[2], title: 'A Title Without Other Metadata', item_author: '', date_display: '' }} viewMode="compact" isEmbedded /></section>
    <h2>Item cover, failed image, and real image</h2>
    <section className="heroes"><div><ItemCover item={items[0]} /></div><div id="failed"><ItemCover item={{ ...items[1], cover_url: '/missing.jpg' }} /></div><div id="actual"><ItemCover item={{ ...items[2], cover_url: '/real.svg' }} /></div></section>
    <section id="failed-card"><ItemCard item={{ ...items[3], item_author: '', authors_full: [{ name: 'Николай Пример' }], thumbnail_url: '/missing.jpg' }} catalogueCard isEmbedded /></section>
    <button id="theme" onClick={() => document.documentElement.dataset.theme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark'}>Switch theme</button>
</BrowserRouter></NotificationsProvider></SettingsProvider>;
createRoot(document.getElementById('app')!).render(<App />);
