import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { deleteComment } from '../../services/commentDeletion';
import { libraryReadRequest } from '../../utils/libraryReadRequest';
import { commentFixture, commentSettingsFixture } from '../comments/commentTestFixture';
import CommentsSection from '../comments/CommentsSection';
import PendingComments from '../manage/PendingComments';

let mockSettings = commentSettingsFixture();
const mockConfirm = jest.fn<() => Promise<boolean>>();
const mockSend =
    jest.fn<(options: { path: string; method?: string; data?: unknown }) => Promise<unknown>>();
jest.mock('../../services/commentDeletion', () => ({ deleteComment: jest.fn() }));
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: (options: { path: string; method?: string }) => mockSend(options),
}));
jest.mock('../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: () => undefined, confirm: mockConfirm }),
}));
jest.mock('../../hooks/useShareToken', () => ({
    ...jest.requireActual<object>('../../hooks/useShareToken'),
    __esModule: true,
    default: () => '',
}));
jest.mock('../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<object>('../../utils/libraryReadRequest'),
    libraryReadRequest: jest.fn(),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const read = jest.mocked(libraryReadRequest);
const remove = jest.mocked(deleteComment);
let root: Root;
let host: HTMLDivElement;

beforeEach(() => {
    read.mockReset();
    mockSend.mockReset();
    mockConfirm.mockReset();
    remove.mockReset();
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

const use = (overrides: Parameters<typeof commentSettingsFixture>[0]) => {
    mockSettings = commentSettingsFixture(overrides);
    window.freeLibrarySettings = mockSettings;
};
const names = () => [...host.querySelectorAll('button')].map((each) => each.textContent);
const press = (name: string) =>
    act(async () =>
        [...host.querySelectorAll('button')].find((each) => each.textContent === name)!.click(),
    );

test('switched off, comments that are there can be read and nobody can add or change one', async () => {
    use({ comments: 'off' });
    read.mockResolvedValue([commentFixture()]);
    await act(async () => root.render(<CommentsSection itemId={23} />));
    expect(host.textContent).toContain('A synthetic comment.');
    expect(host.textContent).toContain('New comments are switched off.');
    expect(host.querySelector('textarea')).toBeNull();
    expect(names()).toEqual(['Delete']);
});

test('switched off and without comments, nothing is said about them', async () => {
    use({ comments: 'off' });
    read.mockResolvedValue([]);
    await act(async () => root.render(<CommentsSection itemId={23} />));
    expect(host.textContent).toBe('');
});

test('a comment that waits says so to its author and cannot be answered yet', async () => {
    use({ comments: 'approval' });
    read.mockResolvedValue([
        commentFixture({ status: 'pending' }),
        commentFixture({ id: 12, user_id: 8, content: 'Another one' }),
    ]);
    await act(async () => root.render(<CommentsSection itemId={23} />));
    expect(host.textContent).toContain('Only you and the editors can see this');
    // The first has Edit and Delete of its author, the second Reply.
    expect(names()).toEqual(['Post', 'Edit', 'Delete', 'Reply']);
});

const waiting = (id: number, changed = false) => ({
    id,
    item_id: 23,
    item_title: 'A book',
    item_slug: 'a-book',
    author_name: 'Ada',
    content: `<p>Comment ${id}</p>`,
    type: 'review',
    rating: 4,
    date_formatted: '28 October 2026',
    changed,
    version: `as-read-${id}`,
});

test('an editor approves one and deletes another', async () => {
    use({ comments: 'approval', is_editor_or_admin: true, library_page_url: 'https://a.test/' });
    let list = [waiting(1), waiting(2, true)];
    mockSend.mockImplementation(async ({ path, method = 'GET' }) => {
        if (method === 'GET') return { comments: list, total: list.length };
        list = list.filter(({ id }) => !path.startsWith(`comments/${id}`));
        return {};
    });
    remove.mockImplementation(async (id) => {
        list = list.filter((each) => each.id !== id);
        return { kind: 'deleted', activity: 'complete' };
    });
    await act(async () => root.render(<PendingComments />));
    expect(host.textContent).toContain('2 comments wait for approval.');
    expect(host.textContent).toContain('It was approved before');
    expect(host.querySelector('a')!.href).toBe('https://a.test/item/a-book');

    await press('Approve');
    expect(host.textContent).toContain('Approved. Everybody can see it now.');
    expect(host.textContent).not.toContain('Comment 1');

    mockConfirm.mockResolvedValueOnce(false);
    await press('Delete');
    expect(host.textContent).toContain('Comment 2');
    mockConfirm.mockResolvedValueOnce(true);
    await press('Delete');
    expect(host.textContent).toContain('No comment waits for approval.');
    expect(mockSend.mock.calls.map(([call]) => call).filter(({ method }) => method)).toEqual([
        { path: 'comments/1/approve', method: 'POST', data: { version: 'as-read-1' } },
    ]);
    expect(remove.mock.calls.map(([id, itemId]) => [id, itemId])).toEqual([[2, 23]]);
});

test('what its author changed while it was read is shown again, not approved', async () => {
    use({ comments: 'approval', is_editor_or_admin: true });
    let answer: (value: unknown) => void = () => undefined;
    mockSend.mockReturnValueOnce(new Promise((resolve) => (answer = resolve)));
    await act(async () => root.render(<PendingComments />));
    expect(host.textContent).toContain('Loading…');
    await act(async () => answer({ comments: [waiting(1)], total: 1 }));
    expect(host.textContent).not.toContain('Loading…');
    mockSend
        .mockRejectedValueOnce({ code: 'comment_changed' })
        .mockResolvedValueOnce({ comments: [{ ...waiting(1), content: 'New words' }], total: 1 });
    await press('Approve');
    expect(host.textContent).toContain('The comment has changed in the meantime.');
    expect(host.textContent).toContain('New words');
});

test('a deletion whose clean-up failed is still a deletion', async () => {
    use({ comments: 'approval', is_editor_or_admin: true });
    mockSend.mockResolvedValueOnce({ comments: [waiting(1)], total: 1 });
    mockSend.mockResolvedValue({ comments: [], total: 0 });
    remove.mockResolvedValue({ kind: 'deleted', activity: 'unverified' });
    mockConfirm.mockResolvedValue(true);
    await act(async () => root.render(<PendingComments />));
    await press('Delete');
    expect(host.textContent).toContain('public activity removal could not be verified');
    expect(host.textContent).not.toContain('That did not work');
});

test('a library without approval does not mention waiting comments', async () => {
    use({ comments: 'open', is_editor_or_admin: true });
    mockSend.mockResolvedValue({ comments: [], total: 0 });
    await act(async () => root.render(<PendingComments />));
    expect(host.textContent).toBe('');
});

test('a list that could not be read says so, also where comments are open', async () => {
    use({ comments: 'open', is_editor_or_admin: true });
    mockSend.mockRejectedValueOnce(new Error('down'));
    await act(async () => root.render(<PendingComments />));
    expect(host.textContent).toContain('could not be read');
    mockSend.mockResolvedValue({ comments: [], total: 0 });
    await press('Try again');
    expect(host.textContent).toBe('');
});

test('an answer from before a decision does not bring the comment back', async () => {
    use({ comments: 'approval', is_editor_or_admin: true });
    const before = { comments: [waiting(1)], total: 1 };
    let late: (value: unknown) => void = () => undefined;
    mockSend
        .mockResolvedValueOnce(before)
        .mockRejectedValueOnce(new Error('not approved'))
        .mockRejectedValueOnce(new Error('not read'));
    await act(async () => root.render(<PendingComments />));
    await press('Approve');
    mockSend
        .mockReturnValueOnce(new Promise((resolve) => (late = resolve)))
        .mockResolvedValueOnce({})
        .mockResolvedValueOnce({ comments: [], total: 0 });
    await press('Try again');
    await press('Approve');
    await act(async () => late(before));
    expect(host.textContent).toContain('No comment waits for approval.');
    expect(host.textContent).not.toContain('Comment 1');
});
