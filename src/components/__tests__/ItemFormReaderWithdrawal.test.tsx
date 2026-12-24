import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing ItemFormReaderWithdrawal fixture value.');
    return value;
}

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
let mockTypes: any[] = [];
let mockCommitPreviousRevision = 7;
let mockCommitNextRevision = 8;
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
            path === 'taxonomies/type/terms' ? mockTypes.map((type) => mockNativeType(type)) : [],
        ),
}));
jest.mock('../modals/BookSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/ArticleSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/AIModeModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/WizardProgress', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TypeStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: (props: any) => {
        const offer = props.fileReaderOffer;
        const row = props.fileFormats.find((format: any) => format.id === 2302);
        return (
            <>
                <output data-testid="offer">
                    {offer
                        ? `${offer.itemId}:${offer.revision}:${offer.savedVersionIds.join(',')}`
                        : 'none'}
                </output>
                <output data-testid="metadata">{String(row?.source_metadata ?? '')}</output>
                <output data-testid="source">{`${row?.source_type}:${row?.source_value}`}</output>
                <button
                    type="button"
                    onClick={() =>
                        offer.onCommitted({
                            versionId: 2302,
                            withdrawnAt: '2026-11-25 12:00:00',
                            previousRevision: mockCommitPreviousRevision,
                            expectedRevision: mockCommitNextRevision,
                        })
                    }
                >
                    Commit withdrawal
                </button>
                <button
                    type="button"
                    onClick={() =>
                        offer.onCopied({
                            file: {
                                id: 2302,
                                format: 'epub',
                                source_type: 'local_file',
                                source_value: 'the copy',
                                source_metadata: null,
                            },
                            previousRevision: mockCommitPreviousRevision,
                            revision: mockCommitNextRevision,
                        })
                    }
                >
                    Commit copy
                </button>
            </>
        );
    },
}));
jest.mock('../wizard/TaxonomyStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ReviewStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../form/ItemLocalizationPanel', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/DetailsStep', () => ({
    __esModule: true,
    default: ({
        formData,
        setFormData,
    }: {
        formData: { title: string };
        setFormData: (value: { title: string }) => void;
    }) => (
        <label htmlFor="bib-order-title">
            Title
            <input
                id="bib-order-title"
                value={formData.title}
                onChange={(event) => setFormData({ ...formData, title: event.target.value })}
            />
        </label>
    ),
}));
jest.mock('../translation/TranslationBibliographyPanel', () => ({
    __esModule: true,
    default: () => null,
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<(options: any) => Promise<any>>;
let root: Root;
let mount: HTMLDivElement;
let fullSaves: Record<string, unknown>[];

beforeEach(() => {
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
        },
    });
    fullSaves = [];
    mockTypes = [];
    mockCommitPreviousRevision = 7;
    mockCommitNextRevision = 8;
    jest.clearAllMocks();
    fetchMock.mockImplementation(async (options: any) => {
        if (options.method === 'POST' && options.path === 'items/23') {
            fullSaves.push(options.data as Record<string, unknown>);
            return { id: 23, status: 'publish' };
        }
        return nativeEditorItem(1, {
            id: 23,
            title: 'Stored title',
            content_revision: 7,
            is_recommendation: true,
            status: 'publish',
            versions: [
                nativeEditorVersion({
                    id: 2301,
                    file_type: 'url',
                    source_type: 'url',
                    source_value: 'https://example.org/withdrawal-fixture',
                    version_role: 'main',
                    is_primary: 1,
                    language_code: 'en',
                }),
                nativeEditorVersion({
                    id: 2302,
                    file_type: 'url',
                    source_type: 'url',
                    source_value: 'https://example.org/earlier-fixture',
                    version_role: 'main',
                    is_primary: 0,
                    language_code: 'en',
                    source_metadata: '{"epub_replacement":{"replaces":2300}}',
                }),
            ],
        });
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

const clickByText = async (text: string) => {
    const button = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === text,
    );
    expect(button).toBeDefined();
    await act(async () => {
        button!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
};

const openFiles = async () => {
    await act(async () => {
        root.render(<ItemForm />);
    });
    await clickByText('Next');
};

const text = (testId: string) => mount.querySelector(`[data-testid="${testId}"]`)?.textContent;

describe('reader withdrawal revision adoption', () => {
    test('the file list gets the saved item context and the form adopts a committed withdrawal', async () => {
        await openFiles();
        expect(text('offer')).toBe('23:7:2301,2302');
        await clickByText('Commit withdrawal');

        expect(text('offer')).toBe('23:8:2301,2302');
        expect(JSON.parse(required(text('metadata')))).toEqual({
            epub_replacement: { replaces: 2300 },
            reader_withdrawal_v1: { schema_version: 1, withdrawn_at: '2026-11-25 12:00:00' },
        });
        await clickByText('Save Changes');
        expect(fullSaves).toHaveLength(1);
        expect(required(fullSaves[0])).toMatchObject({ expected_revision: 8 });
        expect(required(fullSaves[0]).delete_versions).toEqual([]);
    });

    test.each([
        { previous: 8, next: 9 },
        { previous: 7, next: 9 },
    ])(
        'a commit from $previous to $next is another writer: the form stops and the list locks',
        async ({ previous, next }) => {
            mockCommitPreviousRevision = previous;
            mockCommitNextRevision = next;
            await openFiles();
            await clickByText('Commit withdrawal');

            expect(text('offer')).toBe('23:null:2301,2302');
            expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
                'Another editor changed this item',
            );
            await clickByText('Save Changes');
            expect(fullSaves).toHaveLength(0);
        },
    );

    test.each([7, 8])('a copied file is taken over with revision %s', async (next) => {
        mockCommitNextRevision = next;
        await openFiles();
        await clickByText('Commit copy');
        expect(text('offer')).toBe(`23:${next}:2301,2302`);
        expect(text('source')).toBe('local_file:the copy');
        await clickByText('Save Changes');
        expect(required(fullSaves[0])).toMatchObject({
            expected_revision: next,
            delete_versions: [],
        });
    });

    test('a copy that found another revision locks the form', async () => {
        mockCommitNextRevision = 9;
        await openFiles();
        await clickByText('Commit copy');
        expect(text('offer')).toBe('23:null:2301,2302');
    });
});
