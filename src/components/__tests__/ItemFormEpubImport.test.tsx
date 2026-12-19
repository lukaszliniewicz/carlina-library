import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';
import type { SmartUploadResult } from '../../utils/uploadRecords';
import { readAIImport, type ConfiguredAIImport } from '../modals/aiImportData';
import { authorReply, authorRow } from '../modals/test-fixtures/bookLookupFixtures';

const mockNotify = jest.fn();
const mockSettings = { prefix: 'free_library', features: {} };
const mockTypes = [{ id: 5, slug: 'book', media_type: 'document' }];
let mockUpload: SmartUploadResult;
let mockAIData: ConfiguredAIImport;
let mockOpaqueExtra: unknown;
let mockAuthorReply: ReturnType<typeof authorReply> | Promise<ReturnType<typeof authorReply>>;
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
        useParams: () => ({}),
        useNavigate: () => jest.fn(),
        useSearchParams: () => [new URLSearchParams('type=book')],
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
jest.mock('../modals/AIModeModal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        onDataParsed,
    }: {
        isOpen: boolean;
        onDataParsed: (data: ConfiguredAIImport) => void;
    }) =>
        isOpen ? (
            <button onClick={() => onDataParsed(mockAIData)}>Apply pasted metadata</button>
        ) : null,
}));
jest.mock('../wizard/WizardProgress', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TypeStep', () => ({ __esModule: true, default: () => null }));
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
    default: ({ onEpubUploadComplete, onRemoveEpub, setFormData, epubExtraction }: any) => (
        <>
            <button onClick={() => onEpubUploadComplete(mockUpload)}>Import EPUB</button>
            <button onClick={onRemoveEpub}>Remove EPUB</button>
            <p data-testid="epub-cleanup-warning">{epubExtraction?.warnings?.[0]?.message}</p>
            <button
                onClick={() =>
                    setFormData((previous: { extra_data?: unknown }) => ({
                        ...previous,
                        extra_data: mockOpaqueExtra,
                    }))
                }
            >
                Seed opaque extension
            </button>
        </>
    ),
}));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: ({ thumbnail, setThumbnail, fileFormats }: any) => (
        <>
            <output>{JSON.stringify({ thumbnail, fileFormats })}</output>
            <button onClick={() => setThumbnail({ id: 8, url: '/custom.jpg' })}>
                Choose custom cover
            </button>
        </>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<(options: any) => Promise<any>>;
let root: Root;
let mount: HTMLDivElement;
let saves: any[];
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
    saves = [];
    mockAuthorReply = authorReply([]);
    mockOpaqueExtra = null;
    mockAIData = {
        ...readAIImport('{"title":"Imported title"}', new Set()),
        type_term_id: '5',
        parent_id: '',
    };
    mockUpload = {
        file_id: 42,
        original_filename: 'essays.epub',
        thumbnail_path: 'public/covers/epub-cover.jpg',
        thumbnail_url: '/epub-cover.jpg',
        extracted_metadata: {
            status: 'complete',
            metadata: {
                title: 'Collected Essays',
                authors: [{ name: 'A. Writer', role: 'aut' }],
                language: 'en',
            },
        },
    };
    fetchMock.mockImplementation(async (options: any) => {
        if (options.path?.startsWith('authors?')) {
            const reply = await mockAuthorReply;
            return options.parse === false ? reply : reply.json();
        }
        if (options.path === 'items' && options.method === 'POST') {
            saves.push(options.data);
            return { id: 77, status: 'draft' };
        }
        if (options.path === 'uploads/staged-file/42' && options.method === 'DELETE')
            return { deleted: true, file_id: 42 };
        return [];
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
    const button = Array.from(mount.querySelectorAll('button')).find((b) => b.textContent === text);
    expect(button).toBeDefined();
    await act(async () => button!.click());
};
const render = async () => {
    await act(async () => root.render(<ItemForm />));
};
const save = async () => {
    for (let i = 0; i < 3; i++) await click('Next');
    await click('Save Draft');
};

test('the details-page EPUB becomes the saved asset and embedded cover', async () => {
    await render();
    await click('Import EPUB');
    await save();
    expect(saves).toHaveLength(1);
    expect(saves[0]).toMatchObject({
        item_title: 'Collected Essays',
        thumbnail_path: mockUpload.thumbnail_path,
        authors: [expect.objectContaining({ name: 'A. Writer', role: 'author' })],
        versions: [expect.objectContaining({ id: 42, file_type: 'epub', language_code: 'en' })],
    });
});

test('missing metadata and cover do not discard the EPUB asset', async () => {
    mockUpload = { file_id: 42, original_filename: 'essays.epub' };
    // Fill the required title via a successful extraction, then retain it when
    // the second extraction is unavailable.
    await render();
    mockUpload.extracted_metadata = { status: 'partial', metadata: { title: 'Manual details' } };
    await click('Import EPUB');
    delete mockUpload.extracted_metadata;
    await click('Import EPUB');
    await save();
    expect(saves[0].versions).toHaveLength(1);
    expect(saves[0].versions[0].id).toBe(42);
    expect(saves[0].thumbnail_path).toBe('');
});

test('removing an imported EPUB preserves a subsequently chosen cover', async () => {
    await render();
    await click('Import EPUB');
    await click('Next');
    await click('Choose custom cover');
    await click('Back');
    await click('Remove EPUB');
    expect(mount.querySelector('[data-testid="epub-cleanup-warning"]')?.textContent).toBe('');
    await click('Next');
    const state = JSON.parse(mount.querySelector('output')!.textContent!);
    expect(state.fileFormats).toEqual([]);
    expect(state.thumbnail.id).toBe(8);
    expect(fetchMock).toHaveBeenCalledWith({
        path: 'uploads/staged-file/42',
        method: 'DELETE',
        headers: { 'X-WP-Nonce': 'fixture-editor-nonce' },
    });
});

test('EPUB author lookup uses one complete visible match with canonical identity and original nonce', async () => {
    mockAuthorReply = authorReply([authorRow('A. Writer', '11')]);
    await render();
    await click('Import EPUB');
    await save();
    expect(saves[0].authors).toEqual([
        { author_id: 11, display_name: 'A. Writer', role: 'author' },
    ]);
    expect(fetchMock).toHaveBeenCalledWith(
        expect.objectContaining({
            path: 'authors?search=A.+Writer&per_page=100&page=1',
            parse: false,
            headers: { 'X-WP-Nonce': 'fixture-editor-nonce' },
        }),
    );
});

test.each([
    [
        'ambiguous exact names',
        authorReply([authorRow('A. Writer', 11), authorRow('A. Writer', 12)]),
    ],
    ['incomplete result page', authorReply([authorRow('A. Writer', 11)], '101', '2')],
    ['malformed canonical ID', authorReply([authorRow('A. Writer', -3)])],
])('EPUB %s retains embedded metadata without guessing an author ID', async (_case, reply) => {
    mockAuthorReply = reply;
    await render();
    await click('Import EPUB');
    await save();
    expect(saves[0].authors).toEqual([
        expect.objectContaining({
            name: 'A. Writer',
            display_name: 'A. Writer',
            role: 'author',
            type: 'custom',
        }),
    ]);
    expect(saves[0].authors[0].author_id).toBeUndefined();
    expect(saves[0].versions).toEqual([expect.objectContaining({ id: 42 })]);
    expect(saves[0].thumbnail_path).toBe(mockUpload.thumbnail_path);
});

test.each(['removed', 'replaced', 'principal', 'endpoint'] as const)(
    'an EPUB import that is %s stops author lookups and cannot attach its late cover',
    async (change) => {
        let release: ((value: ReturnType<typeof authorReply>) => void) | undefined;
        mockAuthorReply = new Promise((resolve) => {
            release = resolve;
        });
        mockUpload.extracted_metadata = {
            status: 'complete',
            metadata: {
                title: 'Metadata before lookup',
                authors: [
                    { name: 'First Person', role: 'aut' },
                    { name: 'Second Person', role: 'edt' },
                ],
            },
        };
        await render();
        await click('Import EPUB');
        if (change === 'removed') {
            await click('Remove EPUB');
        } else if (change === 'replaced') {
            mockUpload = {
                file_id: 43,
                original_filename: 'new.epub',
                thumbnail_path: 'public/covers/new.jpg',
                thumbnail_url: '/new.jpg',
            };
            await click('Import EPUB');
        } else {
            const settings = window.freeLibrarySettings;
            if (!settings) throw new Error('Missing original fixture session.');
            if (change === 'principal') {
                settings.user_id = 8;
                settings.rest_nonce = 'changed-session';
            } else settings.rest_url = 'https://other.example/wp-json/free-library/v1/';
        }
        if (!release) throw new Error('Missing held author response.');
        await act(async () => release!(authorReply([authorRow('First Person', 11)])));
        const lookups = fetchMock.mock.calls.filter(([request]) =>
            request.path?.startsWith('authors?'),
        );
        expect(lookups).toHaveLength(1);
        let projection: { ids: number[]; cover: string | undefined } | null = null;
        if (change === 'removed' || change === 'replaced') {
            await click('Next');
            const state = JSON.parse(mount.querySelector('output')!.textContent!);
            projection = {
                ids: state.fileFormats.map((row: { id: number }) => row.id),
                cover: state.thumbnail?.path,
            };
        }
        expect(projection).toEqual(
            change === 'removed'
                ? { ids: [], cover: undefined }
                : change === 'replaced'
                  ? { ids: [42, 43], cover: 'public/covers/new.jpg' }
                  : null,
        );
    },
);

test('AI metadata preserves accepted EPUB media, cover and authors when omitted from the import', async () => {
    await render();
    await click('Import EPUB');
    mockAIData = {
        ...readAIImport(
            JSON.stringify({
                title: 'Updated title',
                url: 'https://publisher.example/book',
                pages: 0,
            }),
            new Set(),
        ),
        type_term_id: '5',
        parent_id: '',
    };
    await click('AI Auto-Fill');
    await click('Apply pasted metadata');
    await save();
    expect(saves[0]).toMatchObject({
        item_title: 'Updated title',
        extent: '0',
        thumbnail_path: mockUpload.thumbnail_path,
        versions: [expect.objectContaining({ id: 42 })],
        authors: [expect.objectContaining({ name: 'A. Writer' })],
    });
});

test('AI structured authors reach the ordinary writer without accepting claimed identities', async () => {
    await render();
    await click('Import EPUB');
    mockAIData = {
        ...readAIImport(
            JSON.stringify({
                authors: [
                    {
                        name: 'Jane Doe',
                        first_name: 'Jane',
                        last_name: 'Doe',
                        birth_year: 1900,
                        bio_summary: 'Biography',
                        id: 999,
                        network_user_id: 7,
                    },
                ],
            }),
            new Set(),
        ),
        type_term_id: '5',
        parent_id: '',
    };
    await click('AI Auto-Fill');
    await click('Apply pasted metadata');
    await save();
    expect(saves[0].authors).toEqual([
        expect.objectContaining({
            name: 'Jane Doe',
            first_name: 'Jane',
            last_name: 'Doe',
            date_of_birth: '1900',
            bio: 'Biography',
            type: 'custom',
        }),
    ]);
    expect(saves[0].authors[0].author_id).toBeUndefined();
    expect(saves[0].authors[0].network_user_id).toBeUndefined();
});

test('AI recommendation links acquire a fresh source while accepted canonical media remains in the draft', async () => {
    await render();
    await click('Import EPUB');
    mockAIData = {
        ...readAIImport(
            JSON.stringify({
                url: 'https://publisher.example/recommendation',
                recommendation_reason: 'A review',
            }),
            new Set(),
        ),
        type_term_id: '5',
        parent_id: '',
    };
    await click('AI Auto-Fill');
    await click('Apply pasted metadata');
    await click('Next');
    const state = JSON.parse(mount.querySelector('output')!.textContent!);
    expect(state.fileFormats).toEqual([
        expect.objectContaining({
            source_type: 'url',
            source_value: 'https://publisher.example/recommendation',
            is_primary: 1,
        }),
        expect.objectContaining({ id: 42, format: 'epub' }),
    ]);
    expect(state.fileFormats[0].id).toBeUndefined();
    expect(state.thumbnail.path).toBe(mockUpload.thumbnail_path);
});

test.each([
    { extra: [0, false, { nested: null }] },
    { extra: { nested: [0, false, null], edition: 'Old' } },
    { extra: null },
])('AI omission retains the exact opaque extension container %#', async ({ extra }) => {
    mockOpaqueExtra = extra;
    await render();
    await click('Import EPUB');
    await click('Seed opaque extension');
    await click('AI Auto-Fill');
    await click('Apply pasted metadata');
    await save();
    expect(saves[0].extra_data).toEqual(extra);
});
test('an explicit AI edition edit retains unrelated opaque extension values', async () => {
    mockOpaqueExtra = {
        nested: [0, false, null],
        edition: 'Old',
        place_of_publication: 'Retained',
    };
    await render();
    await click('Import EPUB');
    await click('Seed opaque extension');
    mockAIData = { ...readAIImport('{"edition":0}', new Set()), type_term_id: '5', parent_id: '' };
    await click('AI Auto-Fill');
    await click('Apply pasted metadata');
    await save();
    expect(saves[0].extra_data).toEqual({
        nested: [0, false, null],
        edition: '0',
        place_of_publication: 'Retained',
    });
});

const cleanupFallback =
    'The EPUB was removed from the form, but its temporary server copy could not be cleaned up yet.';
test.each([
    null,
    [],
    {},
    { deleted: false, file_id: 42 },
    { deleted: true, file_id: 43 },
    { deleted: true, file_id: '42' },
])(
    'a malformed cancellation receipt %j leaves cleanup unconfirmed without replay',
    async (receipt) => {
        const original = fetchMock.getMockImplementation();
        if (!original) throw new Error('Missing original EPUB request fixture.');
        fetchMock.mockImplementation(async (options: Parameters<typeof apiFetch>[0]) => {
            if (options.path === 'uploads/staged-file/42' && options.method === 'DELETE')
                return receipt;
            return original(options);
        });
        await render();
        await click('Import EPUB');
        await click('Remove EPUB');
        expect(mount.querySelector('[data-testid="epub-cleanup-warning"]')?.textContent).toBe(
            cleanupFallback,
        );
        expect(
            fetchMock.mock.calls.filter(([request]) => request.path === 'uploads/staged-file/42'),
        ).toHaveLength(1);
    },
);

test.each([
    [null, cleanupFallback],
    [false, cleanupFallback],
    ['unstructured failure', cleanupFallback],
    [{ message: {} }, cleanupFallback],
    [{ message: [] }, cleanupFallback],
    [{ message: '   ' }, cleanupFallback],
    [{ message: '0' }, '0'],
    [new Error('Temporary copy retained'), 'Temporary copy retained'],
])('only presents admitted cleanup text for %j', async (failure, expected) => {
    const original = fetchMock.getMockImplementation();
    if (!original) throw new Error('Missing original EPUB request fixture.');
    fetchMock.mockImplementation(async (options: any) => {
        if (options.path === 'uploads/staged-file/42' && options.method === 'DELETE') throw failure;
        return original(options);
    });
    await render();
    await click('Import EPUB');
    await click('Remove EPUB');
    expect(mount.querySelector('[data-testid="epub-cleanup-warning"]')?.textContent).toBe(expected);
    await click('Next');
    const state = JSON.parse(mount.querySelector('output')!.textContent!);
    expect(state.fileFormats).toEqual([]);
    expect(state.thumbnail).toBeUndefined();
    expect(
        fetchMock.mock.calls.filter(([request]) => request.path === 'uploads/staged-file/42'),
    ).toHaveLength(1);
});

test.each(['newer import', 'principal', 'endpoint'])(
    'a delayed cleanup failure cannot replace %s state',
    async (change) => {
        let fail: ((error: unknown) => void) | undefined;
        const pending = new Promise<unknown>((_resolve, reject) => {
            fail = reject;
        });
        const original = fetchMock.getMockImplementation();
        if (!original) throw new Error('Missing original EPUB request fixture.');
        fetchMock.mockImplementation(async (options: any) => {
            if (options.path === 'uploads/staged-file/42' && options.method === 'DELETE')
                return pending;
            return original(options);
        });
        await render();
        await click('Import EPUB');
        await click('Remove EPUB');
        if (change === 'newer import') {
            mockUpload = {
                file_id: 43,
                original_filename: 'new.epub',
                extracted_metadata: { status: 'complete', metadata: { title: 'New import' } },
            };
            await click('Import EPUB');
        } else {
            const settings = window.freeLibrarySettings;
            if (!settings) throw new Error('Missing editor session.');
            if (change === 'principal') {
                settings.user_id = 8;
                settings.rest_nonce = 'changed-session';
            } else settings.rest_url = 'https://other.example/wp-json/free-library/v1/';
        }
        if (!fail) throw new Error('Missing pending cleanup rejection.');
        await act(async () => fail!(new Error('Old cleanup failure')));
        expect(mount.textContent).not.toContain('Old cleanup failure');
        let currentIds: number[] | null = null;
        if (change === 'newer import') {
            await click('Next');
            const state = JSON.parse(mount.querySelector('output')!.textContent!);
            currentIds = state.fileFormats.map((row: { id: number }) => row.id);
        }
        expect(currentIds).toEqual(change === 'newer import' ? [43] : null);
    },
);
