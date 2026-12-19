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
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({
        notify: jest.fn(),
        confirm: (...args: any[]) => (mockConfirm as any)(...args),
        prompt: () => Promise.resolve(null),
    }),
}));
jest.mock('../../form/UserAutocomplete', () => ({
    __esModule: true,
    default: ({ onSelect }: { onSelect: (user: { id: number; name: string }) => void }) => (
        <div>
            Invite picker
            <button onClick={() => onSelect({ id: 9, name: 'Friend' })}>Select Friend</button>
        </div>
    ),
}));

const mockSettings = {
    library_page_url: 'https://library.example/books/',
    is_logged_in: true,
    user_id: 1,
    rest_nonce: 'synthetic-nonce',
    rest_url: 'https://library.example/wp-json/',
};
const mockConfirm = jest.fn<(options: any) => Promise<boolean>>();
(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;

let root: Root;
const fetchMock = apiFetch as jest.MockedFunction<typeof apiFetch>;
const clipboard = jest.fn<(value: string) => Promise<void>>();
const base = {
    isOpen: true,
    onClose: () => {},
    entityId: 7,
    entityType: 'collection' as const,
    entityTitle: 'Private collection',
    entitySlug: 'private-collection',
    visibility: 'private',
    canManageAccess: true,
};
const render = async (props = {}) => {
    await act(async () => {
        root.render(<ShareModal {...base} {...props} />);
    });
};
const button = (label: string) =>
    Array.from(document.querySelectorAll('button')).find(
        (element) => element.textContent === label || element.getAttribute('aria-label') === label,
    )!;

beforeEach(() => {
    mockSettings.user_id = 1;
    mockSettings.rest_nonce = 'synthetic-nonce';
    mockSettings.is_logged_in = true;
    document.body.innerHTML = '<div id="test-root"></div>';
    root = createRoot(document.getElementById('test-root')!);
    fetchMock.mockReset();
    clipboard.mockReset();
    clipboard.mockResolvedValue(undefined);
    mockConfirm.mockReset();
    mockConfirm.mockResolvedValue(true);
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: clipboard },
    });
});
afterEach(() => act(() => root.unmount()));

describe('collection secret link lifecycle', () => {
    test('acknowledges access without claiming notification delivery', async () => {
        const info = { id: 7, visibility: 'private', sharing_token: '', shared_users: [] };
        fetchMock.mockResolvedValue(info as never);
        await render();
        await act(async () => {
            document.querySelector('summary')!.click();
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
        fetchMock.mockResolvedValue({
            ...info,
            shared_users: [{ id: 9, name: 'Friend' }],
        } as never);
        await act(async () => button('Select Friend').click());
        expect(fetchMock).toHaveBeenCalledWith({
            path: 'collections/7/share',
            method: 'POST',
            data: { user_ids: [9] },
        });
        expect(document.body.textContent).toContain(
            'Access granted. Notifications follow the recipient’s settings.',
        );
    });

    test('private collection shows honest secret-link scope and copy/rotate/revoke controls', async () => {
        fetchMock.mockResolvedValue({
            id: 7,
            visibility: 'private',
            sharing_token: 'tok123',
            shared_users: [{ id: 9, name: 'Friend' }],
        } as never);
        await render();
        expect(document.body.textContent).toContain('Secret link');
        expect(document.body.textContent).toContain('does not open private subcollections');
        expect(document.body.textContent).toContain('people invited below keep their access');
        await act(async () => button('Copy secret link').click());
        expect(clipboard).toHaveBeenCalledWith(
            'https://library.example/books/collection/private-collection#share_token=tok123',
        );
    });

    test('rotate posts rotate_token:true after confirmation and refreshes the link', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: 'old-token',
                shared_users: [],
            } as never)
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: 'new-token',
                shared_users: [],
            } as never);
        await render();
        await act(async () => button('Rotate secret link').click());
        expect(mockConfirm).toHaveBeenCalledWith(
            expect.objectContaining({ title: 'Rotate secret link?' }),
        );
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({
                path: 'collections/7/share',
                method: 'POST',
                data: { rotate_token: true },
            }),
        );
        await act(async () => button('Copy secret link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/collection/private-collection#share_token=new-token',
        );
    });

    test('revoke posts revoke_token:true after confirmation; a declined confirm sends nothing', async () => {
        fetchMock.mockResolvedValue({
            id: 7,
            visibility: 'private',
            sharing_token: 'tok123',
            shared_users: [],
        } as never);
        await render();
        await act(async () => button('Revoke secret link').click());
        expect(mockConfirm).toHaveBeenCalledWith(
            expect.objectContaining({ title: 'Revoke secret link?' }),
        );
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({
                path: 'collections/7/share',
                method: 'POST',
                data: { revoke_token: true },
            }),
        );

        fetchMock.mockClear();
        mockConfirm.mockReset();
        mockConfirm.mockResolvedValue(false);
        await act(async () => button('Rotate secret link').click());
        expect(fetchMock).not.toHaveBeenCalled();
    });

    test('a collection without a token offers creation, which also uses rotate_token', async () => {
        fetchMock.mockResolvedValue({
            id: 7,
            visibility: 'private',
            sharing_token: null,
            shared_users: [],
        } as never);
        await render();
        expect(document.body.textContent).toContain('No secret link yet');
        await act(async () => button('Create secret link').click());
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({
                path: 'collections/7/share',
                method: 'POST',
                data: { rotate_token: true },
            }),
        );
    });

    test('revocation never falls back to the token in the incoming URL', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: 'old-token',
                shared_users: [],
            } as never)
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: null,
                shared_users: [],
            } as never);
        await render({ existingToken: 'old-token' });
        await act(async () => button('Revoke secret link').click());
        expect(document.body.textContent).toContain('Create secret link');
        expect(button('Copy link').disabled).toBe(true);
        expect(
            Array.from(document.querySelectorAll('input')).some((input) =>
                input.value.includes('old-token'),
            ),
        ).toBe(false);
    });

    test('link visitors without management rights see no secret-link or invite controls', async () => {
        await render({ canManageAccess: false, existingToken: 'visitor-token' });
        expect(fetchMock).not.toHaveBeenCalled();
        expect(document.body.textContent).not.toContain('Manage access');
        expect(document.body.textContent).not.toContain('Secret link');
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenCalledWith(
            'https://library.example/books/collection/private-collection#share_token=visitor-token',
        );
    });
});

describe('independent private item links', () => {
    const itemProps = {
        entityType: 'item',
        entityTitle: 'A book',
        entitySlug: 'a-book',
        existingToken: 'collection-token',
    };
    test('opening only reads settings; create and copy uses the new item token', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: null,
                shared_users: [],
            } as never)
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: 'item-token',
                shared_users: [],
            } as never);
        await render(itemProps);
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ path: 'items/7/share', signal: expect.any(AbortSignal) }),
        );
        expect(
            (document.querySelector('[aria-label="Share link"] input') as HTMLInputElement).value,
        ).toBe('');
        expect(clipboard).not.toHaveBeenCalled();
        await act(async () => button('Create and copy link').click());
        expect(fetchMock).toHaveBeenLastCalledWith({
            path: 'items/7/share',
            method: 'POST',
            data: { create_token: true },
        });
        expect(clipboard).toHaveBeenCalledWith(
            'https://library.example/books/item/a-book#share_token=item-token',
        );
        expect(button('Copy link').disabled).toBe(false);
        expect(document.body.textContent).not.toContain('collection-token');
    });
    test('existing item links copy without writing and show item-specific lifecycle controls', async () => {
        fetchMock.mockResolvedValue({
            id: 7,
            visibility: 'private',
            sharing_token: 'item-token',
            shared_users: [],
        } as never);
        await render(itemProps);
        expect(document.body.textContent).toContain('independently of its collections');
        expect(document.body.textContent).not.toContain('does not open private subcollections');
        await act(async () => button('Copy link').click());
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(clipboard).toHaveBeenCalledWith(
            'https://library.example/books/item/a-book#share_token=item-token',
        );
        expect(button('Rotate secret link')).toBeDefined();
        expect(button('Revoke secret link')).toBeDefined();
    });
    test('revocation never revives a collection token from the incoming URL', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: 'item-token',
                shared_users: [],
            } as never)
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: null,
                shared_users: [],
            } as never);
        await render(itemProps);
        await act(async () => button('Revoke secret link').click());
        expect(fetchMock).toHaveBeenLastCalledWith({
            path: 'items/7/share',
            method: 'POST',
            data: { revoke_token: true },
        });
        expect(button('Create and copy link')).toBeDefined();
        expect(
            Array.from(document.querySelectorAll('input')).every(
                (input) => !input.value.includes('token'),
            ),
        ).toBe(true);
    });
    test('unconfirmed creation requires a fresh sharing read before retry', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: null,
                shared_users: [],
            } as never)
            .mockRejectedValueOnce(new Error('failed'));
        await render(itemProps);
        await act(async () => button('Create and copy link').click());
        expect(document.querySelector('[role="alert"]')?.textContent).toContain(
            'Could not confirm the access change',
        );
        expect(clipboard).not.toHaveBeenCalled();
        expect(button('Create and copy link')).toBeUndefined();
        expect(button('Copy link').disabled).toBe(true);
        fetchMock.mockResolvedValueOnce({
            visibility: 'private',
            sharing_token: null,
            shared_users: [],
        } as never);
        await act(async () => button('Refresh details').click());
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ path: 'items/7/share', signal: expect.any(AbortSignal) }),
        );
        expect(button('Create and copy link').disabled).toBe(false);
    });
    test('clipboard failure retains the created link for manual copying', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: null,
                shared_users: [],
            } as never)
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: 'item-token',
                shared_users: [],
            } as never);
        clipboard.mockRejectedValueOnce(new Error('blocked'));
        await render(itemProps);
        await act(async () => button('Create and copy link').click());
        expect(document.querySelector('[role="status"]')?.textContent).toContain('manually');
        expect(button('Copy link').disabled).toBe(false);
        expect(
            (document.querySelector('[aria-label="Share link"] input') as HTMLInputElement).value,
        ).toContain('#share_token=item-token');
    });
    test('failed settings lookup does not offer creation or reuse an inherited token', async () => {
        fetchMock.mockRejectedValueOnce(new Error('failed'));
        await render(itemProps);
        expect(button('Create and copy link')).toBeUndefined();
        expect(button('Copy link').disabled).toBe(true);
        expect(clipboard).not.toHaveBeenCalled();
    });
    test('a member who cannot issue an item link sees the editor-only line without create controls', async () => {
        fetchMock.mockResolvedValueOnce({
            id: 7,
            visibility: 'private',
            sharing_token: null,
            shared_users: [],
            can_issue_secret_link: false,
        } as never);
        await render(itemProps);
        expect(button('Create and copy link')).toBeUndefined();
        expect(button('Create secret link')).toBeUndefined();
        expect(button('Rotate secret link')).toBeUndefined();
        expect(document.body.textContent).toContain(
            'Only editors can create a secret link for an item in a group collection.',
        );
    });
    test('an existing item link hides rotate but keeps copy and revoke for a member', async () => {
        fetchMock
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: 'item-token',
                shared_users: [],
                can_issue_secret_link: false,
            } as never)
            .mockResolvedValueOnce({
                id: 7,
                visibility: 'private',
                sharing_token: null,
                shared_users: [],
                can_issue_secret_link: false,
            } as never);
        await render(itemProps);
        expect(button('Rotate secret link')).toBeUndefined();
        expect(button('Create secret link')).toBeUndefined();
        expect(button('Copy secret link')).toBeDefined();
        expect(button('Revoke secret link')).toBeDefined();
        await act(async () => button('Copy secret link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/item/a-book#share_token=item-token',
        );
        await act(async () => button('Revoke secret link').click());
        expect(fetchMock).toHaveBeenLastCalledWith({
            path: 'items/7/share',
            method: 'POST',
            data: { revoke_token: true },
        });
    });
    test('collections ignore an item-only issuance flag', async () => {
        fetchMock.mockResolvedValueOnce({
            id: 7,
            visibility: 'private',
            sharing_token: null,
            shared_users: [],
            can_issue_secret_link: false,
        } as never);
        await render();
        expect(button('Create secret link')).toBeDefined();
        expect(document.body.textContent).not.toContain('Only editors can create');
    });
});

function deferred<T>() {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((complete) => {
        resolve = complete;
    });
    return { promise, resolve };
}
const details = (id = 7, token: string | null = 'current-token') => ({
    id,
    visibility: 'private',
    sharing_token: token,
    shared_users: [{ id: 9, name: 'Friend', avatar: '' }],
});

describe('owned sharing requests and acknowledgements', () => {
    test('an old read cannot replace another collection or credential context', async () => {
        const old = deferred<unknown>();
        fetchMock
            .mockReturnValueOnce(old.promise as never)
            .mockResolvedValueOnce(details(8, 'replacement-token') as never);
        await render();
        mockSettings.user_id = 2;
        mockSettings.rest_nonce = 'replacement-nonce';
        await render({ entityId: 8, entitySlug: 'replacement' });
        await act(async () => old.resolve(details(7, 'stale-token')));
        await act(async () => button('Copy secret link').click());
        expect(clipboard).toHaveBeenLastCalledWith(
            'https://library.example/books/collection/replacement#share_token=replacement-token',
        );
        expect(document.body.textContent).not.toContain('stale-token');
    });
    test('malformed reads never supply a link or removal action', async () => {
        const invalid = [
            null,
            {},
            { ...details(), id: 8 },
            { ...details(), shared_users: null },
            {
                ...details(),
                shared_users: [
                    { id: 9, name: 'A' },
                    { id: 9, name: 'B' },
                ],
            },
            { ...details(), code: 'db_error' },
        ];
        for (const result of invalid) {
            await render({ isOpen: false });
            fetchMock.mockResolvedValueOnce(result as never);
            await render();
            expect(button('Copy link').disabled).toBe(true);
            expect(button('Remove access')).toBeUndefined();
            expect(document.querySelector('[role="alert"]')?.textContent).toContain(
                'Could not load',
            );
        }
    });
    test('duplicate clicks reserve one pending confirmation and one mutation', async () => {
        const dialog = deferred<boolean>();
        mockConfirm.mockReturnValueOnce(dialog.promise);
        fetchMock
            .mockResolvedValueOnce(details() as never)
            .mockResolvedValueOnce(details(7, 'rotated-token') as never);
        await render();
        const rotate = button('Rotate secret link');
        await act(async () => {
            rotate.click();
            rotate.click();
        });
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(fetchMock).toHaveBeenCalledTimes(1);
        await act(async () => dialog.resolve(true));
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({
                path: 'collections/7/share',
                method: 'POST',
                data: { rotate_token: true },
            }),
        );
    });
    test('confirmation cannot cross a changed collection or lost permission', async () => {
        for (const changed of [
            { entityId: 8, entitySlug: 'replacement' },
            { canManageAccess: false },
        ]) {
            await render({ isOpen: false });
            const dialog = deferred<boolean>();
            mockConfirm.mockReturnValueOnce(dialog.promise);
            fetchMock
                .mockResolvedValueOnce(details() as never)
                .mockResolvedValueOnce(details(8, 'replacement-token') as never);
            await render();
            await act(async () => button('Rotate secret link').click());
            await render(changed);
            await act(async () => dialog.resolve(true));
            expect(
                fetchMock.mock.calls.filter(([request]) => request.method === 'POST'),
            ).toHaveLength(0);
            fetchMock.mockReset();
        }
    });
    test.each([
        [
            'exact',
            {
                code: 'collection_sharing_committed_read_failed',
                data: { status: 500, sharing_committed: true, id: 7 },
            },
            'Access changes were saved',
        ],
        [
            'contradictory',
            {
                code: 'collection_sharing_committed_read_failed',
                data: {
                    status: 500,
                    sharing_committed: true,
                    id: 7,
                    transaction_outcome: 'unverified',
                },
            },
            'Could not confirm',
        ],
        [
            'string identity',
            {
                code: 'collection_sharing_committed_read_failed',
                data: { status: 500, sharing_committed: true, id: '7' },
            },
            'Could not confirm',
        ],
    ])(
        '%s follow-up receipts require review without reusing a stale token',
        async (_label, failure, message) => {
            fetchMock.mockResolvedValueOnce(details() as never).mockRejectedValueOnce(failure);
            await render();
            await act(async () => button('Rotate secret link').click());
            expect(document.querySelector('[role="alert"]')?.textContent).toContain(message);
            expect(button('Copy link').disabled).toBe(true);
            expect(button('Rotate secret link')).toBeUndefined();
            fetchMock.mockResolvedValueOnce(details(7, 'reviewed-token') as never);
            await act(async () => button('Refresh details').click());
            expect(fetchMock).toHaveBeenLastCalledWith(
                expect.objectContaining({
                    path: 'collections/7/share',
                    signal: expect.any(AbortSignal),
                }),
            );
            await act(async () => button('Copy secret link').click());
            expect(clipboard).toHaveBeenLastCalledWith(expect.stringContaining('reviewed-token'));
        },
    );
    test('a wrong successful identity is unconfirmed and cannot supply a token', async () => {
        fetchMock
            .mockResolvedValueOnce(details() as never)
            .mockResolvedValueOnce(details(8, 'wrong-token') as never);
        await render();
        await act(async () => button('Rotate secret link').click());
        expect(document.querySelector('[role="alert"]')?.textContent).toContain(
            'Could not confirm',
        );
        expect(button('Copy link').disabled).toBe(true);
        expect(clipboard).not.toHaveBeenCalled();
    });
    test('dismissed item creation settles before a fresh read and never copies a stale reply', async () => {
        const mutation = deferred<unknown>();
        fetchMock
            .mockResolvedValueOnce(details(7, null) as never)
            .mockReturnValueOnce(mutation.promise as never)
            .mockResolvedValueOnce(details(7, 'fresh-read-token') as never);
        await render({ entityType: 'item' });
        await act(async () => button('Create and copy link').click());
        await render({ entityType: 'item', isOpen: false });
        await render({ entityType: 'item' });
        expect(fetchMock).toHaveBeenCalledTimes(2);
        await act(async () => mutation.resolve(details(7, 'dismissed-reply-token')));
        expect(fetchMock).toHaveBeenCalledTimes(3);
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ path: 'items/7/share', signal: expect.any(AbortSignal) }),
        );
        expect(clipboard).not.toHaveBeenCalled();
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenLastCalledWith(expect.stringContaining('fresh-read-token'));
    });
    test('malformed visibility acknowledgement does not notify the parent', async () => {
        const changed = jest.fn();
        fetchMock
            .mockResolvedValueOnce(details() as never)
            .mockResolvedValueOnce({ id: 8, visibility: 'public' } as never);
        await render({ canChangeVisibility: true, onVisibilityChange: changed });
        await act(async () => button('Make public').click());
        expect(changed).not.toHaveBeenCalled();
        expect(document.querySelector('[role="alert"]')?.textContent).toContain(
            'Could not confirm',
        );
        expect(button('Copy link').disabled).toBe(true);
    });
});
