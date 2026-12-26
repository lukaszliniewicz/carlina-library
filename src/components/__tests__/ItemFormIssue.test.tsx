import { routerMock as mockRouter } from '../form/test-fixtures/routerMock';
import { nativeEditorType as mockNativeType } from '../form/test-fixtures/editorTypeFixtures';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import ItemForm from '../ItemForm';

const mockNotify = jest.fn();
const mockNavigate = jest.fn();
let mockParams = '';
const mockSettings = {
    prefix: 'free_library',
    features: {},
    rest_url: 'https://library.example/wp-json/free-library/v1/',
    rest_nonce: 'nonce',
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
        useParams: () => ({}),
        useNavigate: () => mockNavigate,
        useSearchParams: () => [new URLSearchParams(mockParams)],
        Link: ({ to, children }: any) => <a href={to}>{children}</a>,
    }),
);
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: async ({ path }: { path: string }) =>
        path.includes('taxonomies/type/terms')
            ? [
                  {
                      id: 5,
                      slug: 'periodical-issue',
                      media_type: 'document',
                      logical_archetype: 'unit',
                      type_config: {
                          fields: {
                              part_detail_1: { label: 'Volume', type: 'text' },
                              part_detail_2: { label: 'Issue', type: 'text' },
                              date_display: { label: 'Publication Date', type: 'date' },
                          },
                      },
                  },
              ].map((type) => mockNativeType(type))
            : [],
}));
jest.mock('../modals/BookSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/ArticleSearchModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../modals/AIModeModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/WizardProgress', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/TypeStep', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ParentItemSelector', () => ({ __esModule: true, default: () => null }));
jest.mock('../form/SmartFileUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../form/RichTextEditor', () => ({ __esModule: true, default: () => null }));
jest.mock('../form/LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../wizard/ContentStep', () => ({
    __esModule: true,
    default: ({ setFileFormats }: any) => (
        <button
            onClick={() =>
                setFileFormats([
                    {
                        id: 31,
                        format: 'pdf',
                        source_type: 'file',
                        source_value: 'a.pdf',
                        version_role: 'main',
                    },
                ])
            }
        >
            Add file
        </button>
    ),
}));
jest.mock('../wizard/TaxonomyStep', () => ({
    __esModule: true,
    default: ({ selectedCategories, tags }: any) => (
        <output>{JSON.stringify({ selectedCategories, tags })}</output>
    ),
}));
jest.mock('../form/ItemLocalizationPanel', () => ({ __esModule: true, default: () => null }));
jest.mock('../translation/TranslationBibliographyPanel', () => ({
    __esModule: true,
    default: () => null,
}));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const save = apiFetch as unknown as jest.Mock<(options: any) => Promise<any>>;
const transport = jest.mocked(libraryRestTransport);
const defaults = {
    publisher: 'Harbour Press',
    identifier_1: '1234-5679',
    container_title: 'The Open Door',
    language_code: 'en',
    language_codes: [],
    tags: ['letters'],
    categories: [4],
    visibility: 'public',
    access_level: 'public',
    is_unlisted: false,
};
let answer: (path: string) => { status: number; data: unknown };
let saved: Record<string, any>[];
let root: Root, host: HTMLDivElement;

beforeEach(() => {
    jest.useFakeTimers();
    jest.clearAllMocks();
    mockParams = 'type=periodical-issue&parent_id=3';
    answer = (path) => ({
        status: 200,
        data: {
            periodical: { id: 3, title: 'The Open Door' },
            defaults,
            suggested_title: path.includes('number=') ? 'The Open Door, No. 2' : '',
            same_number: path.includes('number=2')
                ? {
                      total: 6,
                      issues: [
                          {
                              id: 7,
                              title: 'Spring number',
                              status: 'draft',
                              edit_url: 'https://library.example/edit-item/7?step=details',
                          },
                      ],
                  }
                : { total: 0, issues: [] },
        },
    });
    transport.mockImplementation(async ({ path }) => {
        const { status, data } = answer(path);
        return { ok: status === 200, status, data, headers: { get: () => null } };
    });
    saved = [];
    save.mockImplementation(async (options) => {
        saved.push(options.data);
        return { id: 77, status: options.data.item_status };
    });
    Object.assign(window, {
        freeLibrarySettings: { ...mockSettings, is_logged_in: true, user_id: 7 },
    });
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
});

const wait = () =>
    act(async () => {
        await jest.advanceTimersByTimeAsync(500);
    });
const open = async () => {
    await act(async () => root.render(<ItemForm />));
    await wait();
};
const field = (label: string) => {
    const found = Array.from(host.querySelectorAll('label')).find((each) =>
        each.textContent?.startsWith(label),
    );
    const input = found && host.querySelector<HTMLInputElement>(`[id="${found.htmlFor}"]`);
    if (!input) throw new Error(`Missing field: ${label}`);
    return input;
};
const type = async (label: string, value: string) => {
    const input = field(label);
    await act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await wait();
};
const press = async (name: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (each) => each.textContent?.trim() === name,
    );
    if (!button) throw new Error(`Missing button: ${name}`);
    await act(async () => button.click());
};
const asked = () => transport.mock.calls.map(([{ path }]) => path);

test('starts with what the periodical has, and says so', async () => {
    await open();
    expect(asked()).toEqual(['items/3/issue-defaults']);
    expect(field('Publisher').value).toBe('Harbour Press');
    expect(field('ISSN').value).toBe('1234-5679');
    expect(field('Title of the periodical').value).toBe('The Open Door');
    expect(host.textContent).toContain('are taken over from “The Open Door”');
});

test('keeps what was typed before the answer came, and what is changed afterwards', async () => {
    let release!: () => void;
    const held = new Promise<void>((resolve) => (release = resolve));
    const usual = transport.getMockImplementation()!;
    transport.mockImplementationOnce(async (options) => {
        await held;
        return usual(options);
    });
    await act(async () => root.render(<ItemForm />));
    await wait();
    await act(async () => {
        const input = field('Publisher');
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            'Mine',
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await act(async () => release());
    expect(field('Publisher').value).toBe('Mine');
    expect(field('ISSN').value).toBe('1234-5679');
    await type('ISSN', '');
    await type('Issue', '3');
    expect(field('ISSN').value).toBe('');
});

test('cannot be saved before the periodical has answered', async () => {
    let release!: () => void;
    const held = new Promise<void>((resolve) => (release = resolve));
    const usual = transport.getMockImplementation()!;
    transport.mockImplementation(async (options) => {
        await held;
        return usual(options);
    });
    await open();
    await type('Title', 'Spring number');
    await press('Next');
    await press('Add file');
    await press('Next');
    await press('Next');
    const buttons = () =>
        Array.from(host.querySelectorAll('button')).filter((each) =>
            ['Save Draft', 'Publish'].includes(each.textContent?.trim() ?? ''),
        );
    expect(buttons().map((each) => each.disabled)).toEqual([true, true]);
    await press('Publish');
    expect(saved).toHaveLength(0);
    await act(async () => release());
    await wait();
    expect(buttons().map((each) => each.disabled)).toEqual([false, false]);
    await press('Publish');
    expect(saved[0]).toMatchObject({ publisher: 'Harbour Press', access_level: 'public' });
});

test('does not wait for an answer for ever, and still takes it when it comes', async () => {
    let release!: () => void;
    const held = new Promise<void>((resolve) => (release = resolve));
    const usual = transport.getMockImplementation()!;
    transport.mockImplementation(async (options) => {
        await held;
        return usual(options);
    });
    await open();
    expect(host.querySelector('[role="alert"]')).toBeNull();
    await act(async () => {
        await jest.advanceTimersByTimeAsync(15_000);
    });
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('could not be read');
    await type('Title', 'Spring number');
    await press('Next');
    await press('Add file');
    await press('Next');
    await press('Next');
    // Also where it is saved.
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('could not be read');
    await press('Back');
    await press('Back');
    await press('Back');
    await act(async () => release());
    await wait();
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(field('Publisher').value).toBe('Harbour Press');
});

test('points out an issue with the same number and offers a title', async () => {
    await open();
    await type('Issue', '2');
    expect(asked().at(-1)).toBe('items/3/issue-defaults?number=2');
    expect(host.textContent).toContain('This issue seems to be in “The Open Door” already:');
    expect(host.querySelector('a[target="_blank"]')?.getAttribute('href')).toBe(
        'https://library.example/edit-item/7?step=details',
    );
    expect(host.textContent).toContain('Spring number (Draft)');
    expect(host.textContent).toContain('And 5 more.');
    await press('Use “The Open Door, No. 2”');
    expect(field('Title').value).toBe('The Open Door, No. 2');
    expect(host.textContent).not.toContain('Use “');
    await type('Issue', '3');
    expect(host.textContent).not.toContain('This issue seems to be');
});

test('saves what it took over and leads on to the table of contents', async () => {
    await open();
    await type('Title', 'Spring number');
    await press('Next');
    await press('Add file');
    await press('Next');
    expect(host.querySelector('output')?.textContent).toBe(
        '{"selectedCategories":[4],"tags":"letters"}',
    );
    await press('Next');
    expect(host.querySelector('select')?.value).toBe('public');
    await press('Publish');
    expect(saved).toHaveLength(1);
    expect(saved[0]).toMatchObject({
        item_parent_id: '3',
        publisher: 'Harbour Press',
        identifier_1: '1234-5679',
        container_title: 'The Open Door',
        language_code: 'en',
        tags: ['letters'],
        access_level: 'public',
        taxonomies: { type: 5, content_category: [4] },
    });
    expect(mockNavigate).not.toHaveBeenCalled();
    expect(host.ownerDocument.activeElement?.textContent).toBe('“Spring number” is in the library');
    expect(Array.from(host.querySelectorAll('a')).map((link) => link.getAttribute('href'))).toEqual(
        ['/edit-item/77?step=content', '/edit-item/3?step=content'],
    );
    await press('Add the next issue');
    expect(mockNavigate).toHaveBeenCalledWith('/add-item?type=periodical-issue&parent_id=3');
    await wait();
    expect(field('Title').value).toBe('');
    expect(field('Publisher').value).toBe('Harbour Press');
});

test('a failure can be tried again; somebody who may not edit the periodical sees none', async () => {
    const usual = answer;
    answer = () => ({ status: 503, data: { code: 'issue_read_failed', message: 'No.' } });
    await open();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('could not be read');
    answer = usual;
    await press('Try again');
    await wait();
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(field('Publisher').value).toBe('Harbour Press');

    await act(async () => root.unmount());
    root = createRoot(host);
    answer = () => ({ status: 404, data: { code: 'issue_periodical_not_found', message: 'No.' } });
    await open();
    expect(host.querySelector('[role="alert"]')).toBeNull();
    expect(field('Publisher').value).toBe('');
});
