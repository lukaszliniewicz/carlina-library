import { useState } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import apiFetch from '@wordpress/api-fetch';
import StructureRenderer from '../../../src/components/item-view/StructureRenderer';
import { readItemStructure } from '../../../src/components/item-view/itemStructure';
import ItemTableOfContents from '../../../src/components/toc/ItemTableOfContents';
import VersionTocEditor from '../../../src/components/toc/VersionTocEditor';
import EditTypeModal from '../../../src/components/manage/EditTypeModal';
import { readManagedTypeRegistry } from '../../../src/components/manage/typeManagementModel';
import { typeManagementFixture } from '../../../src/components/manage/test-fixtures/typeManagementFixtures';
import { NotificationsProvider } from '../../../src/contexts/NotificationsContext';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
import type { FreeLibrarySettings } from '../../../src/types';

const settings: FreeLibrarySettings = {
    rest_url: `${location.origin}/api/`,
    rest_nonce: 'synthetic-multipart-session',
    pdfjs_wasm_url: '',
    is_logged_in: true,
    user_id: 17,
    access_visibility: 'public',
    library_page_url: `${location.origin}/`,
    login_url: `${location.origin}/login`,
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
};
window.freeLibrarySettings = settings;

apiFetch.use(apiFetch.createRootURLMiddleware(`${location.origin}/api/`));
const book = typeManagementFixture({
    id: 1,
    name: 'Book',
    slug: 'book',
    logical_archetype: 'singular',
    type_config: {
        display_style: 'parts',
        child_sort_field: 'chronology',
        child_sort_order: 'desc',
        allowed_child_types: ['book-part'],
    },
});
const part = typeManagementFixture({
    id: 2,
    name: 'Book part',
    slug: 'book-part',
    logical_archetype: 'unit',
    type_config: {
        unit_mode: 'standalone',
        fields: { part_detail_1: { label: 'Part designation', type: 'text' } },
    },
});
const registry = readManagedTypeRegistry([book, part]);
const versions = [
    { id: 10, format: 'pdf', variant_label: 'Combined scan — both booklets', is_primary: true },
    { id: 11, format: 'pdf', variant_label: 'Alternative scan — chapters only' },
    { id: 12, format: 'epub', variant_label: 'Combined edition' },
    { id: 13, format: 'pdf', variant_label: 'Unreviewed scan' },
];
const App = () => {
    const [configure, setConfigure] = useState(false);
    const [edit, setEdit] = useState(false);
    return (
        <SettingsProvider settings={settings}>
            <MemoryRouter>
                <NotificationsProvider>
                    <h1 className="mb-2 text-2xl font-bold">Letters from a journey</h1>
                    <p className="mb-6 text-sm text-gray-600">Synthetic multipart book · 1854</p>
                    <ItemTableOfContents versions={versions} shareToken="fixture-share" />
                    <section aria-label="Separate part records" className="mb-8">
                        <h2 className="mb-3 text-lg font-bold">Available parts</h2>
                        <StructureRenderer
                            shareToken="fixture-share"
                            model={readItemStructure({
                                id: 1,
                                title: 'Letters from a journey',
                                type_config: book.type_config,
                                structure: [
                                    {
                                        id: 3,
                                        title: 'The second part',
                                        slug: 'second',
                                        part_detail_1: 'Zweites Heft',
                                        menu_order: 2,
                                        date: '1900',
                                    },
                                    {
                                        id: 2,
                                        title: 'Journey, arrival and observations across a country with a rather long original subtitle',
                                        slug: 'first',
                                        part_detail_1: 'Erstes Heft',
                                        menu_order: 1,
                                        date: '1800',
                                    },
                                ],
                            })}
                        />
                    </section>
                    <div className="flex flex-wrap gap-3">
                        <button className="button" onClick={() => setConfigure(true)}>
                            Configure Book type
                        </button>
                        <button className="button" onClick={() => setEdit((value) => !value)}>
                            Edit contents
                        </button>
                    </div>
                    {edit && <VersionTocEditor versions={[versions[0]]} />}
                    {configure && (
                        <EditTypeModal
                            resourceType={registry.types[0]!}
                            registry={registry}
                            pending={false}
                            canSave
                            onClose={() => setConfigure(false)}
                            onSave={async (payload) => {
                                await apiFetch({
                                    path: 'taxonomies/type/terms/1',
                                    method: 'PUT',
                                    data: payload,
                                });
                                setConfigure(false);
                            }}
                        />
                    )}
                </NotificationsProvider>
            </MemoryRouter>
        </SettingsProvider>
    );
};
createRoot(document.getElementById('app')!).render(<App />);
