import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';
import type { ArticleMetadata } from '../modals/articleSearchResults';
import type { BookPrefill } from '../modals/bookSearchResults';
import type { Author } from '../form/AuthorRepeater';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing ItemFormRevision fixture value.');
    return value;
}

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
const mockSettings = { prefix: 'free_library', features: {} };
let mockEditorId = '23';
let mockEditorParams = '';
const recommendationVersions = () => [
    nativeEditorVersion({
        id: (Number(mockEditorId) || 23) * 100 + 1,
        file_type: 'url',
        source_type: 'url',
        source_value: 'https://example.org/revision-fixture',
        version_role: 'main',
        is_primary: 1,
        language_code: 'en',
    }),
];
let mockBook: BookPrefill;
type DraftFields = {
    title: string;
    description: string;
    date_display: string;
    language: string;
    extent: string;
    identifier_1: string;
    date_end: string | null;
    extra_data: unknown;
};
let mockDetails: {
    formData: DraftFields;
    authors: Author[];
};
const mockArticle: ArticleMetadata = {
    openalex_id: 'https://openalex.org/W1',
    title: '',
    author_names: [],
    author: '',
    journal: '',
    volume: '',
    issue: '',
    pages: '',
    year: 1985,
    doi: '',
};
jest.mock('../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: true }),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('react-router-dom', () =>
    mockRouter({
        useParams: () => ({ id: mockEditorId }),
        useNavigate: () => mockNavigate,
        useSearchParams: () => [new URLSearchParams(mockEditorParams)],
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
jest.mock('../../services/apiCache', () => ({ getCachedApiResponse: () => Promise.resolve([]) }));
jest.mock('../modals/BookSearchModal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        onSelect,
        editorScope,
    }: {
        isOpen: boolean;
        editorScope: string;
        onSelect: (data: BookPrefill) => void;
    }) =>
        isOpen ? (
            <>
                <button data-book-scope={editorScope} onClick={() => onSelect(mockBook)}>
                    Select year-only book
                </button>
                <button
                    onClick={() =>
                        onSelect({
                            ...mockBook,
                            metadata: { ...mockBook.metadata, publication_date: '1984-05-12' },
                        })
                    }
                >
                    Select dated book
                </button>
            </>
        ) : null,
}));
jest.mock('../modals/ArticleSearchModal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        onSelect,
        editorScope,
    }: {
        isOpen: boolean;
        editorScope: string;
        onSelect: (data: ArticleMetadata) => void;
    }) =>
        isOpen ? (
            <button data-editor-scope={editorScope} onClick={() => onSelect(mockArticle)}>
                Select year-only article
            </button>
        ) : null,
}));
jest.mock('../modals/AIModeModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/WizardProgress', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TypeStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: ({
        isCatalogueOnly,
        onCatalogueOnlyChange,
    }: {
        isCatalogueOnly: boolean;
        onCatalogueOnlyChange: (value: boolean) => void;
    }) => (
        <>
            <input aria-label="Media editor local draft" defaultValue="" />
            <input
                id="revision-test-catalogue-only"
                type="checkbox"
                checked={isCatalogueOnly}
                onChange={(event) => onCatalogueOnlyChange(event.target.checked)}
            />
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
jest.mock('../wizard/DetailsStep', () => ({
    __esModule: true,
    default: ({
        formData,
        setFormData,
        authors,
        onOpenBookSearch,
        onOpenArticleSearch,
    }: {
        formData: DraftFields;
        setFormData: (value: { title: string }) => void;
        authors: Author[];
        onOpenBookSearch: () => void;
        onOpenArticleSearch: () => void;
    }) => {
        mockDetails = { formData, authors };
        return (
            <>
                <label htmlFor="revision-test-title">
                    Title
                    <input
                        id="revision-test-title"
                        value={formData.title}
                        onChange={(event) =>
                            setFormData({ ...formData, title: event.target.value })
                        }
                    />
                </label>
                <button onClick={onOpenBookSearch}>Find book</button>
                <button onClick={onOpenArticleSearch}>Find article</button>
                <input aria-label="Contributor editor local draft" defaultValue="" />
            </>
        );
    },
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<
    (options: {
        path?: string;
        method?: string;
        data?: unknown;
        headers?: Record<string, string>;
        signal?: AbortSignal;
    }) => Promise<unknown>
>;
let root: Root;
let mount: HTMLDivElement;
let revision: number | undefined;
let mockItemCover: { thumbnail_path?: string; image_url?: string; thumbnail_url?: string };
const saves: Record<string, unknown>[] = [];
beforeEach(() => {
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
        },
    });
    window.history.replaceState(null, '', '/');
    revision = 7;
    mockItemCover = {};
    mockEditorId = '23';
    mockEditorParams = '';
    mockBook = {
        metadata: {
            title: '',
            author_names: [],
            author: '',
            publication_date: '',
            year: 1984,
            isbn: '0913552747',
            isbn10: '0913552747',
            isbn13: '9780913552742',
            thumbnail_url: '',
            thumbnail_id: 0,
            infoLink: '',
            provider: 'google',
            publisher: '',
            description: '',
            page_count: '',
            language: '',
        },
        authors: null,
        detailsUnavailable: false,
    };
    Object.assign(mockArticle, {
        openalex_id: 'https://openalex.org/W1',
        title: '',
        author_names: [],
        author: '',
        journal: '',
        volume: '',
        issue: '',
        pages: '',
        year: 1985,
        doi: '',
    });
    saves.length = 0;
    jest.clearAllMocks();
    fetchMock.mockImplementation(async (options) => {
        if (options.method === 'POST') {
            saves.push(options.data as Record<string, unknown>);
            throw { code: 'item_revision_conflict', data: { status: 409, expected_revision: 8 } };
        }
        return nativeEditorItem(1, {
            id: 23,
            title: 'Stored title',
            content_revision: revision,

            is_recommendation: true,
            versions: recommendationVersions(),
            date_display: '1983',
            status: 'publish',
            ...mockItemCover,
        });
    });
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    jest.spyOn(console, 'error').mockImplementation(() => {});
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    jest.restoreAllMocks();
});
const clickSave = async () => {
    const button = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === 'Save Changes',
    );
    expect(button).toBeDefined();
    await act(async () => button!.click());
};

describe('root metadata read admission', () => {
    it.each([
        ['publisher', { text: 'not a text value' }],
        ['description', []],
        ['is_unlisted', '0'],
        ['extra_data', 'serialized extensions'],
    ])('refuses malformed %s and retries from a fresh metadata response', async (field, value) => {
        let metadata: Record<string, unknown> = { [String(field)]: value };
        fetchMock.mockImplementation(async (options) => {
            if (options.method === 'POST') {
                saves.push(options.data as Record<string, unknown>);
                return { id: 23, status: 'publish' };
            }
            return nativeEditorItem(1, {
                id: 23,
                title: 'Stored title',

                content_revision: 7,
                status: 'publish',
                is_recommendation: 1,
                versions: recommendationVersions(),
                ...metadata,
            });
        });
        await act(async () => root.render(<ItemForm />));
        expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
            'Could not load the item editor. Please try again.',
        );
        expect(mount.querySelector('#revision-test-title')).toBeNull();
        expect(saves).toHaveLength(0);

        const extra = [0, { preserved: false }];
        metadata = { title: 'Recovered metadata', extent: '0', date_end: null, extra_data: extra };
        const retry = required(
            Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Try again',
            ),
        );
        await act(async () => retry.click());
        expect(mount.querySelector('[role="alert"]')).toBeNull();
        expect(mockDetails.formData).toMatchObject({
            title: 'Recovered metadata',
            extent: '0',
            date_end: null,
        });
        expect(mockDetails.formData.extra_data).toBe(extra);
        await clickSave();
        expect(saves).toHaveLength(1);
        expect(saves[0]).toMatchObject({ item_title: 'Recovered metadata', extent: '0' });
        expect(saves[0]?.extra_data).toBe(extra);
    });
});

describe('observed editor read families', () => {
    it.each([
        'parent_id',
        'status',
        'terms',
        'collections',
        'authors',
        'versions',
        'structure',
        'auxiliary',
        'title',
        'is_unlisted',
        'extra_data',
        'recommendation_provider_url',
    ])('refuses a missing %s before editing and retries from a complete read', async (field) => {
        const metadata = nativeEditorItem(1, {
            title: 'Recovered item',
            is_recommendation: 1,
            versions: recommendationVersions(),
        });
        delete metadata[field];
        fetchMock.mockResolvedValue(metadata);
        await act(async () => root.render(<ItemForm />));
        expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
            'Could not load the item editor. Please try again.',
        );
        expect(mount.querySelector('#revision-test-title')).toBeNull();
        expect(saves).toHaveLength(0);
        fetchMock.mockResolvedValue(
            nativeEditorItem(1, {
                title: 'Recovered item',
                is_recommendation: 1,
                versions: recommendationVersions(),
            }),
        );
        const retry = required(
            Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Try again',
            ),
        );
        await act(async () => retry.click());
        expect(mount.querySelector('[role="alert"]')).toBeNull();
        expect(mockDetails.formData.title).toBe('Recovered item');
    });

    it('saves observed canonical term and collection IDs with the original nonce and revision', async () => {
        fetchMock.mockImplementation(async (options) => {
            if (options.method === 'POST') {
                saves.push(options.data as Record<string, unknown>);
                return { id: 23, status: 'draft' };
            }
            return nativeEditorItem(1, {
                title: 'A complete selection',
                parent_id: '9',
                content_revision: '7',
                status: 'draft',
                is_recommendation: 1,
                versions: recommendationVersions(),
                terms: {
                    type: [{ term_id: '1' }],
                    content_category: [{ term_id: '4' }, { term_id: 2 }],
                },
                collections: ['6', 7],
                type_term_id: 999,
                taxonomies: { type: 999, free_library_content_category: [999] },
            });
        });
        await act(async () => root.render(<ItemForm />));
        await clickSave();
        expect(saves).toHaveLength(1);
        expect(saves[0]).toMatchObject({
            expected_revision: 7,
            item_parent_id: 9,
            item_status: 'draft',
            taxonomies: { type: 1, content_category: [4, 2] },
            item_collections: [6, 7],
        });
        const write = fetchMock.mock.calls.find(([request]) => request.method === 'POST')?.[0];
        expect(write?.headers).toEqual({ 'X-WP-Nonce': 'fixture-editor-nonce' });
    });

    it('keeps saving blocked for a boolean revision without coalescing it to one', async () => {
        fetchMock.mockResolvedValue(
            nativeEditorItem(1, {
                title: 'An unavailable revision',
                content_revision: true,
                is_recommendation: 1,
                versions: recommendationVersions(),
            }),
        );
        await act(async () => root.render(<ItemForm />));
        const save = required(
            Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Save Changes',
            ),
        );
        await act(async () => save.click());
        expect(saves).toHaveLength(0);
        expect(mockNotify).toHaveBeenCalledWith(
            'The item revision could not be loaded. Open the editor again before saving.',
            'error',
        );
    });
});

describe('editor media read admission', () => {
    it.each([
        { thumbnail_path: { path: 'not a path' } },
        { image_url: [] },
        { versions: [nativeEditorVersion({ id: '2301suffix' })] },
        { versions: [nativeEditorVersion({ is_encrypted: 'false' })] },
        { versions: [nativeEditorVersion({ language_code: {} })] },
        { structure: [{ id: '45suffix' }] },
        { auxiliary: [null] },
    ])(
        'refuses malformed media before editing and retries without losing canonical state %j',
        async (media) => {
            fetchMock.mockResolvedValue(
                nativeEditorItem(1, {
                    title: 'Invalid media response',
                    is_recommendation: 1,
                    versions: recommendationVersions(),
                    ...media,
                }),
            );
            await act(async () => root.render(<ItemForm />));
            expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
                'Could not load the item editor. Please try again.',
            );
            expect(mount.querySelector('#revision-test-title')).toBeNull();
            expect(saves).toHaveLength(0);
            const opaque = { language: 'printed label', nested: [0, null, false] };
            fetchMock.mockImplementation(async (options) => {
                if (options.method === 'POST') {
                    saves.push(options.data as Record<string, unknown>);
                    return { id: 23, status: 'publish' };
                }
                return nativeEditorItem(1, {
                    title: 'Recovered media',
                    is_recommendation: 1,
                    thumbnail_path: 'public/items/23/cover.jpg',
                    image_url: '/cover.jpg',
                    versions: [
                        nativeEditorVersion({
                            id: '2301',
                            file_type: 'url',
                            source_type: 'url',
                            source_value: 'https://example.org/recovered',
                            is_encrypted: '0',
                            is_primary: '1',
                            source_metadata: opaque,
                        }),
                    ],
                });
            });
            const retry = required(
                Array.from(mount.querySelectorAll('button')).find(
                    (button) => button.textContent === 'Try again',
                ),
            );
            await act(async () => retry.click());
            expect(mount.querySelector('[role="alert"]')).toBeNull();
            expect(mockDetails.formData.title).toBe('Recovered media');
            await clickSave();
            expect(saves).toHaveLength(1);
            expect(saves[0]).toMatchObject({
                expected_revision: 7,
                thumbnail_path: 'public/items/23/cover.jpg',
                delete_versions: [],
                versions: [
                    {
                        id: 2301,
                        source_type: 'url',
                        source_value: 'https://example.org/recovered',
                        is_encrypted: 0,
                        language_code: null,
                        source_metadata: opaque,
                    },
                ],
            });
        },
    );
});

describe('canonical contributor relationship payloads', () => {
    it.each([null, '', '0', 'Printed credit', 'Literal \\ Credit'])(
        'retains credit %j and sends no shared-profile mutations',
        async (credit) => {
            fetchMock.mockImplementation(async (options) => {
                if (options.method === 'POST') {
                    saves.push(options.data as Record<string, unknown>);
                    return { id: 23, status: 'publish' };
                }
                return nativeEditorItem(1, {
                    title: 'Retained contributor',
                    is_recommendation: 1,
                    versions: recommendationVersions(),
                    authors: [
                        {
                            id: '22',
                            name: 'Canonical profile',
                            role: 'EDITOR',
                            display_name: credit,
                            author_type: 'custom',
                            network_user_id: '91',
                            bio: 'Profile biography',
                        },
                    ],
                });
            });
            await act(async () => root.render(<ItemForm />));
            expect(mockDetails.authors[0]?.display_name).toBe(credit);
            await clickSave();
            expect(saves).toHaveLength(1);
            expect(saves[0]?.authors).toEqual([
                { author_id: 22, role: 'editor', display_name: credit },
            ]);
        },
    );

    it.each(['identity', 'credit'])(
        'refuses a malformed contributor %s before metadata is applied',
        async (kind) => {
            const author: Record<string, unknown> = {
                id: '22',
                name: 'Canonical profile',
                role: 'Author',
                display_name: null,
            };
            if (kind === 'identity') author.id = '22tail';
            else delete author.display_name;
            fetchMock.mockResolvedValue(
                nativeEditorItem(1, {
                    title: 'Invalid contributor',
                    authors: [author],
                    is_recommendation: 1,
                    versions: recommendationVersions(),
                }),
            );
            await act(async () => root.render(<ItemForm />));
            expect(mount.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
            expect(mount.querySelector('#revision-test-title')).toBeNull();
            expect(saves).toHaveLength(0);
        },
    );
});

describe('editor revision conflicts', () => {
    it.each(
        [0, 1, 2, 3].flatMap((step) => ['draft', 'publish'].map((status) => ({ step, status }))),
    )(
        'preserves status, visibility and full payload when saving step $step as $status',
        async ({ step, status }) => {
            fetchMock.mockImplementation(async (options) => {
                if (options.method === 'POST') {
                    saves.push(options.data as Record<string, unknown>);
                    return { id: 23, status };
                }
                return nativeEditorItem(1, {
                    id: 23,
                    title: 'Original work',
                    description: 'Original description',

                    content_revision: 7,
                    status,
                    visibility: 'private',
                    access_level: 'members_only',
                    is_recommendation: true,
                    versions: recommendationVersions(),
                });
            });
            await act(async () => root.render(<ItemForm />));
            for (let i = 0; i < step; i += 1) {
                const next = required(
                    Array.from(mount.querySelectorAll('button')).find(
                        (candidate) => candidate.textContent === 'Next',
                    ),
                );
                await act(async () => next.click());
            }
            const save = required(
                Array.from(mount.querySelectorAll('button')).find(
                    (candidate) =>
                        candidate.textContent === (step === 3 ? 'Update' : 'Save Changes'),
                ),
            );
            await act(async () => save.click());
            expect(saves).toHaveLength(1);
            expect(saves[0]).toMatchObject({
                item_title: 'Original work',
                item_description: 'Original description',
                expected_revision: 7,
                item_status: status,
                visibility: 'private',
                access_level: 'members_only',
            });
        },
    );
    it.each([
        {
            importedId: 0,
            expectedId: 0,
            expectedPath: 'items/23/current-cover.jpg',
            expectedNotices: 1,
        },
        { importedId: 52, expectedId: 52, expectedPath: '', expectedNotices: 0 },
    ])(
        'retains the owned cover unless book prefill imported an attachment ($importedId)',
        async ({ importedId, expectedId, expectedPath, expectedNotices }) => {
            mockBook.metadata.thumbnail_id = importedId;
            mockBook.metadata.thumbnail_url = 'https://provider.invalid/book-cover.jpg';
            mockItemCover = {
                thumbnail_path: 'items/23/current-cover.jpg',
                image_url: 'https://library.invalid/current-cover.jpg',
                thumbnail_url: 'https://library.invalid/current-cover.jpg',
            };
            await act(async () => root.render(<ItemForm />));
            for (const text of ['Find book', 'Select year-only book']) {
                const button = required(
                    Array.from(mount.querySelectorAll('button')).find(
                        (candidate) => candidate.textContent === text,
                    ),
                );
                await act(async () => button.click());
            }
            await clickSave();
            expect(saves).toHaveLength(1);
            expect(required(saves[0])).toMatchObject({
                item_image_id: expectedId,
                thumbnail_path: expectedPath,
            });
            const notices = mockNotify.mock.calls.filter(
                ([message, kind]) =>
                    typeof message === 'string' &&
                    message.includes('current cover is unchanged') &&
                    kind === 'info',
            );
            expect(notices).toHaveLength(expectedNotices);
        },
    );

    it.each(['Contributor', 'Media'])(
        'remounts the %s child editor when the draft route changes, preserving it within one scope',
        async (kind) => {
            await act(async () => root.render(<ItemForm />));
            if (kind === 'Media') {
                const next = Array.from(mount.querySelectorAll('button')).find(
                    (candidate) => candidate.textContent?.trim() === 'Next',
                )!;
                await act(async () => next.click());
            }
            const selector = `input[aria-label="${kind} editor local draft"]`;
            const input = mount.querySelector<HTMLInputElement>(selector)!;
            expect(input).not.toBeNull();
            input.value = 'Old editor search';
            await act(async () => root.render(<ItemForm />));
            expect(mount.querySelector<HTMLInputElement>(selector)?.value).toBe(
                'Old editor search',
            );
            mockEditorParams = 'collection_id=99';
            await act(async () => root.render(<ItemForm />));
            if (kind === 'Media') {
                const next = required(
                    Array.from(mount.querySelectorAll('button')).find(
                        (candidate) => candidate.textContent?.trim() === 'Next',
                    ),
                );
                await act(async () => next.click());
            }
            expect(mount.querySelector<HTMLInputElement>(selector)?.value).toBe('');
        },
    );

    it('takes the authors of a catalogue and keeps the translator', async () => {
        fetchMock.mockResolvedValue(
            nativeEditorItem(1, {
                id: 23,
                title: 'Stored title',
                content_revision: 7,
                is_recommendation: true,
                versions: recommendationVersions(),
                status: 'publish',
                language_code: 'pl',
                authors: [
                    {
                        id: 21,
                        name: 'Wrong Author',
                        role: 'author',
                        display_name: null,
                        author_type: 'custom',
                    },
                    {
                        id: 22,
                        name: 'Tess Lator',
                        role: 'translator',
                        display_name: null,
                        author_type: 'custom',
                    },
                ],
            }),
        );
        mockEditorParams = 'type=book&parent_id=9&collection_id=4&group_slug=circle';
        mockBook.authors = [{ id: 11, name: 'Right Author', role: 'Author' }];
        await act(async () => root.render(<ItemForm />));
        for (const text of ['Find book', 'Select year-only book']) {
            const action = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            )!;
            await act(async () => action.click());
        }
        expect(mockDetails.authors.map(({ name }) => name)).toEqual(['Right Author', 'Tess Lator']);
    });

    it('applies the complete book prefill once, preserving names, HTML, unknown language and zero extent', async () => {
        mockBook.metadata = {
            ...mockBook.metadata,
            title: 'Literal <book>',
            author_names: ['Doe, 李', '0'],
            author: 'Do not split this',
            description: '<p>A <em>sanitized</em> description.</p>',
            publication_date: '1984-05',
            page_count: 0,
        };
        mockBook.authors = [
            { id: 11, name: 'Doe, 李', role: 'Author' },
            { name: '0', role: 'Author', type: 'custom' },
        ];
        await act(async () => root.render(<ItemForm />));
        const calls = fetchMock.mock.calls.length;
        for (const text of ['Find book', 'Select year-only book']) {
            const action = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            )!;
            await act(async () => action.click());
        }
        expect(mockDetails.formData).toMatchObject({
            title: 'Literal <book>',
            description: mockBook.metadata.description,
            date_display: '1984-05',
            language: 'und',
            extent: '0',
            identifier_1: '0913552747',
        });
        expect(mockDetails.authors).toEqual(mockBook.authors);
        expect(fetchMock).toHaveBeenCalledTimes(calls);
        expect(saves).toHaveLength(0);
        await clickSave();
        expect(required(saves[0])).toMatchObject({
            date_display: '1984-05',
            language: 'und',
            extent: '0',
        });
    });

    it('keeps existing language and credits when the book does not supply them and passes the whole editor scope', async () => {
        fetchMock.mockResolvedValue(
            nativeEditorItem(1, {
                id: 23,
                title: 'Stored title',
                content_revision: 7,

                is_recommendation: true,
                versions: recommendationVersions(),
                status: 'publish',
                language_code: 'pl',
                authors: [
                    {
                        id: 22,
                        name: 'Existing editor',
                        role: 'Editor',
                        display_name: null,
                        author_type: 'custom',
                    },
                ],
            }),
        );
        mockEditorParams = 'type=book&parent_id=9&collection_id=4&group_slug=circle';
        await act(async () => root.render(<ItemForm />));
        const retained = mockDetails.authors;
        const open = Array.from(mount.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'Find book',
        )!;
        await act(async () => open.click());
        expect(mount.querySelector('[data-book-scope]')?.getAttribute('data-book-scope')).toBe(
            JSON.stringify(['23', '', 'book', '9', '4']),
        );
        const selectBook = Array.from(mount.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'Select year-only book',
        )!;
        await act(async () => selectBook.click());
        expect(mockDetails.authors).toBe(retained);
        expect(mockDetails.formData.language).toBe('pl');
        expect(mockDetails.formData.title).toBe('Stored title');
    });

    it('retains an existing title and author credits when the selected article has none', async () => {
        fetchMock.mockResolvedValue(
            nativeEditorItem(1, {
                id: 23,
                title: 'Stored title',
                content_revision: 7,

                is_recommendation: true,
                versions: recommendationVersions(),
                date_display: '1983',
                status: 'publish',
                authors: [
                    {
                        id: 22,
                        name: 'Existing credit',
                        role: 'Editor',
                        display_name: null,
                        author_type: 'custom',
                    },
                ],
            }),
        );
        await act(async () => root.render(<ItemForm />));
        const retained = mockDetails.authors;
        expect(retained).toHaveLength(1);
        for (const text of ['Find article', 'Select year-only article']) {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            )!;
            await act(async () => button.click());
        }
        expect(mockDetails.formData.title).toBe('Stored title');
        expect(mockDetails.authors).toBe(retained);
        expect(mockDetails.authors[0]).toMatchObject({
            id: 22,
            name: 'Existing credit',
            role: 'Editor',
        });
        expect(saves).toHaveLength(0);
    });

    it('prefills canonical comma-containing author names and escaped provider text without a save', async () => {
        Object.assign(mockArticle, {
            title: '<img src=x onerror="bad()"> &amp;',
            journal: '<b>Journal</b>',
            author_names: ['Doe, 李', 'É & Co.'],
            author: 'Legacy projection must not be split',
            year: 0,
        });
        await act(async () => root.render(<ItemForm />));
        for (const text of ['Find article', 'Select year-only article']) {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            )!;
            await act(async () => button.click());
        }
        expect(mockDetails.authors).toEqual([
            { name: 'Doe, 李', role: 'Author', type: 'custom' },
            { name: 'É & Co.', role: 'Author', type: 'custom' },
        ]);
        expect(mockDetails.formData.title).toBe(mockArticle.title);
        expect(mockDetails.formData.date_display).toBe('0');
        const description = document.createElement('div');
        description.innerHTML = mockDetails.formData.description;
        expect(description.querySelectorAll('*')).toHaveLength(1);
        expect(description.firstElementChild?.tagName).toBe('EM');
        expect(description.textContent).toBe(
            'Doe, 李, É & Co. (0). <img src=x onerror="bad()"> &amp;. <b>Journal</b>.',
        );
        expect(saves).toHaveLength(0);
    });

    it('passes the complete draft route context to article lookup', async () => {
        mockEditorParams =
            'translation_of=5&type=article&parent_id=9&collection_id=4&group_slug=circle';
        await act(async () => root.render(<ItemForm />));
        const open = Array.from(mount.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'Find article',
        )!;
        await act(async () => open.click());
        expect(mount.querySelector('[data-editor-scope]')?.getAttribute('data-editor-scope')).toBe(
            JSON.stringify(['23', '', 'article', '9', '4']),
        );
        mockEditorId = '24';
        fetchMock.mockResolvedValueOnce(
            nativeEditorItem(1, {
                id: 24,
                title: 'Next item',
                content_revision: 7,
            }),
        );
        await act(async () => root.render(<ItemForm />));
        expect(mount.querySelector('[data-editor-scope]')).toBeNull();
        const reopen = required(
            Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === 'Find article',
            ),
        );
        await act(async () => reopen.click());
        expect(mount.querySelector('[data-editor-scope]')?.getAttribute('data-editor-scope')).toBe(
            JSON.stringify(['24', '', 'article', '9', '4']),
        );
    });

    it.each([
        ['Find book', 'Select year-only book', '1984'],
        ['Find book', 'Select dated book', '1984-05-12'],
        ['Find article', 'Select year-only article', '1985'],
    ])('keeps provider date precision after %s / %s', async (open, select, expectedDate) => {
        await act(async () => root.render(<ItemForm />));
        for (const text of [open, select]) {
            const button = Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === text,
            );
            expect(button).toBeDefined();
            await act(async () => button!.click());
        }
        await clickSave();
        expect(saves).toHaveLength(1);
        expect(required(saves[0]).date_display).toBe(expectedDate);
    });

    it('sends the loaded revision, retains the draft, and never adopts a conflict response revision', async () => {
        await act(async () => root.render(<ItemForm />));
        const input = mount.querySelector('input')!;
        act(() => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                input,
                'Unsaved draft',
            );
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await clickSave();
        expect(saves).toHaveLength(1);
        expect(required(saves[0])).toMatchObject({
            expected_revision: 7,
            item_title: 'Unsaved draft',
        });
        expect(required(saves[0]).date_display).toBe('1983');
        expect(input.value).toBe('Unsaved draft');
        expect(mockNavigate).not.toHaveBeenCalled();
        const alert = mount.querySelector('[role="alert"]')!;
        expect(alert.textContent).toContain('Your draft has been kept here');
        expect(alert.querySelector('a')?.target).toBe('_blank');
        await clickSave();
        expect(saves).toHaveLength(1);
    });

    it('refuses an existing-item save when the loaded revision is unavailable', async () => {
        revision = undefined;
        await act(async () => root.render(<ItemForm />));
        await clickSave();
        expect(saves).toHaveLength(0);
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('revision could not be loaded'),
            'error',
        );
    });
});

describe('owned save navigation', () => {
    const storedItem = () =>
        nativeEditorItem(1, {
            id: 23,
            title: 'Stored title',
            content_revision: 7,

            is_recommendation: true,
            versions: recommendationVersions(),
            status: 'publish',
        });
    const successfulSave = (collection: unknown) => {
        fetchMock.mockImplementation(async (options) => {
            if (options.method === 'POST') return { id: 23, status: 'publish' };
            if (options.path === 'collections/4?navigation_only=true') return collection;
            return storedItem();
        });
    };
    it.each(['collection_id=4', 'collection_id=4&group_slug=obsolete-untrusted-slug'])(
        'uses the authorized collection destination for %s',
        async (params) => {
            mockEditorParams = params;
            successfulSave({
                id: '4',
                group_library_url: window.location.origin + '/#group-library',
                permalink: '/#local-collection',
            });
            await act(async () => root.render(<ItemForm />));
            await clickSave();
            expect(window.location.hash).toBe('#group-library');
            expect(mockNavigate).not.toHaveBeenCalled();
            expect(fetchMock).toHaveBeenCalledWith(
                expect.objectContaining({
                    path: 'collections/4?navigation_only=true',
                    headers: { 'X-WP-Nonce': 'fixture-editor-nonce' },
                }),
            );
        },
    );
    it('returns to the local collection when host navigation is unavailable', async () => {
        mockEditorParams = 'collection_id=4';
        successfulSave({
            id: 4,
            group_library_url: 'https://other.test/group/',
            permalink: '/#local-collection',
        });
        await act(async () => root.render(<ItemForm />));
        await clickSave();
        expect(window.location.hash).toBe('#local-collection');
        expect(mockNavigate).not.toHaveBeenCalled();
    });
    it.each(['unavailable', 'wrong-identity', 'slug-only'])(
        'preserves successful save navigation for %s metadata',
        async (mode) => {
            mockEditorParams = mode === 'slug-only' ? 'group_slug=old-group' : 'collection_id=4';
            fetchMock.mockImplementation(async (options) => {
                if (options.method === 'POST') return { id: 23, status: 'publish' };
                if (options.path === 'collections/4?navigation_only=true') {
                    if (mode === 'unavailable') throw new Error('Synthetic collection refusal.');
                    return { id: 9, group_library_url: window.location.origin + '/#wrong-group' };
                }
                return storedItem();
            });
            await act(async () => root.render(<ItemForm />));
            await clickSave();
            expect(mockNavigate).toHaveBeenCalledWith('/');
            expect(window.location.hash).toBe('');
            expect(mockNotify).not.toHaveBeenCalled();
        },
    );
    it.each(['scope', 'unmount', 'principal', 'nonce'])(
        'discards a completed save after its %s owner changes',
        async (change) => {
            mockEditorParams = 'collection_id=4';
            let finish: ((value: unknown) => void) | undefined;
            let signal: AbortSignal | undefined;
            fetchMock.mockImplementation(async (options) => {
                if (options.method === 'POST') {
                    signal = options.signal;
                    return new Promise((resolve) => {
                        finish = resolve;
                    });
                }
                return storedItem();
            });
            await act(async () => root.render(<ItemForm />));
            await clickSave();
            expect(finish).toBeDefined();
            if (change === 'scope') {
                mockEditorParams = 'collection_id=5';
                await act(async () => root.render(<ItemForm />));
            } else if (change === 'unmount') {
                await act(async () => root.render(null));
            } else if (change === 'principal') {
                window.freeLibrarySettings!.user_id = 8;
            } else {
                window.freeLibrarySettings!.rest_nonce = 'changed-fixture-nonce';
            }
            await act(async () => required(finish)({ id: 23, status: 'publish' }));
            expect(mockNavigate).not.toHaveBeenCalled();
            expect(mockNotify).not.toHaveBeenCalled();
            expect(
                fetchMock.mock.calls.some(([options]) => options.path?.startsWith('collections/')),
            ).toBe(false);
            expect(signal?.aborted).toBe(change === 'scope' || change === 'unmount');
            const credentialChanged = change === 'principal' || change === 'nonce';
            expect(
                mount.textContent?.includes(
                    'Your sign-in changed. Reopen the editor before saving.',
                ),
            ).toBe(credentialChanged);
            expect(mount.textContent?.includes('Saving…')).toBe(false);
        },
    );
    it.each(['translation', 'pending'])(
        'preserves %s save navigation and ignores creation-only hints when editing',
        async (mode) => {
            mockEditorParams =
                'collection_id=4' + (mode === 'translation' ? '&translation_of=5' : '');
            fetchMock.mockImplementation(async (options) => {
                if (options.method === 'POST')
                    return { id: 23, status: mode === 'pending' ? 'pending' : 'publish' };
                if (options.path === 'collections/4?navigation_only=true')
                    return { id: 4, permalink: '/#local-collection' };
                return storedItem();
            });
            await act(async () => root.render(<ItemForm />));

            await clickSave();
            expect(mockNavigate.mock.calls).toEqual(
                mode === 'translation' ? [] : [['/my-library?view=drafts']],
            );
            expect(window.location.hash).toBe(mode === 'translation' ? '#local-collection' : '');
            const post = required(
                fetchMock.mock.calls.find(([options]) => options.method === 'POST'),
            )[0];
            expect(post.data).toMatchObject({ translation_of: null, item_title: 'Stored title' });
        },
    );
    it('requires reopening before editing when the current credential is unavailable', async () => {
        successfulSave(null);
        window.freeLibrarySettings!.rest_nonce = '';
        await act(async () => root.render(<ItemForm />));
        expect(
            Array.from(mount.querySelectorAll('button')).some(
                (button) => button.textContent === 'Save Changes',
            ),
        ).toBe(false);
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'Your sign-in changed. Reopen the editor before saving.',
        );
        expect(fetchMock.mock.calls.some(([options]) => options.method === 'POST')).toBe(false);
        expect(mockNotify).not.toHaveBeenCalled();
        expect(mockNavigate).not.toHaveBeenCalled();
    });
    it('allows only one in-flight save before the button becomes disabled', async () => {
        let finish: ((value: unknown) => void) | undefined;
        fetchMock.mockImplementation(async (options) => {
            if (options.method === 'POST')
                return new Promise((resolve) => {
                    finish = resolve;
                });
            return storedItem();
        });
        await act(async () => root.render(<ItemForm />));
        const button = required(
            Array.from(mount.querySelectorAll('button')).find(
                (candidate) => candidate.textContent === 'Save Changes',
            ),
        );
        await act(async () => {
            button.click();
            button.click();
        });
        expect(fetchMock.mock.calls.filter(([options]) => options.method === 'POST')).toHaveLength(
            1,
        );
        await act(async () => required(finish)({ id: 23, status: 'publish' }));
        expect(mockNavigate).toHaveBeenCalledTimes(1);
    });
    it('does not navigate when credentials change during the destination read', async () => {
        mockEditorParams = 'collection_id=4';
        let finish: ((value: unknown) => void) | undefined;
        fetchMock.mockImplementation(async (options) => {
            if (options.method === 'POST') return { id: 23, status: 'publish' };
            if (options.path === 'collections/4?navigation_only=true')
                return new Promise((resolve) => {
                    finish = resolve;
                });
            return storedItem();
        });
        await act(async () => root.render(<ItemForm />));
        await clickSave();
        expect(finish).toBeDefined();
        window.freeLibrarySettings!.rest_nonce = 'changed-fixture-nonce';
        await act(async () =>
            required(finish)({
                id: 4,
                group_library_url: window.location.origin + '/#stale-group',
            }),
        );
        expect(mount.textContent).toContain(
            'Your sign-in changed. Reopen the editor before saving.',
        );
        expect(mount.textContent).not.toContain('Saving…');
        expect(window.location.hash).toBe('');
        expect(mockNavigate).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
    });
});

it('names the several people whom a typed name could mean', async () => {
    const native = fetchMock.getMockImplementation();
    fetchMock.mockImplementation(async (options) => {
        if (options.method !== 'POST') return native?.(options);
        throw {
            code: 'author_name_ambiguous',
            message: 'x',
            data: { status: 409, name: 'J. Carter', people: [] },
        };
    });
    await act(async () => root.render(<ItemForm />));
    await clickSave();
    expect(mockNotify).toHaveBeenCalledWith(
        'Nothing was saved. Several people here are called “J. Carter”. Choose the one who is meant, then save again.',
        'error',
    );
});
