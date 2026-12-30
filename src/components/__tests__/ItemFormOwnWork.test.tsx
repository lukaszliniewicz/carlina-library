import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem } from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
const mockConfirm = jest.fn(async () => true);
const mockSettings = {
    prefix: 'free_library',
    features: {},
    own_works: true,
    own_work_choices: ['me', 'people', 'library'],
};
let mockId: string | undefined;
jest.mock('../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: true }),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: mockConfirm }),
}));
jest.mock('react-router-dom', () =>
    mockRouter({
        useParams: () => ({ id: mockId }),
        useNavigate: () => mockNavigate,
        useSearchParams: () => [new URLSearchParams(mockId ? '' : 'type=book')],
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
jest.mock('../wizard/DetailsStep', () => ({
    __esModule: true,
    default: ({ setFormData }: any) => (
        <button onClick={() => setFormData((form: object) => ({ ...form, title: 'My book' }))}>
            Give it a title
        </button>
    ),
}));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: ({ onCatalogueOnlyChange }: any) => (
        <button onClick={() => onCatalogueOnlyChange(true)}>Only a record</button>
    ),
}));
jest.mock('../wizard/TaxonomyStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../form/UserAutocomplete', () => ({
    __esModule: true,
    default: ({ onSelect }: any) => (
        <button onClick={() => onSelect({ id: 4, name: 'Cleo' })}>Find Cleo</button>
    ),
}));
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
}
const fetchMock = apiFetch as unknown as jest.Mock<(request: Request) => Promise<unknown>>;
let host: HTMLDivElement;
let root: Root;
let sent: Request[];
let status: string;
let refuse: unknown;
const press = async (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === label,
    );
    if (!button) throw new Error(`Missing ${label}`);
    await act(async () => button.click());
};
const choose = async (label: string) =>
    act(async () =>
        host.querySelector<HTMLInputElement>(`label[aria-label="${label}"] input`)!.click(),
    );
const render = async () => {
    await act(async () => root.render(<ItemForm />));
    await act(async () => undefined);
};
/** Up to the last step of a new item. */
const fillIn = async () => {
    await render();
    await press('Give it a title');
    await press('Next');
    await press('Only a record');
    await press('Next');
    await press('Next');
};
const audience = () => sent.filter(({ path }) => path.endsWith('/audience'));
beforeEach(() => {
    jest.clearAllMocks();
    mockId = undefined;
    sent = [];
    status = 'publish';
    refuse = null;
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
        },
    });
    fetchMock.mockReset().mockImplementation(async (request) => {
        if (!request.method || request.method === 'GET')
            return mockId
                ? nativeEditorItem(5, { id: 23, title: 'Stored', content_revision: 7 })
                : {};
        sent.push(request);
        if (!request.path.endsWith('/audience')) return { id: 31, status };
        if (refuse) throw refuse;
        return {
            audience: request.data?.audience,
            choices: [],
            people: [],
            shelves: [],
            parts: 0,
            revision: 1,
            kept: null,
        };
    });
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('a new book of one’s own is saved private and stays so without another word', async () => {
    await fillIn();
    expect(host.querySelectorAll('input[type="radio"]')).toHaveLength(3);
    expect(host.textContent).not.toContain('Access Level');
    await press('Save');
    expect(sent).toHaveLength(1);
    expect(sent[0]?.data).toMatchObject({ visibility: 'private', is_unlisted: true });
    expect(mockNavigate).toHaveBeenCalledWith('/');
});

test('people see it only once it is saved', async () => {
    await fillIn();
    await choose('People I choose');
    await press('Find Cleo');
    await press('Save');
    expect(sent.map(({ path, method }) => `${method} ${path}`)).toEqual([
        'POST items',
        'PUT items/31/audience',
    ]);
    expect(sent[0]?.data).toMatchObject({ visibility: 'private' });
    expect(sent[1]?.data).toEqual({ audience: 'people', people: [4] });
});

test('without anybody chosen nobody is asked for', async () => {
    await fillIn();
    await choose('People I choose');
    await press('Save');
    expect(audience()).toHaveLength(0);
});

test('a book that could not be opened to others is saved all the same, and that is said', async () => {
    refuse = { code: 'audience_unavailable', message: 'Try again later.' };
    await fillIn();
    await choose('Everybody in this library');
    await press('Save');
    expect(mockNotify).toHaveBeenLastCalledWith(
        'Saved, but nobody else sees it yet. Try again later.',
        'error',
    );
    expect(mockNavigate).toHaveBeenCalledWith('/');
});

test('a draft is opened to nobody', async () => {
    status = 'draft';
    await fillIn();
    await choose('Everybody in this library');
    await press('Save Draft');
    expect(audience()).toHaveLength(0);
    expect(mockNotify).toHaveBeenLastCalledWith(expect.stringContaining('as a draft'), 'info');
});

test('saving one that is there leaves alone who sees it', async () => {
    mockId = '23';
    await render();
    await press('Save Changes');
    expect(sent).toHaveLength(1);
    for (const key of ['visibility', 'is_unlisted', 'access_level'])
        expect(sent[0]?.data).not.toHaveProperty(key);
});
