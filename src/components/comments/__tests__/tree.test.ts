import { expect, test } from '@jest/globals';
import {
    appendDiscussionComment,
    markDiscussionCommentRemoved,
    removeDiscussionComment,
    replaceDiscussionComment,
} from '../tree';
import { commentFixture } from '../commentTestFixture';

const child = commentFixture({ id: 12, parent_id: 11 });
const root = commentFixture({ children: [child] });
const other = commentFixture({ id: 20 });
test('appends in native sibling order and deduplicates a repeated acknowledgement', () => {
    const initial = [root, other];
    const reply = commentFixture({ id: 13, parent_id: 11 });
    const result = appendDiscussionComment(initial, reply);
    expect(result[0]?.children.map((row) => row.id)).toEqual([12, 13]);
    expect(result[1]).toBe(other);
    expect(initial[0]?.children).toEqual([child]);
    expect(appendDiscussionComment(result, reply)).toBe(result);
    expect(
        appendDiscussionComment(result, commentFixture({ id: 30 })).map((row) => row.id),
    ).toEqual([11, 20, 30]);
});
test('a singular update preserves descendants and other branches', () => {
    const result = replaceDiscussionComment(
        [root, other],
        commentFixture({ content: '<p>Updated</p>' }),
    );
    expect(result[0]?.children).toBe(root.children);
    expect(result[0]?.content).toBe('<p>Updated</p>');
    expect(result[1]).toBe(other);
});
test('marks a deleted comment as a removed placeholder while keeping its replies', () => {
    const result = markDiscussionCommentRemoved([root, other], 11);
    expect(result[0]?.status).toBe('removed');
    expect(result[0]?.content).toBe('');
    expect(result[0]?.author_name).toBe('');
    expect(result[0]?.children.map((row) => row.id)).toEqual([12]);
    expect(result[1]).toBe(other);
    expect(markDiscussionCommentRemoved(result, 99)).toBe(result);
});
test('removes the selected subtree and retains unknown or foreign targets', () => {
    expect(removeDiscussionComment([root, other], 11)).toEqual([other]);
    expect(removeDiscussionComment([root, other], 12)[0]?.children).toEqual([]);
    const initial = [root];
    expect(replaceDiscussionComment(initial, commentFixture({ item_id: 99 }))).toBe(initial);
    expect(appendDiscussionComment(initial, commentFixture({ id: 13, parent_id: 99 }))).toBe(
        initial,
    );
    expect(removeDiscussionComment(initial, 99)).toBe(initial);
});
