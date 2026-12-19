import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import {
    nativeEditorItem,
    nativeEditorVersion,
    nativeEditorMaterial,
} from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing ItemFormBibliographyRevision fixture value.');
    return value;
}

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
let mockTypes: any[] = [];
let mockStructure: any[] = [];
let mockBibliographyPreviousRevision = 7;
let mockBibliographyNextRevision = 8;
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
jest.mock('../wizard/ContentStep', () => ({ __esModule: true, default: () => null }));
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
    default: ({ itemId, onSaved }: any) => (
        <button
            type="button"
            data-testid="stub-bib-save"
            onClick={async () => {
                const fetchImpl = require('@wordpress/api-fetch').default;
                const result = await fetchImpl({
                    path: `items/${itemId}/bibliography`,
                    method: 'PATCH',
                    data: {
                        expected_revision: 7,
                        language_codes: ['fr'],
                        relations: [],
                        provenance: { prepared_by: 'A. Editor' },
                    },
                });
                if (onSaved)
                    onSaved({
                        previousRevision: mockBibliographyPreviousRevision,
                        expectedRevision: mockBibliographyNextRevision,
                        provenance: result.provenance,
                        languageCodes: result.language_codes,
                    });
            }}
        >
            Save bibliography
        </button>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<(options: any) => Promise<any>>;
let root: Root;
let mount: HTMLDivElement;
let fullSaves: Record<string, unknown>[];
let storedExtra: Record<string, unknown>;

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
    mockStructure = [];
    storedExtra = {};
    mockBibliographyPreviousRevision = 7;
    mockBibliographyNextRevision = 8;
    jest.clearAllMocks();
    fetchMock.mockImplementation(async (options: any) => {
        if (options.method === 'PATCH' && String(options.path).includes('/bibliography')) {
            return {
                item_id: 23,
                expected_revision: 8,
                language_codes: ['fr'],
                relations: [],
                provenance: {
                    prepared_by: 'A. Editor',
                    supplied_by: '',
                    authorisation: { basis: '', issuer: '', evidence: '' },
                    review_scope: '',
                },
            };
        }
        if (options.method === 'POST' && options.path === 'items/23') {
            fullSaves.push(options.data as Record<string, unknown>);
            return { id: 23, status: 'publish' };
        }
        return nativeEditorItem(1, {
            id: 23,
            title: 'Stored title',
            content_revision: 7,

            is_recommendation: mockTypes.length === 0,
            status: 'publish',
            extra_data: storedExtra,
            structure: mockStructure,
            versions:
                mockTypes.length === 0
                    ? [
                          nativeEditorVersion({
                              id: 2301,
                              file_type: 'url',
                              source_type: 'url',
                              source_value: 'https://example.org/bibliography-fixture',
                              version_role: 'main',
                              is_primary: 1,
                              language_code: 'en',
                          }),
                      ]
                    : [],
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

const renderForm = async () => {
    await act(async () => {
        root.render(<ItemForm />);
    });
};

const typeTitle = (value: string) => {
    const input = mount.querySelector('input')!;
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};

const clickByText = async (text: string) => {
    const button = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === text,
    );
    expect(button).toBeDefined();
    await act(async () => {
        button!.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
};

describe('bibliography and full-form save ordering', () => {
    test('a parent book save never replays independently managed parts from its loaded snapshot', async () => {
        mockTypes = [
            {
                term_id: 1,
                slug: 'book',
                logical_archetype: 'singular',
                type_config: { display_style: 'parts' },
            },
        ];
        mockStructure = [
            nativeEditorMaterial({
                id: 45,
                title: 'Part with an old title',
                menu_order: 1,
                type_slug: 'book-part',
            }),
        ];
        await renderForm();
        typeTitle('Updated whole title');
        await clickByText('Save Changes');
        expect(fullSaves).toHaveLength(1);
        expect(required(fullSaves[0])).not.toHaveProperty('structure');
        expect(required(fullSaves[0])).toMatchObject({
            item_title: 'Updated whole title',
            lms_mode: false,
        });
    });

    test('bibliography save first: form adopts the advanced revision and stored languages without losing draft text', async () => {
        await renderForm();
        typeTitle('Unsaved draft');
        await clickByText('Save bibliography');

        // Draft text survives the bibliography round trip.
        expect((mount.querySelector('input') as HTMLInputElement).value).toBe('Unsaved draft');

        await clickByText('Save Changes');
        expect(fullSaves).toHaveLength(1);
        expect(required(fullSaves[0])).toMatchObject({
            expected_revision: 8,
            item_title: 'Unsaved draft',
        });
        const extra = required(fullSaves[0]).extra_data as Record<string, unknown>;
        expect(extra.bibliography_language_codes).toEqual(['fr']);
        expect(extra).toMatchObject({ bibliography_provenance: { prepared_by: 'A. Editor' } });
    });

    test('full-form save preserves already stored bibliography provenance and languages', async () => {
        storedExtra = {
            custom_flag: 'kept',
            bibliography_language_codes: ['de'],
            bibliography_provenance: {
                prepared_by: 'Stored',
                supplied_by: '',
                authorisation: { basis: '', issuer: '', evidence: '' },
                review_scope: '',
            },
        };
        await renderForm();
        await clickByText('Save Changes');

        expect(fullSaves).toHaveLength(1);
        const extra = required(fullSaves[0]).extra_data as Record<string, unknown>;
        expect(extra.custom_flag).toBe('kept');
        expect(extra.bibliography_language_codes).toEqual(['de']);
        expect(extra).toMatchObject({ bibliography_provenance: { prepared_by: 'Stored' } });
    });
});

describe('bibliography revision adoption', () => {
    test.each([
        { previous: 8, next: 9 },
        { previous: 7, next: 9 },
    ])(
        'keeps the full-form draft at its own revision when bibliography returns $previous -> $next',
        async ({ previous, next }) => {
            mockBibliographyPreviousRevision = previous;
            mockBibliographyNextRevision = next;
            await renderForm();
            typeTitle('My unsaved text');
            await clickByText('Save bibliography');
            expect(mount.querySelector<HTMLInputElement>('input')?.value).toBe('My unsaved text');
            expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
                'Another editor changed this item',
            );
            await clickByText('Save Changes');
            expect(fullSaves).toHaveLength(0);
            expect(mockNotify).toHaveBeenCalledWith(
                expect.stringContaining('compare it with your draft before saving'),
                'error',
            );
        },
    );
});
