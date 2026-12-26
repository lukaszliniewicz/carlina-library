import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import type { DragEndEvent } from '@dnd-kit/core';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import ChildItemManager from '../ChildItemManager';
import {
    childArchiveAcknowledgement as acknowledgement,
    childArchiveResponse as response,
    childArchiveRow as row,
} from '../test-fixtures/childArchiveFixtures';

let mockSettings = {
    is_logged_in: true,
    user_id: 7,
    rest_nonce: 'synthetic',
    rest_url: 'http://localhost/api/',
    is_editor_or_admin: true,
};
let mockDragEnd: (event: DragEndEvent) => void;
jest.mock('react-router-dom', () => {
    // JSDOM lacks these globals; retain the actual router and its base-path behavior.
    const { TextEncoder, TextDecoder } =
        jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder, TextDecoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('@dnd-kit/core', () => ({
    ...jest.requireActual<typeof import('@dnd-kit/core')>('@dnd-kit/core'),
    DndContext: ({
        children,
        onDragEnd,
    }: {
        children: ReactNode;
        onDragEnd: typeof mockDragEnd;
    }) => {
        mockDragEnd = onDragEnd;
        return children;
    },
    useSensors: () => [],
    useSensor: () => null,
    PointerSensor: () => null,
    KeyboardSensor: () => null,
    closestCenter: () => null,
}));
jest.mock('@dnd-kit/sortable', () => ({
    ...jest.requireActual<typeof import('@dnd-kit/sortable')>('@dnd-kit/sortable'),
    SortableContext: ({ children }: { children: ReactNode }) => children,
    useSortable: () => ({
        attributes: {},
        listeners: {},
        setNodeRef: () => undefined,
        transform: null,
        transition: undefined,
        isDragging: false,
    }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const transport = jest.mocked(libraryRestTransport);
type Response = ReturnType<typeof response>;
const deferred = () => {
    let resolve!: (value: Response) => void;
    const promise = new Promise<Response>((done) => {
        resolve = done;
    });
    return { promise, resolve };
};
const originalSettings = window.freeLibrarySettings;
let root: Root, host: HTMLDivElement;
beforeEach(() => {
    mockSettings = {
        is_logged_in: true,
        user_id: 7,
        rest_nonce: 'synthetic',
        rest_url: 'http://localhost/api/',
        is_editor_or_admin: true,
    };
    Object.assign(window, { freeLibrarySettings: { ...originalSettings, ...mockSettings } });
    transport.mockReset().mockImplementation(async (options) => {
        const status = new URL(`http://localhost/${options.path}`).searchParams.get('status');
        if (status === 'draft' || status === 'pending')
            return response([], { 'X-WP-Total': '0', 'X-WP-TotalPages': '0' });
        return response();
    });
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
});
const render = (id = 9, type = 'issue') =>
    act(async () =>
        root.render(
            <MemoryRouter basename="/library" initialEntries={['/library/edit-item/9']}>
                <ChildItemManager parentId={id} childType={{ name: 'Issue', slug: type }} />
            </MemoryRouter>,
        ),
    );
const move = (from = 11, to = 12) =>
    act(async () => mockDragEnd({ active: { id: from }, over: { id: to } } as DragEndEvent));
const order = () =>
    Array.from(host.querySelectorAll('[role="listitem"]')).map(
        (item) => item.querySelector('span')!.textContent,
    );
const handles = () =>
    Array.from(host.querySelectorAll<HTMLButtonElement>('button[aria-label^="Move "]'));
const button = (name: string) => {
    const found = Array.from(host.querySelectorAll('button')).find(
        (item) => item.textContent?.trim() === name,
    );
    if (!found) throw new Error(`Missing control: ${name}`);
    return found;
};
const click = (name: string) => act(async () => button(name).click());
const writes = () => transport.mock.calls.filter(([options]) => options.method === 'POST');

test('unsaved parent stays idle; complete multi-page reads retain native census and captured session', async () => {
    await render(0);
    expect(transport).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Save the parent record');
    const pending = deferred();
    transport.mockImplementationOnce(async () =>
        response(
            Array.from({ length: 100 }, (_, index) => row(index + 11)),
            { 'X-WP-Total': '101', 'X-WP-TotalPages': '2' },
        ),
    );
    transport.mockImplementationOnce(() => pending.promise);
    await render();
    expect(transport).toHaveBeenCalledTimes(2);
    expect(handles()).toHaveLength(0);
    await act(async () =>
        pending.resolve(response([row(111)], { 'X-WP-Total': '101', 'X-WP-TotalPages': '2' })),
    );
    expect(handles()).toHaveLength(101);
    expect(transport).toHaveBeenCalledTimes(4);
    for (const [options] of transport.mock.calls)
        expect(options).toMatchObject({
            method: 'GET',
            restUrl: 'http://localhost/api/',
            headers: { 'X-WP-Nonce': 'synthetic' },
        });
    expect(transport.mock.calls[1]![0].path).toContain('page=2');
});

test('archive pages omit hierarchy enrichment', async () => {
    await render();
    expect(transport.mock.calls.length).toBeGreaterThan(0);
    for (const [options] of transport.mock.calls) {
        const params = new URL(`http://localhost/${options.path}`).searchParams;
        expect(params.get('hierarchy')).toBe('omit');
    }
});

test('clean zero census is empty; checked per-item edit flags and router basename own links', async () => {
    transport.mockResolvedValueOnce(response([], { 'X-WP-Total': '0', 'X-WP-TotalPages': '0' }));
    await render();
    expect(host.textContent).toContain('No child records have been added yet.');
    await render(10);
    transport.mockResolvedValueOnce(
        response([
            row(11, { capabilities: { edit: true } }),
            row(12, { capabilities: { edit: false }, can_edit: true }),
        ]),
    );
    await render();
    expect(host.querySelector('a[href="/library/edit-item/11"]')?.getAttribute('target')).toBe(
        '_blank',
    );
    expect(host.querySelector('a[href="/library/edit-item/12"]')).toBeNull();
    expect(host.querySelector('a[href="/library/add-item?type=issue&parent_id=9"]')).not.toBeNull();
    expect(handles().every((handle) => handle.disabled)).toBe(true);
    expect(writes()).toHaveLength(0);
});

test('only a full stable census can enable ordering; retry is explicit', async () => {
    transport.mockResolvedValueOnce(response(undefined, { 'X-WP-TotalPages': '1' }));
    await render();
    expect(handles()).toHaveLength(0);
    expect(host.textContent).toContain('The complete child list could not be loaded.');
    await click('Try again');
    expect(handles()).toHaveLength(2);
    expect(transport).toHaveBeenCalledTimes(4);
});

test('changed totals, cross-page duplicates and ordering changes hold the complete archive', async () => {
    transport.mockResolvedValueOnce(
        response(
            Array.from({ length: 100 }, (_, index) => row(index + 11)),
            { 'X-WP-Total': '101', 'X-WP-TotalPages': '2' },
        ),
    );
    transport.mockResolvedValueOnce(
        response([row(111)], { 'X-WP-Total': '102', 'X-WP-TotalPages': '2' }),
    );
    await render();
    expect(handles()).toHaveLength(0);
    expect(host.textContent).toContain('The complete child list could not be loaded.');
    transport.mockResolvedValueOnce(
        response(
            Array.from({ length: 100 }, (_, index) => row(index + 11)),
            { 'X-WP-Total': '101', 'X-WP-TotalPages': '2' },
        ),
    );
    transport.mockResolvedValueOnce(
        response([row(11)], { 'X-WP-Total': '101', 'X-WP-TotalPages': '2' }),
    );
    await click('Try again');
    expect(handles()).toHaveLength(0);
    expect(writes()).toHaveLength(0);
});

test('one reserved immediate command sends current parent and native zero preimages, then accepts the stored order without refetch', async () => {
    await render();
    const pending = deferred();
    transport.mockImplementationOnce(() => pending.promise);
    await act(async () => {
        mockDragEnd({ active: { id: 11 }, over: { id: 12 } } as DragEndEvent);
        mockDragEnd({ active: { id: 12 }, over: { id: 11 } } as DragEndEvent);
    });
    expect(order()).toEqual(['Child 12', 'Child 11']);
    expect(handles().every((handle) => handle.disabled)).toBe(true);
    expect(writes()).toHaveLength(1);
    expect(writes()[0]![0]).toMatchObject({
        path: 'items/reorder',
        method: 'POST',
        data: {
            parent_id: 9,
            items: [
                { id: 12, menu_order: 1, expected_menu_order: 0 },
                { id: 11, menu_order: 2, expected_menu_order: 0 },
            ],
        },
    });
    await act(async () => pending.resolve(response(acknowledgement())));
    expect(host.textContent).toContain('Reading order saved.');
    expect(handles().every((handle) => !handle.disabled)).toBe(true);
    expect(transport).toHaveBeenCalledTimes(4);
});

test.each([
    [200, { message: 'Order saved.' }],
    [201, acknowledgement()],
    [500, acknowledgement()],
    [200, acknowledgement([11, 12])],
    [200, acknowledgement([12, 11], 10)],
])(
    'HTTP %s or mismatched native acknowledgement %j retains the proposed order without replay',
    async (status, data) => {
        await render();
        transport.mockResolvedValueOnce(response(data, undefined, status));
        await move();
        expect(order()).toEqual(['Child 12', 'Child 11']);
        expect(host.textContent).toContain('The order could not be confirmed.');
        expect(handles().every((handle) => handle.disabled)).toBe(true);
        await move(12, 11);
        expect(writes()).toHaveLength(1);
        expect(host.textContent).not.toContain('Reading order saved.');
    },
);

test('failed explicit reload keeps the uncertain proposal; success reviews native saved state with no replay', async () => {
    await render();
    transport.mockResolvedValueOnce(
        response({ code: 'item_reorder_failed', data: { status: 500 } }, undefined, 500),
    );
    await move();
    transport.mockResolvedValueOnce(response(null, undefined, 500));
    await click('Reload and review');
    expect(order()).toEqual(['Child 12', 'Child 11']);
    expect(host.textContent).toContain('The reload failed.');
    transport.mockResolvedValueOnce(
        response([row(12, { menu_order: 1 }), row(11, { menu_order: 2 })]),
    );
    await click('Reload and review');
    expect(order()).toEqual(['Child 12', 'Child 11']);
    expect(handles().every((handle) => !handle.disabled)).toBe(true);
    expect(writes()).toHaveLength(1);
    expect(host.textContent).not.toContain('The order could not be confirmed.');
});

test('old reads and command completions cannot replace a changed parent/type archive', async () => {
    const oldRead = deferred();
    transport.mockImplementationOnce(() => oldRead.promise);
    await render();
    transport.mockResolvedValueOnce(
        response([
            row(21, { parent_id: 10, terms: { type: [{ slug: 'chapter' }] } }),
            row(22, { parent_id: 10, terms: { type: [{ slug: 'chapter' }] } }),
        ]),
    );
    await render(10, 'chapter');
    await act(async () => oldRead.resolve(response()));
    expect(order()).toEqual(['Child 21', 'Child 22']);
    const oldWrite = deferred();
    transport.mockImplementationOnce(() => oldWrite.promise);
    await move(21, 22);
    await render();
    expect(order()).toEqual(['Child 11', 'Child 12']);
    await act(async () => oldWrite.resolve(response(acknowledgement([22, 21], 10))));
    expect(order()).toEqual(['Child 11', 'Child 12']);
    expect(host.textContent).not.toContain('Reading order saved.');
});

test('editor archive merges draft and pending children in stored order and labels them', async () => {
    transport.mockImplementation(async (options) => {
        const status = new URL(`http://localhost/${options.path}`).searchParams.get('status');
        if (status === 'draft')
            return response(
                [row(21, { status: 'draft', title: 'Draft chapter', menu_order: '1' })],
                {
                    'X-WP-Total': '1',
                    'X-WP-TotalPages': '1',
                },
            );
        if (status === 'pending')
            return response(
                [row(22, { status: 'pending', title: 'Pending chapter', menu_order: '2' })],
                { 'X-WP-Total': '1', 'X-WP-TotalPages': '1' },
            );
        return response([row(11, { menu_order: '0' })], {
            'X-WP-Total': '1',
            'X-WP-TotalPages': '1',
        });
    });
    await render();
    expect(order()).toEqual(['Child 11', 'Draft chapter', 'Pending chapter']);
    const labels = Array.from(host.querySelectorAll('[role="listitem"]')).map(
        (item) => item.textContent,
    );
    expect(labels[1]).toContain('Draft');
    expect(labels[2]).toContain('Pending');
    const statuses = transport.mock.calls.map(([options]) =>
        new URL(`http://localhost/${options.path}`).searchParams.get('status'),
    );
    expect(statuses).toEqual(expect.arrayContaining(['publish', 'draft', 'pending']));
});

test.each(['principal', 'nonce', 'endpoint'])(
    '%s replacement permanently retires an in-flight command and hides prior content',
    async (field) => {
        await render();
        const pending = deferred();
        transport.mockImplementationOnce(() => pending.promise);
        await move();
        const captured = writes()[0]![0];
        const initial = { ...mockSettings };
        mockSettings = {
            ...mockSettings,
            ...(field === 'principal'
                ? { user_id: 8 }
                : field === 'nonce'
                  ? { rest_nonce: 'replacement' }
                  : { rest_url: 'http://localhost/other/' }),
        };
        Object.assign(window.freeLibrarySettings, mockSettings);
        await render();
        expect(captured.signal?.aborted).toBe(true);
        expect(handles()).toHaveLength(0);
        expect(host.textContent).toContain('Your account or connection changed.');
        await act(async () => pending.resolve(response(acknowledgement())));
        mockSettings = initial;
        Object.assign(window.freeLibrarySettings, initial);
        await render();
        expect(handles()).toHaveLength(0);
        expect(host.textContent).not.toContain('Child 11');
        expect(writes()).toHaveLength(1);
    },
);

test('native nonce refusal retires the owner; an editor flag is only an exact presentation hint', async () => {
    mockSettings.is_editor_or_admin = false;
    Object.assign(window.freeLibrarySettings, mockSettings);
    await render();
    expect(handles().every((handle) => handle.disabled)).toBe(true);
    await move();
    expect(writes()).toHaveLength(0);
    mockSettings.is_editor_or_admin = true;
    Object.assign(window.freeLibrarySettings, mockSettings);
    await render();
    transport.mockResolvedValueOnce(
        response({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, undefined, 403),
    );
    await move();
    expect(handles()).toHaveLength(0);
    expect(host.textContent).toContain('Your account or connection changed.');
    expect(host.textContent).not.toContain('Reading order saved.');
});

const issues = (fields: Record<string, unknown> = {}) =>
    response(
        [
            row(11, {
                title: 'Second',
                part_detail_1: '1',
                part_detail_2: '2',
                date_display: '1931',
            }),
            row(12, {
                title: 'Third',
                part_detail_1: '2',
                part_detail_2: '1',
                date_display: '1931',
            }),
            row(13, {
                title: 'First',
                part_detail_1: '1',
                part_detail_2: '1',
                date_display: '1931',
                ...fields,
            }),
        ],
        { 'X-WP-Total': '3', 'X-WP-TotalPages': '1' },
    );

test('issues stand by year, volume and number until somebody puts them in order', async () => {
    transport.mockImplementationOnce(async () => issues());
    await render();
    expect(order()).toEqual(['First', 'Second', 'Third']);
    transport.mockImplementationOnce(async () => response(acknowledgement([11, 13, 12])));
    await move(11, 13);
    expect(writes()[0]?.[0].data).toEqual({
        parent_id: 9,
        items: [11, 13, 12].map((id, index) => ({
            id,
            menu_order: index + 1,
            expected_menu_order: 0,
        })),
    });
    expect(order()).toEqual(['Second', 'First', 'Third']);
    expect(host.textContent).toContain('Reading order saved.');
});

test('a list set by hand keeps its order', async () => {
    transport.mockImplementationOnce(async () => issues({ menu_order: '1' }));
    await render();
    expect(order()).toEqual(['Second', 'Third', 'First']);
});

test('comes back from adding an issue with the new one in the list', async () => {
    await render();
    const reads = () => transport.mock.calls.length;
    const before = reads();
    await act(async () => document.dispatchEvent(new Event('visibilitychange')));
    expect(reads()).toBe(before);
    const add = Array.from(host.querySelectorAll('a')).find((link) =>
        link.textContent?.includes('Create New'),
    )!;
    add.addEventListener('click', (event) => event.preventDefault());
    await act(async () => add.click());
    await act(async () => document.dispatchEvent(new Event('visibilitychange')));
    expect(reads()).toBeGreaterThan(before);

    // An order that could not be saved is not thrown away by coming back.
    transport.mockResolvedValueOnce(
        response({ code: 'item_reorder_failed', data: { status: 500 } }, undefined, 500),
    );
    await move();
    expect(host.textContent).toContain('The order could not be confirmed.');
    const kept = reads();
    await act(async () => document.dispatchEvent(new Event('visibilitychange')));
    expect(reads()).toBe(kept);
    expect(host.textContent).toContain('The order could not be confirmed.');
});
