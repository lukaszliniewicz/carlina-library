import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import { act, ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import apiFetch from '@wordpress/api-fetch';
import MyLibrary from '../../MyLibrary';
import { takeMicrophone } from '../../../speech/speaking';
import { ReadingAnnotation } from '../workspaceRecords';
import { collectionFixture } from '../collectionTestFixture';
import { itemFixture, mediaFixture } from '../itemTestFixture';
import { ConfirmOptions } from '../../../contexts/NotificationsContext';
import { readLibraryReturn } from '../../../utils/libraryReturn';
import * as readingModel from '../readingModel';

jest.mock('../../reader/readerNoteField');

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing workspace integration fixture value.');
    return value;
}

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
let mockSettings: {
    user_id: number;
    is_logged_in: boolean;
    rest_nonce: string;
    is_editor_or_admin?: boolean;
    library_page_url?: string;
    name_in_bar?: boolean;
    presentation?: { catalogue_name: string };
} = { user_id: 7, is_logged_in: true, rest_nonce: 'synthetic-nonce' };
const mockNotify = jest.fn();
const mockConfirm = jest.fn<(options: ConfirmOptions) => Promise<boolean>>();
const writeClipboard = jest.fn<(text: string) => Promise<void>>();
const createURL = jest.fn<(blob: Blob) => string>();
const revokeURL = jest.fn<(url: string) => void>();
const originalProperties = [
    [navigator, 'clipboard', Object.getOwnPropertyDescriptor(navigator, 'clipboard')],
    [URL, 'createObjectURL', Object.getOwnPropertyDescriptor(URL, 'createObjectURL')],
    [URL, 'revokeObjectURL', Object.getOwnPropertyDescriptor(URL, 'revokeObjectURL')],
] as const;
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: mockConfirm }),
}));
// Keep the real controls without hundreds of decorative SVG trees in pagination fixtures.
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
// Modal focus/portals have their own fixture; keep the real creation form in this mount.
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ isOpen, children }: { isOpen: boolean; children: ReactNode }) =>
        isOpen ? <div role="dialog">{children}</div> : null,
}));
jest.mock('../../ItemCard', () => ({
    __esModule: true,
    default: ({
        item,
        onRemove,
        detail,
        action,
    }: {
        item: { title?: string; is_bookmarked?: unknown };
        onRemove?: () => void;
        detail?: ReactNode;
        action?: ReactNode;
    }) => (
        <div data-bookmarked={item.is_bookmarked === true ? 'true' : 'false'}>
            <p>{item.title}</p>
            {detail}
            {action}
            {onRemove && <button onClick={onRemove}>Synthetic catalogue deletion completed</button>}
        </div>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const originalLocation = window.location.pathname + window.location.search + window.location.hash;
const healthy = (path: string): unknown =>
    path === 'users/me/settings'
        ? { profile_visibility: 'private', profile_sharing_token: 'synthetic-profile-token' }
        : [];
const exportAnnotation = (id: number): ReadingAnnotation => ({
    id,
    item_id: id,
    version_id: id + 1000,
    format: 'pdf',
    annotation_type: 'bookmark',
    locator: { page: 1 },
    note: null,
    created_at: '2026-10-15 10:00:00',
    updated_at: '2026-10-15 10:00:00',
    item: { id, title: `Export book ${id}`, slug: 'export-book' },
});
const flush = async () =>
    act(async () => {
        for (let turn = 0; turn < 16; turn++) await Promise.resolve();
    });
const clickChip = (host: HTMLElement, label: string) => {
    const group = host.querySelector('[role="group"][aria-label="Show"]');
    const chip = Array.from(group?.querySelectorAll('button') ?? []).find((candidate) =>
        candidate.textContent?.trim().startsWith(label),
    );
    expect(chip).toBeDefined();
    act(() => chip?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
};
const deferred = () => {
    let resolve!: (value: unknown) => void;
    const promise = new Promise<unknown>((accept) => {
        resolve = accept;
    });
    return { promise, resolve };
};
const clickButton = (host: HTMLElement, label: string) => {
    const button = Array.from(host.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === label,
    );
    expect(button).toBeDefined();
    act(() => button?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
};
const chooseExport = (host: HTMLElement, label: 'Copy as text' | 'Download as a file (.md)') => {
    clickButton(host, 'Export');
    const item = Array.from(document.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === label,
    );
    expect(item).toBeDefined();
    act(() => item?.click());
};
const setReadingSearch = (host: HTMLElement, family: 'progress' | 'annotations', value: string) => {
    const input = host.querySelector(
        family === 'progress'
            ? 'input[aria-label="Search current reads"]'
            : 'input[aria-label="Search notes & highlights"]',
    );
    expect(input).not.toBeNull();
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            value,
        );
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const readingRow = (id: number) => ({
    ...exportAnnotation(id),
    progress_percent: 10,
    last_read_at: '2026-10-15 10:00:00',
});
type EditedField = 'note' | 'citation' | 'tags';
const readingCard = (host: HTMLElement, id: number) => {
    const card = host.querySelector<HTMLElement>(`.fl-saved-note-card[data-annotation-id="${id}"]`);
    if (!card) throw new Error(`Missing synthetic annotation card ${id}.`);
    return card;
};
const openCardMenu = (card: HTMLElement) => {
    const trigger = Array.from(card.querySelectorAll('button')).find((button) =>
        button.getAttribute('aria-label')?.startsWith('More for '),
    );
    expect(trigger).toBeDefined();
    act(() => trigger?.click());
};
const clickCardMenuItem = (card: HTMLElement, label: string) => {
    openCardMenu(card);
    // The menu renders in a portal outside the card element.
    clickButton(document.body, label);
};
const editingSection = (host: HTMLElement, id: number, field: EditedField) => {
    const card = readingCard(host, id);
    const heading = Array.from(card.querySelectorAll('h4')).find(
        (node) => node.textContent?.trim().toLowerCase() === field,
    );
    const section = heading?.closest('section');
    if (!section) throw new Error(`Missing synthetic ${field} editor section.`);
    return section;
};
const editReadingField = (host: HTMLElement, id: number, field: EditedField, value: string) => {
    const card = readingCard(host, id);
    let expanded = true;
    try {
        editingSection(host, id, field);
    } catch {
        expanded = false;
    }
    if (!expanded) clickCardMenuItem(card, 'Details');
    const section = editingSection(host, id, field);
    const edit = Array.from(section.querySelectorAll('button')).find(
        (button) => button.textContent === 'Edit' || button.textContent === 'Add',
    );
    if (edit) act(() => edit.click());
    const input = section.querySelector<HTMLInputElement | HTMLTextAreaElement>(
        field === 'tags' ? 'input[type="text"]' : 'textarea',
    );
    expect(input).not.toBeNull();
    act(() => {
        const prototype =
            field === 'tags' ? HTMLInputElement.prototype : HTMLTextAreaElement.prototype;
        Object.getOwnPropertyDescriptor(prototype, 'value')?.set?.call(input, value);
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const savedRow = (id: number): ReadingAnnotation => ({
    ...exportAnnotation(id),
    note: `Original note ${id}`,
    citation_text: `Original citation ${id}`,
    tags: [`original-${id}`],
});
const mount = (userId?: number, entry = '/', routeBaseUrl = '') => {
    // Mirror BrowserRouter's address for the workspace's existing window-location probe.
    window.history.replaceState(null, '', entry);
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entryRoot = { root, host };
    mounted.push(entryRoot);
    const render = (target?: number) =>
        act(() =>
            root.render(
                <MemoryRouter initialEntries={[entry]}>
                    <MyLibrary userId={target} routeBaseUrl={routeBaseUrl} />
                </MemoryRouter>,
            ),
        );
    render(userId);
    return {
        host,
        render,
        unmount: () => {
            const index = mounted.indexOf(entryRoot);
            if (index < 0) return;
            act(() => root.unmount());
            mounted.splice(index, 1);
            host.remove();
        },
    };
};

beforeEach(() => {
    mockSettings = { user_id: 7, is_logged_in: true, rest_nonce: 'synthetic-nonce' };
    window.sessionStorage.clear();
    fetchMock.mockReset();
    mockNotify.mockClear();
    mockConfirm.mockReset().mockResolvedValue(false);
    writeClipboard.mockReset().mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: writeClipboard },
    });
    createURL.mockReset().mockReturnValue('blob:synthetic-export');
    revokeURL.mockReset();
    Object.defineProperty(URL, 'createObjectURL', { configurable: true, value: createURL });
    Object.defineProperty(URL, 'revokeObjectURL', { configurable: true, value: revokeURL });
    // The export menu's popover observes its own size; jsdom has no ResizeObserver.
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        value: class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    });
    fetchMock.mockImplementation(async ({ path }) => healthy(String(path)));
});

test('a completed catalogue deletion refreshes saved books without toggling a bookmark', async () => {
    let removed = false;
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks') return removed ? [] : [21];
        if (String(path).startsWith('items?include='))
            return [itemFixture({ id: 21, title: 'Saved catalogue item' })];
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    expect(view.host.textContent).toContain('Saved catalogue item');
    removed = true;
    clickButton(view.host, 'Synthetic catalogue deletion completed');
    await flush();
    expect(
        fetchMock.mock.calls.some(
            ([options]) => options.method === 'POST' || options.method === 'PUT',
        ),
    ).toBe(false);
    expect(
        fetchMock.mock.calls.filter(([options]) => options.path === 'users/7/bookmarks'),
    ).toHaveLength(2);
    expect(view.host.textContent).not.toContain('Saved catalogue item');
});

test('bookmark completion refreshes only its own personal workspace', async () => {
    let removed = false;
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks') return removed ? [] : [22];
        if (String(path).startsWith('items?include='))
            return [itemFixture({ id: 22, title: 'Saved event item' })];
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    act(() =>
        window.dispatchEvent(
            new CustomEvent('free-library:bookmarks-changed', {
                detail: { userId: 8, itemId: 22, isBookmarked: false },
            }),
        ),
    );
    await flush();
    expect(
        fetchMock.mock.calls.filter(([options]) => options.path === 'users/7/bookmarks'),
    ).toHaveLength(1);
    removed = true;
    act(() =>
        window.dispatchEvent(
            new CustomEvent('free-library:bookmarks-changed', {
                detail: { userId: 7, itemId: 22, isBookmarked: false },
            }),
        ),
    );
    await flush();
    expect(
        fetchMock.mock.calls.filter(([options]) => options.path === 'users/7/bookmarks'),
    ).toHaveLength(2);
    expect(view.host.textContent).not.toContain('Saved event item');
    expect(
        fetchMock.mock.calls.some(
            ([options]) => options.method === 'POST' || options.method === 'PUT',
        ),
    ).toBe(false);
});

afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
    for (const [object, key, descriptor] of originalProperties) {
        if (descriptor) Object.defineProperty(object, key, descriptor);
        else Reflect.deleteProperty(object, key);
    }
    window.history.replaceState(null, '', originalLocation);
});

test('anonymous self-library shows login immediately and starts no HTTP request', async () => {
    mockSettings = { ...mockSettings, user_id: 0, is_logged_in: false };
    const view = mount();
    expect(view.host.textContent).toBe('Please log in.');
    await flush();
    expect(view.host.textContent).toBe('Please log in.');
    expect(fetchMock).not.toHaveBeenCalled();
});

test('the name of the library is there from the start and leads to the catalogue', async () => {
    mockSettings = {
        ...mockSettings,
        name_in_bar: true,
        presentation: { catalogue_name: 'Example shelf' },
    };
    fetchMock.mockImplementation(async ({ path }) => healthy(String(path)));
    const view = mount();
    const names = () =>
        [...view.host.querySelectorAll('a')].filter((a) => a.textContent === 'Example shelf');
    expect(view.host.textContent).toContain('Loading library...');
    expect(names().map((a) => a.getAttribute('href'))).toEqual(['/']);
    await flush();
    expect(view.host.textContent).not.toContain('Loading library...');
    expect(names()).toHaveLength(1);
});

test('one failed family renders the rest with a named notice and a quiet retry', async () => {
    let fail = true;
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks' && fail) {
            fail = false;
            throw { code: 'catalogue_unavailable', message: 'synthetic private SQL detail' };
        }
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    expect(view.host.querySelector('[role="alert"]')?.textContent).toBe(
        'Some of My Library could not be loaded: My Books.Try again',
    );
    expect(view.host.textContent).not.toContain('synthetic private');
    expect(view.host.textContent).not.toContain('Loading library...');
    expect(view.host.textContent).toContain('Notes & highlights');
    clickButton(view.host, 'Try again');
    await flush();
    expect(view.host.querySelector('[role="alert"]')).toBeNull();
    expect(view.host.textContent).not.toContain('Loading library...');
    expect(view.host.textContent).toContain('Notes & highlights');
});

test('malformed item action hints reach generic retry and recover without a write', async () => {
    let malformed = true;
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks') return [21];
        if (String(path).startsWith('items?include='))
            return [
                {
                    ...itemFixture({ id: 21, title: 'Recovered item' }),
                    ...(malformed
                        ? {
                              capabilities: {
                                  edit: { private_detail: 'synthetic-private' },
                                  delete: false,
                                  share: false,
                              },
                          }
                        : {}),
                },
            ];
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    expect(view.host.querySelector('[role="alert"]')?.textContent).toBe(
        'Some of My Library could not be loaded: My Books.Try again',
    );
    expect(view.host.textContent).not.toContain('synthetic-private');
    expect(view.host.textContent).not.toContain('Recovered item');
    malformed = false;
    clickButton(view.host, 'Try again');
    await flush();
    expect(view.host.querySelector('[role="alert"]')).toBeNull();
    expect(view.host.textContent).toContain('Recovered item');
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('malformed collection render data uses the generic retry path before rendering', async () => {
    let malformed = true;
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('collections?submitter=')
            ? [
                  malformed
                      ? { ...collectionFixture(), title: { private_detail: 'synthetic-private' } }
                      : collectionFixture(),
              ]
            : healthy(String(path)),
    );
    const view = mount();
    await flush();
    expect(view.host.querySelector('[role="alert"]')?.textContent).toBe(
        'Some of My Library could not be loaded: My collections.Try again',
    );
    expect(view.host.textContent).not.toContain('synthetic-private');
    malformed = false;
    clickButton(view.host, 'Try again');
    await flush();
    expect(view.host.querySelector('[role="alert"]')).toBeNull();
    const tab = Array.from(view.host.querySelectorAll('button')).find((button) =>
        button.textContent?.startsWith('My collections'),
    );
    expect(tab).toBeDefined();
    act(() => tab?.click());
    await flush();
    expect(view.host.querySelector('article h4')?.textContent).toBe('My collection');
    expect(fetchMock.mock.calls.some(([options]) => options.method)).toBe(false);
});

test('item-only reading retains metadata navigation without inventing a version-zero reader', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/progress?'))
            return [
                {
                    id: 9,
                    item_id: 9,
                    version_id: 0,
                    format: '',
                    locator: null,
                    progress_percent: 10,
                    last_read_at: '2026-10-16 10:00:00',
                    created_at: '2026-10-16 10:00:00',
                    updated_at: '2026-10-16 10:00:00',
                    item: { id: 9, title: 'Item-only reading', slug: 'item-only-reading' },
                    version: {
                        id: 0,
                        original_filename: '',
                        variant_label: '',
                        file_type: '',
                        language_code: '',
                    },
                },
            ];
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    expect(view.host.querySelector('[role="alert"]')).toBeNull();
    expect(view.host.textContent).toContain('Item-only reading');
    expect(view.host.querySelector('a[href="/item/item-only-reading"]')).not.toBeNull();
    expect(view.host.querySelector('a[href="/reader/0"]')).toBeNull();
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('selected reading resource preserves loaded counts, item-only destinations and clearing the filter', async () => {
    const item = { id: 7, title: 'Selected resource', slug: 'selected-resource' };
    const annotation = {
        ...exportAnnotation(7),
        annotation_type: 'note',
        version_id: 0,
        format: '',
        item,
    };
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?'))
            return [annotation, { ...annotation, id: 8, annotation_type: 'highlight' }];
        if (String(path).startsWith('reader/progress?'))
            return [{ ...readingRow(7), version_id: 0, format: '', item }];
        return healthy(String(path));
    });
    const view = mount(
        undefined,
        '/?view=saved-reading&resource=item%3A7&type=note',
        'https://library.example/portal',
    );
    await flush();
    const resource = view.host.querySelector<HTMLElement>(
        '[aria-label="Selected saved-note resource"]',
    );
    expect(resource).not.toBeNull();
    expect(resource?.textContent).toContain('Selected resource');
    expect(resource?.textContent).toContain('1 / 2 shown');
    const links = Array.from(resource?.querySelectorAll('a') || []);
    for (const label of ['Continue', 'Open latest saved', 'Open item']) {
        expect(links.find((link) => link.textContent === label)?.getAttribute('href')).toBe(
            'https://library.example/portal/item/selected-resource',
        );
    }
    expect(resource?.querySelector('a[href*="/reader/0"]')).toBeNull();
    if (!resource) throw new Error('Missing synthetic resource panel');
    clickButton(resource, 'All resources');
    await flush();
    expect(view.host.querySelector('[aria-label="Selected saved-note resource"]')).toBeNull();
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('reading navigation survives a failed load and retry when its collection is absent from the loaded options', async () => {
    let failed = true;
    const annotation = {
        ...exportAnnotation(7),
        annotation_type: 'note',
        note: 'Opened saved note',
    };
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks' && failed)
            throw new Error('Synthetic failed required read');
        if (String(path).startsWith('reader/annotations?')) return [annotation];
        if (String(path).startsWith('collections/3?')) return { id: 3, item_ids: [7] };
        return healthy(String(path));
    });
    const view = mount(
        undefined,
        '/?view=saved-reading&resource=item%3A7&collection=3&annotation=7',
    );
    await flush();
    expect(view.host.querySelector('[role="alert"]')).not.toBeNull();
    failed = false;
    clickButton(view.host, 'Try again');
    await flush();
    expect(view.host.querySelector('[aria-label="Selected saved-note resource"]')).not.toBeNull();
    expect(
        fetchMock.mock.calls.some(([options]) => String(options.path).startsWith('collections/3?')),
    ).toBe(true);
    expect(
        Array.from(readingCard(view.host, 7).querySelectorAll('section h4')).map(
            (heading) => heading.textContent,
        ),
    ).toContain('Note');
    expect(readingCard(view.host, 7).textContent).toContain('Opened saved note');
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('a requested resource outside the initial page survives until its filtered page arrives', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?'))
            return [exportAnnotation(String(path).includes('item_id=7') ? 7 : 1)];
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading&resource=item%3A7');
    await flush();
    clickButton(view.host, 'Load more saved items');
    await flush();
    expect(
        view.host.querySelector('[aria-label="Selected saved-note resource"]')?.textContent,
    ).toContain('Export book 7');
    expect(
        fetchMock.mock.calls.some(([options]) => String(options.path).includes('item_id=7')),
    ).toBe(true);
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('opaque reading locators cannot break the workspace or trigger a repair write', async () => {
    const unsafePage = JSON.parse('{"page":{"valueOf":0,"toString":0}}');
    const unsafeProgress = JSON.parse('{"progress_percent":{"valueOf":0,"toString":0}}');
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?'))
            return [{ ...exportAnnotation(7), locator: unsafePage, sort_key: '' }];
        if (String(path).startsWith('reader/progress?'))
            return [
                {
                    id: 9,
                    item_id: 9,
                    version_id: 1009,
                    format: 'epub',
                    locator: unsafeProgress,
                    progress_percent: 10,
                    last_read_at: '2026-10-16 10:00:00',
                    created_at: '2026-10-16 10:00:00',
                    updated_at: '2026-10-16 10:00:00',
                    item: { id: 9, title: 'Reading entry', slug: 'reading-entry' },
                },
            ];
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    expect(view.host.querySelector('[role="alert"]')).toBeNull();
    expect(view.host.textContent).toContain('Reading entry');
    expect(view.host.textContent).toContain('EPUB');
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('a public-profile transition hides and clears owner data before admitting the visitor result', async () => {
    let resolveVisitor: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks') return [1];
        if (path === 'items?include=1&per_page=100&hierarchy=omit')
            return [
                itemFixture({
                    id: 1,
                    title: 'Owner private book',
                    slug: 'private-book',
                    visibility: 'private',
                }),
            ];
        if (path === 'users/8/bookmarks')
            return new Promise((resolve) => {
                resolveVisitor = resolve;
            });
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    expect(view.host.textContent).toContain('Owner private book');
    view.render(8);
    expect(view.host.textContent).toContain('Loading library...');
    expect(view.host.querySelector('[aria-busy="true"] [role="status"].sr-only')?.textContent).toBe(
        'Loading library...',
    );
    expect(view.host.querySelectorAll('[aria-busy="true"] .fl-skeleton').length).toBeGreaterThan(0);
    expect(view.host.textContent).not.toContain('Owner private book');
    await act(async () => {
        resolveVisitor([]);
    });
    await flush();
    expect(view.host.textContent).toContain('User Library');
    expect(view.host.textContent).not.toContain('Owner private book');
    expect(view.host.textContent).not.toContain('Library Profile Settings');
});

test.each(['annotations'] as const)(
    'a late %s page cannot populate a refreshed authorization context',
    async (family) => {
        const row = (id: number) => ({
            id,
            item_id: id,
            version_id: id + 1000,
            format: 'pdf',
            locator: { page: 1 },
            annotation_type: 'bookmark',
            selected_text: 'Synthetic reading excerpt',
            note: null,
            progress_percent: 10,
            last_read_at: '2026-10-15 10:00:00',
            created_at: '2026-10-15 10:00:00',
            updated_at: '2026-10-15 10:00:00',
            item: { id, title: `Reading book ${id}`, slug: `reading-book-${id}` },
        });
        let initialPage = true;
        let resolvePage: (value: unknown) => void = () => undefined;
        fetchMock.mockImplementation(async ({ path }) => {
            if (String(path).startsWith(`reader/${family}?`)) {
                const params = new URLSearchParams(String(path).split('?')[1]);
                if (params.get('offset') === '100') {
                    return new Promise((resolve) => {
                        resolvePage = resolve;
                    });
                }
                return initialPage ? Array.from({ length: 100 }, (_, index) => row(index + 1)) : [];
            }
            return healthy(String(path));
        });
        const view = mount(undefined, '/');
        await flush();
        const button = Array.from(view.host.querySelectorAll('button')).find(
            (candidate) => candidate.textContent === 'Load more saved items',
        );
        expect(button).toBeDefined();
        act(() => button?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
        await flush();
        expect(fetchMock.mock.calls.some(([{ path }]) => String(path).includes('offset=100'))).toBe(
            true,
        );
        initialPage = false;
        mockSettings = { ...mockSettings, rest_nonce: 'refreshed-synthetic-nonce' };
        view.render();
        await flush();
        await act(async () => resolvePage([row(999)]));
        await flush();
        expect(view.host.textContent).not.toContain('Reading book 999');
        expect(view.host.textContent).not.toContain('Reading book 1');
    },
);

test.each(['annotations'] as const)(
    '%s pagination starts each filter at zero and preserves the base cursor',
    async (family) => {
        const offsets: string[] = [];
        fetchMock.mockImplementation(async ({ path }) => {
            if (!String(path).startsWith(`reader/${family}?`)) return healthy(String(path));
            const params = new URLSearchParams(String(path).split('?')[1]);
            const offset = Number(params.get('offset'));
            if (params.has('search')) {
                offsets.push(String(offset));
                return [readingRow(1), readingRow(101)];
            }
            if (offset === 0)
                return Array.from({ length: 100 }, (_, index) => readingRow(index + 1));
            return [readingRow(102)];
        });
        const view = mount(undefined, '/');
        await flush();
        const more = 'Load more saved items';
        setReadingSearch(view.host, family, 'Export book 1');
        await flush();
        clickButton(view.host, more);
        await flush();
        expect(offsets).toEqual(['0']);
        expect(view.host.textContent).toContain('Export book 101');
        expect(view.host.textContent).not.toContain(more);
        setReadingSearch(view.host, family, '');
        await flush();
        expect(view.host.textContent).toContain('Export book 50');
        clickButton(view.host, more);
        await flush();
        expect(String(fetchMock.mock.calls.at(-1)?.[0].path)).toBe(
            `reader/${family}?limit=100&offset=100`,
        );
        expect(view.host.textContent).toContain('Export book 102');
    },
);

test.each(['annotations'] as const)(
    'a superseded %s filter cannot append rows or finish a newer request',
    async (family) => {
        const pending: Array<{
            resolve: (value: unknown) => void;
            signal: AbortSignal | null | undefined;
        }> = [];
        fetchMock.mockImplementation(async ({ path, signal }) => {
            if (!String(path).startsWith(`reader/${family}?`)) return healthy(String(path));
            const params = new URLSearchParams(String(path).split('?')[1]);
            if (!params.has('search')) return [readingRow(1)];
            return new Promise((resolve) => pending.push({ resolve, signal }));
        });
        const view = mount(undefined, '/');
        await flush();
        const more = 'Load more saved items';
        setReadingSearch(view.host, family, 'Old');
        await flush();
        clickButton(view.host, more);
        await flush();
        setReadingSearch(view.host, family, 'New');
        await flush();
        expect(required(pending[0]).signal?.aborted).toBe(true);
        clickButton(view.host, more);
        await flush();
        expect(pending).toHaveLength(2);
        expect(required(pending[0]).signal?.aborted).toBe(true);
        await act(async () =>
            required(pending[0]).resolve([
                { ...readingRow(2), item: { id: 2, title: 'New stale row', slug: 'new-stale' } },
            ]),
        );
        await flush();
        expect(view.host.textContent).not.toContain('New stale row');
        expect(view.host.textContent).toContain('Loading...');
        await act(async () =>
            required(pending[1]).resolve([
                {
                    ...readingRow(3),
                    item: { id: 3, title: 'New current row', slug: 'new-current' },
                },
            ]),
        );
        await flush();
        expect(view.host.textContent).toContain('New current row');
        expect(view.host.textContent).not.toContain('Loading...');
        expect(view.host.textContent).not.toContain(more);
        expect(mockNotify).not.toHaveBeenCalled();
    },
);

test.each(['selection', 'filter', 'workspace'] as const)(
    'a delayed deletion confirmation refuses a changed %s',
    async (change) => {
        fetchMock.mockImplementation(async ({ path }) =>
            String(path).startsWith('reader/annotations?')
                ? [exportAnnotation(1), exportAnnotation(2)]
                : healthy(String(path)),
        );
        let resolveConfirmation: (value: boolean) => void = () => undefined;
        mockConfirm.mockImplementation(
            () => new Promise((resolve) => (resolveConfirmation = resolve)),
        );
        const view = mount();
        await flush();
        clickButton(view.host, 'Select');
        const select = view.host.querySelector<HTMLInputElement>('#saved-reading-select-1');
        expect(select).not.toBeNull();
        act(() => select?.click());
        clickButton(view.host, 'Delete selected');
        await flush();
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        if (change === 'selection') act(() => select?.click());
        else if (change === 'filter') setReadingSearch(view.host, 'annotations', 'Export book');
        else {
            mockSettings = { ...mockSettings, rest_nonce: 'changed-delete-nonce' };
            view.render();
        }
        await flush();
        await act(async () => resolveConfirmation(true));
        await flush();
        expect(fetchMock.mock.calls.filter(([{ method }]) => method === 'DELETE')).toEqual([]);
        expect(view.host.textContent).toContain('Export book 1');
        expect(mockNotify).not.toHaveBeenCalled();
    },
);

test('a partially failed deletion waits for its last write before refreshing persisted state', async () => {
    let rows = [exportAnnotation(1), exportAnnotation(2)];
    const pending: Array<{
        id: number;
        resolve: (value: unknown) => void;
        reject: (error: unknown) => void;
    }> = [];
    let reads = 0;
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'DELETE')
            return new Promise((resolve, reject) =>
                pending.push({ id: Number(String(path).split('/').at(-1)), resolve, reject }),
            );
        if (String(path).startsWith('reader/annotations?')) {
            reads++;
            return rows;
        }
        return healthy(String(path));
    });
    mockConfirm.mockResolvedValue(true);
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    clickButton(view.host, 'Select all');
    clickButton(view.host, 'Delete selected');
    await flush();
    expect(pending.map(({ id }) => id)).toEqual([1, 2]);
    expect(view.host.textContent).toContain('Export book 1');
    expect(view.host.textContent).toContain('Export book 2');
    await act(async () => required(pending[1]).reject(new Error('Private delete diagnostic.')));
    expect(reads).toBe(1);
    expect(view.host.textContent).toContain('Export book 1');
    rows = [exportAnnotation(2)];
    await act(async () =>
        required(pending[0]).resolve({ deleted: true, annotation: exportAnnotation(1) }),
    );
    await flush();
    expect(reads).toBe(2);
    expect(view.host.textContent).not.toContain('Export book 1');
    expect(view.host.textContent).toContain('Export book 2');
    expect(mockNotify).toHaveBeenCalledWith('Could not delete the saved reading items.', 'error');
    expect(JSON.stringify(mockNotify.mock.calls)).not.toContain('Private delete diagnostic.');
    expect(view.host.textContent).not.toContain('Deleting...');
});

test('single deletion hides at once, commits on toast close, and refreshes shifted pages quietly', async () => {
    let rows = Array.from({ length: 102 }, (_, index) => exportAnnotation(index + 1));
    let resolveDelete: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'DELETE') return new Promise((resolve) => (resolveDelete = resolve));
        if (String(path).startsWith('reader/annotations?')) {
            const offset = Number(new URLSearchParams(String(path).split('?')[1]).get('offset'));
            return rows.slice(offset, offset + 100);
        }
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    clickCardMenuItem(readingCard(view.host, 1), 'Delete');
    await flush();
    // Hidden at once, with an Undo toast, and no DELETE sent yet.
    expect(view.host.querySelector('#saved-reading-select-1')).toBeNull();
    expect(view.host.textContent).toContain('Bookmark removed');
    expect(mockConfirm).not.toHaveBeenCalled();
    expect(fetchMock.mock.calls.filter(([{ method }]) => method === 'DELETE')).toEqual([]);
    rows = rows.filter(({ id }) => id !== 1);
    const dismiss = view.host.querySelector<HTMLButtonElement>('button[aria-label="Dismiss"]');
    expect(dismiss).not.toBeNull();
    act(() => dismiss?.click());
    await flush();
    await act(async () => resolveDelete({ deleted: true, annotation: exportAnnotation(1) }));
    await flush();
    expect(view.host.textContent).toContain('Export book 101');
    expect(view.host.querySelector('#saved-reading-select-1')).toBeNull();
    clickButton(view.host, 'Load more saved items');
    await flush();
    expect(view.host.textContent).toContain('Export book 102');
    expect(mockNotify).not.toHaveBeenCalled();
});

test.each(['note', 'citation', 'tags'] as const)(
    'a completed %s save updates its target without closing a newer editor',
    async (field) => {
        let rows = [savedRow(1), savedRow(2)];
        let resolveSave: (value: unknown) => void = () => undefined;
        fetchMock.mockImplementation(async ({ path, method }) => {
            if (method === 'PUT') return new Promise((resolve) => (resolveSave = resolve));
            if (String(path).startsWith('reader/annotations?')) return rows;
            return healthy(String(path));
        });
        const view = mount();
        await flush();
        editReadingField(view.host, 1, field, 'First draft');
        clickButton(editingSection(view.host, 1, field), `Save ${field}`);
        await flush();
        const key = field === 'citation' ? 'citation_text' : field;
        expect(fetchMock.mock.calls.find(([{ method }]) => method === 'PUT')?.[0].data).toEqual({
            [key]: field === 'tags' ? ['First draft'] : 'First draft',
        });
        editReadingField(view.host, 2, field, 'Keep newer draft');
        const secondSection = editingSection(view.host, 2, field);
        const submit = Array.from(secondSection.querySelectorAll('button')).find(
            (button) => button.textContent === `Save ${field}`,
        );
        expect(submit?.disabled).toBe(true);
        if (field === 'note') {
            act(() =>
                secondSection.querySelector('textarea')?.dispatchEvent(
                    new KeyboardEvent('keydown', {
                        key: 'Enter',
                        bubbles: true,
                        cancelable: true,
                    }),
                ),
            );
            await flush();
        }
        expect(fetchMock.mock.calls.filter(([{ method }]) => method === 'PUT')).toHaveLength(1);
        const updated = {
            ...required(rows[0]),
            [key]: field === 'tags' ? ['First draft'] : 'First draft',
        };
        rows = [updated, required(rows[1])];
        await act(async () => resolveSave(updated));
        await flush();
        expect(
            editingSection(view.host, 2, field).querySelector<
                HTMLInputElement | HTMLTextAreaElement
            >(field === 'tags' ? 'input[type="text"]' : 'textarea')?.value,
        ).toBe('Keep newer draft');
        expect(mockNotify).not.toHaveBeenCalled();
    },
);

test.each([false, true])(
    'a successful note save closes only an unchanged submitted draft (edited=%s)',
    async (edited) => {
        let row = savedRow(1);
        let resolveSave: (value: unknown) => void = () => undefined;
        fetchMock.mockImplementation(async ({ path, method }) => {
            if (method === 'PUT') return new Promise((resolve) => (resolveSave = resolve));
            if (String(path).startsWith('reader/annotations?')) return [row];
            return healthy(String(path));
        });
        const view = mount();
        await flush();
        editReadingField(view.host, 1, 'note', 'Submitted draft');
        clickButton(editingSection(view.host, 1, 'note'), 'Save note');
        await flush();
        if (edited) editReadingField(view.host, 1, 'note', 'New unsaved draft');
        row = { ...row, note: 'Server normalized note' };
        await act(async () => resolveSave(row));
        await flush();
        const section = editingSection(view.host, 1, 'note');
        const editor = section.querySelector('textarea');
        const displayedNote = expect.stringContaining('Server normalized note');
        expect({ editing: editor !== null, note: editor?.value ?? section.textContent }).toEqual({
            editing: edited,
            note: edited ? 'New unsaved draft' : displayedNote,
        });
    },
);

test.each(['wrong identity', 'wrong version', 'malformed', 'rejected'])(
    'a %s save response preserves the draft and reports a neutral error',
    async (failure) => {
        const row = savedRow(1);
        fetchMock.mockImplementation(async ({ path, method }) => {
            if (method === 'PUT') {
                if (failure === 'rejected') throw new Error('Private save diagnostic.');
                if (failure === 'wrong identity') return { ...row, id: 99 };
                if (failure === 'wrong version') return { ...row, version_id: 9999 };
                return {};
            }
            if (String(path).startsWith('reader/annotations?')) return [row];
            return healthy(String(path));
        });
        const consoleError = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            const view = mount();
            await flush();
            editReadingField(view.host, 1, 'note', 'Keep failed draft');
            clickButton(editingSection(view.host, 1, 'note'), 'Save note');
            await flush();
            expect(editingSection(view.host, 1, 'note').querySelector('textarea')?.value).toBe(
                'Keep failed draft',
            );
            expect(mockNotify).toHaveBeenCalledWith(
                'Could not save the reading annotation. Please try again.',
                'error',
            );
            expect(JSON.stringify(mockNotify.mock.calls)).not.toContain('Private save diagnostic.');
        } finally {
            consoleError.mockRestore();
        }
    },
);

test('bulk tags bound requests and settle every started write before partial-failure recovery', async () => {
    let rows = Array.from({ length: 6 }, (_, index) => savedRow(index + 1));
    const pending: Array<{
        id: number;
        resolve: (value: unknown) => void;
        reject: (error: unknown) => void;
    }> = [];
    let reads = 0;
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'PUT')
            return new Promise((resolve, reject) =>
                pending.push({
                    id: Number(String(path).split('/').at(-1)),
                    resolve,
                    reject,
                }),
            );
        if (String(path).startsWith('reader/annotations?')) {
            reads++;
            return rows;
        }
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    clickButton(view.host, 'Select all');
    const input = view.host.querySelector<HTMLInputElement>('#saved-reading-bulk-tags');
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            'topic',
        );
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });
    clickButton(view.host, 'Add tags');
    await flush();
    expect(pending.map(({ id }) => id)).toEqual([1, 2, 3, 4]);
    expect(
        fetchMock.mock.calls.filter(([{ method }]) => method === 'PUT').map(([{ data }]) => data),
    ).toEqual([1, 2, 3, 4].map((id) => ({ tags: [`original-${id}`, 'topic'] })));
    await act(async () => required(pending[0]).reject(new Error('Private bulk write diagnostic.')));
    await flush();
    expect(pending.map(({ id }) => id)).toEqual([1, 2, 3, 4, 5]);
    expect(reads).toBe(1);
    rows = rows.map((row) =>
        row.id === 1 ? row : { ...row, tags: [...(row.tags || []), 'topic'] },
    );
    await act(async () => required(pending[1]).resolve(required(rows[1])));
    await flush();
    expect(pending.map(({ id }) => id)).toEqual([1, 2, 3, 4, 5, 6]);
    await act(async () =>
        pending.slice(2, 5).forEach(({ id, resolve }) => resolve(required(rows[id - 1]))),
    );
    expect(reads).toBe(1);
    await act(async () => required(pending[5]).resolve(required(rows[5])));
    await flush();
    expect(reads).toBe(2);
    expect(view.host.querySelector<HTMLInputElement>('#saved-reading-bulk-tags')?.value).toBe(
        'topic',
    );
    expect(mockNotify).toHaveBeenCalledWith(
        'Could not save all selected reading tags. Please try again.',
        'error',
    );
});

test('a completed tag batch cannot clear the input for a changed selection', async () => {
    let rows = [savedRow(1), savedRow(2)];
    const pending: Array<(value: unknown) => void> = [];
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'PUT') return new Promise((resolve) => pending.push(resolve));
        if (String(path).startsWith('reader/annotations?')) return rows;
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    clickButton(view.host, 'Select all');
    const input = view.host.querySelector<HTMLInputElement>('#saved-reading-bulk-tags');
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            'topic',
        );
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });
    clickButton(view.host, 'Add tags');
    await flush();
    act(() => view.host.querySelector<HTMLInputElement>('#saved-reading-select-1')?.click());
    rows = rows.map((row) => ({ ...row, tags: [...(row.tags || []), 'topic'] }));
    await act(async () => pending.forEach((resolve, index) => resolve(required(rows[index]))));
    await flush();
    expect(view.host.querySelector<HTMLInputElement>('#saved-reading-bulk-tags')?.value).toBe(
        'topic',
    );
    expect(mockNotify).not.toHaveBeenCalled();
});

test('an old selected copy cannot finish or mark a replacement selection as copied', async () => {
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?')
            ? [exportAnnotation(1), exportAnnotation(2)]
            : healthy(String(path)),
    );
    const pending: Array<() => void> = [];
    writeClipboard.mockImplementation(() => new Promise((resolve) => pending.push(resolve)));
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    act(() => view.host.querySelector<HTMLInputElement>('#saved-reading-select-1')?.click());
    clickButton(view.host, 'Copy selected');
    await flush();
    act(() => {
        view.host.querySelector<HTMLInputElement>('#saved-reading-select-1')?.click();
        view.host.querySelector<HTMLInputElement>('#saved-reading-select-2')?.click();
    });
    await flush();
    clickButton(view.host, 'Copy selected');
    await flush();
    expect(writeClipboard).toHaveBeenCalledTimes(2);
    expect(required(writeClipboard.mock.calls[1])[0]).toContain('Export book 2');
    expect(required(writeClipboard.mock.calls[1])[0]).not.toContain('Export book 1');
    await act(async () => required(pending[0])());
    await flush();
    expect(view.host.textContent).toContain('Copying...');
    expect(view.host.textContent).not.toContain('Copied');
    await act(async () => required(pending[1])());
    await flush();
    expect(view.host.textContent).toContain('Copied');
    expect(view.host.textContent).not.toContain('Copying...');
});

test('a selected download failure releases its link and URL and reports a neutral error', async () => {
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?')
            ? [exportAnnotation(1)]
            : healthy(String(path)),
    );
    const click = jest.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {
        throw new Error('Synthetic private download diagnostic.');
    });
    const consoleError = jest.spyOn(console, 'error').mockImplementation(() => undefined);
    try {
        const view = mount();
        await flush();
        clickButton(view.host, 'Select');
        act(() => view.host.querySelector<HTMLInputElement>('#saved-reading-select-1')?.click());
        clickButton(view.host, 'Download selected');
        await flush();
        expect(document.querySelector('a[download]')).toBeNull();
        expect(revokeURL).toHaveBeenCalledWith('blob:synthetic-export');
        expect(mockNotify).toHaveBeenCalledWith(
            'Could not download the selected reading items. Please try again.',
            'error',
        );
    } finally {
        click.mockRestore();
        consoleError.mockRestore();
        document
            .querySelectorAll('a[href="blob:synthetic-export"]')
            .forEach((link) => link.remove());
    }
});

test('the list stays as it is while somebody speaks a note in it', async () => {
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?')
            ? [savedRow(1), savedRow(2)]
            : healthy(String(path)),
    );
    const { host } = mount();
    await flush();
    const editor = () => readingCard(host, 1).querySelector('textarea');
    editReadingField(host, 1, 'note', 'Typed so far');
    const field = editor();
    expect(field).not.toBeNull();
    const asked = fetchMock.mock.calls.length;

    const remind = jest.fn();
    const microphone = takeMicrophone(remind);
    microphone?.speaks();
    setReadingSearch(host, 'annotations', 'something else');
    clickChip(host, 'Bookmarks');
    clickCardMenuItem(readingCard(host, 2), 'Details');
    await flush();
    expect(editor()).toBe(field);
    expect(remind).toHaveBeenCalledTimes(2);
    expect(fetchMock).toHaveBeenCalledTimes(asked);

    microphone?.giveBack();
    setReadingSearch(host, 'annotations', 'Original note 2');
    await flush();
    expect(host.querySelector('.fl-saved-note-card[data-annotation-id="1"]')).toBeNull();
});

describe('a note that is written, when the editor of another card is opened', () => {
    const editNote = (host: HTMLElement, id: number) => {
        clickCardMenuItem(readingCard(host, id), 'Details');
        const edit = [...editingSection(host, id, 'note').querySelectorAll('button')].find(
            (button) => button.textContent === 'Edit',
        );
        act(() => edit?.click());
    };
    const editor = (host: HTMLElement, id: number) =>
        readingCard(host, id).querySelector('textarea');
    const open = async () => {
        fetchMock.mockImplementation(async ({ path, method }) => {
            if (method === 'PUT') return new Promise(() => undefined);
            return String(path).startsWith('reader/annotations?')
                ? [savedRow(1), savedRow(2), savedRow(3)]
                : healthy(String(path));
        });
        const { host } = mount();
        await flush();
        editReadingField(host, 1, 'note', 'Typed so far');
        return host;
    };

    test('asks first', async () => {
        const host = await open();
        editNote(host, 2);
        expect(editor(host, 1)?.value).toBe('Typed so far');
        expect(editor(host, 2)).toBeNull();

        clickButton(host, 'Discard');
        expect(editor(host, 1)).toBeNull();
        expect(editor(host, 2)?.value).toBe('Original note 2');
    });

    test('asks nothing while it is being saved itself, and asks while another one is', async () => {
        const host = await open();
        clickButton(editingSection(host, 1, 'note'), 'Save note');
        await flush();
        editNote(host, 2);
        expect(editor(host, 2)?.value).toBe('Original note 2');

        editReadingField(host, 2, 'note', 'A second thought');
        editNote(host, 3);
        expect(editor(host, 2)?.value).toBe('A second thought');
        expect(editor(host, 3)).toBeNull();
        expect(host.textContent).toContain('Discard your changes?');
    });
});

test('a late single-copy completion cannot mark a refreshed workspace as copied', async () => {
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?')
            ? [exportAnnotation(1)]
            : healthy(String(path)),
    );
    let resolveClipboard: () => void = () => undefined;
    writeClipboard.mockImplementationOnce(
        () => new Promise((resolve) => (resolveClipboard = resolve)),
    );
    const view = mount();
    await flush();
    clickCardMenuItem(readingCard(view.host, 1), 'Copy');
    await flush();
    mockSettings = { ...mockSettings, rest_nonce: 'changed-copy-nonce' };
    view.render();
    await flush();
    await act(async () => resolveClipboard());
    await flush();
    expect(view.host.textContent).not.toContain('Copied');
    expect(mockNotify).not.toHaveBeenCalled();
});

test('a selected Markdown download contains exactly the selection and releases temporary resources', async () => {
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?')
            ? [exportAnnotation(1), exportAnnotation(2)]
            : healthy(String(path)),
    );
    let filename = '';
    const click = jest.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (
        this: HTMLAnchorElement,
    ) {
        filename = this.download;
    });
    try {
        const view = mount();
        await flush();
        clickButton(view.host, 'Select');
        act(() => view.host.querySelector<HTMLInputElement>('#saved-reading-select-2')?.click());
        clickButton(view.host, 'Download selected');
        await flush();
        expect(filename).toMatch(/^my-notes-export-book-\d{4}-\d{2}-\d{2}\.md$/);
        const content = await new Promise<string>((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result));
            reader.onerror = () => reject(reader.error);
            reader.readAsText(required(createURL.mock.calls[0])[0]);
        });
        expect(content).toContain('Export book 2');
        expect(content).not.toContain('Export book 1');
        expect(document.querySelector('a[download]')).toBeNull();
        expect(revokeURL).toHaveBeenCalledWith('blob:synthetic-export');
        expect(mockNotify).not.toHaveBeenCalled();
    } finally {
        click.mockRestore();
    }
});

test.each(['duplicate', 'malformed', 'rejected'])(
    'a %s export page stops without copying a partial export',
    async (failure) => {
        const annotations = Array.from({ length: 100 }, (_, index) => exportAnnotation(index + 1));
        let pages = 0;
        fetchMock.mockImplementation(async ({ path }) => {
            if (String(path).startsWith('reader/annotations?')) {
                const params = new URLSearchParams(String(path).split('?')[1]);
                if (!params.has('offset') || params.get('offset') === '0') return annotations;
                pages++;
                if (failure === 'duplicate' && pages === 1) return annotations;
                if (failure === 'malformed') return {};
                throw new Error('Synthetic private export diagnostic.');
            }
            return healthy(String(path));
        });
        const consoleError = jest.spyOn(console, 'error').mockImplementation(() => undefined);
        try {
            const view = mount();
            await flush();
            chooseExport(view.host, 'Copy as text');
            await flush();
            expect(pages).toBe(1);
            expect(writeClipboard).not.toHaveBeenCalled();
            expect(mockNotify).toHaveBeenCalledWith(
                'Could not prepare the reading export. Please try again.',
                'error',
            );
            expect(JSON.stringify(mockNotify.mock.calls)).not.toContain('private export');
        } finally {
            consoleError.mockRestore();
        }
    },
);

test.each(['Copy as text', 'Download as a file (.md)'] as const)(
    '%s cancels a replaced workspace even if its pending page ignores abort',
    async (label) => {
        let finishPage: (value: unknown) => void = () => undefined;
        let pageSignal: AbortSignal | null | undefined;
        let originalContext = true;
        fetchMock.mockImplementation(async ({ path, signal }) => {
            if (String(path).startsWith('reader/annotations?')) {
                if (new URLSearchParams(String(path).split('?')[1]).has('offset')) {
                    pageSignal = signal;
                    return new Promise((resolve) => {
                        finishPage = resolve;
                    });
                }
                return originalContext
                    ? Array.from({ length: 100 }, (_, index) => exportAnnotation(index + 1))
                    : [];
            }
            return healthy(String(path));
        });
        const view = mount();
        await flush();
        chooseExport(view.host, label);
        await flush();
        expect(pageSignal?.aborted).toBe(false);
        originalContext = false;
        mockSettings = { ...mockSettings, rest_nonce: 'replaced-export-nonce' };
        view.render();
        await flush();
        expect(pageSignal?.aborted).toBe(true);
        await act(async () => finishPage([exportAnnotation(999)]));
        await flush();
        expect(writeClipboard).not.toHaveBeenCalled();
        expect(createURL).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
        expect(view.host.textContent).not.toContain('Export book 999');
    },
);

test('a complete fresh export preserves Markdown and leaves workspace pagination unchanged', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const offset = Number(new URLSearchParams(String(path).split('?')[1]).get('offset'));
            return offset === 0
                ? Array.from({ length: 100 }, (_, index) => exportAnnotation(index + 1))
                : [exportAnnotation(101)];
        }
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    chooseExport(view.host, 'Copy as text');
    await flush();
    expect(writeClipboard).toHaveBeenCalledTimes(1);
    expect(required(writeClipboard.mock.calls[0])[0]).toContain('# My notes: Export book 1');
    expect(required(writeClipboard.mock.calls[0])[0]).toContain('Export book 101');
    expect(required(writeClipboard.mock.calls[0])[0]).toContain('/reader/1001/?annotation=1');
    expect(view.host.textContent).not.toContain('Export book 101');
    const loadMore = Array.from(view.host.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === 'Load more saved items',
    );
    expect(loadMore).toBeDefined();
    act(() => loadMore?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
    await flush();
    expect(view.host.textContent).toContain('Export book 101');
    expect(
        fetchMock.mock.calls.filter(([{ path }]) => String(path).endsWith('offset=100')),
    ).toHaveLength(2);
});

test('a successful Markdown download releases its temporary link and object URL', async () => {
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?')
            ? [exportAnnotation(1)]
            : healthy(String(path)),
    );
    let downloadName = '';
    const click = jest.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {
        downloadName = document.querySelector<HTMLAnchorElement>('a[download]')?.download || '';
    });
    try {
        const view = mount();
        await flush();
        chooseExport(view.host, 'Download as a file (.md)');
        await flush();
        expect(downloadName).toMatch(/^my-notes-export-book-\d{4}-\d{2}-\d{2}\.md$/);
        expect(revokeURL).toHaveBeenCalledWith('blob:synthetic-export');
        expect(document.querySelector('a[download]')).toBeNull();
        const markdown = await new Promise<string>((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result));
            reader.onerror = () => reject(new Error('Synthetic Blob read failed.'));
            reader.readAsText(required(createURL.mock.calls[0])[0]);
        });
        expect(markdown).toContain('# My notes: Export book 1');
        expect(markdown).toContain('/reader/1001/?annotation=1');
        expect(mockNotify).not.toHaveBeenCalled();
    } finally {
        click.mockRestore();
    }
});

test('an export exceeding the record limit reports the limit and retains the loaded list', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const offset = Number(new URLSearchParams(String(path).split('?')[1]).get('offset'));
            return Array.from({ length: 100 }, (_, index) => exportAnnotation(offset + index + 1));
        }
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    chooseExport(view.host, 'Copy as text');
    await act(async () => {
        for (let turn = 0; turn < 200; turn++) await Promise.resolve();
    });
    expect(mockNotify).toHaveBeenCalledWith(
        'Export limit reached. Narrow the filters and try again.',
        'error',
    );
    expect(writeClipboard).not.toHaveBeenCalled();
    expect(createURL).not.toHaveBeenCalled();
    expect(view.host.textContent).toContain('Export book 1');
    expect(view.host.textContent).not.toContain('Export book 101');
});

test('saved books add explicit direct members without reading or replacing filtered collection detail', async () => {
    fetchMock.mockImplementation(async (options) => {
        const path = String(options.path);
        if (options.method === 'PATCH') {
            return {
                id: 31,
                add_item_ids: [21],
                remove_item_ids: [],
                added_count: 1,
                removed_count: 0,
                changed: true,
            };
        }
        if (path === 'users/7/bookmarks') return [21];
        if (path.startsWith('items?include='))
            return [itemFixture({ id: 21, title: 'Saved catalogue item' })];
        if (path.startsWith('collections?submitter='))
            return [
                collectionFixture({
                    id: 31,
                    title: 'My direct collection',
                    display_mode: 'items',
                    item_ids: [99, 22],
                }),
            ];
        return healthy(path);
    });
    const view = mount();
    await flush();
    expect(view.host.querySelector('#saved-book-select-21')).toBeNull();
    clickButton(view.host, 'Select');
    act(() => view.host.querySelector<HTMLInputElement>('#saved-book-select-21')!.click());
    const target = view.host.querySelector<HTMLSelectElement>('#saved-books-target-collection')!;
    expect(target).not.toBeNull();
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')!.set!.call(
            target,
            '31',
        );
        target.dispatchEvent(new Event('change', { bubbles: true }));
    });
    clickButton(view.host, 'Add to collection');
    await flush();
    expect(
        fetchMock.mock.calls
            .filter(([options]) => options.method === 'PATCH')
            .map(([options]) => options),
    ).toEqual([
        expect.objectContaining({
            path: 'collections/31/items',
            data: { add_item_ids: [21], remove_item_ids: [] },
        }),
    ]);
    expect(
        fetchMock.mock.calls.some(
            ([options]) => options.method === 'PUT' || options.path === 'collections/31',
        ),
    ).toBe(false);
    expect(view.host.textContent).toContain('1 book added to the collection.');
    expect(view.host.querySelector<HTMLInputElement>('#saved-book-select-21')!.checked).toBe(false);
});

const openCollectionCreation = async (view: ReturnType<typeof mount>) => {
    await flush();
    const tab = Array.from(view.host.querySelectorAll('button')).find((button) =>
        button.textContent?.startsWith('My collections'),
    );
    expect(tab).toBeDefined();
    act(() => tab?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
    clickButton(view.host, 'Create collection');
    await flush();
    const input = document.getElementById('create-collection-title') as HTMLInputElement | null;
    expect(input).not.toBeNull();
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            'New collection',
        );
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });
    const submit = Array.from(
        document.querySelectorAll<HTMLButtonElement>('[role="dialog"] button'),
    ).find((button) => button.textContent === 'Create collection');
    expect(submit).toBeDefined();
    return { input, submit };
};

test('collection creation reserves the mounted intent before a second click', async () => {
    const posts: unknown[] = [];
    fetchMock.mockImplementation(({ path, method, data }) => {
        if (path === 'collections' && method === 'POST') {
            posts.push(data);
            return new Promise(() => undefined);
        }
        return Promise.resolve(healthy(String(path)));
    });
    const view = mount();
    const { submit } = await openCollectionCreation(view);
    act(() => {
        submit?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        submit?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    });
    expect(posts).toHaveLength(1);
    expect(submit?.disabled).toBe(true);
});

test('malformed creation acknowledgement preserves the draft and requires review', async () => {
    fetchMock.mockImplementation(async ({ path, method }) =>
        path === 'collections' && method === 'POST' ? {} : healthy(String(path)),
    );
    const view = mount();
    const { submit } = await openCollectionCreation(view);
    act(() => submit?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
    await flush();
    expect(document.getElementById('create-collection-title')).toHaveProperty(
        'value',
        'New collection',
    );
    expect(submit?.disabled).toBe(true);
    expect(document.body.textContent).toContain(
        'Review the collection list before starting another.',
    );
});

test('dismissing a pending creation preserves its uncertain intent for review when reopened', async () => {
    let rejectPost!: (error: unknown) => void;
    let signal: AbortSignal | null | undefined;
    fetchMock.mockImplementation((request) => {
        if (request.path === 'collections' && request.method === 'POST') {
            signal = request.signal;
            return new Promise((resolve, reject) => {
                void resolve;
                rejectPost = reject;
            });
        }
        return Promise.resolve(healthy(String(request.path)));
    });
    const view = mount();
    const { submit } = await openCollectionCreation(view);
    act(() => submit?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
    const cancel = Array.from(
        document.querySelectorAll<HTMLButtonElement>('[role="dialog"] button'),
    ).find((entry) => entry.textContent === 'Cancel');
    expect(cancel?.disabled).toBe(false);
    act(() => cancel?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
    expect(document.querySelector('[role="dialog"]')).toBeNull();
    expect(signal?.aborted).toBe(true);
    rejectPost(new DOMException('Delivery cancelled', 'AbortError'));
    await flush();
    clickButton(view.host, 'Create collection');
    expect(document.getElementById('create-collection-title')).toHaveProperty(
        'value',
        'New collection',
    );
    expect(document.body.textContent).toContain(
        'Review the collection list before starting another.',
    );
    const posts = fetchMock.mock.calls.filter(
        ([request]) => request.path === 'collections' && request.method === 'POST',
    );
    expect(posts).toHaveLength(1);
});

const withSidebarDrag = async (
    check: (view: ReturnType<typeof mount>, range: HTMLInputElement) => Promise<void> | void,
) => {
    const previousCursor = document.body.style.cursor;
    const previousUserSelect = document.body.style.userSelect;
    const key = 'freeLibraryWorkspaceSidebarWidth';
    const previousWidth = window.localStorage.getItem(key);
    window.localStorage.setItem(key, '288');
    document.body.style.cursor = 'crosshair';
    document.body.style.userSelect = 'text';
    const view = mount();
    try {
        await flush();
        const range = view.host.querySelector<HTMLInputElement>(
            'input[aria-label="Resize library sidebar"]',
        );
        expect(range).not.toBeNull();
        if (!range) throw new Error('Missing workspace resize control');
        await check(view, range);
    } finally {
        // Also releases the old implementation's leaked listeners in the pre-repair run.
        act(() => window.dispatchEvent(new MouseEvent('mouseup')));
        view.unmount();
        document.body.style.cursor = previousCursor;
        document.body.style.userSelect = previousUserSelect;
        if (previousWidth === null) window.localStorage.removeItem(key);
        else window.localStorage.setItem(key, previousWidth);
    }
};

const startSidebarDrag = (range: HTMLInputElement, clientX = 100, button = 0) =>
    act(() => range.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, clientX, button })));
const moveSidebarDrag = (clientX: number) =>
    act(() => window.dispatchEvent(new MouseEvent('mousemove', { clientX })));
const expectSidebarDragReleased = () => {
    expect(document.body.style.cursor).toBe('crosshair');
    expect(document.body.style.userSelect).toBe('text');
};

test.each(['mouseup', 'blur'])(
    'sidebar resizing releases on %s and stops later moves',
    async (end) => {
        await withSidebarDrag((_view, range) => {
            startSidebarDrag(range);
            expect(document.body.style.cursor).toBe('col-resize');
            expect(document.body.style.userSelect).toBe('none');
            moveSidebarDrag(132);
            expect(range.value).toBe('320');
            moveSidebarDrag(1000);
            expect(range.value).toBe('420');
            moveSidebarDrag(-1000);
            expect(range.value).toBe('240');
            act(() => window.dispatchEvent(new Event(end)));
            expectSidebarDragReleased();
            moveSidebarDrag(160);
            expect(range.value).toBe('240');
            expect(window.localStorage.getItem('freeLibraryWorkspaceSidebarWidth')).toBe('240');
        });
    },
);

test.each(['collapse', 'owner change', 'principal change', 'unmount'])(
    'sidebar resizing releases when the workspace changes: %s',
    async (change) => {
        await withSidebarDrag(async (view, range) => {
            startSidebarDrag(range);
            moveSidebarDrag(132);
            expect(range.value).toBe('320');
            const button = view.host.querySelector<HTMLButtonElement>(
                'button[title="Collapse sidebar"]',
            );
            expect(button).not.toBeNull();
            if (change === 'collapse') {
                act(() => button?.click());
            } else if (change === 'owner change') {
                view.render(8);
                await flush();
            } else if (change === 'principal change') {
                mockSettings = { ...mockSettings, user_id: 8 };
                view.render();
                await flush();
            } else view.unmount();
            expectSidebarDragReleased();
            moveSidebarDrag(200);
            expect(window.localStorage.getItem('freeLibraryWorkspaceSidebarWidth')).toBe('320');
        });
    },
);

test('sidebar resize ignores secondary buttons and replaces an older drag cleanly', async () => {
    await withSidebarDrag((_view, range) => {
        startSidebarDrag(range, 100, 2);
        moveSidebarDrag(200);
        expect(range.value).toBe('288');
        expectSidebarDragReleased();
        startSidebarDrag(range);
        moveSidebarDrag(132);
        expect(range.value).toBe('320');
        startSidebarDrag(range, 200);
        moveSidebarDrag(220);
        expect(range.value).toBe('340');
        act(() => window.dispatchEvent(new MouseEvent('mouseup')));
        expectSidebarDragReleased();
        moveSidebarDrag(250);
        expect(range.value).toBe('340');
        act(() => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
                range,
                '360',
            );
            range.dispatchEvent(new Event('input', { bubbles: true }));
        });
        expect(range.value).toBe('360');
        expect(window.localStorage.getItem('freeLibraryWorkspaceSidebarWidth')).toBe('360');
        expectSidebarDragReleased();
    });
});

test('current reads open on My Books with embedded destinations; the sidebar keeps only sections', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/progress?'))
            return [
                readingRow(7),
                {
                    ...readingRow(8),
                    version_id: 0,
                    format: '',
                    item: { id: 8, title: 'Item-only current read', slug: 'item-only' },
                    last_read_at: '2026-10-16 10:00:00',
                },
                readingRow(9),
            ];
        return healthy(String(path));
    });
    const view = mount(undefined, '/', 'https://library.example/portal');
    await flush();
    const sidebar = view.host.querySelector<HTMLElement>('aside[aria-label="Library workspace"]');
    expect(sidebar).not.toBeNull();
    if (!sidebar) throw new Error('Missing workspace sidebar');
    expect(sidebar.querySelector('a[title="Back to catalogue"]')?.getAttribute('href')).toBe(
        'https://library.example/portal/',
    );
    expect(sidebar.querySelector('[aria-label="Current reads"]')).toBeNull();
    // Empty sections and Reading stay out of the sidebar.
    expect(
        Array.from(sidebar.querySelectorAll('nav button')).map((button) =>
            button.textContent?.replace(/\d+$/, ''),
        ),
    ).toEqual(['My Books', 'Notes & highlights', 'My collections', 'Settings']);
    // With no saved books but reads under way, the workspace stays on My Books.
    expect(view.host.querySelector('main h2')?.textContent).toBe('My Books');
    const strip = view.host.querySelector<HTMLElement>('[aria-labelledby="my-books-continue"]');
    if (!strip) throw new Error('Missing Continue reading');
    const links = Array.from(strip.querySelectorAll('a'));
    expect(links.map((link) => link.getAttribute('aria-label'))).toEqual([
        'Continue reading Item-only current read',
        'Continue reading Export book 7',
    ]);
    expect(links[0]?.getAttribute('href')).toBe('https://library.example/portal/item/item-only');
    const reader = new URL(links[1]?.getAttribute('href') || 'https://invalid.example/');
    expect(reader.origin + reader.pathname).toBe('https://library.example/portal/reader/1007');
    expect(Object.fromEntries(reader.searchParams)).toEqual({
        return_to: 'https://library.example/portal/my-library',
    });
    clickButton(strip, 'All 3 current reads');
    // The full list expands in place on My Books; reading has no view of its own.
    expect(view.host.querySelector('main h2')?.textContent).toBe('My Books');
    const expandedLinks = Array.from(strip.querySelectorAll('a'));
    expect(expandedLinks.map((link) => link.getAttribute('aria-label'))).toEqual([
        'Continue reading Item-only current read',
        'Continue reading Export book 7',
        'Continue reading Export book 9',
    ]);
    expect(
        Array.from(strip.querySelectorAll('button')).find(
            (button) => button.textContent === 'Show fewer',
        ),
    ).toBeDefined();
    expect(
        Array.from(sidebar.querySelectorAll('nav button'))
            .find((button) => button.textContent?.startsWith('My Books'))
            ?.className.includes('fl-bg-selection'),
    ).toBe(true);
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('a saved note opens with the list exactly as it stands, and the reader reads it back as My Library', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note', tags: ['uxtest'] };
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) return [annotation];
        return healthy(String(path));
    });
    const list = '/my-library?view=saved-reading&tag=uxtest&notes_sort=type';
    const view = mount(undefined, list);
    await flush();
    const open = () =>
        Array.from(readingCard(view.host, 7).querySelectorAll('a')).find(
            (link) => link.getAttribute('title') === 'Open',
        );
    const destination = new URL(open()?.getAttribute('href') || '', 'https://library.example/');
    expect(destination.pathname).toBe('/reader/1007');
    expect(destination.searchParams.get('annotation')).toBe('7');
    expect(destination.searchParams.get('return_to')).toBe(list);
    expect([...destination.searchParams.keys()].sort()).toEqual(['annotation', 'return_to']);
    expect(
        readLibraryReturn(
            destination.searchParams.get('return_to'),
            '/my-library',
            'https://library.example/reader/1007',
        ),
    ).toBe(list);
    setReadingSearch(view.host, 'annotations', 'Export');
    await flush();
    expect(
        new URL(open()?.getAttribute('href') || '', 'https://library.example/').searchParams.get(
            'return_to',
        ),
    ).toBe(`${list}&q=Export`);
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('the list opens where the member left it for a book, and only that same list', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note' };
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) return [annotation];
        return healthy(String(path));
    });
    const list = '/my-library?view=saved-reading&notes_sort=type';
    const scroller = (host: HTMLElement) => host.querySelector<HTMLElement>('main');
    const first = mount(undefined, list);
    await flush();
    scroller(first.host)!.scrollTop = 320;
    const open = Array.from(readingCard(first.host, 7).querySelectorAll('a')).find(
        (link) => link.getAttribute('title') === 'Open',
    );
    act(() => open?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true })));
    first.unmount();

    const back = mount(undefined, list);
    await flush();
    expect(scroller(back.host)?.scrollTop).toBe(320);
    back.unmount();
    // Remembered once: a later visit to the same list starts at the top.
    const later = mount(undefined, list);
    await flush();
    expect(scroller(later.host)?.scrollTop).toBe(0);
    later.unmount();

    const other = mount(undefined, list);
    await flush();
    scroller(other.host)!.scrollTop = 200;
    const again = Array.from(readingCard(other.host, 7).querySelectorAll('a')).find(
        (link) => link.getAttribute('title') === 'Open',
    );
    act(() => again?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true })));
    other.unmount();
    const elsewhere = mount(undefined, '/my-library?view=saved-reading');
    await flush();
    expect(scroller(elsewhere.host)?.scrollTop).toBe(0);
});

test('switching views scrolls the main pane back to its top', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note' };
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) return [annotation];
        return healthy(String(path));
    });
    const view = mount(undefined, '/my-library?view=saved-reading');
    await flush();
    const scroller = view.host.querySelector<HTMLElement>('main')!;
    scroller.scrollTop = 320;
    const booksTab = Array.from(view.host.querySelectorAll('button')).find((button) =>
        button.textContent?.startsWith('My Books'),
    );
    act(() => booksTab?.click());
    await flush();
    expect(scroller.scrollTop).toBe(0);
});

test('a saved book with notes and no progress row counts as started everywhere', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note', locator: { page: 4 } };
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks') return [7, 8];
        if (String(path).startsWith('items?include='))
            return [
                itemFixture({ id: 7, title: 'Notes only' }),
                itemFixture({ id: 8, title: 'Untouched' }),
            ];
        if (String(path).startsWith('reader/annotations?')) return [annotation];
        return healthy(String(path));
    });
    const view = mount(undefined, '/my-library?status=in-progress');
    await flush();
    const main = view.host.querySelector<HTMLElement>('main');
    expect(main?.textContent).toContain('Notes only');
    expect(main?.textContent).not.toContain('Untouched');
    const list = main?.querySelector<HTMLElement>('[aria-labelledby="my-books-all"]');
    expect(list?.textContent).toContain('Reading 1');
    expect(list?.textContent).toContain('Started from your notes');
    expect(list?.textContent).toContain('Notes & highlights · 1');
    const cont = Array.from(list?.querySelectorAll('a') || []).find(
        (link) => link.textContent === 'Continue',
    );
    const destination = new URL(cont?.getAttribute('href') || '', 'https://library.example/');
    expect(destination.pathname).toBe('/reader/1007');
    expect(destination.searchParams.get('reader_page')).toBe('4');
    expect(destination.searchParams.get('return_to')).toBe('/my-library?status=in-progress');
    view.unmount();

    // The retired reading view's old URL opens My Books, strip and all.
    const reading = mount(undefined, '/my-library?view=reading');
    await flush();
    expect(reading.host.querySelector('main h2')?.textContent).toBe('My Books');
    const strip = reading.host.querySelector('[aria-labelledby="my-books-continue"]');
    expect(strip?.textContent).toContain('Notes only');
    expect(strip?.textContent).toContain('Continue');
    expect(fetchMock.mock.calls.every(([options]) => !options.method)).toBe(true);
});

test('details expands the original passage without repeating selected text', async () => {
    const passage = 'A single authoritative excerpt for this saved highlight.';
    const annotation = {
        ...exportAnnotation(1),
        annotation_type: 'highlight',
        selected_text: passage,
    };
    fetchMock.mockImplementation(async ({ path }) => {
        if (path?.startsWith('reader/annotations?')) return [annotation];
        return healthy(String(path));
    });
    const view = mount(undefined, '/my-library?view=saved-reading');
    await flush();
    const card = readingCard(view.host, 1);
    expect(card.querySelector('blockquote')?.className).toContain('line-clamp-3');
    clickCardMenuItem(card, 'Details');
    expect(card.querySelector('blockquote')?.className).not.toContain('line-clamp-3');
    expect(card.querySelectorAll('blockquote')).toHaveLength(1);
    expect(card.textContent?.split(passage)).toHaveLength(2);
    openCardMenu(card);
    expect(
        Array.from(document.querySelectorAll('button'))
            .find((button) => button.textContent === 'Hide details')
            ?.getAttribute('aria-expanded'),
    ).toBe('true');
});

const savedBooks =
    (
        books: ReturnType<typeof itemFixture>[],
        extra?: (path: string, method?: string, data?: unknown) => unknown,
    ) =>
    async ({ path, method, data }: Parameters<typeof apiFetch>[0]) => {
        const handled = extra?.(String(path), method, data);
        if (handled !== undefined) return handled;
        if (path === 'users/7/bookmarks') return books.map((book) => book.id);
        if (String(path).startsWith('items?include=')) return books;
        return healthy(String(path));
    };
const typeInto = (input: HTMLInputElement | null, value: string) =>
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set?.call(
            input,
            value,
        );
        input?.dispatchEvent(new Event('input', { bubbles: true }));
    });

test('a visitor sees saved books with the bookmark state the API returned', async () => {
    mockSettings = { ...mockSettings, user_id: 8 };
    fetchMock.mockImplementation(async ({ path }) => {
        if (path === 'users/7/bookmarks') return [21];
        if (String(path).startsWith('items?include=')) {
            return [
                {
                    ...itemFixture({ id: 21, title: 'Member shelf book' }),
                    is_bookmarked: false,
                },
            ];
        }
        return healthy(String(path));
    });
    const view = mount(7);
    await flush();
    expect(view.host.textContent).toContain('Member shelf book');
    expect(view.host.querySelector('[data-bookmarked]')?.getAttribute('data-bookmarked')).toBe(
        'false',
    );

    mockSettings = { ...mockSettings, user_id: 7 };
    const ownerView = mount();
    await flush();
    expect(ownerView.host.textContent).toContain('Member shelf book');
    expect(ownerView.host.querySelector('[data-bookmarked]')?.getAttribute('data-bookmarked')).toBe(
        'true',
    );
});

test('a new collection made from selected books receives exactly those books', async () => {
    const writes: Array<{ path: string; method?: string; data?: unknown }> = [];
    fetchMock.mockImplementation(
        savedBooks(
            [
                itemFixture({ id: 21, title: 'First saved book' }),
                itemFixture({ id: 22, title: 'Second saved book' }),
                itemFixture({ id: 23, title: 'Left out' }),
            ],
            (path, method, data) => {
                if (!method) return undefined;
                writes.push({ path, method, data });
                if (path === 'collections') return { id: 41 };
                return {
                    id: 41,
                    add_item_ids: [21, 22],
                    remove_item_ids: [],
                    added_count: 2,
                    removed_count: 0,
                    changed: true,
                };
            },
        ),
    );
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    act(() => view.host.querySelector<HTMLInputElement>('#saved-book-select-21')!.click());
    act(() => view.host.querySelector<HTMLInputElement>('#saved-book-select-22')!.click());
    expect(view.host.textContent).toContain('2 selected');
    clickButton(view.host, 'New collection from these');
    const dialog = document.querySelector<HTMLElement>('[role="dialog"]');
    expect(dialog?.textContent).toContain('These 2 books will be added');
    expect(dialog?.textContent).toContain('First saved book');
    expect(dialog?.textContent).not.toContain('Left out');
    // Members choose no visibility: their collections are private.
    expect(dialog?.querySelector('input[type="radio"]')).toBeNull();
    expect(dialog?.textContent).not.toContain('More options');
    typeInto(document.querySelector<HTMLInputElement>('#create-collection-title'), 'Picked');
    clickButton(dialog!, 'Create collection');
    await flush();
    expect(writes).toEqual([
        {
            path: 'collections',
            method: 'POST',
            data: {
                title: 'Picked',
                description: '',
                parent_id: 0,
                visibility: 'private',
                display_mode: 'items',
            },
        },
        {
            path: 'collections/41/items',
            method: 'PATCH',
            data: { add_item_ids: [21, 22], remove_item_ids: [] },
        },
    ]);
    expect(mockNotify).toHaveBeenCalledWith('The collection was created with 2 books.', 'success');
    expect(view.host.querySelector('main h2')?.textContent).toBe('My collections');
});

test('closing the dialog while a collection from chosen books is created still adds them', async () => {
    let finishCreate: (value: unknown) => void = () => undefined;
    const writes: string[] = [];
    let refuseSeed = false;
    fetchMock.mockImplementation(
        savedBooks(
            [itemFixture({ id: 21, title: 'First' }), itemFixture({ id: 22, title: 'Second' })],
            (path, method) => {
                if (!method) return undefined;
                writes.push(`${method} ${path}`);
                if (path === 'collections')
                    return new Promise((resolve) => {
                        finishCreate = resolve;
                    });
                if (refuseSeed) return Promise.reject(new Error('synthetic refusal'));
                return {
                    id: 41,
                    add_item_ids: [21, 22],
                    remove_item_ids: [],
                    added_count: 2,
                    removed_count: 0,
                    changed: true,
                };
            },
        ),
    );
    const view = mount();
    await flush();
    const choose = async (title: string) => {
        clickButton(view.host, 'Select');
        act(() => view.host.querySelector<HTMLInputElement>('#saved-book-select-21')!.click());
        act(() => view.host.querySelector<HTMLInputElement>('#saved-book-select-22')!.click());
        clickButton(view.host, 'New collection from these');
        typeInto(document.querySelector<HTMLInputElement>('#create-collection-title'), title);
        clickButton(document.querySelector<HTMLElement>('[role="dialog"]')!, 'Create collection');
        await flush();
        // Cancel stays usable while the collection is being created.
        clickButton(document.querySelector<HTMLElement>('[role="dialog"]')!, 'Cancel');
        expect(document.querySelector('[role="dialog"]')).toBeNull();
        await act(async () => finishCreate({ id: 41 }));
        await flush();
    };
    await choose('Picked');
    expect(writes).toEqual(['POST collections', 'PATCH collections/41/items']);
    expect(mockNotify).toHaveBeenCalledWith('The collection was created with 2 books.', 'success');

    // A refused seed says what happened and where to finish.
    refuseSeed = true;
    writes.length = 0;
    act(() =>
        Array.from(view.host.querySelectorAll<HTMLButtonElement>('nav button'))
            .find((button) => button.textContent?.startsWith('My Books'))
            ?.click(),
    );
    await flush();
    await choose('Picked again');
    expect(writes).toEqual(['POST collections', 'PATCH collections/41/items']);
    expect(mockNotify).toHaveBeenCalledWith(
        'The collection was created, but the books could not be added. Add them from My Books.',
        'error',
    );
});

test('editors may make a collection public; members are not offered it', async () => {
    mockSettings = { ...mockSettings, is_editor_or_admin: true };
    fetchMock.mockImplementation(async ({ path }) => healthy(String(path)));
    const view = mount();
    await openCollectionCreation(view);
    const radios = Array.from(
        document.querySelectorAll<HTMLInputElement>('[role="dialog"] input[type="radio"]'),
    );
    expect(radios.map((radio) => [radio.value, radio.checked])).toEqual([
        ['private', true],
        ['public', false],
    ]);
    expect(document.querySelector('#create-collection-display')).toBeNull();
    clickButton(document.querySelector<HTMLElement>('[role="dialog"]')!, 'More options');
    expect(document.querySelector('#create-collection-display')).not.toBeNull();
});

test('removing selected books asks first, then clears each saved state explicitly', async () => {
    const writes: Array<{ path: string; data?: unknown }> = [];
    fetchMock.mockImplementation(
        savedBooks(
            [itemFixture({ id: 21, title: 'Going' }), itemFixture({ id: 22, title: 'Staying' })],
            (path, method, data) => {
                if (method !== 'PUT') return undefined;
                writes.push({ path, data });
                return { item_id: 21, is_bookmarked: false };
            },
        ),
    );
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    act(() => view.host.querySelector<HTMLInputElement>('#saved-book-select-21')!.click());
    clickButton(view.host, 'Remove');
    await flush();
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({
            title: 'Remove 1 book from My Books?',
            message: 'Your notes and reading places are kept.',
            destructive: true,
        }),
    );
    expect(writes).toEqual([]);
    mockConfirm.mockResolvedValueOnce(true);
    clickButton(view.host, 'Remove');
    await flush();
    expect(writes).toEqual([{ path: 'users/me/bookmarks/21', data: { is_bookmarked: false } }]);
    expect(mockNotify).toHaveBeenCalledWith('1 book removed from My Books.', 'success');
    expect(view.host.querySelector('#saved-book-select-22')).toBeNull();
});

test('removing several books writes them in order, counts a failure and hands focus back', async () => {
    const writes: string[] = [];
    fetchMock.mockImplementation(
        savedBooks(
            [
                itemFixture({ id: 21, title: 'First' }),
                itemFixture({ id: 22, title: 'Refused' }),
                itemFixture({ id: 23, title: 'Third' }),
            ],
            (path, method) => {
                if (method !== 'PUT') return undefined;
                writes.push(path);
                const id = Number(path.split('/').pop());
                if (id === 22) return Promise.reject(new Error('synthetic refusal'));
                return { item_id: id, is_bookmarked: false };
            },
        ),
    );
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    // Select unmounts itself; focus moves to the selection controls, not the page.
    expect(view.host.ownerDocument.activeElement?.getAttribute('aria-label')).toBe(
        'Selected books',
    );
    const checkbox = (id: number) =>
        view.host.querySelector<HTMLInputElement>(`#saved-book-select-${id}`)!;
    // Each checkbox is named after its book, not after the whole card.
    expect(checkbox(22).getAttribute('aria-label')).toBe('Select Refused');
    expect(checkbox(22).closest('label')?.querySelector('a, button')).toBeNull();
    for (const id of [21, 22, 23]) act(() => checkbox(id).click());
    mockConfirm.mockResolvedValueOnce(true);
    clickButton(view.host, 'Remove');
    await flush();
    expect(writes).toEqual([
        'users/me/bookmarks/21',
        'users/me/bookmarks/22',
        'users/me/bookmarks/23',
    ]);
    expect(mockNotify).toHaveBeenCalledWith(
        '1 book could not be removed. The list has been refreshed.',
        'error',
    );
    expect(view.host.querySelector('[aria-label="Selected books"]')).toBeNull();
    expect(view.host.ownerDocument.activeElement?.textContent).toBe('Select');
});

test('removing every book hands focus to the empty list, not to the page', async () => {
    let removed = false;
    const book = itemFixture({ id: 21, title: 'Last one' });
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'PUT') {
            removed = true;
            return { item_id: 21, is_bookmarked: false };
        }
        if (path === 'users/7/bookmarks') return removed ? [] : [21];
        if (String(path).startsWith('items?include=')) return removed ? [] : [book];
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    clickButton(view.host, 'Select');
    act(() => view.host.querySelector<HTMLInputElement>('#saved-book-select-21')!.click());
    mockConfirm.mockResolvedValueOnce(true);
    clickButton(view.host, 'Remove');
    await flush();
    expect(view.host.ownerDocument.activeElement?.textContent).toBe('No saved books yet.');
});

test('an owner deletes a collection only after confirming, and a refusal says why', async () => {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'ResizeObserver');
    Object.defineProperty(globalThis, 'ResizeObserver', {
        configurable: true,
        value: class {
            observe() {}
            disconnect() {}
        },
    });
    const deletes: string[] = [];
    let refuse = false;
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'DELETE') {
            deletes.push(String(path));
            if (refuse)
                throw {
                    code: 'has_children',
                    data: { status: 400, transaction_outcome: 'rolled_back' },
                };
            return { id: 3 };
        }
        if (String(path).startsWith('collections?submitter=')) return [collectionFixture()];
        return healthy(String(path));
    });
    const view = mount(undefined, '/my-library?view=collections');
    await flush();
    const card = view.host.querySelector<HTMLElement>('article');
    expect(card?.textContent).not.toContain('my-collection');
    const openMenu = () =>
        act(() =>
            card
                ?.querySelector<HTMLButtonElement>('button[aria-label="More for My collection"]')
                ?.click(),
        );
    openMenu();
    clickButton(document.body, 'Delete collection');
    await flush();
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({
            title: 'Delete “My collection”?',
            confirmLabel: 'Delete collection',
            cancelLabel: 'Keep it',
        }),
    );
    expect(deletes).toEqual([]);
    mockConfirm.mockResolvedValueOnce(true);
    openMenu();
    clickButton(document.body, 'Delete collection');
    await flush();
    expect(deletes).toEqual(['collections/3']);
    expect(mockNotify).toHaveBeenCalledWith('Collection deleted.', 'success');
    refuse = true;
    mockConfirm.mockResolvedValueOnce(true);
    openMenu();
    clickButton(document.body, 'Delete collection');
    await flush();
    expect(mockNotify).toHaveBeenLastCalledWith(
        'This collection holds other collections. Move or delete them first.',
        'error',
    );
    if (original) Object.defineProperty(globalThis, 'ResizeObserver', original);
    else Reflect.deleteProperty(globalThis, 'ResizeObserver');
});

test('an unstarted book offers Start reading: straight in for one format, a choice for two', async () => {
    const pdf = { ...mediaFixture(), id: 61 };
    const epub = {
        ...mediaFixture(),
        id: 62,
        file_type: 'application/epub+zip',
        original_filename: 'synthetic.epub',
        url: 'https://example.test/files/synthetic.epub',
    };
    fetchMock.mockImplementation(
        savedBooks([
            itemFixture({ id: 21, title: 'One format', assets: [pdf] }),
            itemFixture({ id: 22, title: 'Two formats', assets: [{ ...pdf, id: 63 }, epub] }),
        ]),
    );
    const view = mount();
    await flush();
    const start = Array.from(view.host.querySelectorAll<HTMLAnchorElement>('a')).find(
        (link) => link.textContent === 'Start reading',
    );
    expect(new URL(start?.getAttribute('href') || '', 'https://x.test/').pathname).toBe(
        '/reader/61',
    );
    expect(view.host.textContent).toContain('Not started');
    clickButton(view.host, 'Start reading');
    const choices = Array.from(
        document.querySelectorAll<HTMLAnchorElement>('[role="dialog"] a'),
    ).map((link) => new URL(link.getAttribute('href') || '', 'https://x.test/').pathname);
    expect(choices).toEqual(['/reader/62', '/reader/63']);
});

test('single deletion Undo restores the hidden note and moves focus to the next card', async () => {
    const rows = [exportAnnotation(1), exportAnnotation(2)];
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) return rows;
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    clickCardMenuItem(readingCard(view.host, 1), 'Delete');
    await flush();
    expect(view.host.querySelector('[data-annotation-id="1"]')).toBeNull();
    expect(view.host.textContent).toContain('Export book 2');
    const nextMenu = view.host.querySelector<HTMLElement>(
        '[data-annotation-id="2"] [data-menu-button]',
    );
    expect(nextMenu).not.toBeNull();
    expect(view.host.ownerDocument.activeElement).toBe(nextMenu);
    clickButton(view.host, 'Undo');
    await flush();
    expect(view.host.querySelector('[data-annotation-id="1"]')).not.toBeNull();
    expect(fetchMock.mock.calls.filter(([{ method }]) => method === 'DELETE')).toEqual([]);
    expect(mockNotify).not.toHaveBeenCalled();
});

test('single deletion and Undo move focus inside the app shadow root', async () => {
    const rows = [exportAnnotation(1), exportAnnotation(2)];
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) return rows;
        return healthy(String(path));
    });
    const host = document.createElement('div');
    document.body.appendChild(host);
    const shadow = host.attachShadow({ mode: 'open' });
    const app = document.createElement('div');
    app.className = 'free-library-app-scope';
    shadow.appendChild(app);
    const root = createRoot(app);
    const entryRoot = { root, host };
    mounted.push(entryRoot);
    act(() =>
        root.render(
            <MemoryRouter initialEntries={['/']}>
                <MyLibrary />
            </MemoryRouter>,
        ),
    );
    await flush();
    const card = shadow.querySelector<HTMLElement>('.fl-saved-note-card[data-annotation-id="1"]');
    if (!card) throw new Error('Missing synthetic shadow-root note card.');
    const trigger = Array.from(card.querySelectorAll('button')).find((button) =>
        button.getAttribute('aria-label')?.startsWith('More for '),
    );
    expect(trigger).toBeDefined();
    act(() => trigger?.click());
    const remove = Array.from(
        shadow.querySelectorAll<HTMLButtonElement>('[role="dialog"] button'),
    ).find((button) => button.textContent === 'Delete');
    expect(remove).toBeDefined();
    act(() => remove?.click());
    await flush();
    expect(shadow.querySelector('[data-annotation-id="1"]')).toBeNull();
    const nextMenu = shadow.querySelector<HTMLElement>(
        '[data-annotation-id="2"] [data-menu-button]',
    );
    expect(nextMenu).not.toBeNull();
    expect(shadow.activeElement).toBe(nextMenu);
    const undo = Array.from(shadow.querySelectorAll<HTMLButtonElement>('button')).find(
        (button) => button.textContent === 'Undo',
    );
    expect(undo).toBeDefined();
    act(() => undo?.click());
    await flush();
    const restoredMenu = shadow.querySelector<HTMLElement>(
        '[data-annotation-id="1"] [data-menu-button]',
    );
    expect(restoredMenu).not.toBeNull();
    expect(shadow.activeElement).toBe(restoredMenu);
});

test('profile visibility rolls back with a notice when the save fails', async () => {
    let rejectSave: (reason: unknown) => void = () => undefined;
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'POST' && path === 'users/me/settings')
            return new Promise((_, reject) => (rejectSave = reject));
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=settings');
    await flush();
    const publicRadio = view.host.querySelector<HTMLInputElement>('#library-profile-public')!;
    const privateRadio = view.host.querySelector<HTMLInputElement>('#library-profile-private')!;
    expect(privateRadio.checked).toBe(true);
    act(() => publicRadio.click());
    await flush();
    expect(publicRadio.checked).toBe(true);
    expect(publicRadio.disabled).toBe(true);
    expect(privateRadio.disabled).toBe(true);
    await act(async () => rejectSave(new Error('synthetic save failure')));
    await flush();
    expect(privateRadio.checked).toBe(true);
    expect(publicRadio.checked).toBe(false);
    expect(publicRadio.disabled).toBe(false);
    expect(mockNotify).toHaveBeenCalledWith(
        'Your profile setting could not be saved. Please try again.',
        'error',
    );
});

test('only a private profile offers links to its bookmark list', async () => {
    let visibility: 'public' | 'private' = 'public';
    fetchMock.mockImplementation(async ({ path, method, data }) => {
        if (path === 'users/me/settings') {
            if (method === 'POST')
                visibility = (data as { profile_visibility: 'public' | 'private' })
                    .profile_visibility;
            return { profile_visibility: visibility, profile_sharing_token: '' };
        }
        if (String(path).startsWith('share-links'))
            return { links: [], earlier: false, may_create: true, visible: null };
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=settings');
    await flush();
    expect(view.host.textContent).not.toContain('Links for people without an account');
    act(() => view.host.querySelector<HTMLInputElement>('#library-profile-private')!.click());
    await flush();
    expect(view.host.textContent).toContain('Links for people without an account');
    expect(fetchMock).toHaveBeenCalledWith(
        expect.objectContaining({
            path: expect.stringMatching(/^share-links\?type=list&id=\d+$/),
        }),
    );
    act(() => view.host.querySelector<HTMLInputElement>('#library-profile-public')!.click());
    await flush();
    expect(view.host.textContent).not.toContain('Links for people without an account');
});

test('notes export includes highlights with note text and excludes highlights without one', async () => {
    const highlightWithNote = {
        ...exportAnnotation(1),
        annotation_type: 'highlight' as const,
        selected_text: 'Marked passage',
        note: 'Note on the passage',
    };
    const plainHighlight = {
        ...exportAnnotation(2),
        annotation_type: 'highlight' as const,
        selected_text: 'Marked only',
    };
    const pureNote = {
        ...exportAnnotation(3),
        annotation_type: 'note' as const,
        note: 'Pure note',
    };
    const displayed = (annotation: {
        annotation_type: string;
        selected_text?: string | null;
        note?: string | null;
    }) =>
        annotation.selected_text?.trim() && annotation.note?.trim()
            ? 'note'
            : annotation.annotation_type;
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const type = new URLSearchParams(String(path).split('?')[1]).get('annotation_type');
            return [highlightWithNote, plainHighlight, pureNote].filter(
                (annotation) => !type || displayed(annotation) === type,
            );
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading&type=note');
    await flush();
    chooseExport(view.host, 'Copy as text');
    await flush();
    const markdown = required(writeClipboard.mock.calls[0])[0] as string;
    // The highlighted note came from a page the server filtered for notes; the
    // client keeps it instead of filtering the page again by its raw type.
    expect(markdown).toContain('Export book 1');
    expect(markdown).toContain('Export book 3');
    expect(markdown).not.toContain('Export book 2');
    const exportPath = fetchMock.mock.calls
        .map(([options]) => String(options.path))
        .find((path) => path.startsWith('reader/annotations?') && path.includes('offset=0'));
    expect(exportPath).toBeDefined();
    expect(exportPath).toContain('annotation_type=note');
});

test('highlights export excludes highlights that display as notes', async () => {
    const highlightWithNote = {
        ...exportAnnotation(1),
        annotation_type: 'highlight' as const,
        selected_text: 'Marked passage',
        note: 'Note on the passage',
    };
    const plainHighlight = {
        ...exportAnnotation(2),
        annotation_type: 'highlight' as const,
        selected_text: 'Marked only',
    };
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const type = new URLSearchParams(String(path).split('?')[1]).get('annotation_type');
            // The server's complement: a highlighted note is not a plain highlight.
            return type === 'highlight' ? [plainHighlight] : [highlightWithNote, plainHighlight];
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading&type=highlight');
    await flush();
    chooseExport(view.host, 'Copy as text');
    await flush();
    const markdown = required(writeClipboard.mock.calls[0])[0] as string;
    expect(markdown).toContain('Export book 2');
    expect(markdown).not.toContain('Export book 1');
    const exportPath = fetchMock.mock.calls
        .map(([options]) => String(options.path))
        .find((path) => path.startsWith('reader/annotations?') && path.includes('offset=0'));
    expect(exportPath).toContain('annotation_type=highlight');
});

test('notes Load more asks the server for notes and keeps its later pages', async () => {
    const row = (id: number) =>
        id <= 100 || id === 150
            ? {
                  ...exportAnnotation(id),
                  annotation_type: 'highlight' as const,
                  selected_text: `Marked ${id}`,
                  note: `Older note ${id}`,
              }
            : { ...exportAnnotation(id), annotation_type: 'bookmark' as const };
    const all = Array.from({ length: 200 }, (_, index) => row(index + 1));
    const displayed = (annotation: {
        annotation_type: string;
        selected_text?: string | null;
        note?: string | null;
    }) =>
        annotation.selected_text?.trim() && annotation.note?.trim()
            ? 'note'
            : annotation.annotation_type;
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const params = new URLSearchParams(String(path).split('?')[1]);
            const offset = params.has('offset') ? Number(params.get('offset')) : 0;
            const type = params.get('annotation_type');
            const matching = type
                ? all.filter((annotation) => displayed(annotation) === type)
                : all;
            return matching.slice(offset, offset + 100);
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading&type=note');
    await flush();
    expect(view.host.textContent).toContain('Export book 1');
    expect(view.host.textContent).not.toContain('Export book 150');
    clickButton(view.host, 'Load more saved items');
    await flush();
    clickButton(view.host, 'Load more saved items');
    await flush();
    expect(view.host.textContent).toContain('Export book 150');
    expect(view.host.textContent).not.toContain('Export book 101');
    const morePaths = fetchMock.mock.calls
        .map(([options]) => String(options.path))
        .filter((path) => path.startsWith('reader/annotations?') && path.includes('offset='));
    expect(morePaths.length).toBeGreaterThan(0);
    for (const path of morePaths) expect(path).toContain('annotation_type=note');
});

test('every type chip, not only notes and highlights, is sent to the server', async () => {
    const bookmark = { ...exportAnnotation(1), annotation_type: 'bookmark' as const };
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? [bookmark] : healthy(String(path)),
    );
    const view = mount(undefined, '/?view=saved-reading&type=bookmark');
    await flush();
    clickButton(view.host, 'Load more saved items');
    await flush();
    const pagePath = fetchMock.mock.calls
        .map(([options]) => String(options.path))
        .find((path) => path.startsWith('reader/annotations?') && path.includes('offset='));
    expect(pagePath).toBeDefined();
    expect(pagePath).toContain('annotation_type=bookmark');
});

test('changing the type chip drops the old rows at once and reloads the first page with it', async () => {
    const note = {
        ...exportAnnotation(1),
        annotation_type: 'note' as const,
        note: 'A saved note',
    };
    const bookmark = { ...exportAnnotation(2), annotation_type: 'bookmark' as const };
    const highlight = {
        ...exportAnnotation(3),
        annotation_type: 'highlight' as const,
        selected_text: 'Marked only',
    };
    const gate = deferred();
    fetchMock.mockImplementation(async ({ path }) => {
        const url = String(path);
        if (url.startsWith('reader/annotations?')) {
            const type = new URLSearchParams(url.split('?')[1]).get('annotation_type');
            if (type === 'bookmark') {
                await gate.promise;
                return [bookmark];
            }
            return [note, bookmark, highlight];
        }
        return healthy(url);
    });
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    expect(view.host.textContent).toContain('Export book 1');
    expect(view.host.textContent).toContain('Export book 3');

    clickChip(view.host, 'Bookmarks');
    await flush();
    // The old type is gone before the reload answers, and the list says it is loading.
    expect(view.host.textContent).not.toContain('Export book 1');
    expect(view.host.textContent).not.toContain('Export book 3');
    expect(view.host.textContent).toContain('Loading saved items…');

    await act(async () => gate.resolve([bookmark]));
    await flush();
    expect(view.host.textContent).not.toContain('Loading saved items…');
    expect(view.host.textContent).toContain('Export book 2');
    const reloadPath = fetchMock.mock.calls
        .map(([options]) => String(options.path))
        .find((path) => path.includes('annotation_type=bookmark'));
    expect(reloadPath).toBeDefined();
});

test('the server type counts keep every chip while one type is shown', async () => {
    const note = { ...exportAnnotation(1), annotation_type: 'note' as const, note: 'A saved note' };
    const bookmark = { ...exportAnnotation(2), annotation_type: 'bookmark' as const };
    const counts = { bookmark: 1, citation: 0, highlight: 3, note: 2 };
    fetchMock.mockImplementation(async ({ path, parse }) => {
        const url = String(path);
        if (url.startsWith('reader/annotations?')) {
            const type = new URLSearchParams(url.split('?')[1]).get('annotation_type');
            const rows = type === 'bookmark' ? [bookmark] : [note, bookmark];
            if (parse === false) {
                return {
                    ok: true,
                    headers: {
                        get: (name: string) =>
                            name === 'X-WP-Type-Counts' ? JSON.stringify(counts) : null,
                    },
                    json: async () => rows,
                };
            }
            return rows;
        }
        return healthy(url);
    });
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    const chipLabels = () =>
        Array.from(view.host.querySelectorAll('[role="group"][aria-label="Show"] button')).map(
            (chip) => chip.textContent?.trim() ?? '',
        );
    expect(chipLabels().some((label) => label.startsWith('Highlights'))).toBe(false);

    clickChip(view.host, 'Bookmarks');
    await flush();
    // Only bookmarks are loaded now, but the server counted the other types too.
    expect(view.host.textContent).toContain('Export book 2');
    expect(chipLabels().some((label) => label.startsWith('Notes'))).toBe(true);
    expect(chipLabels().some((label) => label.startsWith('Highlights'))).toBe(true);
});

test('a malformed collection filter falls back to all without a collection request', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note' as const };
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? [annotation] : healthy(String(path)),
    );
    const view = mount(undefined, '/?view=saved-reading&collection=..%2F..%2Fx');
    await flush();
    expect(
        fetchMock.mock.calls.some(([options]) => String(options.path).startsWith('collections/')),
    ).toBe(false);
    expect(view.host.textContent).toContain('Export book 7');
});

test('the tag select shows a fallback for a case-different active tag', async () => {
    const annotation = { ...exportAnnotation(7), tags: ['History'] };
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? [annotation] : healthy(String(path)),
    );
    const view = mount(undefined, '/?view=saved-reading&tag=history');
    await flush();
    const select = view.host.querySelector<HTMLSelectElement>('#saved-reading-filter-tag');
    expect(select?.value).toBe('history');
    expect(view.host.textContent).toContain('Export book 7');
});

test('URL sync removes a legacy share token from reader return paths', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note' as const };
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? [annotation] : healthy(String(path)),
    );
    const view = mount(undefined, '/?view=saved-reading&share_token=legacy-secret');
    await flush();
    const open = Array.from(readingCard(view.host, 7).querySelectorAll('a')).find(
        (link) => link.getAttribute('title') === 'Open',
    );
    expect(open).toBeDefined();
    expect(open?.getAttribute('href')).not.toContain('legacy-secret');
});

test('citation and tag editors have persistent accessible labels', async () => {
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?')
            ? [exportAnnotation(1)]
            : healthy(String(path)),
    );
    const view = mount();
    await flush();
    clickCardMenuItem(readingCard(view.host, 1), 'Details');
    const section = (name: 'Citation' | 'Tags') => {
        const card = readingCard(view.host, 1);
        const found = Array.from(card.querySelectorAll('section')).find(
            (candidate) => candidate.querySelector('h4')?.textContent === name,
        );
        if (!found) throw new Error(`Missing ${name} editor section.`);
        return found;
    };
    const citation = section('Citation');
    const addCitation = Array.from(citation.querySelectorAll('button')).find(
        (button) => button.textContent === 'Add',
    );
    act(() => addCitation?.click());
    expect(section('Citation').querySelector('textarea')?.getAttribute('aria-label')).toBe(
        'Citation',
    );
    const tags = section('Tags');
    const addTags = Array.from(tags.querySelectorAll('button')).find(
        (button) => button.textContent === 'Add',
    );
    act(() => addTags?.click());
    expect(section('Tags').querySelector('input[type="text"]')?.getAttribute('aria-label')).toBe(
        'Tags',
    );
});

test('saved-note search does not match locator-only labels', async () => {
    const annotation = {
        ...exportAnnotation(7),
        format: 'pdf',
        locator: { page: 3 },
        annotation_type: 'note' as const,
    };
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? [annotation] : healthy(String(path)),
    );
    const view = mount(undefined, '/?view=saved-reading&q=Page%203');
    await flush();
    expect(view.host.querySelector('.fl-saved-note-card')).toBeNull();
    expect(view.host.textContent).toContain('No saved reading items match these filters.');
});

test('an empty filtered export tells the member why nothing happened', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note' as const };
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const params = new URLSearchParams(String(path).split('?')[1]);
            return params.has('offset') ? [] : [annotation];
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    chooseExport(view.host, 'Copy as text');
    await flush();
    expect(mockNotify).toHaveBeenCalledWith('No saved reading items match these filters.', 'info');
    expect(writeClipboard).not.toHaveBeenCalled();
});

test('a failed collection filter is not cached empty and can be retried', async () => {
    let fail = true;
    const annotation = { ...exportAnnotation(7), annotation_type: 'note' as const };
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('collections/3?')) {
            if (fail) throw new Error('synthetic collection failure');
            return { id: 3, item_ids: [7] };
        }
        if (String(path).startsWith('reader/annotations?')) return [annotation];
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading&collection=3');
    await flush();
    expect(view.host.querySelector('[role="alert"]')?.textContent).toContain(
        'Could not load the reading collection filter.',
    );
    expect(view.host.textContent).not.toContain('No saved reading items match these filters.');
    expect(view.host.textContent).not.toContain('Export book 7');
    fail = false;
    clickButton(view.host, 'Try again');
    await flush();
    expect(view.host.querySelector('[role="alert"]')).toBeNull();
    expect(view.host.textContent).toContain('Export book 7');
});

test('an initial tab heuristic is not re-applied by a quiet refresh', async () => {
    const annotation = { ...exportAnnotation(7), annotation_type: 'note' as const };
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? [annotation] : healthy(String(path)),
    );
    const view = mount(undefined, '/');
    await flush();
    expect(view.host.querySelector('main h2')?.textContent).toBe('Notes & highlights');
    const booksTab = Array.from(view.host.querySelectorAll('button')).find((button) =>
        button.textContent?.startsWith('My Books'),
    );
    act(() => booksTab?.click());
    await flush();
    expect(view.host.querySelector('main h2')?.textContent).toBe('My Books');
    act(() =>
        window.dispatchEvent(
            new CustomEvent('free-library:bookmarks-changed', {
                detail: { userId: 7, itemId: 7, isBookmarked: false },
            }),
        ),
    );
    await flush();
    expect(view.host.querySelector('main h2')?.textContent).toBe('My Books');
});

test('unmounting while a committed deletion is in flight does not report a failure toast', async () => {
    const annotation = exportAnnotation(1);
    let rejectDelete: (reason: unknown) => void = () => undefined;
    let signal: AbortSignal | null | undefined;
    fetchMock.mockImplementation(async ({ path, method, signal: requestSignal }) => {
        if (method === 'DELETE') {
            signal = requestSignal;
            return new Promise((_, reject) => {
                rejectDelete = reject;
            });
        }
        if (String(path).startsWith('reader/annotations?')) return [annotation];
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    clickCardMenuItem(readingCard(view.host, 1), 'Delete');
    await flush();
    const dismiss = view.host.querySelector<HTMLButtonElement>('button[aria-label="Dismiss"]');
    expect(dismiss).not.toBeNull();
    act(() => dismiss?.click());
    await flush();
    expect(signal).toBeDefined();
    view.unmount();
    expect(signal?.aborted).toBe(true);
    await act(async () => rejectDelete(new DOMException('Aborted', 'AbortError')));
    await flush();
    expect(mockNotify).not.toHaveBeenCalledWith(
        'Could not delete. It is back in Notes & highlights.',
        'error',
    );
});

test('a snapshot refresh during a pending delete keeps the hidden note hidden', async () => {
    const rows = [exportAnnotation(1), exportAnnotation(2), exportAnnotation(3)];
    fetchMock.mockImplementation(async ({ path, method }) => {
        if (method === 'DELETE')
            return {
                deleted: true,
                annotation: exportAnnotation(Number(String(path).split('/').at(-1))),
            };
        if (String(path).startsWith('reader/annotations?')) return rows;
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    clickCardMenuItem(readingCard(view.host, 1), 'Delete');
    await flush();
    clickCardMenuItem(readingCard(view.host, 2), 'Delete');
    await flush();
    expect(view.host.querySelector('[data-annotation-id="2"]')).toBeNull();
    expect(view.host.textContent).not.toContain('Export book 2');
    expect(view.host.textContent).toContain('Export book 3');
    clickButton(view.host, 'Undo');
    await flush();
    expect(view.host.querySelector('[data-annotation-id="2"]')).not.toBeNull();
});

test('a quiet refresh keeps note pages loaded past the first hundred', async () => {
    const rows = Array.from({ length: 150 }, (_, index) => ({
        ...exportAnnotation(index + 1),
        annotation_type: 'note' as const,
        note: `Note ${index + 1}`,
    }));
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const params = new URLSearchParams(String(path).split('?')[1]);
            const offset = params.has('offset') ? Number(params.get('offset')) : 0;
            return rows.slice(offset, offset + 100);
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    clickButton(view.host, 'Load more saved items');
    await flush();
    expect(view.host.textContent).toContain('Export book 150');
    act(() =>
        window.dispatchEvent(
            new CustomEvent('free-library:bookmarks-changed', {
                detail: { userId: 7, itemId: 1, isBookmarked: false },
            }),
        ),
    );
    await flush();
    expect(view.host.textContent).toContain('Export book 150');
});

test('My Library controls use appearance focus and hover tokens', async () => {
    const annotation = {
        ...exportAnnotation(1),
        annotation_type: 'note' as const,
        citation_text: 'Reference one',
        tags: ['History'],
    };
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? [annotation] : healthy(String(path)),
    );
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    clickCardMenuItem(readingCard(view.host, 1), 'Details');
    const card = readingCard(view.host, 1);
    const editCitation = Array.from(card.querySelectorAll('button')).find(
        (button) =>
            button.textContent === 'Edit' &&
            button.closest('section')?.querySelector('h4')?.textContent === 'Citation',
    );
    act(() => editCitation?.click());
    const forbidden =
        /(?:focus:(?:border-blue-400|ring-blue-300|text-blue-700)|hover:border-emerald-200)/;
    expect(
        Array.from(view.host.querySelectorAll<HTMLElement>('[class]')).filter((element) =>
            forbidden.test(element.className),
        ),
    ).toEqual([]);
    const collectionsTab = Array.from(view.host.querySelectorAll('button')).find((button) =>
        button.textContent?.startsWith('My collections'),
    );
    act(() => collectionsTab?.click());
    await flush();
    expect(view.host.querySelector('#collections-sort-option')?.className).not.toMatch(forbidden);
});

test('a refresh replaces a note removed elsewhere even while the first page stays full', async () => {
    let rows = Array.from({ length: 130 }, (_, index) => ({
        ...exportAnnotation(index + 1),
        annotation_type: 'note' as const,
        note: `Note ${index + 1}`,
    }));
    const paged = (data: unknown[], total: number) => ({
        ok: true,
        status: 200,
        headers: { get: (name: string) => (name === 'X-WP-Total' ? String(total) : null) },
        json: async () => data,
    });
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const offset = Number(
                new URLSearchParams(String(path).split('?')[1]).get('offset') ?? '0',
            );
            return paged(rows.slice(offset, offset + 100), rows.length);
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    clickButton(view.host, 'Load more saved items');
    await flush();
    expect(view.host.textContent).toContain('Export book 130');
    rows = rows.filter(({ id }) => id !== 120);
    act(() =>
        window.dispatchEvent(
            new CustomEvent('free-library:bookmarks-changed', {
                detail: { userId: 7, itemId: 1, isBookmarked: false },
            }),
        ),
    );
    await flush();
    expect(view.host.querySelector('.fl-saved-note-card[data-annotation-id="120"]')).toBeNull();
    expect(view.host.textContent).toContain('Export book 130');
    expect(view.host.querySelectorAll('.fl-saved-note-card')).toHaveLength(129);
});

test('a pending deletion returned by Load more stays hidden and out of the total', async () => {
    const rows = Array.from({ length: 200 }, (_, index) => ({
        ...exportAnnotation(index + 1),
        annotation_type: 'note' as const,
        note: `Note ${index + 1}`,
    }));
    const paged = (data: unknown[], total: number) => ({
        ok: true,
        status: 200,
        headers: { get: (name: string) => (name === 'X-WP-Total' ? String(total) : null) },
        json: async () => data,
    });
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) {
            const offset = Number(
                new URLSearchParams(String(path).split('?')[1]).get('offset') ?? '0',
            );
            return paged(rows.slice(offset, offset + 100), rows.length);
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    clickCardMenuItem(readingCard(view.host, 100), 'Delete');
    await flush();
    expect(view.host.querySelector('[data-annotation-id="100"]')).toBeNull();
    act(() =>
        window.dispatchEvent(
            new CustomEvent('free-library:bookmarks-changed', {
                detail: { userId: 7, itemId: 1, isBookmarked: false },
            }),
        ),
    );
    await flush();
    const more = Array.from(view.host.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === 'Load more saved items',
    );
    expect(more).toBeDefined();
    act(() => more?.dispatchEvent(new MouseEvent('click', { bubbles: true })));
    await flush();
    expect(view.host.querySelector('[data-annotation-id="100"]')).toBeNull();
    expect(view.host.textContent).toContain('Export book 199');
    const notesTab = Array.from(view.host.querySelectorAll('button')).find((button) =>
        button.textContent?.startsWith('Notes & highlights'),
    );
    expect(notesTab?.textContent).toBe('Notes & highlights199');
});

test('typing in the search field does not re-render unchanged note cards', async () => {
    const rows = [exportAnnotation(1), exportAnnotation(2)];
    fetchMock.mockImplementation(async ({ path }) =>
        String(path).startsWith('reader/annotations?') ? rows : healthy(String(path)),
    );
    const view = mount(undefined, '/?view=saved-reading');
    await flush();
    const spy = jest.spyOn(readingModel, 'formatReadingAnnotationDate');
    try {
        setReadingSearch(view.host, 'annotations', 'Export');
        await flush();
        expect(view.host.textContent).toContain('Export book 1');
        expect(view.host.textContent).toContain('Export book 2');
        expect(spy).not.toHaveBeenCalled();
    } finally {
        spy.mockRestore();
    }
});

test('a quiet refresh keeps the mounted card and its focus', async () => {
    const rows = [exportAnnotation(1)];
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/annotations?')) return rows;
        return healthy(String(path));
    });
    const view = mount();
    await flush();
    const card = readingCard(view.host, 1);
    const button = card.querySelector<HTMLButtonElement>('[data-menu-button]')!;
    button.focus();
    expect(view.host.ownerDocument.activeElement).toBe(button);
    act(() =>
        window.dispatchEvent(
            new CustomEvent('free-library:bookmarks-changed', {
                detail: { userId: 7, itemId: 1, isBookmarked: false },
            }),
        ),
    );
    await flush();
    expect(view.host.querySelector('[data-annotation-id="1"]')).not.toBeNull();
    expect(view.host.ownerDocument.activeElement).toBe(button);
    expect(view.host.textContent).not.toContain('Loading library...');
});

test('a family stopped at the page bound shows how many are shown', async () => {
    const pagedReply = (data: unknown, total: number, totalPages: number) => ({
        ok: true,
        status: 200,
        headers: {
            get: (name: string) =>
                name === 'X-WP-Total'
                    ? String(total)
                    : name === 'X-WP-TotalPages'
                      ? String(totalPages)
                      : null,
        },
        json: async () => data,
    });
    fetchMock.mockImplementation(async ({ path }) => {
        const text = String(path);
        if (text.includes('status=publish')) {
            const page = Number(new URLSearchParams(text.split('?')[1]).get('page')) || 1;
            return pagedReply([itemFixture({ id: page })], 2100, 21);
        }
        return healthy(text);
    });
    const view = mount(undefined, '/?view=authored');
    await flush();
    expect(view.host.textContent).toContain('Showing the first 20.');
});

test('a book read in two formats counts once among current reads', async () => {
    const pagedReply = (data: unknown, total: number) => ({
        ok: true,
        status: 200,
        headers: {
            get: (name: string) =>
                name === 'X-WP-Total' ? String(total) : name === 'X-WP-TotalPages' ? '1' : null,
        },
        json: async () => data,
    });
    fetchMock.mockImplementation(async ({ path }) => {
        const text = String(path);
        if (text.startsWith('reader/progress?'))
            return pagedReply(
                [
                    { ...readingRow(7), format: 'epub', version_id: 1007 },
                    {
                        ...readingRow(7),
                        id: 70,
                        format: 'pdf',
                        version_id: 2007,
                        last_read_at: '2026-10-14 10:00:00',
                    },
                ],
                2,
            );
        return healthy(text);
    });
    const view = mount(undefined, '/?view=reading');
    await flush();
    expect(view.host.querySelector('main h2')?.textContent).toBe('My Books');
    const strip = view.host.querySelector('[aria-labelledby="my-books-continue"]');
    expect(strip?.querySelectorAll('a[href*="/reader/"]')).toHaveLength(1);
    expect(strip?.textContent).not.toContain('All 2 current reads');
});

test('Continue reading includes progress rows beyond the first page', async () => {
    const rows = Array.from({ length: 150 }, (_, index) => readingRow(index + 1));
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/progress?')) {
            const offset = Number(
                new URLSearchParams(String(path).split('?')[1]).get('offset') ?? '0',
            );
            return {
                ok: true,
                status: 200,
                headers: {
                    get: (name: string) => (name === 'X-WP-Total' ? '150' : null),
                },
                json: async () => rows.slice(offset, offset + 100),
            };
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/');
    await flush();
    const strip = view.host.querySelector<HTMLElement>('[aria-labelledby="my-books-continue"]');
    expect(strip?.textContent).toContain('All 150 current reads');
});

test('progress stopped at the page bound reports the total', async () => {
    const rows = Array.from({ length: 2100 }, (_, index) => readingRow(index + 1));
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/progress?')) {
            const offset = Number(
                new URLSearchParams(String(path).split('?')[1]).get('offset') ?? '0',
            );
            return {
                ok: true,
                status: 200,
                headers: {
                    get: (name: string) => (name === 'X-WP-Total' ? '2100' : null),
                },
                json: async () => rows.slice(offset, offset + 100),
            };
        }
        return healthy(String(path));
    });
    const view = mount(undefined, '/');
    await flush();
    expect(view.host.textContent).toContain('Showing the first 2000 of 2100.');
});

test('My Resources cards show Open, and Edit only where the member may edit', async () => {
    // These are plain links, so they need the page of the Library in front.
    mockSettings = { ...mockSettings, library_page_url: 'https://library.example/library/' };
    fetchMock.mockImplementation(async ({ path }) => {
        const text = String(path);
        if (text.includes('status=publish'))
            return [
                itemFixture({ id: 31, title: 'Own book', slug: 'own-book' }),
                itemFixture({
                    id: 32,
                    title: 'Editable book',
                    slug: 'editable-book',
                    capabilities: { read_content: true, edit: true, delete: false, share: false },
                }),
            ];
        return healthy(text);
    });
    const view = mount(undefined, '/?view=authored');
    await flush();
    const links = (name: string) =>
        [...view.host.querySelectorAll<HTMLAnchorElement>('main a')].filter(
            (link) => link.textContent?.trim() === name,
        );
    expect(links('Open')).toHaveLength(2);
    expect(links('Edit')).toHaveLength(1);
    expect(links('Edit')[0]?.getAttribute('href')).toBe(
        'https://library.example/library/edit-item/32',
    );
});
