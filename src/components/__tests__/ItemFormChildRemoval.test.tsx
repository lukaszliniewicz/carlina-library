import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import type { RelatedMaterial } from '../form/RelatedMaterials';
import ItemForm from '../ItemForm';

const mockNotify = jest.fn();
let mockConfirm: ((options?: Record<string, unknown>) => Promise<boolean>) | undefined;
let structureSetter: ((rows: RelatedMaterial[]) => void) | null = null;
let auxiliarySetter: ((rows: RelatedMaterial[]) => void) | null = null;
jest.mock('../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: true }),
}));
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => ({ prefix: 'free_library', features: {} }),
}));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: mockConfirm }),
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
                  mockNativeType({
                      id: 9,
                      name: 'Session',
                      slug: 'session',
                      media_type: 'video',
                      logical_archetype: 'unit',
                  }),
                  mockNativeType({
                      id: 10,
                      name: 'Handout',
                      slug: 'handout',
                      media_type: 'document',
                      logical_archetype: 'auxiliary',
                  }),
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
    default: ({
        setStructure,
        setAuxiliary,
    }: {
        setStructure: (rows: RelatedMaterial[]) => void;
        setAuxiliary: (rows: RelatedMaterial[]) => void;
    }) => {
        structureSetter = setStructure;
        auxiliarySetter = setAuxiliary;
        return <output data-testid="content-step" />;
    },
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
let host: HTMLDivElement;
let root: Root;
let mockRead: Record<string, unknown>;

const material = (overrides: Record<string, unknown>): RelatedMaterial => ({
    title: 'Saved child',
    type_slug: 'session',
    source_type: 'file',
    source_value: '',
    language: 'en',
    versions: [],
    structure: [],
    auxiliary: [],
    savedVersionIds: [],
    ...overrides,
});

const savedChild = (overrides: Record<string, unknown>) =>
    nativeEditorItem(5, {
        id: 23,
        title: 'Container',
        content_revision: 7,
        parent_id: 0,
        status: 'publish',
        visibility: 'public',
        language_code: 'en',
        extra_data: [],
        terms: { type: [{ term_id: 5, name: 'Book', slug: 'book' }] },
        taxonomies: { free_library_type: '5' },
        authors: [],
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
        structure: [],
        auxiliary: [],
        ...overrides,
    });

const render = async () => {
    await act(async () => root.render(<ItemForm />));
    await act(async () => undefined);
};

const click = async (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === label,
    );
    if (!button) throw new Error(`Missing ${label} control.`);
    await act(async () => button.click());
};

const writes = () =>
    fetchMock.mock.calls.map(([request]) => request).filter((request) => request.method === 'POST');

const openContentAndSave = async (
    apply: (
        setStructure: (rows: RelatedMaterial[]) => void,
        setAuxiliary: (rows: RelatedMaterial[]) => void,
    ) => void,
) => {
    await render();
    await click('Next');
    if (!structureSetter || !auxiliarySetter) throw new Error('Missing content setters.');
    const setStructure = structureSetter;
    const setAuxiliary = auxiliarySetter;
    act(() => apply(setStructure, setAuxiliary));
    await click('Next');
    await click('Next');
    await click('Update');
};

beforeEach(() => {
    mockNotify.mockReset();
    mockConfirm = jest.fn(async () => true);
    structureSetter = null;
    auxiliarySetter = null;
    mockRead = savedChild({});
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 7,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
            rest_nonce: 'fixture-editor-nonce',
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
    jest.restoreAllMocks();
});

describe('removed saved children', () => {
    test('asks once before deleting them and sends terminal child entries', async () => {
        mockRead = savedChild({
            structure: [
                nativeEditorMaterialForRemoval({
                    id: 45,
                    title: 'Removed unit',
                    type_slug: 'session',
                }),
            ],
            auxiliary: [
                nativeEditorMaterialForRemoval({
                    id: 48,
                    title: 'Removed handout',
                    type_slug: 'handout',
                }),
            ],
        });
        await openContentAndSave((setStructure, setAuxiliary) => {
            setStructure([]);
            setAuxiliary([]);
        });

        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(mockConfirm).toHaveBeenCalledWith({
            title: 'Remove parts from the Library?',
            message:
                'Saving deletes 2 removed part(s) and their files. Linked course materials are only detached.',
            confirmLabel: 'Delete and save',
            cancelLabel: 'Cancel',
            destructive: true,
        });
        expect(writes()).toHaveLength(1);
        expect(writes()[0]?.data).toMatchObject({
            structure: [{ item_id: 45, delete: '1' }],
            auxiliary: [{ item_id: 48, delete: '1' }],
        });
        expect(writes()[0]?.data).not.toHaveProperty('delete_related_materials');
    });

    test('does not save when the confirmation is declined', async () => {
        mockConfirm = jest.fn(async () => false);
        mockRead = savedChild({
            structure: [nativeEditorMaterialForRemoval({ id: 45, title: 'Removed unit' })],
        });
        await openContentAndSave((setStructure) => setStructure([]));
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(writes()).toEqual([]);
    });

    test('fails closed when the confirmation provider is unavailable', async () => {
        mockConfirm = undefined;
        mockRead = savedChild({
            structure: [nativeEditorMaterialForRemoval({ id: 45, title: 'Removed unit' })],
        });
        await openContentAndSave((setStructure) => setStructure([]));
        expect(writes()).toEqual([]);
        expect(mockNotify).not.toHaveBeenCalled();
    });

    test('sends detach for linked LMS children and nests removals under retained parents', async () => {
        mockRead = savedChild({
            structure: [
                nativeEditorMaterialForRemoval({
                    id: 45,
                    title: 'Retained unit',
                    type_slug: 'session',
                    structure: [
                        nativeEditorMaterialForRemoval({
                            id: 46,
                            title: 'Removed occurrence',
                            type_slug: 'occurrence',
                        }),
                    ],
                    auxiliary: [
                        nativeEditorMaterialForRemoval({
                            id: 47,
                            title: 'Removed material',
                            type_slug: 'handout',
                        }),
                    ],
                }),
            ],
            auxiliary: [
                nativeEditorMaterialForRemoval({
                    id: 49,
                    title: 'Linked course material',
                    type_slug: 'handout',
                    extra_data: { lms_course_id: 9, lms_sync_mode: 'linked' },
                }),
            ],
        });
        const retainedUnit = material({
            id: 45,
            title: 'Retained unit',
            type_slug: 'session',
        });
        await openContentAndSave((setStructure, setAuxiliary) => {
            setStructure([retainedUnit]);
            setAuxiliary([]);
        });

        expect(mockConfirm).toHaveBeenCalledWith(
            expect.objectContaining({
                message:
                    'Saving deletes 3 removed part(s) and their files. Linked course materials are only detached.',
            }),
        );
        expect(writes()).toHaveLength(1);
        expect(writes()[0]?.data).toMatchObject({
            structure: [
                expect.objectContaining({
                    item_id: 45,
                    structure: [{ item_id: 46, delete: '1' }],
                    auxiliary: [{ item_id: 47, delete: '1' }],
                }),
            ],
            auxiliary: [{ item_id: 49, detach: '1' }],
        });
        expect(writes()[0]?.data?.auxiliary).not.toEqual(
            expect.arrayContaining([expect.objectContaining({ item_id: 49, delete: '1' })]),
        );
    });
});

function nativeEditorMaterialForRemoval(values: Record<string, unknown>) {
    return {
        id: 45,
        title: '',
        status: 'publish',
        description: '',
        type_term_id: '9',
        type_slug: 'session',
        publisher: '',
        container_title: null,
        identifier_1: null,
        identifier_2: null,
        part_detail_1: null,
        part_detail_2: null,
        extent: null,
        date_display: '',
        date_end: null,
        extra_data: [],
        language_code: 'en',
        authors: [],
        versions: [],
        structure: [],
        auxiliary: [],
        ...values,
    };
}
