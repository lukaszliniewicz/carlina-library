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
jest.mock('../../sharing/ShareLinks', () => ({ ShareLinks: () => null }));
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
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
    Object.defineProperty(navigator, 'clipboard', {
        configurable: true,
        value: { writeText: clipboard },
    });
});
afterEach(() => act(() => root.unmount()));

describe('collection access', () => {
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

    test('link visitors without management rights pass on their link and see no invite controls', async () => {
        await render({ canManageAccess: false, existingToken: 'visitor-token' });
        expect(fetchMock).not.toHaveBeenCalled();
        expect(document.body.textContent).not.toContain('Manage access');
        await act(async () => button('Copy link').click());
        expect(clipboard).toHaveBeenCalledWith(
            'https://library.example/books/collection/private-collection#share_token=visitor-token',
        );
    });
});

function deferred<T>() {
    let resolve!: (value: T) => void;
    const promise = new Promise<T>((complete) => {
        resolve = complete;
    });
    return { promise, resolve };
}
const details = (id = 7, name = 'Friend') => ({
    id,
    visibility: 'private',
    sharing_token: null,
    shared_users: [{ id: 9, name, avatar: '' }],
});
const remove = (name = 'Friend') => button(`Remove access for ${name}`);

describe('owned sharing requests and acknowledgements', () => {
    test('an old read cannot replace another collection or credential context', async () => {
        const old = deferred<unknown>();
        fetchMock
            .mockReturnValueOnce(old.promise as never)
            .mockResolvedValueOnce(details(8, 'Replacement') as never);
        await render();
        mockSettings.user_id = 2;
        mockSettings.rest_nonce = 'replacement-nonce';
        await render({ entityId: 8, entitySlug: 'replacement' });
        await act(async () => old.resolve(details(7, 'Stale')));
        expect(remove('Replacement')).toBeDefined();
        expect(document.body.textContent).not.toContain('Stale');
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
            expect(remove()).toBeUndefined();
            expect(document.querySelector('[role="alert"]')?.textContent).toContain(
                'Could not load',
            );
        }
    });
    test('duplicate clicks reserve one mutation', async () => {
        const mutation = deferred<unknown>();
        fetchMock
            .mockResolvedValueOnce(details() as never)
            .mockReturnValueOnce(mutation.promise as never);
        await render();
        const first = remove();
        await act(async () => {
            first.click();
            first.click();
        });
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ path: 'collections/7/share?user_id=9', method: 'DELETE' }),
        );
        await act(async () => mutation.resolve(details()));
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
        '%s follow-up receipts require review before another change',
        async (_label, failure, message) => {
            fetchMock.mockResolvedValueOnce(details() as never).mockRejectedValueOnce(failure);
            await render();
            await act(async () => remove().click());
            expect(document.querySelector('[role="alert"]')?.textContent).toContain(message);
            expect(remove()).toBeUndefined();
            fetchMock.mockResolvedValueOnce(details(7, 'Reviewed') as never);
            await act(async () => button('Refresh details').click());
            expect(fetchMock).toHaveBeenLastCalledWith(
                expect.objectContaining({
                    path: 'collections/7/share',
                    signal: expect.any(AbortSignal),
                }),
            );
            expect(remove('Reviewed')).toBeDefined();
        },
    );
    test('a wrong successful identity is unconfirmed', async () => {
        fetchMock
            .mockResolvedValueOnce(details() as never)
            .mockResolvedValueOnce(details(8, 'Wrong') as never);
        await render();
        await act(async () => remove().click());
        expect(document.querySelector('[role="alert"]')?.textContent).toContain(
            'Could not confirm',
        );
        expect(document.body.textContent).not.toContain('Wrong');
    });
    test('a dismissed change settles before a fresh read', async () => {
        const mutation = deferred<unknown>();
        fetchMock
            .mockResolvedValueOnce(details() as never)
            .mockReturnValueOnce(mutation.promise as never)
            .mockResolvedValueOnce(details(7, 'Fresh') as never);
        await render({ entityType: 'item' });
        await act(async () => remove().click());
        await render({ entityType: 'item', isOpen: false });
        await render({ entityType: 'item' });
        expect(fetchMock).toHaveBeenCalledTimes(2);
        await act(async () => mutation.resolve(details(7, 'Dismissed')));
        expect(fetchMock).toHaveBeenCalledTimes(3);
        expect(fetchMock).toHaveBeenLastCalledWith(
            expect.objectContaining({ path: 'items/7/share', signal: expect.any(AbortSignal) }),
        );
        expect(remove('Fresh')).toBeDefined();
        expect(document.body.textContent).not.toContain('Dismissed');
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
    });
});
