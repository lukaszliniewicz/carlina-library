import { act } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import ShareModal from '../ShareModal';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ isOpen, children }: any) => (isOpen ? <div>{children}</div> : null),
}));
jest.mock('../../sharing/ShareLinks', () => ({
    ShareLinks: ({ type, id }: { type: string; id: number }) => (
        <div data-testid="share-links">{`${type}/${id}`}</div>
    ),
}));
let mockShared = false;
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        shared: mockShared,
        library_page_url: 'https://library.example/books/',
        is_logged_in: true,
        user_id: 1,
        rest_nonce: 'synthetic-nonce',
        rest_url: 'https://library.example/wp-json/',
    }),
}));
jest.mock('../../form/UserAutocomplete', () => ({
    __esModule: true,
    default: () => <div>Invite picker</div>,
}));
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;
let root: Root;
const fetchMock = apiFetch as jest.MockedFunction<typeof apiFetch>;
const clipboard = jest.fn<(value: string) => Promise<void>>();
const base = {
    isOpen: true,
    onClose: () => {},
    entityId: 12,
    entityType: 'item' as const,
    entityTitle: 'A book',
    entitySlug: 'a-book',
    visibility: 'public',
};
const render = async (props = {}) => {
    await act(async () => {
        root.render(<ShareModal {...base} {...props} />);
    });
};
const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find(
        (element) => element.textContent === label,
    )!;
beforeEach(() => {
    mockShared = false;
    document.body.innerHTML = '<div id="test-root"></div>';
    root = createRoot(document.getElementById('test-root')!);
    fetchMock.mockReset();
    clipboard.mockReset();
    clipboard.mockResolvedValue(undefined);
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: clipboard },
    });
});
afterEach(() => act(() => root.unmount()));
describe('share links and access separation', () => {
    test('anonymous public sharing uses a canonical token-free URL without privileged requests', async () => {
        await render({ existingToken: 'old-token' });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenCalledWith('https://library.example/books/item/a-book');
        expect(fetchMock).not.toHaveBeenCalled();
        expect(document.body.textContent).not.toContain('Manage access');
        expect(
            document.querySelector('a[href*="intent/tweet"]')?.getAttribute('href'),
        ).not.toContain('old-token');
    });
    test('a slug stored percent-encoded is shared as its permalink, not encoded again', async () => {
        await render({ entitySlug: '%e8%87%aa%e7%94%b1' });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenCalledWith(
            'https://library.example/books/item/%e8%87%aa%e7%94%b1',
        );
        await render({ entityType: 'collection', entitySlug: '%e6%9c%ac' });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/collection/%e6%9c%ac',
        );
    });
    test('a manager copies the plain address and makes links for others below it', async () => {
        fetchMock.mockResolvedValue({
            visibility: 'private',
            sharing_token: 'secret',
            shared_users: [],
        } as never);
        await render({
            visibility: 'private',
            canManageAccess: true,
            existingToken: 'received-token',
            readerTarget: { path: 'reader/43?reader_page=9', label: 'Page 9' },
        });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/reader/43?reader_page=9',
        );
        expect(document.querySelector('[data-testid="share-links"]')?.textContent).toBe('item/12');
        expect(document.body.textContent).toContain('make a link below');
        expect(document.body.innerHTML).not.toMatch(/secret|received-token/);
    });
    test('recipient can forward an existing token without requesting management authority', async () => {
        await render({ visibility: 'private', existingToken: 'received-token' });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenCalledWith(
            expect.stringContaining('#share_token=received-token'),
        );
        expect(fetchMock).not.toHaveBeenCalled();
    });
    test('on the page of a link every address keeps it, also of what members can see', async () => {
        mockShared = true;
        await render({ visibility: 'public', existingToken: 'received-token' });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenCalledWith(
            'https://library.example/books/item/a-book#share_token=received-token',
        );
    });
    test('restricted user without a token copies only the existing-access URL', async () => {
        await render({ visibility: 'private' });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenCalledWith('https://library.example/books/item/a-book');
        expect(document.body.textContent).toContain('does not change');
        expect(document.body.textContent).not.toContain('make a link below');
        expect(document.querySelector('[data-testid="share-links"]')).toBeNull();
        expect(fetchMock).not.toHaveBeenCalled();
    });
    test('failed owner lookup exposes an error and offers only the plain address', async () => {
        fetchMock.mockRejectedValue(new Error('unavailable'));
        await render({ visibility: 'private', canManageAccess: true });
        expect(document.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith('https://library.example/books/item/a-book');
    });
    test('clipboard failure gives manual-copy guidance', async () => {
        clipboard.mockRejectedValue(new Error('blocked'));
        await render();
        await act(async () => button('Copy link').click());
        expect(document.querySelector('[role="status"]')?.textContent).toContain('manually');
    });
    test('each invited user remove action names that user', async () => {
        fetchMock.mockResolvedValueOnce({
            id: 12,
            visibility: 'private',
            sharing_token: 'item-secret',
            shared_users: [
                { id: 5, name: 'Ada Lovelace' },
                { id: 6, name: 'Grace Hopper' },
            ],
            content_revision: 7,
        } as never);
        await render({ visibility: 'private', canManageAccess: true });
        for (let round = 0; round < 4; round++)
            await act(async () => {
                await Promise.resolve();
            });
        const removals = Array.from(document.querySelectorAll<HTMLButtonElement>('button')).filter(
            (entry) => entry.textContent === 'Remove access',
        );
        expect(removals.map((entry) => entry.getAttribute('aria-label'))).toEqual([
            'Remove access for Ada Lovelace',
            'Remove access for Grace Hopper',
        ]);
    });
    test('an item visibility change sends the sparse revisioned PATCH command', async () => {
        const changed = jest.fn();
        fetchMock
            .mockResolvedValueOnce({
                id: 12,
                visibility: 'private',
                sharing_token: 'item-secret',
                shared_users: [],
                content_revision: 7,
            } as never)
            .mockResolvedValueOnce({
                id: 12,
                content_revision: 8,
                changed: true,
                command: 'item_patch',
                changes: { visibility: 'public' },
            } as never)
            .mockResolvedValueOnce({
                id: 12,
                visibility: 'public',
                sharing_token: null,
                shared_users: [],
                content_revision: 8,
            } as never);
        await render({
            visibility: 'private',
            canManageAccess: true,
            canChangeVisibility: true,
            onVisibilityChange: changed,
        });
        await act(async () => {
            await Promise.resolve();
        });
        await act(async () => button('Make public').click());
        expect(fetchMock).toHaveBeenCalledWith({
            path: 'items/12',
            method: 'PATCH',
            data: { visibility: 'public', expected_revision: 7 },
        });
        expect(changed).toHaveBeenCalledWith('public');
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ path: 'items/12/share', signal: expect.any(AbortSignal) }),
        );
    });
});

describe('a message that has not left yet', () => {
    const details = (notice: string | null) => ({
        visibility: 'private',
        sharing_token: null,
        content_revision: 3,
        can_issue_secret_link: false,
        shared_users: [{ id: 7, name: 'Anna', notice }],
    });
    beforeEach(() => void jest.useFakeTimers());
    afterEach(() => void jest.useRealTimers());
    const wait = () => act(async () => jest.advanceTimersByTime(20_000));

    test('is asked for again until it has left or failed', async () => {
        fetchMock.mockResolvedValue(details('waiting'));
        await render({ canManageAccess: true, visibility: 'private' });
        expect(document.body.textContent).toContain('is not sent yet');
        expect(fetchMock).toHaveBeenCalledTimes(1);
        fetchMock.mockRejectedValueOnce(new Error('down'));
        await wait();
        expect(document.body.textContent).toContain('is not sent yet');
        fetchMock.mockResolvedValue(details('failed'));
        await wait();
        expect(document.body.textContent).toContain('could not be sent');
        await wait();
        expect(fetchMock).toHaveBeenCalledTimes(3);
    });

    test('nobody asks when nothing is on its way', async () => {
        fetchMock.mockResolvedValue(details('sent'));
        await render({ canManageAccess: true, visibility: 'private' });
        await wait();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});

describe('reader passage and bookmark sharing', () => {
    const target = {
        path: 'reader/43?reader_page=9',
        label: 'Page 9',
        format: 'pdf' as const,
        page: 9,
        pageCount: 12,
        excerpt: 'A passage worth discussing.',
        note: 'My private thoughts.',
        citation: 'Author. (2026). A book.',
    };
    const checkbox = (label: string) =>
        Array.from(document.querySelectorAll('label'))
            .find((element) => element.textContent?.includes(label))!
            .querySelector('input')!;
    const changePage = async (value: string) =>
        act(async () => {
            const input = document.getElementById('share-pdf-page') as HTMLInputElement;
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                input,
                value,
            );
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    test('shares an excerpt and location without exposing the note, citation or annotation identifiers', async () => {
        await render({ readerTarget: target });
        await act(async () => button('Copy message and link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'A book: Page 9\n\n“A passage worth discussing.”\n\nhttps://library.example/books/reader/43?reader_page=9',
        );
        const email = document.querySelector('a[href^="mailto:"]')!.getAttribute('href')!;
        expect(decodeURIComponent(email)).toContain(target.excerpt);
        expect(decodeURIComponent(email)).not.toContain(target.note);
        const telegram = new URL(document.querySelector('a[href*="t.me"]')!.getAttribute('href')!);
        expect(telegram.searchParams.get('text')).toContain(target.excerpt);
        expect(telegram.searchParams.get('url')).not.toMatch(/note|annotation|excerpt/);
        expect(fetchMock).not.toHaveBeenCalled();
    });
    test('notes require explicit inclusion and never appear in copy-link output', async () => {
        await render({ readerTarget: target });
        expect(checkbox('Include my private note').checked).toBe(false);
        await act(async () => checkbox('Include my private note').click());
        await act(async () => checkbox('Include saved citation').click());
        await act(async () => button('Copy message and link').click());
        expect(clipboard).toHaveBeenLastCalledWith(expect.stringContaining(target.note));
        expect(clipboard).toHaveBeenLastCalledWith(expect.stringContaining(target.citation));
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/reader/43?reader_page=9',
        );
        await render({
            readerTarget: { ...target, page: 2, label: 'Page 2', path: 'reader/43?reader_page=2' },
        });
        expect(checkbox('Include my private note').checked).toBe(false);
        expect(
            (document.getElementById('reader-share-preview') as HTMLTextAreaElement).value,
        ).not.toContain(target.note);
    });
    test('PDF page changes are bounded and invalid pages cannot be copied or sent', async () => {
        await render({ readerTarget: target });
        await changePage('11');
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/reader/43?reader_page=11',
        );
        expect(
            (document.getElementById('reader-share-preview') as HTMLTextAreaElement).value,
        ).toContain('Page 11');
        for (const invalid of ['0', '13', '1.5', '']) {
            await changePage(invalid);
            expect(button('Copy link').disabled).toBe(true);
            expect(button('Copy message and link').disabled).toBe(true);
            expect(document.querySelector('a[href*="intent/tweet"]')).toBeNull();
        }
        await changePage('12');
        expect(button('Copy link').disabled).toBe(false);
        expect(document.getElementById('share-pdf-page-help')?.textContent).toContain(
            'printed page label',
        );
    });
    test('a PDF contents share retains its section until the user selects a different page', async () => {
        const toc = 'toc_' + 'a'.repeat(24);
        await render({ readerTarget: { ...target, path: `reader/43?toc=${toc}` } });
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            `https://library.example/books/reader/43?toc=${toc}`,
        );
        await changePage('11');
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/reader/43?reader_page=11',
        );
        await changePage('9');
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            `https://library.example/books/reader/43?toc=${toc}`,
        );
        expect(fetchMock).not.toHaveBeenCalled();
    });
    test('a bookmark is shareable without publishing its private note or changing access', async () => {
        await render({
            visibility: 'private',
            readerTarget: { ...target, excerpt: '', citation: '' },
        });
        await act(async () => button('Copy message and link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'A book: Page 9\n\nhttps://library.example/books/reader/43?reader_page=9',
        );
        expect(fetchMock).not.toHaveBeenCalled();
        expect(document.body.textContent).toContain('annotations stay private');
    });
    test('EPUB passage links preserve CFI and offer no PDF page field', async () => {
        await render({
            readerTarget: {
                ...target,
                format: 'epub',
                path: 'reader/44?cfi=epubcfi(%2F6%2F2!%2F4%2F2%3A0)',
                label: 'Chapter 2',
                page: undefined,
            },
        });
        expect(document.getElementById('share-pdf-page')).toBeNull();
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(expect.stringContaining('reader/44?cfi='));
    });
});
