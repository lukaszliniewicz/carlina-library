import { useMemo, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import apiFetch from '@wordpress/api-fetch';
import StructureRenderer from '../../../src/components/item-view/StructureRenderer';
import { readItemStructure } from '../../../src/components/item-view/itemStructure';
import EditTypeModal from '../../../src/components/manage/EditTypeModal';
import { readManagedTypeRegistry } from '../../../src/components/manage/typeManagementModel';
import { typeManagementFixture } from '../../../src/components/manage/test-fixtures/typeManagementFixtures';
import ChildItemManager from '../../../src/components/form/ChildItemManager';
import { NotificationsProvider } from '../../../src/contexts/NotificationsContext';
import { SettingsProvider } from '../../../src/contexts/SettingsContext';
import type { FreeLibrarySettings } from '../../../src/types';

const settings: FreeLibrarySettings = {
    rest_url: `${location.origin}/api/`,
    rest_nonce: 'synthetic',
    pdfjs_wasm_url: '',
    is_logged_in: true,
    user_id: 7,
    is_editor_or_admin: true,
    access_visibility: 'public',
    library_page_url: `${location.origin}/`,
    login_url: `${location.origin}/login`,
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    prefix: 'free_library',
};
window.freeLibrarySettings = settings;

apiFetch.use(apiFetch.createRootURLMiddleware(`${location.origin}/api/`));
const child = typeManagementFixture({
    id: 2,
    name: 'Issue',
    slug: 'periodical-issue',
    description: '',
    parent: 0,
    logical_archetype: 'unit',
    type_config: {
        unit_mode: 'standalone',
        fields: {
            date_display: { label: 'Publication date', type: 'text' },
            part_detail_2: { label: 'Issue', type: 'text' },
        },
        custom_fields: [{ key: 'sort_issue', label: 'Issue position', type: 'text' }],
    },
});
const parent = typeManagementFixture({
    id: 1,
    name: 'Periodical',
    slug: 'periodical',
    description: '',
    parent: 0,
    logical_archetype: 'container',
    type_config: { display_style: 'grid', allowed_child_types: ['periodical-issue'] },
});
const issues = [
    {
        id: 90,
        title: '2024 · No. 2',
        date_display: 'May 2024',
        part_detail_2: 'No. 2',
        menu_order: 1,
        extra_data: { sort_issue: '20' },
    },
    {
        id: 10,
        title: '2024 · No. 10',
        date_display: '2024',
        part_detail_2: '10',
        menu_order: 3,
        extra_data: { sort_issue: '10' },
    },
    {
        id: 50,
        title: '2023 · III–IV',
        date_display: '2023',
        part_detail_2: 'III–IV',
        menu_order: 2,
        extra_data: { sort_issue: '30' },
    },
    {
        id: 1,
        title: '2025 · 1/2',
        date_display: '2025',
        part_detail_2: '1/2',
        menu_order: 4,
        extra_data: { sort_issue: '40' },
    },
    {
        id: 200,
        title: 'Undated special',
        date_display: '',
        part_detail_2: 'Special issue',
        menu_order: 5,
        extra_data: { sort_issue: '50' },
    },
].map((issue) => ({
    ...issue,
    slug: `issue-${issue.id}`,
    type_config: {
        fields: {
            date_display: { label: 'Year', type: 'text', show_in_parent: 'secondary' },
            part_detail_2: { label: 'Issue', type: 'text', show_in_parent: 'primary' },
        },
    },
}));
const App = () => {
    const [term, setTerm] = useState(parent);
    const [open, setOpen] = useState(false);
    const registry = readManagedTypeRegistry([term, child]);
    const structure = useMemo(
        () =>
            readItemStructure({
                id: 1000,
                title: 'Journal',
                type_config: term.type_config,
                structure: issues,
            }),
        [term],
    );
    return (
        <SettingsProvider settings={settings}>
            <MemoryRouter>
                <NotificationsProvider>
                    <h1 className="mb-4 text-2xl font-bold">Journal archive</h1>
                    <button className="button mb-5" onClick={() => setOpen(true)}>
                        Configure periodical type
                    </button>
                    <section aria-label="Issue archive">
                        <StructureRenderer model={structure} />
                    </section>
                    {open && (
                        <EditTypeModal
                            resourceType={registry.types[0]!}
                            registry={registry}
                            pending={false}
                            canSave
                            onClose={() => setOpen(false)}
                            onSave={async (payload) => {
                                await apiFetch({
                                    path: 'taxonomies/type/terms/1',
                                    method: 'PUT',
                                    data: payload,
                                });
                                setTerm((current) => ({ ...current, ...payload }));
                                setOpen(false);
                            }}
                        />
                    )}
                    <section aria-label="Manual issue editor" className="mt-12">
                        <ChildItemManager parentId={1000} childType={registry.types[1]!} />
                    </section>
                </NotificationsProvider>
            </MemoryRouter>
        </SettingsProvider>
    );
};
createRoot(document.getElementById('app')!).render(<App />);
