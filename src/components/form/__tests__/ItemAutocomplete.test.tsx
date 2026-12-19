import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import ItemAutocomplete from '../ItemAutocomplete';
import { readItemLookupResults, type ItemLookupSelection } from '../itemLookupRecords';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import { commentSettingsFixture } from '../../comments/commentTestFixture';

const mockSettings = commentSettingsFixture({
    rest_url: '/synthetic-rest/',
    rest_nonce: 'lookup-owner',
});
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const originalSettings = window.freeLibrarySettings;
const transport = jest.mocked(libraryRestTransport);
const selected = jest.fn<(item: ItemLookupSelection) => void>();
const submitted = jest.fn();
const row = (id: number | string = '12', label = 'Native title') => ({ id, label, value: label });
const response = (data: unknown, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
const deferred = () => {
    let resolve!: (value: Awaited<ReturnType<typeof libraryRestTransport>>) => void;
    let reject!: (reason: Error) => void;
    const promise = new Promise<Awaited<ReturnType<typeof libraryRestTransport>>>((yes, no) => {
        resolve = yes;
        reject = no;
    });
    return { promise, resolve, reject };
};
let root: Root;
let mount: HTMLDivElement;
let mounted: boolean;
const render = (
    targetKey: string | number = 'row-one',
    excludeIds: readonly number[] = [],
    onSelect = selected,
) =>
    act(async () => {
        root.render(
            <form onSubmit={submitted}>
                <ItemAutocomplete
                    targetKey={targetKey}
                    excludeIds={excludeIds}
                    onSelect={onSelect}
                    ariaLabel="Source item"
                />
            </form>,
        );
    });
const input = () => mount.querySelector('input')!;
const fill = (value: string) =>
    act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input(),
            value,
        );
        input().dispatchEvent(new Event('input', { bubbles: true }));
    });
const advance = () =>
    act(async () => {
        jest.advanceTimersByTime(300);
    });
const options = () => Array.from(mount.querySelectorAll<HTMLButtonElement>('[role="option"]'));
const key = (value: string, isComposing = false) =>
    act(async () => {
        input().dispatchEvent(
            new KeyboardEvent('keydown', {
                key: value,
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
        commentSettingsFixture({ rest_url: '/synthetic-rest/', rest_nonce: 'lookup-owner' }),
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

describe('native item lookup records', () => {
    it('copies only native ID and label without alias or object retention', () => {
        const wire = row('12', 'A title with \"quotes\" & 李');
        const result = readItemLookupResults([wire]);
        wire.label = 'Changed later';
        expect(result).toEqual([{ id: 12, title: 'A title with \"quotes\" & 李' }]);
        expect(readItemLookupResults([])).toEqual([]);
    });
    it.each([
        null,
        false,
        {},
        { items: [row()] },
        [null],
        [{ id: 2, title: 'Alias only' }],
        [{ id: 0, label: 'Zero' }],
        [row('01')],
        [row('1e2')],
        [row(Number.MAX_SAFE_INTEGER + 1)],
        [row(1, '')],
        [row(1, '   ')],
        [row(), row()],
        [...Array.from({ length: 11 }, (_, id) => row(id + 1))],
        [row(), { id: 13 }],
    ])('refuses malformed or partial payload %#', (value) => {
        expect(() => readItemLookupResults(value)).toThrow('Invalid item lookup response.');
    });
});

describe('owned item read and selection', () => {
    it('debounces a three-character title search with stable canonical exclusions and captured credentials', async () => {
        await render('row-one', [8, 7, 8]);
        await fill('Ti');
        await advance();
        expect(transport).not.toHaveBeenCalled();
        await fill('Title & 李');
        expect(mount.textContent).toContain('Searching library items…');
        await advance();
        expect(transport.mock.calls[0]?.[0]).toMatchObject({
            restUrl: '/synthetic-rest/',
            path: 'searches/items?term=Title%20%26%20%E6%9D%8E&exclude[]=7&exclude[]=8',
            method: 'GET',
            headers: { 'X-WP-Nonce': 'lookup-owner' },
        });
        await render('row-one', [7, 8]);
        await advance();
        expect(transport).toHaveBeenCalledTimes(1);
        const option = options()[0]!;
        await act(async () => {
            option.click();
            option.click();
        });
        expect(selected).toHaveBeenCalledTimes(1);
        expect(selected).toHaveBeenCalledWith({ id: 12, title: 'Native title' });
        expect(input().value).toBe('');
        expect(submitted).not.toHaveBeenCalled();
    });
    it('cancels old results before the replacement debounce and ignores late success and failure', async () => {
        await render();
        await fill('First');
        await advance();
        const oldOption = options()[0]!;
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await fill('Second');
        expect(options()).toHaveLength(0);
        await act(async () => oldOption.click());
        expect(selected).not.toHaveBeenCalled();
        await advance();
        const oldSignal = transport.mock.calls[1]?.[0].signal;
        await fill('Third');
        expect(oldSignal?.aborted).toBe(true);
        await act(async () => pending.resolve(response([row(99, 'Stale result')])));
        expect(mount.textContent).not.toContain('Stale result');
        await advance();
        expect(options()).toHaveLength(1);
        const failed = deferred();
        transport.mockReturnValueOnce(failed.promise);
        await fill('Fourth');
        await advance();
        await fill('Fifth');
        await act(async () => failed.reject(new Error('Stale private failure')));
        expect(mount.querySelector('[role="alert"]')).toBeNull();
        await advance();
        expect(options()).toHaveLength(1);
    });
    it('retires query and exclusion changes, clears short queries and never selects excluded output', async () => {
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await render('row-one', [7]);
        await fill('Title');
        await advance();
        const signal = transport.mock.calls[0]?.[0].signal;
        await render('row-one', [12, 7]);
        expect(signal?.aborted).toBe(true);
        await act(async () => pending.resolve(response([row()])));
        expect(options()).toHaveLength(0);
        await advance();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'Items could not be loaded.',
        );
        await fill('T');
        expect(mount.textContent).not.toContain('No items found.');
        expect(mount.textContent).not.toContain('Searching library items…');
        expect(options()).toHaveLength(0);
    });
    it('retires a changed logical destination and uses only its latest callback', async () => {
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await render('row-one');
        await fill('Title');
        await advance();
        await render('row-two');
        expect(input().value).toBe('');
        await act(async () => pending.resolve(response([row(99, 'Wrong row')])));
        expect(options()).toHaveLength(0);
        await fill('Second');
        await advance();
        const newer = jest.fn<(item: ItemLookupSelection) => void>();
        await render('row-two', [], newer);
        await act(async () => options()[0]?.click());
        expect(selected).not.toHaveBeenCalled();
        expect(newer).toHaveBeenCalledWith({ id: 12, title: 'Native title' });
    });
    it.each(['request', 'malformed', 'partial', 'wrong-http', 'excluded'])(
        'reports %s as unavailable and recovers only through a fresh explicit retry',
        async (fault) => {
            if (fault === 'request')
                transport.mockRejectedValueOnce(new Error('Private backend detail'));
            else
                transport.mockResolvedValueOnce(
                    response(
                        fault === 'malformed'
                            ? {}
                            : fault === 'partial'
                              ? [row(), { id: 19 }]
                              : [row()],
                        fault === 'wrong-http' ? 206 : 200,
                    ),
                );
            await render('row-one', fault === 'excluded' ? [12] : []);
            await fill('Title');
            await advance();
            expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
                'Items could not be loaded. Please try again.',
            );
            expect(mount.textContent).not.toContain('Private backend');
            expect(mount.textContent).not.toContain('No items found.');
            expect(options()).toHaveLength(0);
            transport.mockResolvedValueOnce(response([]));
            await act(async () => mount.querySelector('button')?.click());
            await advance();
            expect(mount.querySelector('[role="status"]')?.textContent).toBe('No items found.');
        },
    );
    it.each(['user_id', 'rest_nonce', 'rest_url', 'is_logged_in'] as const)(
        'retires %s drift before selection and keeps that refusal after restoration',
        async (field) => {
            await render();
            await fill('Title');
            await advance();
            const before = window.freeLibrarySettings!;
            window.freeLibrarySettings = {
                ...before,
                [field]: field === 'user_id' ? 99 : field === 'is_logged_in' ? false : 'changed',
            };
            await act(async () => options()[0]?.click());
            expect(selected).not.toHaveBeenCalled();
            expect(input().disabled).toBe(true);
            expect(mount.textContent).toContain('Your session changed.');
            window.freeLibrarySettings = before;
            await render();
            expect(input().disabled).toBe(true);
            expect(transport).toHaveBeenCalledTimes(1);
        },
    );
    it('rejects a native nonce refusal without refreshing or retrying credentials', async () => {
        transport.mockResolvedValueOnce(
            response(
                {
                    code: 'rest_cookie_invalid_nonce',
                    message: 'Private failure',
                    data: { status: 403 },
                },
                403,
            ),
        );
        await render();
        await fill('Title');
        await advance();
        expect(input().disabled).toBe(true);
        expect(mount.textContent).toContain('Your session changed.');
        expect(transport).toHaveBeenCalledTimes(1);
        expect(mount.textContent).not.toContain('Private failure');
        expect(mount.querySelector('button')).toBeNull();
    });
    it('checks the initial principal before the timer, before completion, and after unmount', async () => {
        await render();
        await fill('Title');
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, rest_nonce: 'changed' };
        await advance();
        expect(transport).not.toHaveBeenCalled();
        expect(input().disabled).toBe(true);
        await act(async () => root.unmount());
        mounted = false;
    });
    it('ignores completion after principal drift or unmount', async () => {
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await render();
        await fill('Title');
        await advance();
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, user_id: 99 };
        await act(async () => pending.resolve(response([row()])));
        expect(input().disabled).toBe(true);
        expect(options()).toHaveLength(0);
        await act(async () => root.unmount());
        mounted = false;
        expect(transport.mock.calls[0]?.[0].signal?.aborted).toBe(true);
    });
    it('supports arrows, Escape, IME and Enter without submitting the containing form', async () => {
        transport.mockResolvedValue(response([row(), row(13, '<b>Plain title</b>')]));
        await render();
        await fill('Title');
        await advance();
        expect(input().getAttribute('aria-expanded')).toBe('true');
        await key('ArrowDown');
        expect(options()[0]?.getAttribute('aria-selected')).toBe('true');
        expect(input().getAttribute('aria-activedescendant')).toBe(options()[0]?.id);
        await key('Escape');
        expect(options()).toHaveLength(0);
        await key('ArrowUp');
        expect(options()[1]?.getAttribute('aria-selected')).toBe('true');
        await key('Enter', true);
        expect(selected).not.toHaveBeenCalled();
        await key('Enter');
        expect(selected).toHaveBeenCalledWith({ id: 13, title: '<b>Plain title</b>' });
        expect(mount.querySelector('b')).toBeNull();
        expect(submitted).not.toHaveBeenCalled();
    });
    it('does not reopen for a late response after an outside click', async () => {
        const pending = deferred();
        transport.mockReturnValueOnce(pending.promise);
        await render();
        await fill('Title');
        await advance();
        await act(async () =>
            document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true })),
        );
        await act(async () => pending.resolve(response([row()])));
        expect(options()).toHaveLength(0);
        await act(async () => input().focus());
        expect(options()).toHaveLength(1);
    });
});
