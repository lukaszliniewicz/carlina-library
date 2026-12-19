import { act, type ComponentProps } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import CommentItem from '../comments/CommentItem';
import { commentFixture, commentSettingsFixture } from '../comments/commentTestFixture';
import { requestCommentWrite } from '../../services/commentRequest';

let mockSettings = commentSettingsFixture();
const mockCurrent = () => true;
const mockConfirm = jest.fn<() => Promise<boolean>>();
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn(), confirm: mockConfirm }),
}));
jest.mock('../../services/commentRequest', () => ({
    ...jest.requireActual<typeof import('../../services/commentRequest')>(
        '../../services/commentRequest',
    ),
    requestCommentWrite: jest.fn(),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const writeMock = jest.mocked(requestCommentWrite);
const onReply = jest.fn();
const onUpdate = jest.fn();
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
const render = async (props: Partial<ComponentProps<typeof CommentItem>> = {}) => {
    await act(async () =>
        root.render(
            <CommentItem
                comment={commentFixture()}
                itemId={23}
                isCurrentView={mockCurrent}
                onReplySuccess={onReply}
                onUpdate={onUpdate}
                {...props}
            />,
        ),
    );
};
const button = (label: string) => {
    const result = Array.from(mount.querySelectorAll('button')).find(
        (node) => node.textContent === label,
    );
    if (!result) throw new Error(`Missing ${label} button.`);
    return result;
};
const draft = () => mount.querySelector('textarea')!;
const enter = () =>
    act(() => {
        Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')!.set!.call(
            draft(),
            'Retained reply',
        );
        draft().dispatchEvent(new Event('input', { bubbles: true }));
    });
const submit = async () =>
    act(async () => {
        mount
            .querySelector('form')!
            .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    });

it('keeps one composer and retains an uncertain draft against mode changes or deletion', async () => {
    writeMock.mockResolvedValueOnce({});
    await render();
    act(() => {
        button('Reply').click();
        button('Edit').click();
    });
    expect(mount.querySelectorAll('textarea')).toHaveLength(1);
    expect(draft().placeholder).toBe('Write a reply...');
    enter();
    await submit();
    expect(draft().value).toBe('Retained reply');
    expect(button('Cancel').disabled).toBe(true);
    expect(button('Edit').disabled).toBe(true);
    expect(button('Delete').disabled).toBe(true);
    act(() => {
        button('Cancel').click();
        button('Edit').click();
        button('Delete').click();
    });
    expect(draft().value).toBe('Retained reply');
    expect(mockConfirm).not.toHaveBeenCalled();
    await submit();
    expect(writeMock).toHaveBeenCalledTimes(1);
});

it('keeps the pending composer attached through its parent busy render and closes only on a checked reply', async () => {
    let complete!: (value: unknown) => void;
    writeMock.mockImplementationOnce(
        () =>
            new Promise((resolve) => {
                complete = resolve;
            }),
    );
    await render();
    act(() => button('Reply').click());
    enter();
    await submit();
    expect(button('Cancel').disabled).toBe(true);
    const reply = commentFixture({ id: 12, parent_id: 11 });
    await act(async () => complete(reply));
    expect(onReply).toHaveBeenCalledWith(reply);
    expect(mount.querySelector('textarea')).toBeNull();
    expect(button('Reply').disabled).toBe(false);
    expect(button('Delete').disabled).toBe(false);
});

it('edits a nested comment under its real parent using only content', async () => {
    const reply = commentFixture({ parent_id: 10, content: 'Stored reply' });
    writeMock.mockResolvedValueOnce(reply);
    await render({ comment: reply });
    act(() => button('Edit').click());
    await submit();
    expect(writeMock).toHaveBeenCalledWith(expect.any(Object), {
        kind: 'update',
        id: 11,
        content: 'Stored reply',
    });
    expect(onUpdate).toHaveBeenCalledWith(reply);
    expect(mount.querySelector('textarea')).toBeNull();
});

it('does not lose a saved draft when the parent acceptance callback throws', async () => {
    writeMock.mockResolvedValueOnce(commentFixture({ id: 12, parent_id: 11 }));
    onReply.mockImplementationOnce(() => {
        throw new Error('Private callback detail');
    });
    await render();
    act(() => button('Reply').click());
    enter();
    await submit();
    expect(mount.querySelector('[role="alert"]')?.textContent).toContain('Your comment was saved');
    expect(draft().value).toBe('Retained reply');
    expect(button('Cancel').disabled).toBe(true);
    expect(button('Delete').disabled).toBe(true);
    expect(mount.textContent).not.toContain('Private callback detail');
});

it('renders missing avatars locally and keeps actions visible without a hover', async () => {
    await render();
    expect(mount.querySelector('img')).toBeNull();
    expect(button('Reply').parentElement?.className).not.toContain('opacity-0');
    expect(button('Reply').disabled).toBe(false);
});
