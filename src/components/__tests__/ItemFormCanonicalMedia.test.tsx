import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import {
    nativeEditorItem,
    nativeEditorVersion,
    nativeEditorMaterial,
} from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
let mockId = '23';
let mockTypes: any[] = [
    { id: 7, slug: 'event', media_type: 'video', logical_archetype: 'singular' },
];
jest.mock('../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: true }),
}));
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => ({ prefix: 'free_library', features: {} }),
}));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('react-router-dom', () =>
    mockRouter({
        useParams: () => ({ id: mockId }),
        useNavigate: () => mockNavigate,
        useSearchParams: () => [new URLSearchParams()],
    }),
);
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: (options: { path: string }) =>
        options.path.startsWith('taxonomies/')
            ? jest
                  .requireMock<{ getCachedApiResponse: (path: string) => Promise<unknown> }>(
                      '../../services/apiCache',
                  )
                  .getCachedApiResponse(options.path)
            : jest
                  .requireMock<{ default: (request: unknown) => Promise<unknown> }>(
                      '@wordpress/api-fetch',
                  )
                  .default(options),
}));
jest.mock('../../services/apiCache', () => ({
    getCachedApiResponse: (path: string) =>
        Promise.resolve(
            path.includes('taxonomies/type/terms')
                ? mockTypes.map((type) => mockNativeType(type))
                : [],
        ),
}));
jest.mock('../modals/BookSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/ArticleSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/AIModeModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/WizardProgress', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TypeStep', () => ({
    __esModule: true,
    default: ({ onSelect }: { onSelect: (id: string) => void }) => (
        <button onClick={() => onSelect('7')}>Choose event</button>
    ),
}));
jest.mock('../wizard/DetailsStep', () => ({
    __esModule: true,
    default: (props: any) => (
        <>
            <button onClick={() => props.setFormData({ ...props.formData, date_end: '' })}>
                Clear end date
            </button>
            <button onClick={() => props.setFormData({ ...props.formData, title: 'New event' })}>
                Set new title
            </button>
        </>
    ),
}));
jest.mock('../wizard/TaxonomyStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ReviewStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../form/ItemLocalizationPanel', () => ({ __esModule: true, default: () => null }));
jest.mock('../translation/TranslationBibliographyPanel', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: (props: any) => (
        <>
            <button
                onClick={() =>
                    props.setFileFormats(props.fileFormats.filter((v: any) => v.id !== 10))
                }
            >
                Remove saved stream
            </button>
            <button
                onClick={() =>
                    props.setFileFormats([
                        ...props.fileFormats.filter((v: any) => v.id !== 20 && v.id !== 99),
                        {
                            id: 99,
                            format: 'MP4',
                            source_type: 'file',
                            source_value: '',
                            version_role: 'main',
                        },
                    ])
                }
            >
                Stage archive
            </button>
            <button
                onClick={() =>
                    props.setFileFormats(props.fileFormats.filter((v: any) => v.id !== 99))
                }
            >
                Clear staged archive
            </button>
            <button
                onClick={() =>
                    props.setStructure(
                        props.structure.map((child: any) => ({
                            ...child,
                            versions: child.versions.filter((v: any) => v.id !== 70),
                        })),
                    )
                }
            >
                Clear child stream
            </button>
            <button
                onClick={() =>
                    props.setStructure(
                        props.structure.map((child: any) => ({ ...child, language: 'fr' })),
                    )
                }
            >
                Change child language
            </button>
            <button
                onClick={() =>
                    props.setFormData({
                        ...props.formData,
                        youtube_id: 'abc',
                        youtube_id_edited: true,
                    })
                }
            >
                Invalid manual draft
            </button>
        </>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<(options: any) => Promise<any>>;
let root: Root;
let mount: HTMLDivElement;
let stored: any;
let saves: any[];
const youtube = nativeEditorVersion({
    language_code: '',
    id: 10,
    file_type: 'video',
    source_type: 'youtube',
    source_value: 'abcdefghijk',
    version_role: 'main',
    is_primary: 1,
});
const archive = nativeEditorVersion({
    language_code: '',
    id: 20,
    file_type: 'MP4',
    source_type: 'google_drive',
    source_value: 'archive',
    version_role: 'main',
});
const subtitle = nativeEditorVersion({
    language_code: '',
    id: 30,
    file_type: 'vtt',
    source_type: 'file',
    source_value: 'captions',
    version_role: 'subtitle',
});
beforeEach(() => {
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
        },
    });
    jest.clearAllMocks();
    mockId = '23';
    mockTypes = [{ id: 7, slug: 'event', media_type: 'video', logical_archetype: 'singular' }];
    saves = [];
    stored = nativeEditorItem(7, {
        id: 23,
        title: 'Stored event',
        content_revision: 7,

        status: 'publish',
        versions: [youtube, archive, subtitle],
        youtube_id: 'staleAlias!',
        structure: [
            nativeEditorMaterial({
                id: 45,
                title: 'Occurrence',
                type_slug: 'occurrence',
                source_type: 'file',
                source_value: '',
                youtube_id: 'staleChild!',
                date_display: '1983',
                date: '1991-02-03',
                publication_date: '1992-03-04',
                book_publication_date: '1993-04-05',
                item_book_publication_date: '1994-05-06',
                book_date: '1995-06-07',
                publisher_name: 'Old publisher name',
                book_publisher: 'Old publisher',
                item_book_publisher: 'Old internal publisher',
                versions: [
                    { ...youtube, id: 70 },
                    { ...subtitle, id: 80 },
                ],
            }),
        ],
    });
    fetchMock.mockImplementation(async (options: any) => {
        if (options.method === 'POST') {
            saves.push(options.data);
            return { id: Number(mockId), status: 'publish' };
        }
        return stored;
    });
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});
const click = async (text: string) => {
    const button = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === text,
    );
    expect(button).toBeDefined();
    await act(async () => button!.click());
};
const renderContent = async () => {
    await act(async () => root.render(<ItemForm />));
    await click('Next');
};

describe('ordinary full-form canonical media payload', () => {
    it.each(['2026-10-12', '2026-10-12 16:45:23'])(
        'preserves a configured explicit endpoint %s in the save payload',
        async (date) => {
            stored.date_end = date;
            mockTypes[0].type_config = {
                fields: { date_end: { label: 'End date', type: 'date' } },
            };
            await renderContent();
            await click('Save Changes');
            expect(saves[0].date_end).toBe(date);
            expect(saves[0].expected_revision).toBe(7);
        },
    );

    it('omits endpoints for types which do not configure them', async () => {
        stored.date_end = '2026-10-12 16:45:23';
        await renderContent();
        await click('Save Changes');
        expect(saves[0]).not.toHaveProperty('date_end');
    });

    it('sends an explicit empty endpoint after clearing its configured control', async () => {
        stored.date_end = '2026-10-12 16:45:23';
        mockTypes[0].type_config = { fields: { date_end: { label: 'End date', type: 'date' } } };
        await act(async () => root.render(<ItemForm />));
        await click('Clear end date');
        await click('Save Changes');
        expect(saves[0].date_end).toBe('');
    });

    it('preserves parent media in occurrence mode and sends no write aliases or editor bookkeeping', async () => {
        await renderContent();
        await click('Save Changes');
        expect(saves).toHaveLength(1);
        expect(saves[0]).toMatchObject({ expected_revision: 7, delete_versions: [] });
        expect(saves[0].versions.map((v: any) => v.id)).toEqual([10, 20, 30]);
        expect(saves[0]).not.toHaveProperty('item_youtube_id');
        expect(saves[0]).not.toHaveProperty('publisher_name');
        expect(saves[0]).not.toHaveProperty('youtube_id');
        expect(saves[0]).not.toHaveProperty('translations');
        expect(saves[0]).not.toHaveProperty('delete_translations');
        expect(saves[0].structure[0]).not.toHaveProperty('youtube_id');
        expect(saves[0].structure[0]).not.toHaveProperty('savedVersionIds');
        expect(saves[0].structure[0]).not.toHaveProperty('translations');
        expect(saves[0].structure[0]).not.toHaveProperty('delete_translations');
        expect(saves[0].structure[0].date_display).toBe('1983');
        for (const alias of [
            'date',
            'publication_date',
            'book_date',
            'book_publication_date',
            'item_book_publication_date',
            'publisher_name',
            'book_publisher',
            'item_book_publisher',
        ]) {
            expect(saves[0].structure[0]).not.toHaveProperty(alias);
        }
        expect(saves[0].structure[0].versions.map((v: any) => v.id)).toEqual([70, 80]);
    });

    it('preserves inherited languages and drops the retired per-version language key', async () => {
        stored.language_code = 'fr';
        stored.versions = [
            { ...archive, language_code: null, language: 'de' },
            { ...youtube, language_code: 'pl' },
            { ...youtube, id: 40, language: 'de' },
            { ...youtube, id: 50 },
        ];
        Object.assign(stored.structure[0].versions[0], {
            language_code: null,
            language: 'de',
            source_metadata: { language: 'Printed language', version_role: 'translation' },
        });
        await renderContent();
        await click('Save Changes');
        const languages = new Map(saves[0].versions.map((v: any) => [v.id, v.language_code]));
        expect(languages.get(20)).toBeNull();
        expect(languages.get(10)).toBe('pl');
        expect(languages.get(40)).toBe('fr');
        expect(languages.get(50)).toBe('fr');
        expect(saves[0].structure[0].versions[0].language_code).toBeNull();
        for (const version of [...saves[0].versions, ...saves[0].structure[0].versions]) {
            expect(version).not.toHaveProperty('language');
        }
        expect(saves[0].structure[0].versions[0].source_metadata).toEqual({
            language: 'Printed language',
            version_role: 'translation',
        });
    });

    it('preserves canonical child credits, languages and opaque metadata while stripping response aliases', async () => {
        stored.sharing_token = 'saved-parent-link';
        stored.translations = [{ id: 30, type: 'subtitles' }];
        stored.structure[0].translations = [{ id: 80, type: 'subtitles' }];
        stored.structure[0].delete_translations = [123];
        const authors = [
            {
                id: '31',
                name: 'Canonical collective',
                role: 'translator',
                display_name: 'Printed collective',
            },
            { id: 32, name: 'Canonical editor', role: 'editor', display_name: null },
        ];
        const opaqueMetadata = {
            bibliography: {
                item_author: 'Original printed credit',
                book_language: 'Original label',
            },
            item_book_language: 'Provider metadata',
            source_type: 'Original source label',
            source_value: 'https://example.invalid/original-citation',
            file_version_id: 777,
            subtitle_version_id: 888,
            subtitle_language: 'Original language label',
            sharing_token: 'Opaque provider metadata',
        };
        Object.assign(stored.structure[0], {
            item_author: 'Derived display cache',
            book_language: 'Legacy language',
            item_book_language: 'Legacy mapped language',
            file_version_id: 70,
            subtitle_version_id: 80,
            subtitle_language: 'en',
            sharing_token: 'saved-child-link',
            authors,
            language_code: 'de',
            extra_data: opaqueMetadata,
        });
        const document = {
            ...archive,
            id: 91,
            version_role: 'translated_document',
            language_code: 'pl',
            source_metadata: opaqueMetadata,
        };
        stored.structure[0].auxiliary = [
            nativeEditorMaterial({
                id: 46,
                title: 'Handout',
                source_type: 'file',
                source_value: '',
                file_version_id: null,
                subtitle_version_id: null,
                subtitle_language: null,
                sharing_token: null,
                versions: [{ ...document, language: null }],
                translations: [{ id: 91 }],
                delete_translations: [124],
                item_author: null,
                book_language: null,
                item_book_language: null,
                authors,
                language_code: 'pl',
                extra_data: opaqueMetadata,
            }),
        ];
        await renderContent();
        await click('Save Changes');
        const child = saves[0].structure[0];
        expect(saves[0]).not.toHaveProperty('sharing_token');
        expect(child).not.toHaveProperty('translations');
        expect(child).not.toHaveProperty('delete_translations');
        expect(child.versions.find((version: any) => version.id === 80).version_role).toBe(
            'subtitle',
        );
        expect(child.auxiliary[0]).not.toHaveProperty('translations');
        expect(child.auxiliary[0]).not.toHaveProperty('delete_translations');
        expect(child.auxiliary[0].versions).toEqual([
            expect.objectContaining({
                id: 91,
                version_role: 'translated_document',
                language_code: 'pl',
                source_metadata: opaqueMetadata,
            }),
        ]);
        expect(child.auxiliary[0].delete_versions).toEqual([]);
        for (const node of [child, child.auxiliary[0]]) {
            expect(node).not.toHaveProperty('sharing_token');
            expect(node).not.toHaveProperty('item_author');
            expect(node).not.toHaveProperty('book_language');
            expect(node).not.toHaveProperty('item_book_language');
            for (const alias of [
                'file_version_id',
                'source_type',
                'source_value',
                'subtitle_version_id',
                'subtitle_language',
            ]) {
                expect(node).not.toHaveProperty(alias);
            }
            expect(node.authors).toEqual([
                { author_id: 31, role: 'translator', display_name: 'Printed collective' },
                { author_id: 32, role: 'editor', display_name: null },
            ]);
            expect(node.extra_data).toEqual(opaqueMetadata);
        }
        expect(child.language_code).toBe('de');
        expect(child.auxiliary[0].language_code).toBe('pl');
        expect(child.auxiliary[0].versions[0]).not.toHaveProperty('language');
    });

    it('sends only saved owning-item IDs after clearing saved and staged media', async () => {
        await renderContent();
        await click('Remove saved stream');
        await click('Stage archive');
        await click('Clear staged archive');
        await click('Clear child stream');
        await click('Save Changes');
        expect(saves[0].delete_versions).toEqual([10, 20]);
        expect(saves[0].versions.map((v: any) => v.id)).toEqual([30]);
        expect(saves[0].structure[0].delete_versions).toEqual([70]);
        expect(saves[0].structure[0].versions.map((v: any) => v.id)).toEqual([80]);
    });

    it('saves a changed child language through the consumed canonical field', async () => {
        stored.structure[0].language_code = 'de';
        stored.structure[0].status = 'draft';
        await renderContent();
        await click('Change child language');
        await click('Save Changes');
        expect(saves[0].structure[0]).toMatchObject({
            item_id: 45,
            status: 'draft',
            language_code: 'fr',
        });
        expect(saves[0].structure[0]).not.toHaveProperty('language');
    });

    it('refuses save while a manual draft is invalid', async () => {
        await renderContent();
        await click('Invalid manual draft');
        await click('Save Changes');
        expect(saves).toEqual([]);
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('valid 11-character'),
            'error',
        );
    });

    it('resets deletion ownership on loading another item with no versions field', async () => {
        mockTypes.push({
            id: 8,
            slug: 'chapter',
            logical_archetype: 'unit',
            media_type: 'document',
            is_subsidiary: 1,
        });
        await renderContent();
        stored = nativeEditorItem(8, {
            id: 24,
            title: 'Other unit',
            content_revision: 8,

            parent_id: 100,
            is_recommendation: false,
            status: 'publish',
        });
        mockId = '24';
        await act(async () => root.render(<ItemForm />));
        await click('Save Changes');
        expect(saves[0].delete_versions).toEqual([]);
        expect(saves[0].versions).toEqual([]);
    });

    it.each([
        ['edit', 'response'],
        ['create', 'response'],
        ['edit', 'authors'],
        ['create', 'authors'],
        ['edit', 'save'],
        ['create', 'save'],
    ])(
        'retains the operation identity after %s/%s failure and prevents another save',
        async (mode, reason) => {
            mockId = mode === 'create' ? '' : '23';
            const recoveryId = mode === 'create' ? 701 : 23;
            fetchMock.mockImplementation(async (options: any) => {
                if (options.method === 'POST') {
                    saves.push(options.data);
                    throw {
                        code:
                            reason === 'response'
                                ? 'item_save_response_failed'
                                : reason === 'authors'
                                  ? 'rest_item_relationship_save_failed'
                                  : 'media_version_not_found',
                        data:
                            reason === 'response'
                                ? { status: 500, item_id: recoveryId, save_committed: true }
                                : {
                                      status: reason === 'authors' ? 500 : 404,
                                      item_id: reason === 'authors' ? recoveryId : 999,
                                      recovery_item_id: recoveryId,
                                      save_state: 'partial_or_unverified',
                                      failed_step: reason,
                                  },
                    };
                }
                return stored;
            });
            await act(async () => root.render(<ItemForm />));
            if (mode === 'create') {
                await click('Choose event');
                await click('Set new title');
                await click('Next');
                await click('Stage archive');
                await click('Next');
                await click('Next');
                await click('Publish');
            } else {
                await click('Save Changes');
            }
            expect(saves).toHaveLength(1);
            const message =
                reason === 'response' ? 'The item was saved' : 'Some changes may have been saved';
            expect(mount.querySelector('[role="alert"]')?.textContent).toContain(message);
            expect(mockNotify).toHaveBeenCalledWith(expect.stringContaining(message), 'info');
            const saveButton = Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === (mode === 'create' ? 'Publish' : 'Save Changes'),
            );
            expect(saveButton?.disabled).toBe(true);
            await act(async () => saveButton!.click());
            expect(saves).toHaveLength(1);
            if (reason === 'response') {
                const session = window.freeLibrarySettings;
                if (!session) throw new Error('Missing recovery session fixture.');
                session.rest_nonce = 'new-recovery-nonce';
                await act(async () => root.render(<ItemForm />));
            }
            await click('Reopen item');
            expect(mockNavigate).toHaveBeenCalledWith(
                ...(mode === 'create' ? ['/edit-item/701', { replace: true }] : [0]),
            );
            mockId = '24';
            stored = { ...stored, id: 24, content_revision: 8 };
            await act(async () => root.render(<ItemForm />));
            expect(mount.querySelector('[role="alert"]')).toBeNull();
            const otherItemSave = Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Save Changes',
            );
            expect(otherItemSave?.disabled).toBe(false);
            expect(saves).toHaveLength(1);
        },
    );

    it.each(['response', 'authors', 'save'])(
        'retains the %s recovery guard with a malformed identity',
        async (reason) => {
            fetchMock.mockImplementation(async (options: any) => {
                if (options.method === 'POST') {
                    saves.push(options.data);
                    throw {
                        code:
                            reason === 'response'
                                ? 'item_save_response_failed'
                                : 'item_save_failed',
                        data:
                            reason === 'response'
                                ? { status: 500, item_id: '23', save_committed: true }
                                : {
                                      status: 500,
                                      item_id: 23,
                                      recovery_item_id: '23',
                                      save_state: 'partial_or_unverified',
                                      failed_step: reason,
                                  },
                    };
                }
                return stored;
            });
            await renderContent();
            await click('Save Changes');
            await click('Save Changes');
            expect(saves).toHaveLength(1);
            await click('Find item');
            expect(mockNavigate).toHaveBeenCalledWith('/my-library');
        },
    );

    it.each(['create', 'edit'])(
        'keeps %s recovery blocked when the root identity is missing or mismatched',
        async (mode) => {
            mockId = mode === 'create' ? '' : '23';
            fetchMock.mockImplementation(async (options: any) => {
                if (options.method === 'POST') {
                    saves.push(options.data);
                    throw {
                        code: 'item_save_failed',
                        data: {
                            status: 500,
                            item_id: 23,
                            recovery_item_id: mode === 'create' ? null : 24,
                            save_state: 'partial_or_unverified',
                            failed_step: 'save',
                        },
                    };
                }
                return stored;
            });
            await act(async () => root.render(<ItemForm />));
            if (mode === 'create') {
                await click('Choose event');
                await click('Set new title');
                await click('Next');
                await click('Stage archive');
                await click('Next');
                await click('Next');
                await click('Publish');
                await click('Publish');
            } else {
                await click('Save Changes');
                await click('Save Changes');
            }
            expect(saves).toHaveLength(1);
            expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
                'Some changes may have been saved',
            );
            await click('Find item');
            expect(mockNavigate).toHaveBeenCalledWith('/my-library');
        },
    );

    it('does not infer partial recovery from an unrelated failure envelope', async () => {
        const consoleError = jest.spyOn(console, 'error').mockImplementation(() => {});
        try {
            fetchMock.mockImplementation(async (options: any) => {
                if (options.method === 'POST') {
                    saves.push(options.data);
                    throw {
                        code: 'rest_item_relationship_save_failed',
                        data: { status: 500, item_id: 23, save_state: 'partial_or_unverified' },
                    };
                }
                return stored;
            });
            await renderContent();
            await click('Save Changes');
            expect(saves).toHaveLength(1);
            expect(mount.querySelector('[role="alert"]')).toBeNull();
            expect(mockNotify).toHaveBeenCalledWith(
                'Error saving item. Please try again.',
                'error',
            );
            const saveButton = Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Save Changes',
            );
            expect(saveButton?.disabled).toBe(false);
        } finally {
            consoleError.mockRestore();
        }
    });
});

describe('recommendation URL submission ownership', () => {
    beforeEach(() => {
        stored = nativeEditorItem(7, { ...stored, is_recommendation: 1 });
    });
    const url = (id: number, source: string, primary = false) =>
        nativeEditorVersion({
            id,
            source_type: 'url',
            source_value: source,
            file_type: 'url',
            version_role: 'main',
            is_primary: primary,
            language_code: 'en',
        });
    it('sends only the selected current URL and no inferred deletion for retained media/history', async () => {
        stored.versions = [
            subtitle,
            url(42, 'https://example.org/old'),
            url(43, 'https://example.org/selected', true),
            { ...url(44, 'https://example.org/history'), readiness_status: 'quarantined' },
        ];
        await renderContent();
        await click('Save Changes');
        expect(saves).toHaveLength(1);
        expect(saves[0].delete_versions).toEqual([]);
        expect(saves[0].versions).toEqual([
            expect.objectContaining({
                id: 43,
                source_type: 'url',
                source_value: 'https://example.org/selected',
                version_role: 'main',
                is_primary: 1,
            }),
        ]);
    });
    it.each([
        '',
        'javascript:alert(1)',
        'ftp://example.org/resource',
        'https://user:pass@example.org/resource',
        'not a URL',
    ])('refuses the selected invalid %p before writes', async (source) => {
        stored.versions = [url(42, source, true)];
        await renderContent();
        await click('Save Changes');
        expect(saves).toEqual([]);
        expect(mockNotify).toHaveBeenCalledWith(
            'Enter a valid HTTP or HTTPS recommendation link.',
            'error',
        );
    });
    it('does not submit a historical or non-URL row as a recommendation link', async () => {
        stored.versions = [
            archive,
            {
                ...url(42, 'https://example.org/history', true),
                source_metadata: { pdf_replacement: { replaced_by: 43 } },
            },
        ];
        await renderContent();
        await click('Save Changes');
        expect(saves).toEqual([]);
    });
});

describe('malformed successful save completion', () => {
    it.each([
        ['edit', null],
        ['edit', { id: 24, status: 'publish' }],
        ['edit', { id: 23, status: {} }],
        ['create', {}],
        ['create', { id: '701', status: 'draft' }],
        ['create', { id: 701 }],
    ])('retains %s recovery and blocks another save for %j', async (mode, response) => {
        mockId = mode === 'create' ? '' : '23';
        fetchMock.mockImplementation(async (options: any) => {
            if (options.method === 'POST') {
                saves.push(options.data);
                return response;
            }
            return stored;
        });
        await act(async () => root.render(<ItemForm />));
        if (mode === 'create') {
            await click('Choose event');
            await click('Set new title');
            await click('Next');
            await click('Stage archive');
            await click('Next');
            await click('Next');
        }
        const label = mode === 'create' ? 'Publish' : 'Save Changes';
        await click(label);
        expect(saves).toHaveLength(1);
        expect(mockNavigate).not.toHaveBeenCalled();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'Some changes may have been saved',
        );
        const saveButton = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === label,
        );
        expect(saveButton?.disabled).toBe(true);
        await click(label);
        expect(saves).toHaveLength(1);
        await click(mode === 'create' ? 'Find item' : 'Reopen item');
        expect(mockNavigate).toHaveBeenCalledWith(...(mode === 'create' ? ['/my-library'] : [0]));
    });
});
