import { act, type ComponentProps } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { requestCommentWrite } from '../../services/commentRequest';
import { commentFixture, commentSettingsFixture } from '../comments/commentTestFixture';
import CommentItem from '../comments/CommentItem';

let mockSettings = commentSettingsFixture({ is_editor_or_admin: false });
const mockCurrentView = () => true;
const mockNotify = jest.fn();
const mockConfirm = jest.fn<(options: { message: string }) => Promise<boolean>>();
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: mockConfirm }),
}));
jest.mock('../../services/commentRequest', () => ({
    ...jest.requireActual<typeof import('../../services/commentRequest')>(
        '../../services/commentRequest',
    ),
    requestCommentWrite: jest.fn(),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const fetchMock = jest.mocked(requestCommentWrite);
const onDelete = jest.fn<(id: number, removed: boolean) => void>();
const comment = commentFixture({ content: '<p>Selected comment</p>' });
const cleanupFailure = {
    code: 'comment_activity_cleanup_failed',
    data: {
        status: 500,
        comments_deleted: true,
        comment_id: 11,
        activity_comment_ids: [11],
    },
};
const projectionFailure = {
    code: 'comment_response_unavailable',
    message: 'Synthetic response preparation detail',
    data: { status: 500, comments_deleted: true, comment_id: 11 },
};
let root: Root;
let mount: HTMLDivElement;

beforeEach(() => {
    mockSettings = commentSettingsFixture({ is_editor_or_admin: false });
    window.freeLibrarySettings = mockSettings;
    mockNotify.mockReset();
    mockConfirm.mockReset().mockResolvedValue(true);
    onDelete.mockReset();
    fetchMock.mockReset().mockResolvedValue({ id: '11', item_id: '23' });
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});

afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

const render = async (props: Partial<ComponentProps<typeof CommentItem>> = {}) => {
    window.freeLibrarySettings = mockSettings;
    await act(async () =>
        root.render(
            <CommentItem
                comment={comment}
                itemId={23}
                isCurrentView={mockCurrentView}
                onDelete={onDelete}
                {...props}
            />,
        ),
    );
};
const removeButton = () => {
    const button = Array.from(mount.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === 'Delete',
    );
    if (!button) throw new Error('Missing Delete button.');
    return button;
};
const remove = async () => {
    await act(async () => removeButton().click());
};

describe('comment deletion completion and lifetime', () => {
    it.each([11, '11'])('accepts the exact normal acknowledgement %j', async (id) => {
        fetchMock.mockResolvedValueOnce({ id, item_id: '23' });
        await render();
        await remove();

        expect(fetchMock).toHaveBeenCalledWith(
            expect.objectContaining({
                restUrl: '/rest-one/',
                session: { isLoggedIn: true, userId: 7, nonce: 'nonce-one' },
            }),
            { kind: 'delete', id: 11 },
        );
        expect(onDelete).toHaveBeenCalledWith(11, false);
        expect(mockNotify).not.toHaveBeenCalled();
        expect(removeButton().disabled).toBe(true);
        await remove();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('removes a confirmed deletion while reporting incomplete activity cleanup honestly', async () => {
        fetchMock.mockRejectedValueOnce(cleanupFailure);
        await render();
        await remove();

        expect(onDelete).toHaveBeenCalledWith(11, false);
        expect(mockNotify).toHaveBeenCalledWith(
            'Comments were deleted, but public activity removal could not be verified.',
            'info',
        );
        expect(mount.querySelector('[role="status"]')?.textContent).toContain(
            'This comment was deleted.',
        );
        await remove();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('accepts exact deletion completion when only response preparation failed', async () => {
        fetchMock.mockRejectedValueOnce(projectionFailure);
        await render();
        await remove();

        expect(onDelete).toHaveBeenCalledWith(11, false);
        expect(mockNotify).not.toHaveBeenCalled();
        expect(mount.textContent).not.toContain(projectionFailure.message);
        expect(removeButton().disabled).toBe(true);
        await remove();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('keeps replies when deleting a comment that has them', async () => {
        fetchMock.mockResolvedValueOnce({ id: '11', item_id: '23', status: 'removed' });
        const reply = commentFixture({ id: 12, parent_id: 11 });
        await render({ comment: { ...comment, children: [reply] } });
        await remove();

        expect(mockConfirm).toHaveBeenCalledWith(
            expect.objectContaining({
                message: 'Delete this comment? 1 reply will stay visible.',
            }),
        );
        expect(onDelete).toHaveBeenCalledWith(11, true);
    });

    it('keeps a finite rolled-back database refusal retryable', async () => {
        fetchMock.mockRejectedValueOnce({
            code: 'db_error',
            message: 'Synthetic private diagnostic',
            data: { status: 500 },
        });
        await render();
        await remove();

        expect(onDelete).not.toHaveBeenCalled();
        expect(mockNotify).toHaveBeenCalledWith('Failed to delete comment', 'error');
        expect(mount.textContent).not.toContain('Synthetic private diagnostic');
        expect(removeButton().disabled).toBe(false);
        expect(mount.querySelector('[role="status"]')).toBeNull();
        await remove();
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(onDelete).toHaveBeenCalledTimes(1);
    });

    const uncertain: Array<{ name: string; outcome: 'resolve' | 'reject'; value: unknown }> = [
        { name: 'missing success identity', outcome: 'resolve', value: {} },
        { name: 'a different success identity', outcome: 'resolve', value: { id: '12' } },
        {
            name: 'transport loss',
            outcome: 'reject',
            value: new Error('Synthetic transport detail'),
        },
        {
            name: 'a different committed identity',
            outcome: 'reject',
            value: { ...cleanupFailure, data: { ...cleanupFailure.data, comment_id: 12 } },
        },
        {
            name: 'a string completion flag',
            outcome: 'reject',
            value: {
                ...cleanupFailure,
                data: { ...cleanupFailure.data, comments_deleted: 'true' },
            },
        },
        {
            name: 'unverified transaction completion',
            outcome: 'reject',
            value: { code: 'db_error', data: { status: 500, transaction_outcome: 'unverified' } },
        },
        {
            name: 'conflicting saved and unverified metadata',
            outcome: 'reject',
            value: {
                ...cleanupFailure,
                data: { ...cleanupFailure.data, transaction_outcome: 'unverified' },
            },
        },
        {
            name: 'a different response-failure deletion identity',
            outcome: 'reject',
            value: { ...projectionFailure, data: { ...projectionFailure.data, comment_id: 12 } },
        },
        {
            name: 'a string response-failure deletion identity',
            outcome: 'reject',
            value: { ...projectionFailure, data: { ...projectionFailure.data, comment_id: '11' } },
        },
        {
            name: 'a string response-failure completion flag',
            outcome: 'reject',
            value: {
                ...projectionFailure,
                data: { ...projectionFailure.data, comments_deleted: 'true' },
            },
        },
        {
            name: 'response failure with conflicting activity uncertainty',
            outcome: 'reject',
            value: {
                ...projectionFailure,
                data: { ...projectionFailure.data, activity_comment_ids: [11] },
            },
        },
        {
            name: 'response failure with unverified transaction completion',
            outcome: 'reject',
            value: {
                ...projectionFailure,
                data: { ...projectionFailure.data, transaction_outcome: 'unverified' },
            },
        },
        {
            name: 'an unknown response-failure code',
            outcome: 'reject',
            value: { ...projectionFailure, code: 'unknown_comment_response' },
        },
    ];
    it.each(uncertain)(
        'holds $name for review without removing the comment',
        async ({ outcome, value }) => {
            if (outcome === 'resolve') fetchMock.mockResolvedValueOnce(value);
            else fetchMock.mockRejectedValueOnce(value);
            await render();
            await remove();

            expect(onDelete).not.toHaveBeenCalled();
            expect(mount.querySelector('[role="status"]')?.textContent).toBe(
                'Deletion could not be confirmed. Refresh this page before trying again.',
            );
            expect(removeButton().disabled).toBe(true);
            await remove();
            expect(fetchMock).toHaveBeenCalledTimes(1);
        },
    );

    it('reserves one confirmation and request before asynchronous work begins', async () => {
        let resolveConfirmation!: (value: boolean) => void;
        let complete!: (value: unknown) => void;
        mockConfirm.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    resolveConfirmation = resolve;
                }),
        );
        fetchMock.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    complete = resolve;
                }),
        );
        await render();
        act(() => {
            removeButton().click();
            removeButton().click();
        });
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(fetchMock).not.toHaveBeenCalled();
        await act(async () => resolveConfirmation(true));
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(removeButton().getAttribute('aria-busy')).toBe('true');
        await remove();
        await act(async () => complete({ id: '11', item_id: '23' }));
        expect(onDelete).toHaveBeenCalledTimes(1);
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('remains fail-closed when confirmation is declined or unavailable', async () => {
        mockConfirm.mockResolvedValueOnce(false);
        await render();
        await remove();
        expect(fetchMock).not.toHaveBeenCalled();
        expect(onDelete).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
        expect(removeButton().disabled).toBe(false);
    });

    it.each(['principal', 'nonce', 'endpoint', 'logout', 'target', 'content'])(
        'cancels confirmation after the %s changes',
        async (change) => {
            let resolveConfirmation!: (value: boolean) => void;
            mockConfirm.mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveConfirmation = resolve;
                    }),
            );
            await render();
            await remove();
            mockSettings = {
                ...mockSettings,
                ...(change === 'principal' ? { user_id: 8 } : {}),
                ...(change === 'nonce' ? { rest_nonce: 'nonce-two' } : {}),
                ...(change === 'endpoint' ? { rest_url: '/rest-two/' } : {}),
                ...(change === 'logout' ? { is_logged_in: false } : {}),
            };
            await render({
                comment: {
                    ...comment,
                    ...(change === 'target' ? { id: 12 } : {}),
                    ...(change === 'content' ? { content: '<p>Changed comment</p>' } : {}),
                },
            });
            await act(async () => resolveConfirmation(true));

            expect(fetchMock).not.toHaveBeenCalled();
            expect(onDelete).not.toHaveBeenCalled();
            expect(mockNotify).not.toHaveBeenCalled();
        },
    );

    it('ignores an old principal response and releases the new context after it settles', async () => {
        let complete!: (value: unknown) => void;
        fetchMock.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    complete = resolve;
                }),
        );
        await render();
        await remove();
        mockSettings = { ...mockSettings, user_id: 8, is_editor_or_admin: true };
        await render();
        await act(async () => complete({ id: '11', item_id: '23' }));

        expect(onDelete).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
        expect(removeButton().disabled).toBe(false);
        await remove();
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(onDelete).toHaveBeenCalledTimes(1);
    });

    it('ignores completion after unmount', async () => {
        let complete!: (value: unknown) => void;
        fetchMock.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    complete = resolve;
                }),
        );
        await render();
        await remove();
        act(() => root.render(null));
        await act(async () => complete({ id: '11', item_id: '23' }));
        expect(onDelete).not.toHaveBeenCalled();
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('retains a truthful completion if the local removal callback fails', async () => {
        onDelete.mockImplementationOnce(() => {
            throw new Error('Synthetic callback failure');
        });
        await render();
        await remove();
        expect(mockNotify).toHaveBeenCalledWith(
            'This comment was deleted. Refresh this page to update the discussion.',
            'info',
        );
        expect(removeButton().disabled).toBe(true);
        expect(mount.textContent).not.toContain('could not be confirmed');
    });

    it('keeps a foreign item acknowledgement unverified', async () => {
        fetchMock.mockResolvedValueOnce({ id: 11, item_id: 24 });
        await render();
        await remove();
        expect(onDelete).not.toHaveBeenCalled();
        expect(removeButton().disabled).toBe(true);
    });
});
