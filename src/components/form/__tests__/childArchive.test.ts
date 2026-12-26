import { expect, test } from '@jest/globals';
import { readChildArchiveOrder, readChildArchivePage } from '../childArchive';
import {
    childArchiveAcknowledgement as acknowledgement,
    childArchiveResponse as response,
    childArchiveRow as row,
} from '../test-fixtures/childArchiveFixtures';

const read = (value = response()) => readChildArchivePage(value, 9, 'issue', 1);

test('copies current native fields, signed string orders and exact item operation flags', () => {
    const source = row(11, {
        menu_order: '-2',
        capabilities: { edit: false },
        can_edit: true,
        status: 'draft',
    });
    const model = read(response([source], { 'X-WP-Total': '1', 'X-WP-TotalPages': '1' }));
    source.title = 'Later raw mutation';
    expect(model.items).toEqual([
        {
            id: 11,
            title: 'Child 11',
            date: '2026',
            volume: '',
            number: '',
            menuOrder: -2,
            canEdit: false,
            status: 'draft',
        },
    ]);
    expect(Object.isFrozen(model.items[0])).toBe(true);
    expect(read(response([], { 'X-WP-Total': '0', 'X-WP-TotalPages': '0' })).items).toEqual([]);
});

test.each([
    {},
    { 'X-WP-Total': '2' },
    { 'X-WP-Total': '02', 'X-WP-TotalPages': '1' },
    { 'X-WP-Total': '2', 'X-WP-TotalPages': '0' },
    { 'X-WP-Total': '101', 'X-WP-TotalPages': '1' },
    { 'X-WP-Total': '3', 'X-WP-TotalPages': '1' },
    { 'X-WP-Total': '9007199254740992', 'X-WP-TotalPages': '1' },
])('missing or inconsistent native census %j never becomes a partial archive', (headers) => {
    expect(() => read(response(undefined, headers))).toThrow();
});

test.each([
    { id: '11' },
    { parent_id: 10 },
    { title: null },
    { status: 'private' },
    { status: null },
    { date_display: null },
    { menu_order: true },
    { menu_order: '01' },
    { menu_order: 2147483648 },
    { menu_order: '-0' },
    { menu_order: 0.5 },
    { capabilities: { edit: 'yes' } },
    { capabilities: undefined, can_edit: true },
    { terms: [] },
    { terms: { type: [{ slug: 'chapter' }] } },
])('malformed or foreign consumed row %j holds the archive', (fields) => {
    expect(() => read(response([row(11, fields), row(12)]))).toThrow();
});

test('an expected status refuses a foreign or fallback status row', () => {
    expect(() => readChildArchivePage(response([row(11)]), 9, 'issue', 1, 'draft')).toThrow();
    const draft = readChildArchivePage(
        response([row(11, { status: 'draft' })], { 'X-WP-Total': '1', 'X-WP-TotalPages': '1' }),
        9,
        'issue',
        1,
        'draft',
    );
    expect(draft.items[0]?.status).toBe('draft');
});

test('duplicate IDs and unstable native order/ties are refused', () => {
    expect(() => read(response([row(11), row(11)]))).toThrow();
    expect(() => read(response([row(12), row(11)]))).toThrow();
    expect(() =>
        read(response([row(11, { menu_order: 2 }), row(12, { menu_order: 1 })])),
    ).toThrow();
});

test('only complete exact native stored tuples acknowledge the proposed order', () => {
    const model = read();
    const proposed = [model.items[1]!, model.items[0]!];
    expect(
        readChildArchiveOrder(acknowledgement(), 9, proposed).map((item) => [
            item.id,
            item.menuOrder,
        ]),
    ).toEqual([
        [12, 1],
        [11, 2],
    ]);
    for (const value of [
        { message: 'Order saved.' },
        acknowledgement([11, 12]),
        acknowledgement([12, 11], 10),
        acknowledgement([12]),
        {
            items: [
                { id: 12, parent_id: 9, menu_order: '1' },
                { id: 11, parent_id: 9, menu_order: 2 },
            ],
        },
        {
            items: [
                { id: 12, parent_id: 9, menu_order: 0 },
                { id: 11, parent_id: 9, menu_order: 2 },
            ],
        },
    ])
        expect(() => readChildArchiveOrder(value, 9, proposed)).toThrow();
});
