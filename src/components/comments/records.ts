import { readCommentId } from '../../utils/commentIdentity';

export interface DiscussionComment {
    readonly id: number;
    readonly item_id: number;
    readonly user_id: number | null;
    readonly parent_id: number | null;
    readonly content: string;
    readonly type: string;
    readonly rating: number | null;
    readonly status: string;
    readonly date_created: string;
    readonly date_formatted: string;
    readonly author_name: string;
    readonly author_avatar_url: string;
    readonly children: readonly DiscussionComment[];
}
const invalid = (): never => {
    throw new Error('Invalid discussion response.');
};
const record = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const nullableId = (value: unknown): number | null => {
    if (value === null) return null;
    if (value === 0 || value === '0') return 0;
    return readCommentId(value) ?? invalid();
};
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const canonicalId = (value: unknown): boolean =>
    typeof value === 'number' && readCommentId(value) === value;
const rating = (value: unknown): number | null => {
    if (value === null) return null;
    const number =
        typeof value === 'string' && /^(?:0|[1-9]\d*)$/.test(value) ? Number(value) : value;
    return typeof number === 'number' && Number.isInteger(number) && number >= 0 && number <= 255
        ? number
        : invalid();
};
const avatar = (value: unknown): string => {
    if (typeof value !== 'string' || !value.trim()) return '';
    try {
        const url = new URL(value, window.location.origin);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password
            ? url.href
            : '';
    } catch {
        return '';
    }
};
function readRow(value: unknown, itemId: number): Omit<DiscussionComment, 'children'> {
    if (!record(value) || !canonicalId(itemId) || readCommentId(value.item_id) !== itemId)
        return invalid();
    return {
        id: readCommentId(value.id) ?? invalid(),
        item_id: itemId,
        user_id: nullableId(value.user_id),
        parent_id: nullableId(value.parent_id),
        content: text(value.content),
        type: text(value.type),
        rating: rating(value.rating),
        status: text(value.status),
        date_created: text(value.date_created),
        date_formatted: text(value.date_formatted),
        author_name: text(value.author_name),
        author_avatar_url: avatar(value.author_avatar_url),
    };
}

/** Validate the complete supported tree without recursion or silent truncation. */
export function readDiscussionTree(value: unknown, itemId: number): readonly DiscussionComment[] {
    if (!Array.isArray(value) || !canonicalId(itemId)) return invalid();
    const roots: DiscussionComment[] = [];
    const stack: Array<{ value: unknown; parent: number; target: DiscussionComment[] }> = [];
    for (let index = value.length - 1; index >= 0; index--)
        stack.push({ value: value[index], parent: 0, target: roots });
    const seen = new Set<number>();
    while (stack.length) {
        const frame = stack.pop();
        if (!frame || !record(frame.value) || !Array.isArray(frame.value.children))
            return invalid();
        const row = readRow(frame.value, itemId);
        if (
            (row.parent_id ?? 0) !== frame.parent ||
            !['approved', 'pending', 'removed'].includes(row.status) ||
            seen.has(row.id)
        )
            return invalid();
        seen.add(row.id);
        const node = { ...row, children: [] as DiscussionComment[] };
        frame.target.push(node);
        for (let index = frame.value.children.length - 1; index >= 0; index--) {
            stack.push({
                value: frame.value.children[index],
                parent: row.id,
                target: node.children,
            });
        }
    }
    return roots;
}

/** A singular postimage is not a replacement census of its existing children. */
export function readDiscussionPostimage(
    value: unknown,
    itemId: number,
    expected: {
        id?: number;
        parentId: number;
        userId?: number;
    },
): DiscussionComment {
    if (!record(value) || !Array.isArray(value.children) || value.children.length !== 0)
        return invalid();
    const row = readRow(value, itemId);
    if (
        (row.parent_id ?? 0) !== expected.parentId ||
        (expected.id !== undefined && row.id !== expected.id) ||
        (expected.userId !== undefined && row.user_id !== expected.userId)
    )
        return invalid();
    return { ...row, children: [] };
}
