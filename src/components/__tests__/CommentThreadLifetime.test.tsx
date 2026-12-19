import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { libraryReadRequest } from '../../utils/libraryReadRequest';
import { commentFixture, commentSettingsFixture } from '../comments/commentTestFixture';
import type { DiscussionComment } from '../comments/records';
import CommentsSection from '../comments/CommentsSection';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing CommentThreadLifetime fixture value.');
    return value;
}

let mockSettings = commentSettingsFixture();
let mockShareToken = '';
let mockAdded: (value: DiscussionComment) => void;
let mockRemoved: (id: number | string) => void;
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../hooks/useShareToken', () => ({
    ...jest.requireActual<typeof import('../../hooks/useShareToken')>('../../hooks/useShareToken'),
    __esModule: true,
    default: () => mockShareToken,
}));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../utils/libraryReadRequest')>(
        '../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../comments/CommentForm', () => ({
    __esModule: true,
    default: ({ onSuccess }: { onSuccess: typeof mockAdded }) => {
        mockAdded = onSuccess;
        return (
            <button
                onClick={() =>
                    onSuccess(
                        jest
                            .requireActual<typeof import('../comments/commentTestFixture')>(
                                '../comments/commentTestFixture',
                            )
                            .commentFixture({ id: 12, content: 'Added comment' }),
                    )
                }
            >
                Add comment
            </button>
        );
    },
}));
jest.mock('../comments/CommentItem', () => ({
    __esModule: true,
    default: ({
        comment,
        onDelete,
        onUpdate,
    }: {
        comment: DiscussionComment;
        onDelete: typeof mockRemoved;
        onUpdate: (value: DiscussionComment) => void;
    }) => {
        mockRemoved = onDelete;
        return (
            <article>
                <p>{comment.content}</p>
                <span>Checked replies: {comment.children.length}</span>
                <button onClick={() => onDelete(comment.id)}>Remove {comment.id}</button>
                <button
                    onClick={() =>
                        onUpdate({ ...comment, id: Number(comment.id), content: 'Updated comment' })
                    }
                >
                    Update {comment.id}
                </button>
            </article>
        );
    },
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = jest.mocked(libraryReadRequest);
let root: Root;
let mount: HTMLDivElement;

beforeEach(() => {
    mockSettings = commentSettingsFixture();
    window.freeLibrarySettings = mockSettings;
    mockShareToken = '';
    fetchMock.mockReset();
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});

afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

const render = async (itemId = 23) => {
    window.freeLibrarySettings = mockSettings;
    await act(async () => root.render(<CommentsSection itemId={itemId} />));
};
const button = (label: string) => {
    const element = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === label,
    );
    if (!element) throw new Error(`Missing ${label} button.`);
    return element;
};

describe('comment thread ownership', () => {
    it('keeps the current item and share-token request contract', async () => {
        mockShareToken = 'synthetic-token';
        fetchMock.mockResolvedValueOnce([
            commentFixture({ id: 11, content: 'Current discussion' }),
        ]);
        await render();

        expect(fetchMock).toHaveBeenCalledWith({
            path: 'comments?item_id=23',
            restUrl: '/rest-one/',
            headers: { 'X-WP-Nonce': 'nonce-one', 'X-Free-Library-Share-Token': 'synthetic-token' },
            signal: expect.any(AbortSignal),
        });
        expect(mount.textContent).toContain('Current discussion');
        expect(mount.textContent).not.toContain('Loading discussion');
    });

    it('ignores an old item response even when transport ignores cancellation', async () => {
        let completeOld!: (value: unknown) => void;
        fetchMock
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        completeOld = resolve;
                    }),
            )
            .mockResolvedValueOnce([
                commentFixture({ id: 21, item_id: 24, content: 'New item discussion' }),
            ]);
        await render();
        const signal = required(required(fetchMock.mock.calls[0])[0].signal);
        await render(24);
        expect(signal.aborted).toBe(true);
        await act(async () =>
            completeOld([commentFixture({ id: 11, content: 'Old item discussion' })]),
        );

        expect(mount.textContent).toContain('New item discussion');
        expect(mount.textContent).not.toContain('Old item discussion');
    });

    it.each(['principal', 'nonce', 'endpoint', 'logout', 'share-token'])(
        'clears a loaded discussion while the new %s context is pending',
        async (change) => {
            fetchMock
                .mockResolvedValueOnce([
                    commentFixture({ id: 11, content: 'Previous context discussion' }),
                ])
                .mockImplementationOnce(() => new Promise(() => {}));
            await render();
            expect(mount.textContent).toContain('Previous context discussion');

            mockSettings = {
                ...mockSettings,
                ...(change === 'principal' ? { user_id: 8 } : {}),
                ...(change === 'nonce' ? { rest_nonce: 'nonce-two' } : {}),
                ...(change === 'endpoint' ? { rest_url: '/rest-two/' } : {}),
                ...(change === 'logout' ? { is_logged_in: false } : {}),
            };
            if (change === 'share-token') mockShareToken = 'another-synthetic-token';
            await render();

            expect(fetchMock).toHaveBeenCalledTimes(2);
            expect(mount.textContent).toContain('Loading discussion');
            expect(mount.textContent).not.toContain('Previous context discussion');
            expect(mount.textContent).not.toContain('Add comment');
        },
    );

    it.each(['rejected', 'malformed'])(
        'shows a finite read error rather than an empty discussion after a %s result',
        async (failure) => {
            if (failure === 'rejected')
                fetchMock.mockRejectedValueOnce(new Error('Synthetic private read detail'));
            else fetchMock.mockResolvedValueOnce({ invalid: true });
            await render();

            expect(mount.querySelector('[role="alert"]')?.textContent).toBe(
                'Could not load the discussion.',
            );
            expect(mount.textContent).not.toContain('No comments yet');
            expect(mount.textContent).not.toContain('Synthetic private read detail');
            expect(mount.textContent).not.toContain('Add comment');

            fetchMock.mockResolvedValueOnce([]);
            await act(async () => button('Retry').click());
            expect(fetchMock).toHaveBeenCalledTimes(2);
            expect(mount.querySelector('[role="alert"]')).toBeNull();
            expect(mount.textContent).toContain('No comments yet');
        },
    );

    it('preserves independent mutations that settle in the same render batch', async () => {
        fetchMock.mockResolvedValueOnce([
            commentFixture({ id: 11, content: 'Removed comment' }),
            commentFixture({ id: 13, content: 'Original comment' }),
        ]);
        await render();
        act(() => {
            button('Add comment').click();
            button('Remove 11').click();
            button('Update 13').click();
        });

        expect(mount.textContent).toContain('Added comment');
        expect(mount.textContent).toContain('Updated comment');
        expect(mount.textContent).not.toContain('Removed comment');
        expect(mount.textContent).not.toContain('Original comment');
    });

    it('ignores callbacks retained by a previous account even for the same item', async () => {
        fetchMock
            .mockResolvedValueOnce([
                commentFixture({ id: 11, content: 'Previous account snapshot' }),
            ])
            .mockResolvedValueOnce([
                commentFixture({ id: 11, content: 'Current account snapshot' }),
            ]);
        await render();
        const oldAdded = mockAdded;
        const oldRemoved = mockRemoved;
        mockSettings = { ...mockSettings, user_id: 8 };
        await render();
        act(() => {
            oldAdded(commentFixture({ id: 99, content: 'Old account completion' }));
            oldRemoved('11');
        });

        expect(mount.textContent).toContain('Current account snapshot');
        expect(mount.textContent).not.toContain('Old account completion');
    });

    it('matches a numeric deletion identity to its canonical string read identity', async () => {
        fetchMock.mockResolvedValueOnce([
            commentFixture({ id: 11, content: 'Removed by numeric identity' }),
        ]);
        await render();
        act(() => mockRemoved(11));
        expect(mount.textContent).not.toContain('Removed by numeric identity');
        expect(mount.textContent).toContain('No comments yet');
    });

    it('aborts an unmounted read and ignores its late result', async () => {
        let complete!: (value: unknown) => void;
        fetchMock.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    complete = resolve;
                }),
        );
        await render();
        const signal = required(required(fetchMock.mock.calls[0])[0].signal);
        act(() => root.render(null));
        expect(signal.aborted).toBe(true);
        await act(async () => complete([commentFixture({ id: 11, content: 'Unmounted result' })]));
        expect(mount.textContent).toBe('');
    });
    it('rejects an incomplete row without rendering any part of the thread', async () => {
        fetchMock.mockResolvedValueOnce([commentFixture(), { id: 12 }]);
        await render();
        expect(mount.textContent).toContain('Could not load the discussion.');
        expect(mount.textContent).not.toContain('A synthetic comment');
        expect(mount.textContent).not.toContain('Add comment');
    });

    it('fences a rejected nonce rather than allowing retry or retained callbacks', async () => {
        fetchMock.mockResolvedValueOnce([commentFixture()]);
        await render();
        const oldAdded = mockAdded;
        mockSettings = { ...mockSettings, rest_nonce: 'rejected-nonce' };
        fetchMock.mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await render();
        expect(mount.textContent).toContain('Reload library');
        expect(mount.textContent).not.toContain('Retry');
        expect(mount.textContent).not.toContain('Add comment');
        act(() => oldAdded(commentFixture({ id: 12 })));
        expect(mount.textContent).not.toContain('A synthetic comment');
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('keeps a local update of a parent from discarding its checked children', async () => {
        fetchMock.mockResolvedValueOnce([
            commentFixture({
                children: [commentFixture({ id: 13, parent_id: 11, content: 'Retained reply' })],
            }),
        ]);
        await render();
        act(() => button('Update 11').click());
        expect(mount.textContent).toContain('Updated comment');
        expect(mount.textContent).toContain('Checked replies: 1');
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });
});
