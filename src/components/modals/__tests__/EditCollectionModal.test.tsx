import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import EditCollectionModal from '../EditCollectionModal';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing EditCollectionModal fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
const mockSettings = { user_id: 4, is_logged_in: true, rest_nonce: 'synthetic-test-nonce' };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ isOpen, children }: { isOpen: boolean; children: ReactNode }) =>
        isOpen ? <div>{children}</div> : null,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const deferred = () => {
    let resolve!: (value: unknown) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<unknown>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
const fixture = (id = 7) => ({
    id: id as number | string,
    title: `Reading collection ${id}`,
    description: 'Original description',
    visibility: 'private',
    display_mode: 'items',
    item_scope: 'direct',
    can_manage: true,
    bp_group_id: 0,
    permalink: '',
    items: [
        { id: 11 as number | string, title: 'Visible member' },
        { id: 12 as number | string, title: 'Second member' },
    ],
});
let detail = fixture();
let rawMembership: number[];
const childMembership = [22];
let root: Root;
let host: HTMLDivElement;
const onClose = jest.fn();
const onUpdate = jest.fn();
const flush = async () =>
    act(async () => {
        for (let turn = 0; turn < 12; turn++) await Promise.resolve();
    });
const render = (id = 7, isOpen = true, canPublish = true) =>
    act(() =>
        root.render(
            <EditCollectionModal
                isOpen={isOpen}
                collectionId={id}
                onClose={onClose}
                onUpdate={onUpdate}
                canPublish={canPublish}
            />,
        ),
    );
const load = async () => {
    render();
    await flush();
};
const button = (label: string) => {
    const found = Array.from(host.querySelectorAll('button')).find(
        (element) => element.textContent?.trim() === label,
    );
    expect(found).toBeDefined();
    return found!;
};
const change = (selector: string, value: string) => {
    const field = host.querySelector<HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>(
        selector,
    )!;
    expect(field).not.toBeNull();
    act(() => {
        const prototype =
            field instanceof HTMLInputElement
                ? HTMLInputElement.prototype
                : field instanceof HTMLTextAreaElement
                  ? HTMLTextAreaElement.prototype
                  : HTMLSelectElement.prototype;
        Object.getOwnPropertyDescriptor(prototype, 'value')!.set!.call(field, value);
        field.dispatchEvent(
            new Event(field instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }),
        );
    });
};
const writes = () =>
    fetchMock.mock.calls
        .filter(([options]) => options.method === 'PUT' || options.method === 'PATCH')
        .map(([options]) => options);
const save = async () => {
    act(() => button('Save Changes').click());
    await flush();
    return writes();
};
const removeFirst = () =>
    act(() => host.querySelector<HTMLButtonElement>('button[title="Remove item"]')!.click());
test('each member removal names the item it removes', async () => {
    await load();
    const labels = Array.from(host.querySelectorAll('button[title="Remove item"]')).map((element) =>
        element.getAttribute('aria-label'),
    );
    expect(labels).toEqual([
        'Remove Visible member from the collection',
        'Remove Second member from the collection',
    ]);
});

test('the member search field has an accessible name beyond its placeholder', async () => {
    await load();
    const search = host.querySelector<HTMLInputElement>('input[type="search"]')!;
    expect(search.getAttribute('aria-label')).toBe('Search resources to add');
});

const respond = async (options: Parameters<typeof apiFetch>[0]): Promise<unknown> => {
    if (options.method === 'PUT') {
        const data = options.data as Record<string, unknown>;
        if (Object.hasOwn(data, 'item_ids')) rawMembership = [...(data.item_ids as number[])];
        return { ...detail, ...data };
    }
    if (options.method === 'PATCH') {
        const data = options.data as { add_item_ids: number[]; remove_item_ids: number[] };
        const added = data.add_item_ids.filter((id) => !rawMembership.includes(id));
        const removed = data.remove_item_ids.filter((id) => rawMembership.includes(id));
        rawMembership = [...rawMembership.filter((id) => !removed.includes(id)), ...added];
        return {
            id: 7,
            ...data,
            added_count: added.length,
            removed_count: removed.length,
            changed: added.length + removed.length > 0,
        };
    }
    if (options.path?.startsWith('items?'))
        return [
            { id: 11, title: 'Visible member' },
            { id: 33, title: 'New member' },
        ];
    return detail;
};

beforeEach(() => {
    jest.useFakeTimers();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    detail = fixture();
    rawMembership = [11, 12, 99];
    mockSettings.user_id = 4;
    mockSettings.rest_nonce = 'synthetic-test-nonce';
    fetchMock.mockReset();
    onClose.mockReset();
    onUpdate.mockReset();
    fetchMock.mockImplementation(respond);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.useRealTimers();
});

test('loads only filtered direct members and never treats descendants as editable members', async () => {
    await load();
    expect(required(fetchMock.mock.calls[0])[0].path).toBe('collections/7?item_scope=direct');
    expect(host.textContent).toContain('Visible member');
    expect(host.textContent).not.toContain('Descendant member');
});

test.each([
    ['#edit-collection-title', 'Revised title', 'title'],
    ['#edit-collection-description', 'Revised description', 'description'],
    ['#edit-collection-visibility', 'public', 'visibility'],
    ['#edit-collection-display', 'subcollections', 'display_mode'],
])(
    'editing %s preserves hidden direct members and child membership',
    async (selector, value, key) => {
        await load();
        change(selector, value);
        const requests = await save();
        expect(requests).toHaveLength(1);
        expect(required(requests[0]).method).toBe('PUT');
        expect(required(requests[0]).data).toHaveProperty(key, value);
        expect(required(requests[0]).data).not.toHaveProperty('item_ids');
        expect(rawMembership).toEqual([11, 12, 99]);
        expect(childMembership).toEqual([22]);
        expect(onUpdate).toHaveBeenCalledTimes(1);
        expect(onClose).toHaveBeenCalledTimes(1);
    },
);

test('an empty visible detail never erases hidden members', async () => {
    detail.items = [];
    rawMembership = [99];
    await load();
    change('#edit-collection-title', 'Only metadata');
    expect(required((await save())[0]).data).not.toHaveProperty('item_ids');
    expect(rawMembership).toEqual([99]);
});

test('normalizes stored numeric strings before explicit removal', async () => {
    detail.id = '7';
    detail.items = detail.items.map((item) => ({ ...item, id: String(item.id) }));
    await load();
    removeFirst();
    expect(required((await save())[0])).toMatchObject({
        path: 'collections/7/items',
        method: 'PATCH',
        data: { add_item_ids: [], remove_item_ids: [11] },
    });
    expect(rawMembership).toEqual([12, 99]);
    expect(childMembership).toEqual([22]);
});

test('adding a direct member submits only that intent and preserves unseen direct and child members', async () => {
    await load();
    change('input[type="search"]', 'New');
    act(() => jest.advanceTimersByTime(300));
    await flush();
    act(() => button('New member').click());
    expect(required((await save())[0]).data).toEqual({ add_item_ids: [33], remove_item_ids: [] });
    expect(rawMembership).toEqual([11, 12, 99, 33]);
    expect(childMembership).toEqual([22]);
});

test('removing and re-adding the same member creates no write', async () => {
    await load();
    removeFirst();
    change('input[type="search"]', 'Visible');
    act(() => jest.advanceTimersByTime(300));
    await flush();
    act(() => button('Visible member').click());
    expect(await save()).toEqual([]);
    expect(onClose).toHaveBeenCalledTimes(1);
    expect(rawMembership).toEqual([11, 12, 99]);
});

test.each(['item_scope', 'can_manage'])('refuses a detail without exact %s proof', async (key) => {
    const invalid = { ...detail, [key]: undefined };
    fetchMock.mockResolvedValue(invalid);
    await load();
    expect(host.textContent).toContain('Could not load collection details.');
    expect(host.querySelector('#edit-collection-title')).toBeNull();
});

test('an old load cannot replace a newer collection even if transport ignores abort', async () => {
    const old = deferred();
    fetchMock.mockImplementation((options) =>
        options.path?.startsWith('collections/7?') ? old.promise : Promise.resolve(fixture(8)),
    );
    render(7);
    render(8);
    await flush();
    expect(host.querySelector<HTMLInputElement>('#edit-collection-title')!.value).toBe(
        'Reading collection 8',
    );
    old.resolve(fixture(7));
    await flush();
    expect(host.querySelector<HTMLInputElement>('#edit-collection-title')!.value).toBe(
        'Reading collection 8',
    );
    expect(required(fetchMock.mock.calls[0])[0].signal?.aborted).toBe(true);
});

test('credential replacement hides the old draft and ignores its late read', async () => {
    const old = deferred();
    fetchMock.mockImplementationOnce(() => old.promise);
    render();
    mockSettings.rest_nonce = 'replacement-synthetic';
    render();
    await flush();
    old.resolve({ ...fixture(), title: 'Stale draft' });
    await flush();
    expect(host.querySelector<HTMLInputElement>('#edit-collection-title')!.value).toBe(
        'Reading collection 7',
    );
});

test('an older search cannot replace the current query results', async () => {
    await load();
    const old = deferred();
    const recent = deferred();
    fetchMock.mockImplementation((options) =>
        options.path?.includes('Older') ? old.promise : recent.promise,
    );
    change('input[type="search"]', 'Older');
    act(() => jest.advanceTimersByTime(300));
    change('input[type="search"]', 'Recent');
    act(() => jest.advanceTimersByTime(300));
    recent.resolve([{ id: 33, title: 'Recent result' }]);
    await flush();
    old.resolve([{ id: 44, title: 'Old result' }]);
    await flush();
    expect(host.textContent).toContain('Recent result');
    expect(host.textContent).not.toContain('Old result');
});

test('reserves a save synchronously and disables draft edits until it settles', async () => {
    await load();
    removeFirst();
    const pending = deferred();
    fetchMock.mockImplementation(() => pending.promise);
    act(() => {
        button('Save Changes').click();
        button('Save Changes').click();
    });
    expect(writes()).toHaveLength(1);
    expect(host.querySelector<HTMLInputElement>('#edit-collection-title')!.disabled).toBe(true);
    expect(button('Cancel').disabled).toBe(true);
    pending.resolve({
        id: 7,
        add_item_ids: [],
        remove_item_ids: [11],
        added_count: 0,
        removed_count: 1,
        changed: true,
    });
    await flush();
    expect(onClose).toHaveBeenCalledTimes(1);
});

test('reports metadata acknowledgement separately from an unconfirmed membership write', async () => {
    await load();
    change('#edit-collection-title', 'Saved metadata');
    removeFirst();
    fetchMock.mockImplementation((options) =>
        options.method === 'PUT'
            ? Promise.resolve({ id: 7 })
            : Promise.reject(new Error('synthetic transport failure')),
    );
    const requests = await save();
    expect(requests.map((request) => request.method)).toEqual(['PUT', 'PATCH']);
    expect(host.textContent).toContain(
        'Collection details were saved. Item changes could not be confirmed.',
    );
    expect(button('Save Changes').disabled).toBe(true);
    expect(button('Cancel').disabled).toBe(false);
    expect(onUpdate).toHaveBeenCalledTimes(1);
    expect(onClose).not.toHaveBeenCalled();
});

test.each(['cache', 'read'] as const)(
    'a proved metadata commit with failed %s follow-up does not start item changes',
    async (followup) => {
        await load();
        change('#edit-collection-title', 'Committed details');
        removeFirst();
        fetchMock.mockRejectedValue({
            code: `collection_update_committed_${followup}_failed`,
            data: { status: 500, update_committed: true, id: 7 },
        });
        expect((await save()).map((request) => request.method)).toEqual(['PUT']);
        expect(host.textContent).toContain(
            'Collection details were saved, but their refresh is incomplete.',
        );
        expect(host.textContent).toContain('Item changes were not started.');
        expect(button('Save Changes').disabled).toBe(true);
        expect(onUpdate).toHaveBeenCalledTimes(1);
        expect(onClose).not.toHaveBeenCalled();
    },
);

test.each([
    { data: { status: 500, update_committed: true, id: 8 } },
    { data: { status: 500, update_committed: 'true', id: 7 } },
    { data: { status: 500, update_committed: true, id: '7' } },
    { data: { status: 500, update_committed: true, id: 7, transaction_outcome: 'unverified' } },
    { data: { status: 403, update_committed: true, id: 7 } },
])('an inconsistent metadata receipt remains unconfirmed: %j', async ({ data }) => {
    await load();
    change('#edit-collection-title', 'Unconfirmed metadata');
    removeFirst();
    fetchMock.mockRejectedValue({ code: 'collection_update_committed_read_failed', data });
    expect((await save()).map((request) => request.method)).toEqual(['PUT']);
    expect(host.textContent).toContain('The save could not be confirmed.');
    expect(onUpdate).not.toHaveBeenCalled();
    expect(onClose).not.toHaveBeenCalled();
});

test('a resolved error object cannot acknowledge a metadata save', async () => {
    await load();
    change('#edit-collection-title', 'Unconfirmed metadata');
    fetchMock.mockResolvedValue({ id: 7, code: 'db_error' });
    await save();
    expect(host.textContent).toContain('The save could not be confirmed.');
    expect(onUpdate).not.toHaveBeenCalled();
    expect(onClose).not.toHaveBeenCalled();
});

test('a metadata failure never starts the second write or claims rollback', async () => {
    await load();
    change('#edit-collection-title', 'Unconfirmed metadata');
    removeFirst();
    fetchMock.mockRejectedValue(new Error('synthetic failure'));
    expect((await save()).map((request) => request.method)).toEqual(['PUT']);
    expect(host.textContent).toContain('The save could not be confirmed.');
    expect(button('Save Changes').disabled).toBe(true);
    expect(onClose).not.toHaveBeenCalled();
});

test('a malformed membership acknowledgement cannot close the editor', async () => {
    await load();
    removeFirst();
    fetchMock.mockResolvedValue({
        id: 8,
        add_item_ids: [],
        remove_item_ids: [11],
        added_count: 0,
        removed_count: 1,
        changed: true,
    });
    await save();
    expect(onUpdate).not.toHaveBeenCalled();
    expect(onClose).not.toHaveBeenCalled();
    expect(button('Save Changes').disabled).toBe(true);
});

test('an old save cannot close or finish a replacement editor', async () => {
    await load();
    removeFirst();
    const old = deferred();
    fetchMock.mockImplementation((options) =>
        options.method === 'PATCH' ? old.promise : Promise.resolve(fixture(8)),
    );
    act(() => button('Save Changes').click());
    render(8);
    await flush();
    old.resolve({
        id: 7,
        add_item_ids: [],
        remove_item_ids: [11],
        added_count: 0,
        removed_count: 1,
        changed: true,
    });
    await flush();
    expect(onClose).not.toHaveBeenCalled();
    expect(onUpdate).not.toHaveBeenCalled();
    expect(button('Save Changes').disabled).toBe(false);
    expect(host.querySelector<HTMLInputElement>('#edit-collection-title')!.value).toBe(
        'Reading collection 8',
    );
});

test('a callback failure cannot make acknowledged membership retryable', async () => {
    await load();
    removeFirst();
    onUpdate.mockImplementation(() => {
        throw new Error('synthetic callback failure');
    });
    await save();
    expect(host.textContent).toContain('Changes were saved, but the view could not be refreshed.');
    expect(button('Save Changes').disabled).toBe(true);
    expect(writes()).toHaveLength(1);
});

test('a change beyond the one-call bound is refused before any write and remains editable', async () => {
    detail.items = Array.from({ length: 201 }, (_, index) => ({
        id: index + 1,
        title: `Item ${index + 1}`,
    }));
    await load();
    for (let index = 0; index < 201; index++) removeFirst();
    expect(await save()).toEqual([]);
    expect(host.textContent).toContain('Change no more than 200 items at a time.');
    expect(button('Save Changes').disabled).toBe(false);
});

test('without publish permission a private collection offers no Public option', async () => {
    render(7, true, false);
    await flush();
    const select = host.querySelector<HTMLSelectElement>('#edit-collection-visibility')!;
    expect(select).not.toBeNull();
    expect(Array.from(select.options).map((option) => option.value)).toEqual(['private']);
});

test('a manager of the owning group may publish, as the server permits', async () => {
    detail = { ...fixture(), bp_group_id: 9 };
    render(7, true, false);
    await flush();
    const select = host.querySelector<HTMLSelectElement>('#edit-collection-visibility')!;
    expect(Array.from(select.options).map((option) => option.value)).toEqual(['private', 'public']);
});

test('without publish permission an already public collection shows Public and can go Private only', async () => {
    detail = { ...fixture(), visibility: 'public' };
    render(7, true, false);
    await flush();
    const select = host.querySelector<HTMLSelectElement>('#edit-collection-visibility')!;
    expect(select.value).toBe('public');
    expect(Array.from(select.options).map((option) => option.value)).toEqual(['private', 'public']);
    change('#edit-collection-visibility', 'private');
    expect(
        Array.from(
            host.querySelector<HTMLSelectElement>('#edit-collection-visibility')!.options,
        ).map((option) => option.value),
    ).toEqual(['private']);
    const requests = await save();
    expect(required(requests[0]).data).toMatchObject({ visibility: 'private' });
});

test('without publish permission an unchanged Public visibility is not resent on a title save', async () => {
    detail = { ...fixture(), visibility: 'public' };
    render(7, true, false);
    await flush();
    change('#edit-collection-title', 'Retitled public collection');
    const requests = await save();
    expect(required(requests[0]).data).toMatchObject({ title: 'Retitled public collection' });
    expect(required(requests[0]).data).not.toHaveProperty('visibility');
});

test('a short search query says how long it must be', async () => {
    await load();
    change('input[type="search"]', 'ab');
    expect(host.textContent).toContain('Type at least 3 characters to search.');
});

test('a completed search with no matches says so', async () => {
    await load();
    fetchMock.mockResolvedValueOnce([]);
    change('input[type="search"]', 'Nothing');
    act(() => jest.advanceTimersByTime(300));
    await flush();
    expect(host.textContent).toContain('No matching resources found.');
});

test('a failed search says so instead of staying silent', async () => {
    await load();
    fetchMock.mockRejectedValueOnce(new Error('synthetic failure'));
    change('input[type="search"]', 'Broken');
    act(() => jest.advanceTimersByTime(300));
    await flush();
    expect(host.textContent).toContain('Search failed. Please try again.');
});
