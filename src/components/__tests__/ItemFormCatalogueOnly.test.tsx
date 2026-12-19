import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
const mockSettings = { prefix: 'free_library', features: {} };
let mockParams: Record<string, string> = {};
let mockQuery = '';
const mockTypes = [
    { id: 5, slug: 'book', media_type: 'document', logical_archetype: 'singular' },
    { id: 7, slug: 'video', media_type: 'video', logical_archetype: 'singular' },
];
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
        useParams: () => mockParams,
        useNavigate: () => mockNavigate,
        useSearchParams: () => [new URLSearchParams(mockQuery)],
        Link: ({ to, children }: any) => <a href={to}>{children}</a>,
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
    default: ({ onSelect }: any) => (
        <>
            <button onClick={() => onSelect(5)}>Pick book</button>
            <button onClick={() => onSelect(7)}>Pick video</button>
        </>
    ),
}));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: (props: any) => (
        <>
            <output data-testid="catalogue-only">{String(props.isCatalogueOnly)}</output>
            <button onClick={() => props.onCatalogueOnlyChange(true)}>Choose catalogue-only</button>
            <button
                onClick={() =>
                    props.setFileFormats([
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
    default: ({ formData, setFormData }: any) => (
        <label htmlFor="catalogue-title">
            Title
            <input
                id="catalogue-title"
                value={formData.title}
                onChange={(event) => setFormData({ ...formData, title: event.target.value })}
            />
        </label>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<(options: any) => Promise<any>>;
let root: Root;
let mount: HTMLDivElement;
let saves: Record<string, unknown>[];
let storedVersions: any[];

beforeEach(() => {
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
        },
    });
    saves = [];
    storedVersions = [];
    mockParams = {};
    mockQuery = '';
    jest.clearAllMocks();
    fetchMock.mockImplementation(async (options: any) => {
        if (
            options.method === 'POST' &&
            (options.path === 'items' || options.path === 'items/23')
        ) {
            saves.push(options.data as Record<string, unknown>);
            return options.path === 'items'
                ? { id: 77, status: 'draft' }
                : { id: 23, status: 'publish' };
        }
        if (String(options.path).startsWith('items/23')) {
            return nativeEditorItem(5, {
                id: 23,
                title: 'Stored title',
                content_revision: 7,

                is_recommendation: false,
                status: 'publish',
                extra_data: {},
                versions: storedVersions.map(nativeEditorVersion),
            });
        }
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

const clickText = async (text: string) => {
    const button = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === text,
    );
    expect(button).toBeDefined();
    await act(async () => {
        button!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
};

const setTitle = (value: string) => {
    const input = mount.querySelector('input')!;
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};

const catalogueOnlyFlag = () => mount.querySelector('[data-testid="catalogue-only"]')?.textContent;

const goToReview = async () => {
    await clickText('Pick book');
    setTitle('Catalogue record');
    for (let step = 0; step < 3; step += 1) await clickText('Next');
};

describe('catalogue-only records', () => {
    test('the old missing-file guard still applies when catalogue-only is not chosen', async () => {
        await renderForm();
        await goToReview();
        await clickText('Save Draft');

        expect(saves).toHaveLength(0);
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('At least one file'),
            'error',
        );
    });

    test('an explicit catalogue-only choice saves a new document with no files', async () => {
        await renderForm();
        await clickText('Pick book');
        setTitle('Catalogue record');
        await clickText('Next');
        await clickText('Choose catalogue-only');
        expect(catalogueOnlyFlag()).toBe('true');
        await clickText('Next');
        await clickText('Next');
        await clickText('Save Draft');

        expect(saves).toHaveLength(1);
        expect(saves[0]).toMatchObject({ item_status: 'draft', item_title: 'Catalogue record' });
        expect((saves[0] as any).versions).toEqual([]);
    });

    test('attaching a file clears catalogue-only intent without deleting the file', async () => {
        await renderForm();
        await clickText('Pick book');
        setTitle('Catalogue record');
        await clickText('Next');
        await clickText('Choose catalogue-only');
        expect(catalogueOnlyFlag()).toBe('true');
        await clickText('Add file');
        expect(catalogueOnlyFlag()).toBe('false');
    });

    test('an existing fileless record initializes as catalogue-only and saves', async () => {
        mockParams = { id: '23' };
        storedVersions = [];
        await renderForm();
        await clickText('Next');
        expect(catalogueOnlyFlag()).toBe('true');
        await clickText('Save Changes');

        expect(saves).toHaveLength(1);
        expect(saves[0]).toMatchObject({ expected_revision: 7 });
    });

    test('an existing record with files initializes with catalogue-only off', async () => {
        mockParams = { id: '23' };
        storedVersions = [
            {
                id: 5,
                file_type: 'pdf',
                source_type: 'file',
                source_value: 'abc',
                original_filename: 'doc.pdf',
            },
        ];
        await renderForm();
        await clickText('Next');
        expect(catalogueOnlyFlag()).toBe('false');
    });

    test('catalogue-only never applies to video types', async () => {
        await renderForm();
        await clickText('Pick video');
        setTitle('A video');
        await clickText('Next');
        // Force the intent on; validation must still refuse a fileless save.
        await clickText('Choose catalogue-only');
        await clickText('Next');
        await clickText('Next');
        await clickText('Save Draft');

        expect(saves).toHaveLength(0);
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('At least one file'),
            'error',
        );
    });
});
