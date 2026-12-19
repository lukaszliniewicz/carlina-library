import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';
import type { FileFormat } from '../form/FileFormats';
import type { BookPrefill } from '../modals/bookSearchResults';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing ItemFormBookLink fixture value.');
    return value;
}

const mockSettings = { prefix: 'free_library', features: {} };
const mockNotify = jest.fn();
const mockNavigate = jest.fn();
let mockBook = {
    title: 'Beyond Resistance',
    infoLink: 'https://openlibrary.org/books/OL27509831M',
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
        onClose,
    }: {
        isOpen: boolean;
        onSelect: (data: BookPrefill) => void;
        onClose: () => void;
    }) =>
        isOpen ? (
            <button
                onClick={() => {
                    onSelect({
                        metadata: {
                            ...mockBook,
                            author_names: [],
                            author: '',
                            publication_date: '',
                            year: '',
                            isbn: '0913552747',
                            isbn10: '0913552747',
                            isbn13: '9780913552742',
                            thumbnail_url: '',
                            thumbnail_id: 0,
                            provider: 'google',
                            publisher: '',
                            description: '',
                            page_count: '',
                            language: '',
                        },
                        authors: null,
                        detailsUnavailable: false,
                    });
                    onClose();
                }}
            >
                Use fetched book
            </button>
        ) : null,
}));
jest.mock('../modals/ArticleSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/AIModeModal', () => ({ __esModule: true, default: () => null }));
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
    default: ({ onOpenBookSearch }: { onOpenBookSearch: () => void }) => (
        <button onClick={onOpenBookSearch}>Identify book</button>
    ),
}));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: ({
        fileFormats,
        setFileFormats,
    }: {
        fileFormats: FileFormat[];
        setFileFormats: (value: FileFormat[]) => void;
    }) => (
        <>
            <output>{JSON.stringify(fileFormats)}</output>
            <label htmlFor="book-link-test-url">
                Link URL
                <input
                    id="book-link-test-url"
                    value={fileFormats[0]?.source_value || ''}
                    onChange={(event) => {
                        const current = fileFormats[0];
                        if (!current) throw new Error('Missing book-link fixture row.');
                        setFileFormats([{ ...current, source_value: event.target.value }]);
                    }}
                />
            </label>
        </>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<() => Promise<unknown>>;
let root: Root;
let mount: HTMLDivElement;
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
    mockBook = {
        title: 'Beyond Resistance',
        infoLink: 'https://openlibrary.org/books/OL27509831M',
    };
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});
const load = async (recommendation: boolean, versions: FileFormat[] = []) => {
    fetchMock.mockResolvedValue(
        nativeEditorItem(1, {
            id: 23,
            title: 'Stored title',
            content_revision: 7,

            is_recommendation: recommendation,
            versions: versions.map((version) =>
                nativeEditorVersion({ ...version, file_type: version.format }),
            ),
            status: 'publish',
        }),
    );
    await act(async () => root.render(<ItemForm />));
};
const click = async (label: string) => {
    const button = Array.from(mount.querySelectorAll('button')).find(
        (element) => element.textContent === label,
    );
    expect(button).toBeDefined();
    await act(async () => button!.click());
};
const importBook = async () => {
    await click('Identify book');
    await click('Use fetched book');
    await click('Next');
};
const resources = () => JSON.parse(mount.querySelector('output')!.textContent!) as FileFormat[];

test.each([true, false])(
    'auto-fills an editable external resource for recommendation=%s and follows a changed book',
    async (recommendation) => {
        await load(recommendation);
        await importBook();
        expect(resources()).toEqual([
            { format: 'other', source_type: 'url', source_value: mockBook.infoLink },
        ]);
        await click('Back');
        mockBook = {
            title: 'Another book',
            infoLink: 'https://books.google.com/books?vid=ISBN9780306406157',
        };
        await importBook();
        expect(required(resources()[0]).source_value).toBe(mockBook.infoLink);
        const input = mount.querySelector('input')!;
        await act(async () => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                input,
                'https://publisher.example/book',
            );
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        await click('Back');
        mockBook.infoLink = 'https://openlibrary.org/isbn/9780306406157';
        await importBook();
        expect(required(resources()[0]).source_value).toBe('https://publisher.example/book');
    },
);

test.each([
    [
        {
            id: 42,
            format: 'pdf',
            source_type: 'file',
            source_value: '',
            original_filename: 'book.pdf',
        },
    ],
    [
        {
            id: 43,
            format: 'other',
            source_type: 'url',
            source_value: 'https://publisher.example/book',
        },
    ],
    [{ id: 44, format: 'pdf', source_type: 'url', source_value: '' }],
] as FileFormat[][])('preserves existing resources when fetching metadata', async (...versions) => {
    await load(false, versions);
    await importBook();
    expect(required(resources()[0])).toMatchObject({ ...required(versions[0]) });
});
