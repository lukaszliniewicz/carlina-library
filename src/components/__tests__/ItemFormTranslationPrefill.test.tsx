import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import {
    nativeEditorItem,
    nativeEditorVersion,
    nativeEditorMaterial,
} from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { categoryFixture } from '../../utils/categoryTestFixture';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import type { LibraryReadOptions } from '../../utils/libraryReadRequest';
import ItemForm from '../ItemForm';

const mockReadInputs: LibraryReadOptions[] = [];
const mockNotify = jest.fn();
const mockNavigate = jest.fn();
let mockEditorId: string | undefined;
let mockEditorParams = 'translation_of=11';
const mockSettings = { prefix: 'free_library', features: {} };
const mockTypes = [
    { id: 5, slug: 'book', media_type: 'document', logical_archetype: 'singular' },
    { id: 9, slug: 'course', media_type: 'document', logical_archetype: 'container' },
];
let mockRegistryRead: (path: string) => Promise<unknown>;
let mockItemSource: Record<string, unknown>;
let mockCategories: Record<string, unknown>[];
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
        Link: ({ to, children }: any) => <a href={to}>{children}</a>,
    }),
);
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: (options: LibraryReadOptions) => {
        mockReadInputs.push(options);
        return options.path.startsWith('taxonomies/')
            ? jest
                  .requireMock<{ getCachedApiResponse: (path: string) => Promise<unknown> }>(
                      '../../services/apiCache',
                  )
                  .getCachedApiResponse(options.path)
            : jest
                  .requireMock<{ default: (request: unknown) => Promise<unknown> }>(
                      '@wordpress/api-fetch',
                  )
                  .default(options);
    },
}));
jest.mock('../../services/apiCache', () => ({
    getCachedApiResponse: (path: string) => mockRegistryRead(path),
}));
jest.mock('../modals/BookSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/ArticleSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/AIModeModal', () => ({ __esModule: true, default: () => null }));
let mockWizardProps: { lockedSteps?: readonly number[]; canNavigate?: boolean } = {};
jest.mock('../wizard/WizardProgress', () => ({
    __esModule: true,
    default: (props: { lockedSteps?: readonly number[]; canNavigate?: boolean }) => {
        mockWizardProps = props;
        return null;
    },
}));
jest.mock('../wizard/TypeStep', () => ({
    __esModule: true,
    default: ({ onSelect }: any) => <button onClick={() => onSelect(5)}>Pick book</button>,
}));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: ({ setFileFormats, fileFormats, thumbnail, structure, auxiliary }: any) => (
        <>
            <output data-testid="content-state">
                {JSON.stringify({ fileFormats, thumbnail, structure, auxiliary })}
            </output>
            <button
                onClick={() =>
                    setFileFormats([
                        {
                            format: 'pdf',
                            source_type: 'url',
                            source_value: 'https://example.test/doc.pdf',
                        },
                    ])
                }
            >
                Add file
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
jest.mock('../wizard/DetailsStep', () => ({
    __esModule: true,
    default: ({ formData, authors }: any) => (
        <>
            <output data-testid="prefill-form">{JSON.stringify(formData)}</output>
            <output data-testid="prefill-authors">{JSON.stringify(authors)}</output>
        </>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<(options: any) => Promise<any>>;
let root: Root;
let mount: HTMLDivElement;
let createdPayloads: Record<string, unknown>[];

const sourceView = {
    id: 11,
    title: 'Source Work',
    description: 'Source description',
    terms: { type: [{ name: 'Book', slug: 'book' }] },
    tags: 'history, philosophy',
    access_level: 'default',
    collections: [19],
    references: [{ id: 20, title: 'Source citation' }],
    thumbnail_path: 'source/cover.jpg',
    versions: [{ id: 31, file_type: 'pdf', source_type: 'file', source_value: 'source.pdf' }],
    media_type: 'document',
    lms_managed: false,
    visibility: 'public',
    is_unlisted: false,
    post_to_activity: true,
    parent_id: 3,
    publisher: 'Source Publisher',
    identifier_1: 'ISBN-SOURCE',
    identifier_2: 'DOI-SOURCE',
    container_title: 'Source Journal',
    part_detail_1: 'Vol 1',
    part_detail_2: 'No 2',
    extent: '300pp',
    date_display: '2020-01-01',
    submission_reason: 'source reason',
    extra_data: { bibliography_provenance: { prepared_by: 'Someone' } },
    authors_full: [
        {
            id: 21,
            name: 'Ada Author',
            display_name: 'Ada Author',
            role: 'author',
            author_type: 'custom',
        },
        {
            id: 22,
            name: 'T. Ranslator',
            display_name: 'T. Ranslator',
            role: 'translator',
            author_type: 'custom',
        },
        {
            id: 23,
            name: 'C. Ompiler',
            display_name: 'C. Ompiler',
            role: 'compiler',
            author_type: 'custom',
        },
        {
            id: 24,
            name: 'E. Ditor',
            display_name: 'E. Ditor',
            role: 'editor',
            author_type: 'custom',
        },
    ],
};

beforeEach(() => {
    mockEditorId = undefined;
    mockEditorParams = 'translation_of=11';
    mockItemSource = sourceView;
    mockCategories = [];
    mockRegistryRead = (path) =>
        Promise.resolve(
            path.includes('taxonomies/type/terms')
                ? mockTypes.map((type) => mockNativeType(type))
                : mockCategories,
        );
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
        },
    });
    createdPayloads = [];
    mockReadInputs.length = 0;
    jest.clearAllMocks();
    fetchMock.mockImplementation(async (options: any) => {
        if (String(options.path).includes('context=edit')) {
            throw {
                code: 'rest_forbidden',
                message: 'You do not have permission to edit this item.',
            };
        }
        if (options.method === 'POST' && options.path === 'items') {
            createdPayloads.push(options.data as Record<string, unknown>);
            return { id: 77, status: 'draft' };
        }
        if (String(options.path).startsWith('items/11')) return { ...mockItemSource };
        throw new Error(`unexpected ${options.method || 'GET'} ${options.path}`);
    });
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    jest.spyOn(console, 'error').mockImplementation(() => undefined);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    jest.restoreAllMocks();
});

const renderForm = async () => {
    await act(async () => {
        root.render(<ItemForm />);
    });
    await act(async () => undefined);
};

const formJson = () =>
    JSON.parse(mount.querySelector('[data-testid="prefill-form"]')?.textContent || '{}');
const authorsJson = (): any[] =>
    JSON.parse(mount.querySelector('[data-testid="prefill-authors"]')?.textContent || '[]');

describe('new-translation prefill from a readable source', () => {
    test('source loads through the metadata context, never the edit context', async () => {
        await renderForm();
        const paths = fetchMock.mock.calls.map((call) => String((call[0] as any).path));
        expect(paths).toContain('items/11?hierarchy=omit');
        expect(paths.filter((path) => path.includes('context=edit'))).toHaveLength(0);
        expect(formJson().title).toContain('Source Work');
        expect(mockWizardProps.lockedSteps).toEqual([0]);
    });

    test('resolves public source categories against the loaded category registry and saves their IDs', async () => {
        mockItemSource = {
            ...sourceView,
            terms: {
                type: [{ name: 'Book', slug: 'book' }],
                content_category: [
                    { name: 'History', slug: 'history' },
                    { name: 'Research', slug: 'research' },
                ],
            },
        };
        mockCategories = [
            categoryFixture({ id: 7, name: 'History', slug: 'history' }),
            categoryFixture({ id: 8, name: 'Research', slug: 'research' }),
        ];
        await renderForm();
        for (let step = 0; step < 3; step += 1) {
            const nextButton = Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Next',
            );
            expect(nextButton).toBeDefined();
            await act(async () => {
                nextButton!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
            });
            if (step === 0) {
                const addFile = Array.from(mount.querySelectorAll('button')).find(
                    (button) => button.textContent === 'Add file',
                );
                if (!addFile) throw new Error('The prefill step requires the Add file control.');
                await act(async () => {
                    addFile!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
                });
            }
        }
        const draftButton = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Save Draft',
        )!;
        await act(async () => {
            draftButton.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        });
        expect(createdPayloads).toHaveLength(1);
        expect(createdPayloads[0]?.taxonomies).toMatchObject({
            content_category: [7, 8],
        });
    });

    test('clears source-specific facts while keeping type and author/compiler credits', async () => {
        await renderForm();
        // Advance past the type step so DetailsStep renders the draft.
        await act(async () => {
            mount
                .querySelector('button')!
                .dispatchEvent(new MouseEvent('click', { bubbles: true }));
        });
        const form = formJson();
        expect(String(form.type_term_id)).toBe('5');
        expect(form.publisher).toBe('');
        expect(form.identifier_1).toBe('');
        expect(form.identifier_2).toBe('');
        expect(form.container_title).toBe('');
        expect(form.extent).toBe('');
        expect(form.date_display).toBe('');
        expect(form.parent_id).toBe('');
        expect(form.language).toBe('');
        expect(form.submission_reason).toBe('');
        expect(form.extra_data).toEqual({});
        expect(form.post_to_activity).toBe(false);

        const authors = authorsJson();
        const roles = authors.map((author) => `${author.name}:${author.role}`);
        expect(roles).toContain('Ada Author:author');
        expect(roles).toContain('C. Ompiler:compiler');
        expect(roles.some((role) => role.includes('T. Ranslator'))).toBe(false);
        expect(roles.some((role) => role.includes('E. Ditor'))).toBe(false);
        expect(authors.find((author) => author.name === 'Ada Author')?.id).toBe(21);
    });

    test.each([0, 4])(
        'defaults to draft with no announcement and only the explicit destination %s',
        async (collectionId) => {
            mockEditorParams = `translation_of=11${collectionId ? `&collection_id=${collectionId}` : ''}`;
            await renderForm();
            await act(async () => {
                mount
                    .querySelector('button')!
                    .dispatchEvent(new MouseEvent('click', { bubbles: true }));
            });
            for (let step = 0; step < 3; step += 1) {
                const nextButton = Array.from(mount.querySelectorAll('button')).find(
                    (button) => button.textContent === 'Next',
                );
                expect(nextButton).toBeDefined();
                await act(async () => {
                    nextButton!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
                });
                if (step === 0) {
                    const addFile = Array.from(mount.querySelectorAll('button')).find(
                        (button) => button.textContent === 'Add file',
                    );
                    if (!addFile)
                        throw new Error('The prefill step requires the Add file control.');
                    await act(async () => {
                        addFile!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
                    });
                }
            }
            const draftButton = Array.from(mount.querySelectorAll('button')).find(
                (button) => button.textContent === 'Save Draft',
            )!;
            await act(async () => {
                draftButton.dispatchEvent(new MouseEvent('click', { bubbles: true }));
            });

            expect(createdPayloads).toHaveLength(1);
            expect(createdPayloads[0]).toMatchObject({
                item_status: 'draft',
                translation_of: '11',
                post_to_activity: false,
                language_code: 'und',
                item_collections: collectionId ? [collectionId] : [],
                visibility: collectionId ? 'private' : 'public',
                is_unlisted: collectionId > 0,
                item_parent_id: '',
                auxiliary: [],
                delete_authors: [],
                tags: ['history', 'philosophy'],
            });
            expect(createdPayloads[0]).not.toHaveProperty('item_tags');
            expect(createdPayloads[0]).not.toHaveProperty('delete_related_materials');
            expect(createdPayloads[0]?.authors).toEqual([
                expect.objectContaining({ author_id: 21, role: 'author' }),
                expect.objectContaining({ author_id: 23, role: 'compiler' }),
            ]);
            expect(createdPayloads[0]).not.toHaveProperty('references');
            expect(createdPayloads[0]).not.toHaveProperty('reference_additions');
            expect(createdPayloads[0]).not.toHaveProperty('related_materials');
            expect(mockNavigate).toHaveBeenCalledWith('/edit-item/77');
        },
    );
});

function deferred<T>() {
    let finish: ((value: T) => void) | undefined;
    let fail: ((error: unknown) => void) | undefined;
    const promise = new Promise<T>((resolve, reject) => {
        finish = resolve;
        fail = reject;
    });
    return {
        promise,
        resolve: (value: T) => {
            if (!finish) throw new Error('Missing fixture resolver.');
            finish(value);
        },
        reject: (error: unknown) => {
            if (!fail) throw new Error('Missing fixture rejecter.');
            fail(error);
        },
    };
}
const button = (text: string) => {
    const control = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === text,
    );
    if (!control) throw new Error(`Missing editor control: ${text}`);
    return control;
};

describe('editor initial read ownership', () => {
    test.each([
        [mockNativeType({ id: undefined, term_id: 5 })],
        [mockNativeType({ id: 5 }), mockNativeType({ id: '5' })],
        [mockNativeType({ allowed_roles: [] })],
    ])('blocks malformed type metadata and retries all initial reads: %j', async (...rows) => {
        mockRegistryRead = (path) =>
            Promise.resolve(path.includes('taxonomies/type/terms') ? rows : []);
        await renderForm();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
        expect(mount.querySelector('[data-testid="prefill-form"]')).toBeNull();
        mockRegistryRead = (path) =>
            Promise.resolve(
                path.includes('taxonomies/type/terms')
                    ? mockTypes.map((type) => mockNativeType(type))
                    : [],
            );
        await act(async () => button('Try again').click());
        expect(formJson().title).toBe('Source Work [Translation]');
    });

    test('captures the ordinary read endpoint, credential and cancellation signal', async () => {
        await renderForm();
        expect(mockReadInputs.map((request) => request.path)).toEqual([
            'items/11?hierarchy=omit',
            'taxonomies/type/terms',
            'taxonomies/content_category/terms',
        ]);
        expect(
            mockReadInputs.every(
                (request) =>
                    request.restUrl === 'https://library.example/wp-json/free-library/v1/' &&
                    request.headers['X-WP-Nonce'] === 'fixture-editor-nonce' &&
                    request.signal === mockReadInputs[0]?.signal,
            ),
        ).toBe(true);
        expect(fetchMock).toHaveBeenCalledWith(
            expect.objectContaining({
                path: 'items/11?hierarchy=omit',
                restUrl: 'https://library.example/wp-json/free-library/v1/',
                headers: { 'X-WP-Nonce': 'fixture-editor-nonce' },
                signal: expect.any(AbortSignal),
            }),
        );
        expect(
            fetchMock.mock.calls.some(([options]) => String(options.path).includes('context=edit')),
        ).toBe(false);
    });
    test.each(['0', '01', '11x', '11?context=edit', '9007199254740992', ''])(
        'refuses malformed source route %s without reading items',
        async (source) => {
            mockEditorParams = `translation_of=${encodeURIComponent(source)}`;
            await renderForm();
            expect(mount.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
            expect(fetchMock).not.toHaveBeenCalled();
            expect(mount.querySelector('[data-testid="prefill-form"]')).toBeNull();
        },
    );
    test('blocks malformed prefill and retries from a fresh draft', async () => {
        fetchMock.mockResolvedValueOnce({ ...sourceView, authors_full: { id: 21 } });
        await renderForm();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
        expect(mount.querySelector('[data-testid="prefill-form"]')).toBeNull();
        await act(async () => button('Try again').click());
        expect(formJson().title).toBe('Source Work [Translation]');
        expect(authorsJson()).toHaveLength(2);
    });
    test('does not turn a failed or wrong-identity edit read into an empty editable item', async () => {
        mockEditorId = '23';
        mockEditorParams = 'translation_of=11';
        fetchMock.mockResolvedValueOnce({ ...sourceView, id: 11 });
        await renderForm();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
        expect(mount.querySelector('[data-testid="prefill-form"]')).toBeNull();
        fetchMock.mockResolvedValueOnce(
            nativeEditorItem(5, {
                ...sourceView,
                versions: sourceView.versions.map(nativeEditorVersion),
                id: 23,
                content_revision: 7,

                terms: { type: [{ term_id: 5 }] },
            }),
        );
        await act(async () => button('Try again').click());
        expect(formJson().title).toBe('Source Work');
        expect(formJson().publisher).toBe('Source Publisher');
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ path: 'items/23?context=edit' }),
        );
    });
    test('drops an old route completion, including return to the same route', async () => {
        const old = deferred<unknown>();
        fetchMock.mockReturnValueOnce(old.promise);
        await renderForm();
        const oldRequest = fetchMock.mock.calls[0]?.[0];
        mockEditorParams = 'translation_of=12';
        fetchMock.mockResolvedValueOnce({ ...sourceView, id: 12, title: 'Second source' });
        await renderForm();
        expect(formJson().title).toBe('Second source [Translation]');
        mockEditorParams = 'translation_of=11';
        fetchMock.mockResolvedValueOnce({ ...sourceView, title: 'Current source' });
        await renderForm();
        await act(async () => old.resolve({ ...sourceView, title: 'Retired source' }));
        expect(oldRequest?.signal.aborted).toBe(true);
        expect(formJson().title).toBe('Current source [Translation]');
        expect(mockNotify).not.toHaveBeenCalled();
    });
    test('keeps late public registry results out of a newer draft', async () => {
        const oldTypes = deferred<unknown>();
        let typeReads = 0;
        mockRegistryRead = (path) => {
            if (!path.includes('taxonomies/type/terms')) return Promise.resolve([]);
            typeReads += 1;
            return typeReads === 1
                ? oldTypes.promise
                : Promise.resolve([mockNativeType({ id: 7, slug: 'book' })]);
        };
        await renderForm();
        expect(mount.querySelector('[role="status"]')?.textContent).toContain('Loading');
        mockEditorParams = 'translation_of=12';
        fetchMock.mockResolvedValueOnce({ ...sourceView, id: 12, title: 'New source' });
        await renderForm();
        await act(async () => oldTypes.resolve(mockTypes));
        expect(formJson()).toMatchObject({ title: 'New source [Translation]', type_term_id: '7' });
    });
    test.each(['principal', 'nonce', 'endpoint'])(
        'fences a pending prefill after %s changes',
        async (change) => {
            const read = deferred<unknown>();
            fetchMock.mockReturnValueOnce(read.promise);
            await renderForm();
            const settings = window.freeLibrarySettings;
            if (!settings) throw new Error('Missing editor session.');
            if (change === 'principal') settings.user_id = 8;
            else if (change === 'nonce') settings.rest_nonce = 'new-nonce';
            else settings.rest_url = 'https://another.example/wp-json/free-library/v1/';
            // Endpoint changes remount; provide a fresh, independent result there.
            if (change === 'endpoint')
                fetchMock.mockResolvedValueOnce({ ...sourceView, title: 'New endpoint' });
            await renderForm();
            await act(async () => read.resolve({ ...sourceView, title: 'Old context' }));
            expect(formJson().title).toBe(
                change === 'endpoint' ? 'New endpoint [Translation]' : undefined,
            );
            expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
                change === 'endpoint'
                    ? undefined
                    : 'Your sign-in changed. Reopen the editor before saving.',
            );
            expect(mount.querySelector('[data-testid="prefill-form"]') === null).toBe(
                change !== 'endpoint',
            );
        },
    );
    test('requires reopening after nonce refusal and never offers automatic retry', async () => {
        fetchMock.mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await renderForm();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'Your sign-in changed',
        );
        expect(
            Array.from(mount.querySelectorAll('button')).some(
                (control) => control.textContent === 'Try again',
            ),
        ).toBe(false);
        await act(async () => button('Reopen editor').click());
        expect(mockNavigate).toHaveBeenCalledWith(0);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
    test('clears the previous editor media, cover and relationships for a new translation', async () => {
        mockEditorId = '23';
        mockEditorParams = '';
        fetchMock.mockResolvedValueOnce(
            nativeEditorItem(5, {
                ...sourceView,
                id: 23,
                content_revision: 7,

                versions: sourceView.versions.map(nativeEditorVersion),
                structure: [nativeEditorMaterial({ id: 41, title: 'Old part' })],
                auxiliary: [nativeEditorMaterial({ id: 42, title: 'Old material' })],

                terms: { type: [{ term_id: 5 }] },
            }),
        );
        await renderForm();
        await act(async () => button('Next').click());
        const before = JSON.parse(
            mount.querySelector('[data-testid="content-state"]')?.textContent || '{}',
        );
        expect(before.fileFormats).toHaveLength(1);
        expect(before.thumbnail).toBeDefined();
        expect(before.structure).toHaveLength(1);
        mockEditorId = undefined;
        mockEditorParams = 'translation_of=11';
        await renderForm();
        await act(async () => button('Next').click());
        const after = JSON.parse(
            mount.querySelector('[data-testid="content-state"]')?.textContent || '{}',
        );
        expect(after).toEqual({ fileFormats: [], structure: [], auxiliary: [] });
    });
});
