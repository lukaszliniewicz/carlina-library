import { expect, it } from '@jest/globals';
import { readModerationQueue } from '../moderationQueueModel';

const item = (patch: Record<string, unknown> = {}) => ({
    id: 17,
    parent_id: 0,
    status: 'pending',
    title: 'Pending title',
    slug: 'pending-title',
    description: '<p>Canonical description</p>',
    date_created: '2026-10-01 12:34:56',
    author_id: '37',
    submitter: null,
    ...patch,
});
const headers = (total = '1', pages = '1') => ({
    get: (name: string) =>
        name === 'X-WP-Total' ? total : name === 'X-WP-TotalPages' ? pages : null,
});

it('copies the consumed pending-root cells and never uses old rendered/date/submitter aliases', () => {
    const row = item({ date: 'wrong', author_name: 'wrong', excerpt: { rendered: 'wrong' } });
    const model = readModerationQueue([row], headers());
    row.title = 'Changed';
    expect(model).toEqual({
        items: [
            {
                id: 17,
                title: 'Pending title',
                slug: 'pending-title',
                description: '<p>Canonical description</p>',
                createdAt: '2026-10-01 12:34:56',
                ownerId: 37,
                submitterName: '',
            },
        ],
        total: 1,
        pages: 1,
    });
});
it('retains exact native submitter credit without confusing it with a bibliographic author', () => {
    expect(
        readModerationQueue(
            [item({ submitter: { id: 37, name: 'Account name', ignored: 'private' } })],
            headers(),
        ).items[0]?.submitterName,
    ).toBe('Account name');
    expect(
        readModerationQueue([item({ author_id: 0, description: null })], headers()).items[0]
            ?.description,
    ).toBe('');
});
it('admits native empty/count headers and does not pretend the first hundred rows exhaust the queue', () => {
    expect(readModerationQueue([], headers('0', '0'))).toEqual({ items: [], total: 0, pages: 1 });
    expect(readModerationQueue([item()], headers('101', '2')).pages).toBe(2);
});
it.each([
    null,
    {},
    [item(), null],
    [item(), item()],
    Array(101).fill(item()),
    [item({ status: 'publish' })],
    [item({ parent_id: 2 })],
    [item({ id: '17' })],
    [item({ title: { rendered: 'Legacy title' } })],
    [item({ author_id: '37junk' })],
    [item({ description: {} })],
    [item({ date_created: undefined, date: '2026-10-01' })],
    [item({ submitter: undefined })],
    [item({ submitter: { id: 38, name: 'Another account' } })],
    [item({ submitter: { id: 37, name: {} } })],
])('refuses malformed, non-pending or mismatched rows as a whole: %p', (value) => {
    expect(() => readModerationQueue(value, headers())).toThrow('Invalid pending-submission page');
});
