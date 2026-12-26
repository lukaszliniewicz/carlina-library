import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorItem, nativeEditorVersion } from '../form/test-fixtures/editorItemFixtures';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ItemForm from '../ItemForm';
import { readAIImport, type ConfiguredAIImport } from '../modals/aiImportData';

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
const mockConfirm = jest.fn(async () => true);
const mockSettings = { prefix: 'free_library', features: {} };
let mockEditorId: string | undefined = '23';
let mockSearch = '';
let mockLockedSteps: readonly number[] | undefined;
let mockAIData: ConfiguredAIImport;
let mockContentAutofocus = false;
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
        useParams: () => ({ id: mockEditorId }),
        useNavigate: () => mockNavigate,
        useSearchParams: () => [new URLSearchParams(mockSearch)],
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
jest.mock('../modals/AIModeModal', () => {
    const react = jest.requireActual<typeof import('react')>('react');
    const { createPortal } = jest.requireActual<typeof import('react-dom')>('react-dom');
    const DialogHost = ({ children }: { children: React.ReactNode }) => {
        const hostRef = react.useRef<HTMLDivElement>(null);
        const [shadow, setShadow] = react.useState<ShadowRoot | null>(null);
        react.useLayoutEffect(() => {
            const node = hostRef.current;
            if (!node) return;
            setShadow(node.shadowRoot ?? node.attachShadow({ mode: 'open' }));
        }, []);
        return (
            <div ref={hostRef} data-dialog-host>
                {shadow ? createPortal(children, shadow) : null}
            </div>
        );
    };
    return {
        __esModule: true,
        default: ({
            isOpen,
            onDataParsed,
        }: {
            isOpen: boolean;
            onDataParsed: (data: ConfiguredAIImport) => void;
        }) =>
            isOpen ? (
                <DialogHost>
                    <div role="dialog" aria-modal="true">
                        <button type="button" onClick={() => onDataParsed(mockAIData)}>
                            Apply AI data
                        </button>
                    </div>
                </DialogHost>
            ) : null,
    };
});
jest.mock('../wizard/WizardProgress', () => ({
    __esModule: true,
    default: ({ lockedSteps }: { lockedSteps?: readonly number[] }) => {
        mockLockedSteps = lockedSteps;
        return null;
    },
}));
jest.mock('../wizard/TypeStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../translation/TranslationBibliographyPanel', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../form/ItemLocalizationPanel', () => ({ __esModule: true, default: () => null }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/DetailsStep', () => ({
    __esModule: true,
    default: () => (
        <div>
            <h3>Details heading</h3>
            <input aria-label="Detail input" />
        </div>
    ),
}));
jest.mock('../wizard/ContentStep', () => {
    const react = jest.requireActual<typeof import('react')>('react');
    return {
        __esModule: true,
        default: () => {
            const action = react.useRef<HTMLButtonElement>(null);
            react.useLayoutEffect(() => {
                if (mockContentAutofocus) action.current?.focus();
            }, []);
            return (
                <div>
                    <h3>Content heading</h3>
                    <button ref={action} type="button">
                        Content action
                    </button>
                </div>
            );
        },
    };
});
jest.mock('../wizard/TaxonomyStep', () => ({
    __esModule: true,
    default: () => <h3>Classify heading</h3>,
}));
jest.mock('../wizard/ReviewStep', () => ({
    __esModule: true,
    default: () => <h3>Review heading</h3>,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
interface Request {
    path: string;
    method?: string;
    headers?: Record<string, string>;
}
const fetchMock = apiFetch as unknown as jest.Mock<(request: Request) => Promise<unknown>>;
let host: HTMLDivElement;
let root: Root;
let originalTitle: string;
const click = async (label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (candidate) => candidate.textContent?.trim() === label,
    );
    if (!button) throw new Error('Missing ' + label);
    await act(async () => button.click());
};
beforeEach(() => {
    jest.clearAllMocks();
    mockEditorId = '23';
    mockSearch = '';
    mockContentAutofocus = false;
    mockAIData = {
        ...readAIImport('{"title":"AI title"}', new Set()),
        type_term_id: '5',
        parent_id: '',
    };
    originalTitle = document.title;
    document.title = 'Existing page | Example Site';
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
        .mockImplementation(async (request) => (request.method === 'POST' ? {} : item));
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    document.title = originalTitle;
});
const render = async () => {
    await act(async () => root.render(<ItemForm />));
    await act(async () => undefined);
};

test.each([' – ', ' — ', ' | '])(
    'a step change updates the title with suffix %s and focuses the new step panel',
    async (separator) => {
        document.title = `Existing page${separator}Example Site`;
        await render();
        expect(document.title).toBe(`Existing page${separator}Example Site`);
        expect(host.querySelector(':focus')).toBeNull();
        const panel = host.querySelector<HTMLElement>('[data-editor-step="1"]');
        expect(panel?.getAttribute('tabindex')).toBe('-1');

        await click('Next');

        expect(host.querySelector('[data-editor-step]')?.getAttribute('data-editor-step')).toBe(
            '2',
        );
        expect(document.title).toBe(`Content${separator}Example Site`);
        expect(host.querySelector(':focus')).toBe(host.querySelector('[data-editor-step="2"]'));
    },
);

test('the last occurring separator owns the site suffix', async () => {
    document.title = 'Edit Item – Section | Site';
    await render();
    await click('Next');
    expect(document.title).toBe('Content | Site');
});

test('a title without a recognised separator becomes the step label', async () => {
    document.title = 'Existing page';
    await render();
    await click('Next');
    expect(document.title).toBe('Content');
});

test('focus already inside the new step is left there on a later step change', async () => {
    await render();
    mockContentAutofocus = true;
    await click('Next');
    const action = Array.from(host.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === 'Content action',
    );
    const panel = host.querySelector('[data-editor-step="2"]');
    expect(action).not.toBeUndefined();
    expect(host.ownerDocument.activeElement).toBe(action);
    expect(host.ownerDocument.activeElement).not.toBe(panel);
});

test('an open dialog keeps focus while the AI import advances the step behind it', async () => {
    mockEditorId = undefined;
    await render();
    await click('AI Auto-Fill');
    const dialogHost = host.querySelector<HTMLElement>('[data-dialog-host]');
    const shadow = dialogHost?.shadowRoot;
    const apply = shadow?.querySelector<HTMLButtonElement>('button');
    expect(apply).toBeDefined();
    await act(async () => apply?.focus());
    expect(shadow?.activeElement).toBe(apply);

    await act(async () => apply?.click());

    const panel = host.querySelector<HTMLElement>('[data-editor-step="1"]');
    expect(panel).not.toBeNull();
    expect(document.title).toBe('Details | Example Site');
    expect(shadow?.activeElement).toBe(apply);
    expect(host.ownerDocument.activeElement).not.toBe(panel);
});

test.each([
    ['content', '2'],
    ['details', '1'],
    // An item that has a type keeps it.
    ['type', '1'],
    ['elsewhere', '1'],
])('an address that names the step %s opens step %s', async (name, step) => {
    mockSearch = `step=${name}`;
    await render();
    expect(host.querySelector('[data-editor-step]')?.getAttribute('data-editor-step')).toBe(step);
    expect(mockLockedSteps).toEqual([0]);
});

test('an item without a type can be given one', async () => {
    const item = (await fetchMock({ path: 'items/23' })) as Record<string, unknown>;
    fetchMock.mockImplementation(async () => ({
        ...item,
        terms: { type: [] },
        taxonomies: { free_library_type: '' },
    }));
    mockSearch = 'step=type';
    await render();
    expect(host.querySelector('[data-editor-step]')?.getAttribute('data-editor-step')).toBe('0');
    expect(mockLockedSteps).toEqual([]);
});
