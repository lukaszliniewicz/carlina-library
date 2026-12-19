import { act } from 'react';
import type { ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import CategoryManager from '../CategoryManager';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import { categoryFixture } from '../../../utils/categoryTestFixture';

jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => globalThis.window.freeLibrarySettings,
}));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <section role="dialog">{children}</section>,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
const mockConfirm = jest.fn<() => Promise<boolean>>();
const mockNotify = jest.fn();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm, notify: mockNotify }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const readMock = jest.mocked(libraryReadRequest);
const writeMock = jest.mocked(libraryRestTransport);
let root: Root;
let host: HTMLDivElement;
const categories = [
    categoryFixture({ name: 'History', item_count: '2' }),
    categoryFixture({
        id: '2',
        slug: 'archive',
        name: 'Archive',
        parent: '1',
        description: 'Keep this description',
    }),
    categoryFixture({ id: 3, slug: 'notes', name: 'Notes', parent: 2 }),
];
const reply = (data: unknown = { message: 'Categories imported.' }, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
const render = () => act(async () => root.render(<CategoryManager />));
const button = (text: string, scope: ParentNode = host) => {
    const node = Array.from(scope.querySelectorAll<HTMLButtonElement>('button')).find(
        (candidate) => candidate.textContent?.trim() === text,
    );
    if (!node) throw new Error(`Missing category control: ${text}`);
    return node;
};
const namedButton = (name: string) => {
    const node = Array.from(host.querySelectorAll<HTMLButtonElement>('button')).find(
        (candidate) => candidate.getAttribute('aria-label') === name,
    );
    if (!node) throw new Error(`Missing category action: ${name}`);
    return node;
};
const field = <T extends HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>(
    selector: string,
    scope: ParentNode = host,
): T => {
    const node = scope.querySelector<T>(selector);
    if (!node) throw new Error(`Missing category field: ${selector}`);
    return node;
};
const enter = (node: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement, value: string) =>
    act(async () => {
        const prototype =
            node instanceof HTMLTextAreaElement
                ? HTMLTextAreaElement.prototype
                : node instanceof HTMLSelectElement
                  ? HTMLSelectElement.prototype
                  : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(prototype, 'value')?.set?.call(node, value);
        node.dispatchEvent(
            new Event(node instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }),
        );
    });
const click = (text: string, scope: ParentNode = host) =>
    act(async () => button(text, scope).click());
const submit = async (text: string) => {
    await click('Bulk Import Mode');
    await enter(field<HTMLTextAreaElement>('textarea'), text);
    await click('Import Categories');
    const input = writeMock.mock.calls[0]?.[0];
    if (!input) throw new Error('Missing category request');
    return input;
};
function deferred<T>() {
    let complete: ((value: T) => void) | undefined;
    return {
        promise: new Promise<T>((resolve) => {
            complete = resolve;
        }),
        resolve: (value: T) => {
            if (!complete) throw new Error('Missing resolver');
            complete(value);
        },
    };
}
beforeEach(async () => {
    readMock.mockReset().mockResolvedValue(categories);
    writeMock.mockReset().mockResolvedValue(reply());
    mockConfirm.mockReset().mockResolvedValue(true);
    mockNotify.mockReset();
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 17,
            rest_nonce: 'category-fixture',
            rest_url: 'https://library.example/wp-json/free-library/v1/',
        },
    });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    await render();
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('bulk category text preserves hierarchy, trimming, native names and canonical body', async () => {
    expect(await submit(' Root \n- Child\n-- Grandchild\n\n -Literal dash\nOther')).toMatchObject({
        path: 'taxonomies/content_category/bulk-add',
        method: 'POST',
        data: {
            terms: [
                { name: 'Root', level: 0 },
                { name: 'Child', level: 1 },
                { name: 'Grandchild', level: 2 },
                { name: '-Literal dash', level: 0 },
                { name: 'Other', level: 0 },
            ],
        },
        restUrl: window.freeLibrarySettings?.rest_url,
        headers: { 'X-WP-Nonce': 'category-fixture' },
        signal: expect.any(AbortSignal),
    });
});
test('native names containing Unicode line separators remain intact', async () => {
    expect(await submit('- Fédération\u2028Reports\nOther\u2029Works')).toMatchObject({
        data: {
            terms: [
                { name: 'Fédération\u2028Reports', level: 1 },
                { name: 'Other\u2029Works', level: 0 },
            ],
        },
    });
});
test('create uses one captured canonical command and accepts only its native 201 identity', async () => {
    const pending = deferred<Awaited<ReturnType<typeof libraryRestTransport>>>();
    writeMock.mockReturnValueOnce(pending.promise);
    await enter(field('input[id*="category-name"]'), 'New subject');
    await enter(field('select[id*="parent-category"]'), '2');
    act(() => {
        button('Add').click();
        button('Add').click();
    });
    expect(writeMock).toHaveBeenCalledTimes(1);
    expect(writeMock.mock.calls[0]?.[0]).toMatchObject({
        path: 'taxonomies/content_category/terms',
        method: 'POST',
        data: { name: 'New subject', parent: 2 },
    });
    expect(field<HTMLInputElement>('input[id*="category-name"]').readOnly).toBe(true);
    await act(async () =>
        pending.resolve(reply({ id: '7', message: 'Term added successfully.' }, 201)),
    );
    expect(field<HTMLInputElement>('input[id*="category-name"]').value).toBe('');
    expect(readMock).toHaveBeenCalledTimes(2);
});
test.each([
    { status: 200, data: { id: 7, message: 'Unexpected status' } },
    { status: 201, data: { id: '7bad', message: 'Bad identity' } },
])('keeps a create draft after an ambiguous acknowledgment: %j', async ({ status, data }) => {
    writeMock.mockResolvedValueOnce(reply(data, status));
    await enter(field('input[id*="category-name"]'), 'Keep this draft');
    await click('Add');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('could not be confirmed');
    expect(field<HTMLInputElement>('input[id*="category-name"]').value).toBe('Keep this draft');
    expect(button('Add').disabled).toBe(true);
    expect(writeMock).toHaveBeenCalledTimes(1);
});
test('a failed partial bulk import retains text and never replays on explicit refresh', async () => {
    writeMock.mockResolvedValueOnce(reply({ message: 'Unavailable' }, 500));
    await submit('Created prefix\n- Pending child');
    expect(field<HTMLTextAreaElement>('textarea').value).toBe('Created prefix\n- Pending child');
    expect(button('Import Categories').disabled).toBe(true);
    readMock.mockResolvedValueOnce([
        ...categories,
        categoryFixture({ id: 4, name: 'Created prefix', slug: 'created-prefix' }),
    ]);
    await click('Reload categories');
    expect(host.textContent).toContain('Created prefix');
    expect(field<HTMLTextAreaElement>('textarea').value).toContain('Pending child');
    expect(button('Import Categories').disabled).toBe(false);
    expect(writeMock).toHaveBeenCalledTimes(1);
});
test('category editing excludes self/descendants, sends only basic canonical fields and retains an uncertain draft', async () => {
    await act(async () => namedButton('Edit Archive').click());
    const dialog = host.querySelector<HTMLElement>('[role="dialog"]');
    if (!dialog) throw new Error('Missing category dialog');
    const parents = field<HTMLSelectElement>('select', dialog);
    expect([...parents.options].map((option) => option.value)).toEqual(['0', '1']);
    await enter(field('textarea', dialog), 'Edited description');
    await enter(parents, '0');
    writeMock.mockResolvedValueOnce(reply({ id: 77, message: 'Wrong category' }));
    await click('Save', dialog);
    expect(writeMock.mock.calls[0]?.[0]).toMatchObject({
        path: 'taxonomies/content_category/terms/2',
        method: 'PUT',
        data: { name: 'Archive', description: 'Edited description', parent: 0 },
    });
    expect(field<HTMLTextAreaElement>('textarea', dialog).value).toBe('Edited description');
    expect(button('Save', dialog).disabled).toBe(true);
    await click('Reload categories');
    expect(dialog.textContent).toContain('Your text is kept here to copy');
    expect(button('Save', dialog).disabled).toBe(true);
});
test('failed registry reads are not empty results and retry preserves unsubmitted text', async () => {
    act(() => root.unmount());
    root = createRoot(host);
    readMock.mockResolvedValueOnce([categoryFixture({ parent: 1 })]);
    await render();
    await click('Bulk Import Mode');
    await enter(field<HTMLTextAreaElement>('textarea'), 'Keep unsubmitted draft');
    expect(host.textContent).toContain('Could not load categories');
    expect(host.textContent).not.toContain('No categories found');
    expect(button('Import Categories').disabled).toBe(true);
    await click('Reload categories');
    expect(field<HTMLTextAreaElement>('textarea').value).toBe('Keep unsubmitted draft');
    expect(button('Import Categories').disabled).toBe(false);
    expect(writeMock).not.toHaveBeenCalled();
});
test('delete uses current confirmation and leaves surviving child categories visible as orphans', async () => {
    readMock.mockResolvedValueOnce(categories.filter((row) => Number(row.id) !== 2));
    writeMock.mockResolvedValueOnce(reply({ id: 2, message: 'Term deleted successfully.' }));
    await act(async () => namedButton('Delete Archive').click());
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    expect(writeMock.mock.calls[0]?.[0]).toMatchObject({
        method: 'DELETE',
        path: 'taxonomies/content_category/terms/2',
    });
    expect(writeMock.mock.calls[0]?.[0]).not.toHaveProperty('data');
    expect(host.textContent).toContain('Notes');
    expect(host.textContent).not.toContain('Archive');
});
test('a changed sign-in during confirmation cannot submit a delete', async () => {
    const confirmation = deferred<boolean>();
    mockConfirm.mockReturnValueOnce(confirmation.promise);
    await act(async () => namedButton('Delete Archive').click());
    if (!window.freeLibrarySettings) throw new Error('Missing settings');
    window.freeLibrarySettings.rest_nonce = 'different-session';
    await render();
    await act(async () => confirmation.resolve(true));
    expect(writeMock).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Your sign-in changed');
});
test('a rejected confirmation fails closed', async () => {
    mockConfirm.mockRejectedValueOnce(new Error('No decision'));
    await act(async () => namedButton('Delete Archive').click());
    expect(writeMock).not.toHaveBeenCalled();
});
test('unmount aborts a pending command and refuses its late UI continuation', async () => {
    const pending = deferred<Awaited<ReturnType<typeof libraryRestTransport>>>();
    writeMock.mockReturnValueOnce(pending.promise);
    await enter(field('input[id*="category-name"]'), 'In flight');
    await click('Add');
    const signal = writeMock.mock.calls[0]?.[0].signal;
    act(() => root.unmount());
    root = createRoot(host);
    await act(async () =>
        pending.resolve(reply({ id: 7, message: 'Term added successfully.' }, 201)),
    );
    expect(signal?.aborted).toBe(true);
    expect(mockNotify).not.toHaveBeenCalled();
    expect(readMock).toHaveBeenCalledTimes(1);
});
