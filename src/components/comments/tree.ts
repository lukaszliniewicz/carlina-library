import type { DiscussionComment } from './records';

interface Frame {
    node: DiscussionComment;
    list: readonly DiscussionComment[];
    index: number;
    parent: Frame | null;
}
function find(roots: readonly DiscussionComment[], id: number): Frame | null {
    const stack: Frame[] = [];
    for (let index = roots.length - 1; index >= 0; index--) {
        const node = roots[index];
        if (node) stack.push({ node, list: roots, index, parent: null });
    }
    while (stack.length) {
        const frame = stack.pop();
        if (!frame) return null;
        if (frame.node.id === id) return frame;
        for (let index = frame.node.children.length - 1; index >= 0; index--) {
            const node = frame.node.children[index];
            if (node) stack.push({ node, list: frame.node.children, index, parent: frame });
        }
    }
    return null;
}
function replace(
    frame: Frame,
    replacement: DiscussionComment | null,
): readonly DiscussionComment[] {
    let current = frame;
    let result = current.list.slice();
    result.splice(current.index, 1, ...(replacement ? [replacement] : []));
    while (current.parent) {
        const parent = current.parent;
        const updated = { ...parent.node, children: result };
        result = parent.list.slice();
        result[parent.index] = updated;
        current = parent;
    }
    return result;
}
/** Project checked server acknowledgements only; these functions perform no writes. */
export function appendDiscussionComment(
    roots: readonly DiscussionComment[],
    comment: DiscussionComment,
): readonly DiscussionComment[] {
    if (find(roots, comment.id)) return roots;
    if (!comment.parent_id) return [...roots, comment];
    const parent = find(roots, comment.parent_id);
    return parent
        ? replace(parent, { ...parent.node, children: [...parent.node.children, comment] })
        : roots;
}
export function replaceDiscussionComment(
    roots: readonly DiscussionComment[],
    comment: DiscussionComment,
): readonly DiscussionComment[] {
    const existing = find(roots, comment.id);
    if (
        !existing ||
        existing.node.item_id !== comment.item_id ||
        (existing.node.parent_id ?? 0) !== (comment.parent_id ?? 0)
    )
        return roots;
    return replace(existing, { ...comment, children: existing.node.children });
}
export function removeDiscussionComment(
    roots: readonly DiscussionComment[],
    id: number,
): readonly DiscussionComment[] {
    const existing = find(roots, id);
    return existing ? replace(existing, null) : roots;
}
/** Keep a deleted comment's replies by projecting the server's removed placeholder. */
export function markDiscussionCommentRemoved(
    roots: readonly DiscussionComment[],
    id: number,
): readonly DiscussionComment[] {
    const existing = find(roots, id);
    if (!existing) return roots;
    return replace(existing, {
        ...existing.node,
        user_id: 0,
        content: '',
        status: 'removed',
        author_name: '',
        author_avatar_url: '',
        rating: 0,
    });
}
