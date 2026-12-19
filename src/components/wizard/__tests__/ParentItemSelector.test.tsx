import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import ParentItemSelector from '../ParentItemSelector';
import {
    readParentItem,
    readParentItemChoices,
    readParentItemId,
    type ParentItemChoice,
} from '../parentItemRecords';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import { commentSettingsFixture } from '../../comments/commentTestFixture';

const mockSettings = commentSettingsFixture({
    rest_url: '/parent-api/',
    rest_nonce: 'parent-owner',
});
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const transport = jest.mocked(libraryRestTransport);
const originalSettings = window.freeLibrarySettings;
const selected = jest.fn<(row: ParentItemChoice | null) => void>();
const submitted = jest.fn();
const row = (id = 12, title = 'Native parent', publisher = 'Native publisher') => ({
    id,
    title,
    publisher,
});
const response = (data: unknown, status = 200) => ({
    ok: status === 200,
    status,
    data,
    headers: { get: () => null },
});
const deferred = () => {
    let resolve!: (value: Awaited<ReturnType<typeof libraryRestTransport>>) => void;
    let reject!: (error: Error) => void;
    const promise = new Promise<Awaited<ReturnType<typeof libraryRestTransport>>>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
let mount: HTMLDivElement;
let root: Root;
let mounted: boolean;
const render = (parentId: string | number = '', typeKey = '7', onChange = selected) =>
    act(async () => {
        root.render(
            <form onSubmit={submitted}>
                <ParentItemSelector
                    typeKey={typeKey}
                    parentId={parentId}
                    label="Parent Item"
                    onChange={onChange}
                />
            </form>,
        );
    });
const input = () => mount.querySelector<HTMLInputElement>('[role="combobox"]')!;
const fill = (text: string) =>
    act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input(),
            text,
        );
        input().dispatchEvent(new Event('input', { bubbles: true }));
    });
const advance = () =>
    act(async () => {
        jest.advanceTimersByTime(300);
    });
const options = () => Array.from(mount.querySelectorAll<HTMLButtonElement>('[role="option"]'));
const button = (label: string) => {
    const found = Array.from(mount.querySelectorAll('button')).find(
        (node) => node.textContent === label || node.getAttribute('aria-label') === label,
    );
    if (!found) throw new Error(`Missing button ${label}`);
    return found;
};
const key = (name: string, isComposing = false) =>
    act(async () => {
        input().dispatchEvent(
            new KeyboardEvent('keydown', {
                key: name,
                bubbles: true,
                cancelable: true,
                isComposing,
            }),
        );
    });
beforeEach(() => {
    jest.useFakeTimers();
    jest.clearAllMocks();
    Object.assign(
        mockSettings,
        commentSettingsFixture({ rest_url: '/parent-api/', rest_nonce: 'parent-owner' }),
    );
    window.freeLibrarySettings = { ...mockSettings };
    transport.mockResolvedValue(response([row()]));
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    mounted = true;
});
afterEach(() => {
    if (mounted) act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
    jest.clearAllTimers();
    jest.useRealTimers();
});

describe('native parent metadata admission', () => {
    it('copies consumed cells without response aliases or nested data', () => {
        const wire = { ...row(12, '<b>李</b>', ''), children: [{ private: true }] };
        const copy = readParentItemChoices([wire]);
        wire.title = 'Later';
        expect(copy).toEqual([{ id: 12, title: '<b>李</b>', publisher: '' }]);
        expect(readParentItem(row(), 12)).toEqual(row());
        expect(readParentItemChoices([])).toEqual([]);
    });
    it.each([
        null,
        {},
        { items: [row()] },
        [null],
        [{ id: '12', title: 'Text', publisher: '' }],
        [row(0)],
        [row(Number.MAX_SAFE_INTEGER + 1)],
        [{ ...row(), title: {} }],
        [{ ...row(), publisher: null }],
        [{ id: 12, label: 'Alias', publisher: '' }],
        [row(), row()],
        [...Array.from({ length: 11 }, (_, i) => row(i + 1))],
        [row(), { id: 13 }],
    ])('rejects incomplete/unsafe native pages %#', (value) => {
        expect(() => readParentItemChoices(value)).toThrow('Invalid parent item response.');
    });
    it('checks the exact requested parent identity', () => {
        expect(() => readParentItem(row(), 13)).toThrow();
        expect(['', 0, '0', 12, '12'].map(readParentItemId)).toEqual([0, 0, 0, 12, 12]);
        expect(
            ['01', '1e2', ' 12', '-1', '1.2', 'invalid', Number.MAX_SAFE_INTEGER + 1].map(
                readParentItemId,
            ),
        ).toEqual([null, null, null, null, null, null, null]);
    });
});

describe('current parent reads and choices', () => {
    it('keeps the two-character broad catalogue query and captured credentials', async () => {
        await render();
        await fill('A');
        await advance();
        expect(transport).not.toHaveBeenCalled();
        await fill('李&');
        await advance();
        expect(transport.mock.calls[0]?.[0]).toMatchObject({
            restUrl: '/parent-api/',
            path: 'items?search=%E6%9D%8E%26&per_page=10&hierarchy=omit',
            method: 'GET',
            headers: { 'X-WP-Nonce': 'parent-owner' },
        });
        await key('Enter');
        expect(selected).not.toHaveBeenCalled();
        expect(submitted).not.toHaveBeenCalled();
        await key('ArrowDown');
        await key('Enter', true);
        expect(selected).not.toHaveBeenCalled();
        await key('Enter');
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith(row());
        expect(input().value).toBe('');
        expect(submitted).not.toHaveBeenCalled();
    });
    it('delivers plain titles once and uses the latest callback', async () => {
        transport.mockResolvedValue(response([row(12, '<b>李</b>')]));
        await render();
        await fill('Native');
        await advance();
        expect(options()[0]?.textContent).toBe('<b>李</b>');
        expect(mount.querySelector('b')).toBeNull();
        const latest = jest.fn<(item: ParentItemChoice | null) => void>();
        await render('', '7', latest);
        const option = options()[0]!;
        await act(async () => {
            option.click();
            option.click();
        });
        expect(selected).not.toHaveBeenCalled();
        expect(latest).toHaveBeenCalledTimes(1);
    });
    it('hides stale rows immediately and aborts or ignores late success/failure', async () => {
        await render();
        await fill('First');
        await advance();
        const old = options()[0]!;
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await fill('Second');
        expect(options()).toHaveLength(0);
        await act(async () => old.click());
        expect(selected).not.toHaveBeenCalled();
        await advance();
        const signal = transport.mock.calls[1]?.[0].signal;
        await fill('Third');
        expect(signal?.aborted).toBe(true);
        await act(async () => pending.resolve(response([row(99, 'Late parent')])));
        expect(mount.textContent).not.toContain('Late parent');
        await advance();
        expect(options()).toHaveLength(1);
        const rejected = deferred();
        transport.mockReturnValueOnce(rejected.promise);
        await fill('Fourth');
        await advance();
        await fill('Fifth');
        await advance();
        await act(async () => rejected.reject(new Error('Late')));
        expect(options()).toHaveLength(1);
    });
    it('resets query and retires choices when type or controlled parent changes', async () => {
        await render();
        await fill('First');
        await advance();
        const old = options()[0]!;
        await render('', '8');
        expect(input().value).toBe('');
        expect(options()).toHaveLength(0);
        await act(async () => old.click());
        expect(selected).not.toHaveBeenCalled();
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await fill('Second');
        await advance();
        transport.mockResolvedValueOnce(response(row(22, 'Controlled parent')));
        await render(22, '8');
        await act(async () => pending.resolve(response([row(99, 'Old candidate')])));
        expect(mount.textContent).toContain('Controlled parent');
        expect(mount.textContent).not.toContain('Old candidate');
    });
    it('distinguishes failed/malformed reads from clean empty and retries explicitly', async () => {
        transport.mockResolvedValueOnce(response({ code: 'catalogue_unavailable' }, 503));
        await render();
        await fill('Native');
        await advance();
        expect(mount.textContent).toContain('Parent items could not be loaded.');
        expect(mount.textContent).not.toContain('No parent items found.');
        transport.mockResolvedValueOnce(response([row(), { id: 13 }]));
        await act(async () => button('Retry parent lookup').click());
        await advance();
        expect(options()).toHaveLength(0);
        expect(mount.textContent).toContain('Parent items could not be loaded.');
        transport.mockResolvedValueOnce(response([]));
        await act(async () => button('Retry parent lookup').click());
        await advance();
        expect(mount.textContent).toContain('No parent items found.');
    });
    it('keeps existing parent identity on failure and checks replacements, removal and retry', async () => {
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await render('12');
        expect(transport.mock.calls[0]?.[0].path).toBe('items/12?hierarchy=omit');
        expect(mount.textContent).toContain('Loading parent item…');
        transport.mockResolvedValueOnce(response(row(13, 'Current parent')));
        await render(13);
        await act(async () => pending.resolve(response(row(12, 'Retired parent'))));
        expect(mount.textContent).toContain('Current parent');
        expect(mount.textContent).not.toContain('Retired parent');
        transport.mockResolvedValueOnce(response(row(99)));
        await render(14);
        expect(mount.textContent).toContain('The selected parent could not be loaded.');
        expect(selected).not.toHaveBeenCalled();
        transport.mockResolvedValueOnce(response(row(14, 'Recovered parent')));
        await act(async () => button('Retry parent lookup').click());
        expect(mount.textContent).toContain('Recovered parent');
        await act(async () => button('Remove parent item').click());
        expect(selected).toHaveBeenCalledWith(null);
    });
    it('contains an invalid controlled parent without requesting a guessed ID', async () => {
        await render('1e2');
        expect(transport).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('The selected parent could not be loaded.');
        await act(async () => button('Remove parent item').click());
        expect(selected).toHaveBeenCalledWith(null);
    });
    it.each(['principal', 'nonce', 'endpoint'])(
        'retires the original %s before a selection and stays retired',
        async (change) => {
            await render();
            await fill('Native');
            await advance();
            const old = options()[0]!;
            window.freeLibrarySettings = {
                ...mockSettings,
                ...(change === 'principal'
                    ? { user_id: 99 }
                    : change === 'nonce'
                      ? { rest_nonce: 'replaced' }
                      : { rest_url: '/different/' }),
            };
            await act(async () => old.click());
            expect(selected).not.toHaveBeenCalled();
            expect(mount.textContent).toContain('Your session changed.');
            window.freeLibrarySettings = { ...mockSettings };
            await render();
            expect(input().disabled).toBe(true);
            expect(options()).toHaveLength(0);
        },
    );
    it('retires a native nonce refusal without refresh or replay', async () => {
        transport.mockResolvedValueOnce(
            response({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 403),
        );
        await render();
        await fill('Native');
        await advance();
        expect(input().disabled).toBe(true);
        expect(mount.textContent).toContain('Your session changed.');
        expect(transport).toHaveBeenCalledTimes(1);
    });
    it('keeps ordinary parent permission failure distinct from session refusal', async () => {
        transport.mockResolvedValueOnce(
            response({ code: 'rest_forbidden', data: { status: 403 } }, 403),
        );
        await render(12);
        expect(mount.textContent).toContain('The selected parent could not be loaded.');
        expect(button('Remove parent item').disabled).toBe(false);
    });
    it('dismisses with Escape/outside and aborts an unmounted read', async () => {
        await render();
        await fill('Native');
        await advance();
        await key('ArrowDown');
        expect(input().getAttribute('aria-activedescendant')).toBeTruthy();
        await key('Escape');
        expect(options()).toHaveLength(0);
        expect(input().value).toBe('Native');
        await act(async () => input().focus());
        expect(options()).toHaveLength(1);
        await act(async () =>
            document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })),
        );
        expect(options()).toHaveLength(0);
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await fill('Another');
        await advance();
        const signal = transport.mock.calls.at(-1)?.[0].signal;
        await act(async () => root.unmount());
        mounted = false;
        expect(signal?.aborted).toBe(true);
        await act(async () => pending.resolve(response([row(99)])));
        expect(selected).not.toHaveBeenCalled();
    });
});
