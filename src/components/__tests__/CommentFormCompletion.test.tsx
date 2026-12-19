import { act, type ComponentProps } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { requestCommentWrite } from '../../services/commentRequest';
import { commentFixture, commentSettingsFixture } from '../comments/commentTestFixture';
import CommentForm from '../comments/CommentForm';

let mockSettings = commentSettingsFixture();
const mockCurrentView = () => true;
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../services/commentRequest', () => ({
    ...jest.requireActual<typeof import('../../services/commentRequest')>(
        '../../services/commentRequest',
    ),
    requestCommentWrite: jest.fn(),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const fetchMock = jest.mocked(requestCommentWrite);
const onSuccess = jest.fn();
const onCancel = jest.fn();
const savedFailure = {
    code: 'db_error',
    message: 'Could not load the comment.',
    data: { status: 500, comment_saved: true, comment_id: 11 },
};
let root: Root;
let mount: HTMLDivElement;

beforeEach(() => {
    jest.resetAllMocks();
    mockSettings = commentSettingsFixture();
    window.freeLibrarySettings = mockSettings;
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});

afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

const render = async (props: Partial<ComponentProps<typeof CommentForm>> = {}) => {
    await act(async () =>
        root.render(
            <CommentForm
                itemId={23}
                isCurrentView={mockCurrentView}
                onSuccess={onSuccess}
                {...props}
            />,
        ),
    );
};

const textarea = () => mount.querySelector('textarea')!;
const submitButton = () => mount.querySelector<HTMLButtonElement>('button[type="submit"]')!;
const errorNotice = () => mount.querySelector('[role="alert"]');

const enterDraft = (content = 'Retained draft') => {
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')!.set!.call(
            textarea(),
            content,
        );
        textarea().dispatchEvent(new Event('input', { bubbles: true }));
    });
};

// Dispatching the form event also checks the handler's guard behind a disabled button.
const submit = async () => {
    await act(async () => {
        mount
            .querySelector('form')!
            .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    });
};

describe('comment save completion', () => {
    it('keeps the successful create payload, acknowledgement and draft reset', async () => {
        const response = commentFixture({ content: '<p>New comment</p>' });
        fetchMock.mockResolvedValueOnce(response);
        await render();
        enterDraft('New comment');
        await submit();

        expect(fetchMock).toHaveBeenCalledWith(
            expect.objectContaining({
                session: { isLoggedIn: true, userId: 7, nonce: 'nonce-one' },
                restUrl: '/rest-one/',
                shareToken: '',
            }),
            {
                kind: 'create',
                content: 'New comment',
                itemId: 23,
                parentId: 0,
                type: 'comment',
                rating: 0,
            },
        );
        expect(onSuccess).toHaveBeenCalledWith(response);
        expect(textarea().value).toBe('');
        expect(errorNotice()).toBeNull();
        expect(submitButton().disabled).toBe(false);
    });

    it('retains a confirmed saved draft and prevents another create', async () => {
        fetchMock.mockRejectedValueOnce(savedFailure);
        await render();
        enterDraft();
        await submit();

        expect(errorNotice()?.textContent).toBe(
            'Your comment was saved, but could not be reloaded. Refresh this page before trying again.',
        );
        expect(textarea().getAttribute('aria-describedby')).toBe(errorNotice()?.id);
        expect(textarea().getAttribute('aria-label')).toBe('Comment content');
        expect(textarea().value).toBe('Retained draft');
        expect(textarea().readOnly).toBe(true);
        expect(submitButton().disabled).toBe(true);
        expect(onSuccess).not.toHaveBeenCalled();
        await submit();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('treats an oversized comment as correctable and keeps the draft editable', async () => {
        fetchMock.mockRejectedValueOnce({
            code: 'comment_content_too_long',
            data: { status: 400 },
        });
        await render();
        enterDraft('A very long draft');
        await submit();

        expect(errorNotice()?.textContent).toBe(
            'Your comment is too long. Shorten it and try again.',
        );
        expect(textarea().value).toBe('A very long draft');
        expect(textarea().readOnly).toBe(false);
        expect(textarea().getAttribute('maxLength')).toBe('65535');
        expect(submitButton().disabled).toBe(false);
        await submit();
        expect(fetchMock).toHaveBeenCalledTimes(2);
    });

    it('retains a saved edit without closing it or pretending response hydration succeeded', async () => {
        fetchMock.mockRejectedValueOnce(savedFailure);
        await render({ commentId: 11, initialContent: 'Original', onCancel });
        enterDraft('Edited draft');
        await submit();

        expect(fetchMock).toHaveBeenCalledWith(expect.any(Object), {
            kind: 'update',
            id: 11,
            content: 'Edited draft',
        });
        expect(textarea().value).toBe('Edited draft');
        expect(submitButton().textContent).toBe('Update');
        expect(submitButton().disabled).toBe(true);
        expect(onSuccess).not.toHaveBeenCalled();
        expect(onCancel).not.toHaveBeenCalled();
    });

    it('matches the canonical decimal string identities returned by comment reads', async () => {
        fetchMock.mockRejectedValueOnce(savedFailure);
        await render({ commentId: '11', initialContent: 'Original' });
        enterDraft('Edited draft');
        await submit();

        expect(fetchMock).toHaveBeenCalledWith(expect.any(Object), {
            kind: 'update',
            id: 11,
            content: 'Edited draft',
        });
        expect(errorNotice()?.textContent).toContain('Your comment was saved');
        expect(submitButton().disabled).toBe(true);
        expect(onSuccess).not.toHaveBeenCalled();
    });

    it.each([
        { status: 500, transaction_outcome: 'unverified' },
        {
            status: 500,
            transaction_outcome: 'unverified',
            comment_saved: true,
            comment_id: 11,
        },
    ])('blocks an unverified transaction without calling it saved: %j', async (data) => {
        fetchMock.mockRejectedValueOnce({ code: 'comment_transaction_uncertain', data });
        await render();
        enterDraft();
        await submit();

        expect(errorNotice()?.textContent).toBe(
            'Saving your comment could not be confirmed. Refresh this page before trying again.',
        );
        expect(textarea().value).toBe('Retained draft');
        expect(textarea().readOnly).toBe(true);
        expect(submitButton().disabled).toBe(true);
        expect(onSuccess).not.toHaveBeenCalled();
        await submit();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it.each([
        { comment_saved: 'true', comment_id: 11 },
        { comment_saved: true, comment_id: '11' },
        { comment_saved: true, comment_id: 0 },
        { comment_saved: true, comment_id: 12 },
    ])('does not treat malformed or mismatched edit metadata as proof: %j', async (data) => {
        fetchMock.mockRejectedValueOnce({ message: 'Request failed.', data });
        await render({ commentId: 11, initialContent: 'Original' });
        enterDraft();
        await submit();

        expect(errorNotice()?.textContent).toContain('could not be confirmed');
        expect(textarea().readOnly).toBe(true);
        expect(submitButton().disabled).toBe(true);
        expect(onSuccess).not.toHaveBeenCalled();
    });

    it('keeps an ordinary rejected draft editable and permits a corrected retry', async () => {
        fetchMock.mockRejectedValueOnce({
            code: 'bad_request',
            message: 'Invalid data provided.',
            data: { status: 400 },
        });
        await render();
        enterDraft();
        await submit();
        expect(errorNotice()?.textContent).toBe('Failed to post comment.');
        expect(textarea().value).toBe('Retained draft');
        expect(textarea().readOnly).toBe(false);
        expect(submitButton().disabled).toBe(false);

        fetchMock.mockResolvedValueOnce(commentFixture());
        enterDraft('Corrected draft');
        await submit();
        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(onSuccess).toHaveBeenCalledWith(commentFixture());
        expect(textarea().value).toBe('');
        expect(errorNotice()).toBeNull();
    });

    it('does not carry a completed target failure or its draft into a different target', async () => {
        fetchMock.mockRejectedValueOnce(savedFailure);
        await render();
        enterDraft();
        await submit();
        await render({ itemId: 24, parentId: 8, initialContent: 'New target draft' });

        expect(textarea().value).toBe('New target draft');
        expect(textarea().readOnly).toBe(false);
        expect(submitButton().disabled).toBe(false);
        expect(errorNotice()).toBeNull();
        fetchMock.mockResolvedValueOnce(commentFixture({ id: 12, item_id: 24, parent_id: 8 }));
        await submit();
        expect(fetchMock).toHaveBeenLastCalledWith(expect.any(Object), {
            kind: 'create',
            content: 'New target draft',
            itemId: 24,
            parentId: 8,
            type: 'comment',
            rating: 0,
        });
    });

    it('does not block a new target when an older target reports its confirmed save late', async () => {
        let rejectRequest: (reason: unknown) => void = () => {
            throw new Error('No request is pending.');
        };
        fetchMock.mockImplementationOnce(
            () =>
                new Promise((_resolve, reject) => {
                    rejectRequest = reject;
                }),
        );
        await render();
        enterDraft();
        await submit();
        expect(submitButton().disabled).toBe(true);
        await submit();
        expect(fetchMock).toHaveBeenCalledTimes(1);

        await render({ itemId: 24, initialContent: 'New target draft' });
        await act(async () => rejectRequest(savedFailure));
        expect(textarea().value).toBe('New target draft');
        expect(textarea().readOnly).toBe(false);
        expect(submitButton().disabled).toBe(false);
        expect(errorNotice()).toBeNull();
        expect(onSuccess).not.toHaveBeenCalled();
    });

    it('preserves review values while disabling its type and rating after a saved failure', async () => {
        fetchMock.mockRejectedValueOnce(savedFailure);
        await render({ initialType: 'review', initialRating: 4 });
        enterDraft('Saved review');
        await submit();

        expect(fetchMock).toHaveBeenCalledWith(
            expect.any(Object),
            expect.objectContaining({
                kind: 'create',
                type: 'review',
                rating: 4,
                content: 'Saved review',
            }),
        );
        const typeInputs = Array.from(
            mount.querySelectorAll<HTMLInputElement>('input[type="radio"]'),
        );
        expect(mount.textContent).toContain('Rated 4 of 5');
        expect(mount.querySelectorAll('[role="radio"]')).toHaveLength(0);
        expect(typeInputs).toHaveLength(2);
        expect(typeInputs.every((input) => input.disabled)).toBe(true);
        expect(textarea().value).toBe('Saved review');
    });
    it('freezes the exact draft and admits only one same-tick submit while pending', async () => {
        let complete!: (value: unknown) => void;
        fetchMock.mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    complete = resolve;
                }),
        );
        await render({ initialType: 'review', initialRating: 4, onCancel });
        enterDraft('Submitted review');
        act(() => {
            const event = () => new Event('submit', { bubbles: true, cancelable: true });
            mount.querySelector('form')!.dispatchEvent(event());
            mount.querySelector('form')!.dispatchEvent(event());
        });
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(textarea().readOnly).toBe(true);
        expect(
            Array.from(mount.querySelectorAll('input, button')).every(
                (node) => (node as HTMLButtonElement).disabled,
            ),
        ).toBe(true);
        enterDraft('A late input event');
        expect(textarea().value).toBe('Submitted review');
        await act(async () => complete(commentFixture({ type: 'review', rating: 4 })));
        expect(onSuccess).toHaveBeenCalledTimes(1);
        expect(onCancel).toHaveBeenCalledTimes(1);
        expect(textarea().value).toBe('');
    });

    it.each(['principal', 'nonce', 'endpoint'] as const)(
        'does not send a draft after global %s drift without a new render',
        async (change) => {
            await render();
            enterDraft('Private submitted draft');
            window.freeLibrarySettings = {
                ...mockSettings,
                ...(change === 'principal' ? { user_id: 8 } : {}),
                ...(change === 'nonce' ? { rest_nonce: 'replaced' } : {}),
                ...(change === 'endpoint' ? { rest_url: '/replaced/' } : {}),
            };
            await submit();
            expect(fetchMock).not.toHaveBeenCalled();
            expect(submitButton().disabled).toBe(true);
            expect(textarea().value).toBe(change === 'principal' ? '' : 'Private submitted draft');
            expect(errorNotice()?.textContent).toContain('session could not be verified');
        },
    );

    it.each(['principal', 'nonce', 'endpoint', 'target'] as const)(
        'ignores a late success after its %s owner changes',
        async (change) => {
            let complete!: (value: unknown) => void;
            fetchMock.mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        complete = resolve;
                    }),
            );
            await render({ onCancel });
            enterDraft('Old draft');
            await submit();
            mockSettings = {
                ...mockSettings,
                ...(change === 'principal' ? { user_id: 8 } : {}),
                ...(change === 'nonce' ? { rest_nonce: 'replaced' } : {}),
                ...(change === 'endpoint' ? { rest_url: '/replaced/' } : {}),
            };
            window.freeLibrarySettings = mockSettings;
            await render({
                ...(change === 'target' ? { itemId: 24 } : {}),
                initialContent: 'New owner draft',
                onCancel,
            });
            await act(async () => complete(commentFixture()));
            expect(onSuccess).not.toHaveBeenCalled();
            expect(onCancel).not.toHaveBeenCalled();
            expect(textarea().value).toBe('New owner draft');
            expect(submitButton().disabled).toBe(false);
        },
    );

    it.each([
        {},
        commentFixture({ item_id: 24 }),
        commentFixture({ user_id: 8 }),
        commentFixture({ status: 'pending' }),
    ])('holds an incomplete or foreign create acknowledgement: %j', async (response) => {
        fetchMock.mockResolvedValueOnce(response);
        await render();
        enterDraft();
        await submit();
        expect(onSuccess).not.toHaveBeenCalled();
        expect(textarea().value).toBe('Retained draft');
        expect(submitButton().disabled).toBe(true);
        expect(errorNotice()?.textContent).toContain('could not be confirmed');
        await submit();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    });

    it('retains the saved draft if its acceptance callback fails', async () => {
        fetchMock.mockResolvedValueOnce(commentFixture());
        onSuccess.mockImplementationOnce(() => {
            throw new Error('Private callback detail');
        });
        await render({ onCancel });
        enterDraft();
        await submit();
        expect(textarea().value).toBe('Retained draft');
        expect(onCancel).not.toHaveBeenCalled();
        expect(submitButton().disabled).toBe(true);
        expect(errorNotice()?.textContent).toContain('Your comment was saved');
        expect(mount.textContent).not.toContain('Private callback detail');
    });

    it('keeps a refused nonce selectable, disables cancellation and never replays', async () => {
        fetchMock.mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await render({ onCancel });
        enterDraft();
        await submit();
        expect(textarea().value).toBe('Retained draft');
        expect(textarea().readOnly).toBe(true);
        expect(Array.from(mount.querySelectorAll('button')).every((node) => node.disabled)).toBe(
            true,
        );
        await submit();
        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(onCancel).not.toHaveBeenCalled();
    });

    it('updates a reply with its original parent and leaves the stored review rating readonly', async () => {
        fetchMock.mockResolvedValueOnce(
            commentFixture({ parent_id: 10, type: 'review', rating: 4 }),
        );
        await render({
            commentId: 11,
            parentId: 10,
            initialType: 'review',
            initialRating: 4,
            initialContent: 'Reply draft',
            onCancel,
        });
        await submit();
        expect(fetchMock).toHaveBeenCalledWith(expect.any(Object), {
            kind: 'update',
            id: 11,
            content: 'Reply draft',
        });
        expect(onSuccess).toHaveBeenCalledWith(
            commentFixture({ parent_id: 10, type: 'review', rating: 4 }),
        );
        expect(onCancel).toHaveBeenCalledTimes(1);
    });
    it.each([0, 255])(
        'does not reinterpret an existing readonly review rating %i during a content-only edit',
        async (rating) => {
            const response = commentFixture({ type: 'review', rating });
            fetchMock.mockResolvedValueOnce(response);
            await render({
                commentId: 11,
                initialType: 'review',
                initialRating: rating,
                initialContent: 'Edited content',
            });
            await submit();
            expect(fetchMock).toHaveBeenCalledWith(expect.any(Object), {
                kind: 'update',
                id: 11,
                content: 'Edited content',
            });
            expect(onSuccess).toHaveBeenCalledWith(response);
        },
    );
});
