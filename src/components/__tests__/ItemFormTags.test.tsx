import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
let savedTags = 'stored tag';
const mockSettings = { prefix: 'free_library', features: {} };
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
        useParams: () => ({ id: '23' }),
        useNavigate: () => mockNavigate,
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
            ? Promise.resolve([mockNativeType({ id: 5, name: 'Book', slug: 'book' })])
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
jest.mock('../wizard/ContentStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TaxonomyStep', () => ({
    __esModule: true,
    default: ({ tags, onTagsChange }: { tags: string; onTagsChange: (tags: string) => void }) => (
        <>
            <output data-current-tags>{tags}</output>
            <button onClick={() => onTagsChange('history,  philosophy, , local history ')}>
                Change tags
            </button>
        </>
    ),
}));
jest.mock('../wizard/ReviewStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../translation/TranslationBibliographyPanel', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../form/ItemLocalizationPanel', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
interface Request {
    path: string;
    method?: string;
    data?: Record<string, unknown>;
    headers?: Record<string, string>;
}
const fetchMock = apiFetch as unknown as jest.Mock<(request: Request) => Promise<unknown>>;
let host: HTMLDivElement;
let root: Root;
const click = async (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find((candidate) =>
        candidate.textContent?.includes(label),
    );
    if (!button) throw new Error('Missing ' + label);
    await act(async () => button.click());
};
beforeEach(() => {
    jest.clearAllMocks();
    savedTags = 'stored tag';
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
        },
    });
    const item = nativeEditorItem(5, {
        id: 23,
        title: 'Stored title',
        content_revision: 7,
        parent_id: 0,
        status: 'publish',
        visibility: 'public',
        is_recommendation: 0,
        is_unlisted: 0,
        language_code: 'en',
        tags: savedTags,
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
    fetchMock
        .mockReset()
        .mockImplementation(async (request) =>
            request.method === 'POST' ? { id: 23, status: 'publish' } : item,
        );
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('editing an existing item submits its comma-separated tags as the admitted array', async () => {
    await act(async () => root.render(<ItemForm />));
    await act(async () => undefined);
    await click('Next');
    await click('Next');
    expect(host.querySelector('[data-current-tags]')?.textContent).toBe('stored tag');
    await click('Change tags');
    expect(host.querySelector('[data-current-tags]')?.textContent).toBe(
        'history,  philosophy, , local history ',
    );
    await click('Next');
    await click('Update');
    const posts = fetchMock.mock.calls
        .map(([request]) => request)
        .filter((request) => request.method === 'POST');
    expect(posts).toHaveLength(1);
    expect(posts[0]?.data?.tags).toEqual(['history', 'philosophy', 'local history']);
    expect(posts[0]?.data).not.toHaveProperty('item_tags');
});
