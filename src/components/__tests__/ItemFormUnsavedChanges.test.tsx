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
const mockConfirm = jest.fn(async (options: Record<string, unknown>) => {
    void options;
    return true;
});
let mockConfirmAvailable = true;
const mockSettings = { prefix: 'free_library', features: {} };
jest.mock('../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: true }),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({
        notify: mockNotify,
        confirm: mockConfirmAvailable ? mockConfirm : undefined,
    }),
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
let mockWizardProps: { lockedSteps?: readonly number[]; canNavigate?: boolean } = {};
jest.mock('../wizard/WizardProgress', () => ({
    __esModule: true,
    default: (props: { lockedSteps?: readonly number[]; canNavigate?: boolean }) => {
        mockWizardProps = props;
        return null;
    },
}));
jest.mock('../wizard/TypeStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ContentStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TaxonomyStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ReviewStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../translation/TranslationBibliographyPanel', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../form/ItemLocalizationPanel', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/DetailsStep', () => ({
    __esModule: true,
    default: ({
        formData,
        setFormData,
    }: {
        formData: { title: string };
        setFormData: React.Dispatch<React.SetStateAction<{ title: string }>>;
    }) => (
        <>
            <output data-title>{formData.title}</output>
            <button onClick={() => setFormData((previous) => ({ ...previous, title: 'Draft' }))}>
                Change title
            </button>
        </>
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
let host: HTMLDivElement;
let root: Root;
const click = async (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find((candidate) =>
        candidate.textContent?.includes(label),
    );
    if (!button) throw new Error('Missing ' + label);
    await act(async () => button.click());
};
const beforeUnload = () => {
    const event = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(event);
    return event;
};
beforeEach(() => {
    jest.clearAllMocks();
    mockConfirmAvailable = true;
    mockConfirm.mockReset().mockResolvedValue(true);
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
const render = async () => {
    await act(async () => root.render(<ItemForm />));
    await act(async () => undefined);
};

test('editing locks the Type step in the progress bar', async () => {
    await render();
    expect(mockWizardProps).toMatchObject({ canNavigate: true, lockedSteps: [0] });
});

test('Cancel leaves a clean item without a confirmation or unload prompt', async () => {
    await render();
    expect(beforeUnload().defaultPrevented).toBe(false);
    await click('Cancel');
    expect(mockConfirm).not.toHaveBeenCalled();
    expect(mockNavigate).toHaveBeenCalledWith(-1);
});

test('a dirty item prompts on unload and Cancel uses the confirm dialog to discard or keep', async () => {
    await render();
    await click('Change title');
    expect(beforeUnload().defaultPrevented).toBe(true);
    mockConfirm.mockResolvedValue(false);
    await click('Cancel');
    expect(mockConfirm).toHaveBeenCalledWith({
        title: 'Discard unsaved changes?',
        message: 'You have unsaved changes. Leave this item and discard your draft?',
        confirmLabel: 'Discard changes',
        cancelLabel: 'Keep editing',
        destructive: true,
    });
    expect(mockNavigate).not.toHaveBeenCalled();
    expect(beforeUnload().defaultPrevented).toBe(true);
    mockConfirm.mockResolvedValue(true);
    await click('Cancel');
    expect(mockNavigate).toHaveBeenCalledWith(-1);
});

test('a missing confirmation provider fails closed without navigating away', async () => {
    mockConfirmAvailable = false;
    await render();
    await click('Change title');
    await click('Cancel');
    expect(mockNavigate).not.toHaveBeenCalled();
    expect(beforeUnload().defaultPrevented).toBe(true);
});

test('a confirmed save clears the dirty guard before navigation', async () => {
    await render();
    await click('Change title');
    expect(beforeUnload().defaultPrevented).toBe(true);
    await click('Save Changes');
    expect(fetchMock.mock.calls.some(([request]) => request.method === 'POST')).toBe(true);
    expect(mockNavigate).toHaveBeenCalledWith('/');
    expect(beforeUnload().defaultPrevented).toBe(false);
    await click('Cancel');
    expect(mockConfirm).not.toHaveBeenCalled();
    expect(mockNavigate).toHaveBeenCalledWith(-1);
});
