import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import BookSearchModal from '../BookSearchModal';
import type { BookPrefill } from '../bookSearchResults';
import {
    authorReply,
    authorRow,
    importReply,
    searchBook,
    searchReply,
} from '../test-fixtures/bookLookupFixtures';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing BookSearchModal fixture value.');
    return value;
}

const mockSettings = { is_logged_in: true, user_id: 17, rest_nonce: 'book-test-session' };
const mockNotify = jest.fn();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        onClose,
        children,
        trapFocus,
    }: {
        isOpen: boolean;
        onClose: () => void;
        children: ReactNode;
        trapFocus: boolean;
    }) =>
        isOpen ? (
            <div data-trap-focus={trapFocus}>
                <button type="button" onClick={onClose}>
                    Close lookup
                </button>
                {children}
            </div>
        ) : null,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = apiFetch as unknown as jest.Mock<
    (options: {
        path: string;
        signal: AbortSignal;
        headers: Record<string, string>;
        method?: string;
        data?: unknown;
        parse?: boolean;
    }) => Promise<unknown>
>;
const selected = jest.fn<(value: BookPrefill) => void>();
const closed = jest.fn<() => void>();
const outerSubmit = jest.fn<() => void>();
let root: Root;
let mount: HTMLDivElement;
let mounted: boolean;
let props: { isOpen: boolean; editorScope: string };
const originalSettings = window.freeLibrarySettings;
const render = async (changes: Partial<typeof props> = {}) => {
    props = { ...props, ...changes };
    await act(async () =>
        root.render(
            <div onSubmit={outerSubmit}>
                <BookSearchModal {...props} onClose={closed} onSelect={selected} />
            </div>,
        ),
    );
};
const button = (text: string) => {
    const found = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent?.trim() === text,
    );
    if (!found) throw new Error(`Missing button: ${text}`);
    return found;
};
const fill = async (value: string) => {
    await act(async () => {
        const input = mount.querySelector('input')!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const search = async () => {
    await act(async () => button('Search').click());
};
const select = async () => {
    await act(async () => button('Select').click());
};
const deferred = () => {
    let resolve!: (value: unknown) => void;
    const promise = new Promise<unknown>((accept) => {
        resolve = accept;
    });
    return { promise, resolve };
};
const namedReply = () => searchReply(1, { author_names: ['Doe, 李'], author: 'Doe, 李' });
beforeEach(async () => {
    fetchMock.mockReset();
    selected.mockClear();
    closed.mockClear();
    outerSubmit.mockClear();
    mockNotify.mockClear();
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'book-test-session',
    });
    window.freeLibrarySettings = { ...originalSettings, ...mockSettings };
    props = { isOpen: true, editorScope: 'draft-23' };
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
    mounted = true;
    await render();
    await fill('Current title');
});
afterEach(() => {
    if (mounted) act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
});

describe('book lookup controls and admission', () => {
    it('keeps idle, failed, malformed and valid-empty results distinct and contains submit events', async () => {
        expect(mount.textContent).not.toContain('No books found');
        expect(mount.querySelector('[data-trap-focus="true"]')).not.toBeNull();
        await fill('   ');
        expect(button('Search').disabled).toBe(true);
        await fill('0');
        fetchMock.mockRejectedValueOnce(
            new Error('private upstream response https://private.invalid'),
        );
        await search();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'temporarily unavailable',
        );
        expect(mount.textContent).not.toContain('private');
        expect(mount.textContent).not.toContain('No books found');
        fetchMock.mockResolvedValueOnce({ books: null });
        await act(async () => button('Try again').click());
        expect(mount.textContent).not.toContain('No books found');
        fetchMock.mockResolvedValueOnce({
            books: [],
            provider: 'google',
            pagination: { total_pages: 0, current_page: 1 },
        });
        await act(async () => button('Try again').click());
        expect(mount.querySelector('[role="alert"]')).toBeNull();
        expect(mount.textContent).toContain('No books found');
        expect(required(fetchMock.mock.calls[0])[0].path).toBe(
            required(fetchMock.mock.calls[2])[0].path,
        );
        expect(
            new URLSearchParams(required(fetchMock.mock.calls[0])[0].path.split('?')[1]).get(
                'query',
            ),
        ).toBe('0');
        expect(outerSubmit).not.toHaveBeenCalled();
    });
    it('names the busy search control and announces the result count', async () => {
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await act(async () =>
            mount
                .querySelector('form')!
                .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })),
        );
        const submit = mount.querySelector<HTMLButtonElement>('button[type="submit"]')!;
        expect(submit.textContent).toContain('Searching');
        expect(mount.querySelector('[aria-busy="true"]')).not.toBeNull();
        await act(async () => pending.resolve(searchReply(1)));
        expect(mount.querySelector('[role="status"]')?.textContent).toContain('1 book found');
    });
    it('pins pagination/retry criteria and provider while retaining the accepted page after failure', async () => {
        fetchMock.mockResolvedValueOnce(searchReply(1, { provider: 'openlibrary' }));
        await search();
        await fill('Edited controls');
        fetchMock.mockRejectedValueOnce(new Error('Unavailable'));
        await act(async () => button('Next »').click());
        expect(mount.textContent).toContain(searchBook.title);
        expect(mount.textContent).not.toContain('No books found');
        const requested = required(fetchMock.mock.calls[1])[0].path;
        expect(Object.fromEntries(new URLSearchParams(requested.split('?')[1]))).toMatchObject({
            api: 'openlibrary',
            query: 'Current title',
            page: '2',
        });
        fetchMock.mockResolvedValueOnce(searchReply(2, { provider: 'openlibrary' }));
        await act(async () => button('Try again').click());
        expect(required(fetchMock.mock.calls[2])[0].path).toBe(requested);
        expect(button('Next »').disabled).toBe(true);
        expect(button('« Prev').type).toBe('button');
    });
    it('takes one synchronous busy lease for repeated form submissions and selection', async () => {
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await act(async () => {
            const form = mount.querySelector('form')!;
            form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
            form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        });
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(required(fetchMock.mock.calls[0])[0].headers).toEqual({
            'X-WP-Nonce': 'book-test-session',
        });
        await act(async () => pending.resolve(searchReply()));
        const details = deferred();
        fetchMock.mockReturnValueOnce(details.promise);
        const action = button('Select');
        await act(async () => {
            action.click();
            action.click();
        });
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(mount.querySelector('[aria-busy="true"]')?.textContent).toContain(
            'Fetching book details',
        );
        expect(selected).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        await act(async () => details.resolve(importReply()));
        expect(selected).toHaveBeenCalledTimes(1);
        expect(closed).toHaveBeenCalledTimes(1);
        expect(required(selected.mock.calls[0])[0]).toMatchObject({
            metadata: { page_count: 0, publication_date: '1984-05' },
            authors: null,
        });
        expect(mockNotify).not.toHaveBeenCalled();
    });
});

describe('book selection and required contributor reads', () => {
    it('awaits complete author resolution and retries without another cover-producing POST', async () => {
        fetchMock.mockResolvedValueOnce(namedReply());
        await search();
        fetchMock.mockResolvedValueOnce(importReply());
        fetchMock.mockRejectedValueOnce({ message: 'private SQL failure' });
        await select();
        expect(selected).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(mount.querySelector('[role="alert"]')?.textContent).toContain(
            'could not be matched safely',
        );
        expect(mount.textContent).not.toContain('private SQL');
        expect(required(fetchMock.mock.calls[2])[0]).toMatchObject({
            parse: false,
            headers: { 'X-WP-Nonce': 'book-test-session' },
        });
        expect(
            new URLSearchParams(required(fetchMock.mock.calls[2])[0].path.split('?')[1]).get(
                'search',
            ),
        ).toBe('Doe, 李');
        fetchMock.mockResolvedValueOnce(authorReply([authorRow()]));
        await act(async () => button('Try again').click());
        expect(fetchMock.mock.calls.filter(([options]) => options.method === 'POST')).toHaveLength(
            1,
        );
        expect(selected).toHaveBeenCalledTimes(1);
        expect(required(selected.mock.calls[0])[0]).toMatchObject({
            metadata: { thumbnail_id: 44 },
            authors: [{ id: 11, name: 'Doe, 李', role: 'Author' }],
        });
        expect(closed).toHaveBeenCalledTimes(1);
    });
    it('does not choose the first ambiguous name or treat an incomplete page as a new author', async () => {
        fetchMock.mockResolvedValueOnce(namedReply());
        await search();
        fetchMock.mockResolvedValueOnce(importReply());
        fetchMock.mockResolvedValueOnce(authorReply([authorRow(), authorRow('DOE, 李', 12)]));
        await select();
        expect(selected).not.toHaveBeenCalled();
        fetchMock.mockResolvedValueOnce(authorReply([authorRow()], '101', '2'));
        await act(async () => button('Try again').click());
        expect(selected).not.toHaveBeenCalled();
        fetchMock.mockResolvedValueOnce(authorReply([]));
        await act(async () => button('Try again').click());
        expect(required(selected.mock.calls[0])[0].authors).toEqual([
            { name: 'Doe, 李', type: 'custom', role: 'Author' },
        ]);
        expect(fetchMock.mock.calls.filter(([options]) => options.method === 'POST')).toHaveLength(
            1,
        );
    });
    it('keeps the validated search card on enrichment failure instead of accepting another edition', async () => {
        fetchMock.mockResolvedValueOnce(namedReply());
        await search();
        fetchMock.mockResolvedValueOnce(
            importReply({ isbn: '9780306406157', title: 'Wrong edition' }),
        );
        fetchMock.mockRejectedValueOnce(new Error('Author service unavailable'));
        await select();
        fetchMock.mockResolvedValueOnce(authorReply([authorRow()]));
        await act(async () => button('Try again').click());
        expect(required(selected.mock.calls[0])[0]).toMatchObject({
            metadata: { title: searchBook.title, publication_date: '1984', thumbnail_id: 0 },
            detailsUnavailable: true,
        });
        expect(mockNotify).toHaveBeenCalledTimes(1);
        expect(required(mockNotify.mock.calls[0])[0]).toContain('search result has been kept');
        expect(fetchMock.mock.calls.filter(([options]) => options.method === 'POST')).toHaveLength(
            1,
        );
    });
    it('preserves ordered names, caches repeated-name reads, and bounds automatic matching', async () => {
        const names = ['Doe, 李', '0', 'Doe, 李'];
        fetchMock.mockResolvedValueOnce(
            searchReply(1, { author_names: names, author: names.join(', ') }),
        );
        await search();
        fetchMock.mockResolvedValueOnce(importReply());
        fetchMock.mockResolvedValueOnce(authorReply([authorRow()]));
        fetchMock.mockResolvedValueOnce(authorReply([]));
        await select();
        expect(required(selected.mock.calls[0])[0].authors?.map((author) => author.name)).toEqual(
            names,
        );
        expect(
            fetchMock.mock.calls.filter(([options]) => options.path.startsWith('authors?')),
        ).toHaveLength(2);
        await render({ isOpen: false });
        await render({ isOpen: true });
        fetchMock.mockResolvedValueOnce(
            searchReply(1, { author_names: new Array<string>(101).fill('Many contributors') }),
        );
        await search();
        const count = fetchMock.mock.calls.length;
        await select();
        expect(fetchMock).toHaveBeenCalledTimes(count);
        expect(mount.querySelector('[role="alert"]')).not.toBeNull();
    });
    it('reads distinct contributor names concurrently, at most four at a time', async () => {
        const names = ['One', 'Two', 'Three', 'Four', 'Five'];
        fetchMock.mockResolvedValueOnce(
            searchReply(1, { author_names: names, author: names.join(', ') }),
        );
        await search();
        fetchMock.mockResolvedValueOnce(importReply());
        const pending = names.map(() => deferred());
        let reads = 0;
        fetchMock.mockImplementation((options) => {
            if (!options.path.startsWith('authors?')) throw new Error(options.path);
            const next = pending[reads++];
            if (!next) throw new Error('Unexpected author read');
            return next.promise;
        });
        await act(async () => button('Select').click());
        expect(reads).toBe(4);
        await act(async () => {
            pending[0]?.resolve(authorReply([authorRow('One', 1)]));
            await Promise.resolve();
        });
        expect(reads).toBe(5);
        await act(async () => {
            for (const [index, entry] of pending.entries()) {
                if (index === 0) continue;
                entry.resolve(authorReply([authorRow(names[index] ?? '', index + 1)]));
            }
            await Promise.resolve();
        });
        expect(required(selected.mock.calls[0])[0].authors?.map((author) => author.name)).toEqual(
            names,
        );
    });
});

describe('book lookup ownership', () => {
    it.each(['scope', 'principal', 'nonce', 'closed'] as const)(
        'aborts a pending search after %s changes',
        async (change) => {
            const pending = deferred();
            fetchMock.mockReturnValueOnce(pending.promise);
            await search();
            const signal = required(fetchMock.mock.calls[0])[0].signal;
            if (change === 'scope') await render({ editorScope: 'draft-24' });
            if (change === 'closed') await render({ isOpen: false });
            if (change === 'principal') {
                mockSettings.user_id = 18;
                window.freeLibrarySettings = { ...window.freeLibrarySettings, user_id: 18 };
                await render();
            }
            if (change === 'nonce') {
                mockSettings.rest_nonce = 'renewed-book-session';
                window.freeLibrarySettings = {
                    ...window.freeLibrarySettings,
                    rest_nonce: mockSettings.rest_nonce,
                };
                await render();
            }
            expect(signal.aborted).toBe(true);
            await act(async () => pending.resolve(searchReply()));
            expect(mount.textContent).not.toContain(searchBook.title);
            expect(selected).not.toHaveBeenCalled();
        },
    );
    it('rechecks the live credential before every stage even without a React rerender', async () => {
        fetchMock.mockResolvedValueOnce(namedReply());
        await search();
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await select();
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings,
            rest_nonce: 'different-session',
        };
        await act(async () => pending.resolve(importReply()));
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(selected).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(mount.textContent).not.toContain(searchBook.title);
        await search();
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it.each(['editor', 'credential'] as const)(
        'refuses a completed author body after the %s changes',
        async (change) => {
            fetchMock.mockResolvedValueOnce(namedReply());
            await search();
            const body = deferred();
            fetchMock.mockResolvedValueOnce(importReply());
            fetchMock.mockResolvedValueOnce({ ...authorReply(), json: () => body.promise });
            await select();
            if (change === 'editor') await render({ editorScope: 'different-draft' });
            else
                window.freeLibrarySettings = {
                    ...window.freeLibrarySettings,
                    rest_nonce: 'renewed-session',
                };
            await act(async () => body.resolve([authorRow()]));
            expect(selected).not.toHaveBeenCalled();
            expect(closed).not.toHaveBeenCalled();
            expect(mockNotify).not.toHaveBeenCalled();
        },
    );
    it('ignores old author JSON after closing/reopening without clearing a newer busy selection', async () => {
        fetchMock.mockResolvedValueOnce(namedReply());
        await search();
        const oldBody = deferred();
        fetchMock.mockResolvedValueOnce(importReply());
        fetchMock.mockResolvedValueOnce({ ...authorReply(), json: () => oldBody.promise });
        await select();
        const oldSignal = required(fetchMock.mock.calls[2])[0].signal;
        await act(async () => button('Close lookup').click());
        expect(oldSignal.aborted).toBe(true);
        await render({ isOpen: false });
        await render({ isOpen: true });
        expect(mount.textContent).not.toContain(searchBook.title);
        fetchMock.mockResolvedValueOnce(searchReply(1, { title: 'Fresh edition' }));
        await search();
        const freshDetails = deferred();
        fetchMock.mockReturnValueOnce(freshDetails.promise);
        await select();
        await act(async () => oldBody.resolve([authorRow()]));
        expect(selected).not.toHaveBeenCalled();
        expect(button('Select').disabled).toBe(true);
        await act(async () => freshDetails.resolve(importReply({ title: 'Fresh edition' })));
        expect(selected).toHaveBeenCalledTimes(1);
        expect(required(selected.mock.calls[0])[0].metadata.title).toBe('Fresh edition');
    });
    it('aborts and ignores late detail work on unmount', async () => {
        fetchMock.mockResolvedValueOnce(searchReply());
        await search();
        const pending = deferred();
        fetchMock.mockReturnValueOnce(pending.promise);
        await select();
        const signal = required(fetchMock.mock.calls[1])[0].signal;
        act(() => root.unmount());
        mounted = false;
        expect(signal.aborted).toBe(true);
        await act(async () => pending.resolve(importReply()));
        expect(selected).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
    });
});
