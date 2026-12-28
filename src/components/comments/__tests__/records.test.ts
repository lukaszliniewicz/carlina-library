import { expect, test } from '@jest/globals';
import { readDiscussionPostimage, readDiscussionTree } from '../records';
import { commentFixture } from '../commentTestFixture';

test('admits native scalar identities and preserves ordered approved hierarchy without unused fields', () => {
    const child = {
        ...commentFixture({ id: 12, parent_id: 11 }),
        id: '12',
        item_id: '23',
        user_id: null,
        rating: '0',
    };
    const result = readDiscussionTree(
        [
            {
                ...commentFixture(),
                id: '11',
                parent_id: null,
                children: [child],
                private_unused: 'omitted',
            },
        ],
        23,
    );
    expect(result).toEqual([
        commentFixture({
            parent_id: null,
            children: [commentFixture({ id: 12, parent_id: 11, user_id: null })],
        }),
    ]);
    expect(result[0]).not.toHaveProperty('private_unused');
    expect(readDiscussionTree([], 23)).toEqual([]);
});

test('admits a removed placeholder so its replies stay in the tree', () => {
    const result = readDiscussionTree(
        [
            commentFixture({
                status: 'removed',
                user_id: 0,
                content: '',
                author_name: '',
                children: [commentFixture({ id: 12, parent_id: 11 })],
            }),
        ],
        23,
    );
    expect(result[0]?.status).toBe('removed');
    expect(result[0]?.children.map((row) => row.id)).toEqual([12]);
});

test.each(
    [
        [commentFixture({ item_id: 24 })],
        [commentFixture({ status: 'spam' })],
        [commentFixture({ parent_id: 12 })],
        [commentFixture(), commentFixture()],
        [commentFixture({ children: [commentFixture({ id: 12, parent_id: 99 })] })],
        [
            commentFixture({
                children: [
                    commentFixture({ id: 12, parent_id: 11 }),
                    commentFixture({ id: 12, parent_id: 11 }),
                ],
            }),
        ],
        [commentFixture({ rating: 256 })],
        [{ ...commentFixture(), content: [] }],
        new Array(1),
    ].map((tree) => [tree]),
)('rejects an entire malformed, foreign or duplicate tree %#', (tree) => {
    expect(() => readDiscussionTree(tree, 23)).toThrow('Invalid discussion response.');
});

test('keeps a comment that waits for approval in its place', () => {
    const [root] = readDiscussionTree(
        [
            commentFixture({
                children: [commentFixture({ id: 12, parent_id: 11, status: 'pending' })],
            }),
        ],
        23,
    );
    expect(root?.children[0]).toMatchObject({
        id: 12,
        status: 'pending',
        content: '<p>A synthetic comment.</p>',
    });
});

test('rejects a cyclic object and traverses a deeply nested finite tree without recursion', () => {
    const children: unknown[] = [];
    const cyclic = { ...commentFixture(), children };
    children.push(cyclic);
    expect(() => readDiscussionTree([cyclic], 23)).toThrow();
    let root = commentFixture({ id: 2000, parent_id: 1999 });
    for (let id = 1999; id >= 1; id--)
        root = commentFixture({ id, parent_id: id - 1, children: [root] });
    const decoded = readDiscussionTree([root], 23);
    let node = decoded[0];
    let count = 0;
    while (node) {
        count++;
        node = node.children[0];
    }
    expect(count).toBe(2000);
});

test.each([
    undefined,
    false,
    'javascript:invalid',
    'https://user:secret@example.invalid/avatar.png',
])('uses an absent avatar instead of an external fallback (%s)', (avatar) => {
    const result = readDiscussionTree([{ ...commentFixture(), author_avatar_url: avatar }], 23);
    expect(result[0]?.author_avatar_url).toBe('');
});

test('singular responses reprove item, parent, identity and create principal without replacing descendants', () => {
    expect(readDiscussionPostimage(commentFixture(), 23, { parentId: 0, userId: 7 })).toEqual(
        commentFixture(),
    );
    for (const expected of [
        { parentId: 12 },
        { parentId: 0, id: 12 },
        { parentId: 0, userId: 8 },
    ]) {
        expect(() => readDiscussionPostimage(commentFixture(), 23, expected)).toThrow();
    }
    expect(() =>
        readDiscussionPostimage(
            commentFixture({ children: [commentFixture({ id: 12, parent_id: 11 })] }),
            23,
            { parentId: 0 },
        ),
    ).toThrow();
});
