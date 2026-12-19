import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import type { RelatedMaterial } from '../form/RelatedMaterials';

const mockNotify = jest.fn();
let mockChoices: RelatedMaterial[];
let mockRead: Record<string, unknown>;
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
        useParams: () => ({ id: '23' }),
        useNavigate: () => jest.fn(),
        useSearchParams: () => [new URLSearchParams()],
    }),
);
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: (request: { path: string }) =>
        request.path.includes('taxonomies/type/terms')
            ? Promise.resolve([
                  mockNativeType({ id: 5, name: 'Book', slug: 'book', media_type: 'document' }),
              ])
            : request.path.includes('taxonomies/content_category/terms')
              ? Promise.resolve([])
              : jest
                    .requireMock<{ default: (options: unknown) => Promise<unknown> }>(
                        '@wordpress/api-fetch',
                    )
                    .default(request),
}));
jest.mock('../modals/BookSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/ArticleSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/AIModeModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/WizardProgress', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TypeStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/DetailsStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TaxonomyStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ReviewStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../translation/TranslationBibliographyPanel', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../form/ItemLocalizationPanel', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: ({ setAuxiliary }: { setAuxiliary: (items: RelatedMaterial[]) => void }) => (
        <button onClick={() => setAuxiliary(mockChoices)}>Stage reused choices</button>
    ),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
interface Request {
    path: string;
    method?: string;
    data?: Record<string, unknown>;
    headers?: Record<string, string>;
}
const fetchMock = apiFetch as unknown as jest.Mock<(request: Request) => Promise<unknown>>;
let host: HTMLDivElement, root: Root;
const click = async (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (el) => el.textContent === label,
    );
    if (!button) throw new Error('Missing ' + label);
    await act(async () => button.click());
};
const render = () => act(async () => root.render(<ItemForm />));
const save = async () => {
    await click('Next');
    await click('Next');
    await click('Next');
    await click('Update');
};
const writes = () =>
    fetchMock.mock.calls.map(([request]) => request).filter((request) => request.method === 'POST');
const reuse = (source: string): RelatedMaterial => ({
    title: 'Reused target',
    source_type: 'library_item',
    source_value: source,
});
beforeEach(() => {
    mockNotify.mockReset();
    mockChoices = [];
    mockRead = nativeEditorItem(5, {
        id: 23,
        title: 'Stored title',
        content_revision: 7,
        parent_id: 0,
        status: 'publish',
        visibility: 'public',
        is_recommendation: 0,
        is_unlisted: 0,
        language_code: 'en',
        extra_data: [],
        terms: { type: [{ term_id: 5, name: 'Book', slug: 'book' }] },
        taxonomies: { free_library_type: '5' },
        authors: [],
        structure: [],
        auxiliary: [],
        collections: [],
        versions: [
            nativeEditorVersion({
                id: 42,
                file_type: 'pdf',
                source_type: 'file',
                source_value: '',
                version_role: 'main',
                readiness_status: 'ready',
                is_primary: 1,
            }),
        ],
    });
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'original',
        },
    });
    fetchMock
        .mockReset()
        .mockImplementation(async (request) =>
            request.method === 'POST' ? { id: 23, status: 'publish' } : mockRead,
        );
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test.each([undefined, [{ id: 99, title: 'Extraneous projected reference' }]])(
    'ordinary metadata save never replaces an unobserved reference family %#',
    async (references) => {
        if (references !== undefined) mockRead.references = references;
        await render();
        await save();
        expect(writes()).toHaveLength(1);
        expect(writes()[0]?.data).not.toHaveProperty('references');
        expect(writes()[0]?.data).not.toHaveProperty('reference_additions');
        expect(writes()[0]?.data).not.toHaveProperty('related_materials');
    },
);
test('only explicit reused-item choices become ordered additions under the original revision/session', async () => {
    mockChoices = [reuse('12'), reuse('11'), reuse('12')];
    await render();
    await click('Next');
    await click('Stage reused choices');
    await click('Next');
    await click('Next');
    await click('Update');
    expect(writes()).toHaveLength(1);
    expect(writes()[0]).toMatchObject({
        path: 'items/23',
        headers: { 'X-WP-Nonce': 'original' },
        data: { expected_revision: 7, reference_additions: [12, 11], auxiliary: [] },
    });
    expect(writes()[0]?.data).not.toHaveProperty('references');
});
test.each(['', '12junk', '0', '12\n'])(
    'unfinished or malformed reused selection refuses before any save %#',
    async (choice) => {
        mockChoices = [reuse(choice)];
        await render();
        await click('Next');
        await click('Stage reused choices');
        await click('Next');
        await click('Next');
        await click('Update');
        expect(writes()).toEqual([]);
        expect(mockNotify).toHaveBeenCalledWith(
            'Choose an existing item for every reused entry, or remove the unfinished entry.',
            'error',
        );
    },
);
test('ordinary auxiliary children keep their own save path without inventing reference additions', async () => {
    mockChoices = [
        {
            id: 90,
            title: 'Owned auxiliary',
            source_type: 'file',
            source_value: '',
            type_term_id: 5,
            versions: [],
        },
    ];
    await render();
    await click('Next');
    await click('Stage reused choices');
    await click('Next');
    await click('Next');
    await click('Update');
    expect(writes()).toHaveLength(1);
    expect(writes()[0]?.data).toMatchObject({
        auxiliary: [expect.objectContaining({ item_id: 90, title: 'Owned auxiliary' })],
    });
    expect(writes()[0]?.data).not.toHaveProperty('references');
    expect(writes()[0]?.data).not.toHaveProperty('reference_additions');
});

test('oversized reference selections refuse before starting an item save', async () => {
    mockChoices = Array.from({ length: 501 }, () => reuse('11'));
    await render();
    await click('Next');
    await click('Stage reused choices');
    await click('Next');
    await click('Next');
    await click('Update');
    expect(writes()).toEqual([]);
    expect(mockNotify).toHaveBeenCalledWith(
        'A save can add up to 500 reused items. Remove some entries and try again.',
        'error',
    );
});
