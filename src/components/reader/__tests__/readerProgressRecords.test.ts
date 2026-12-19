import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import {
    checkReaderProgressAcknowledgement,
    readerProgressStorageKey,
    readReaderProgressResponse,
    recoverReaderProgress,
    type PendingReaderProgress,
} from '../readerProgressRecords';

const context = { userId: 77, itemId: 1, versionId: 2 };
const now = Date.parse('2026-10-16T12:00:00Z');
const pending = (extra: Record<string, unknown> = {}) => ({
    item_id: 1,
    version_id: 2,
    format: 'pdf',
    locator: { page: 8 },
    progress_percent: 8,
    observed_at: now - 1000,
    ...extra,
});
const row = (extra: Record<string, unknown> = {}) => ({
    id: 3,
    user_id: 77,
    item_id: 1,
    version_id: 2,
    format: 'pdf',
    locator: { page: 8 },
    progress_percent: 8,
    last_read_at: '2026-10-16 13:00:00',
    created_at: '2026-10-16 13:00:00',
    updated_at: '2026-10-16 13:00:00',
    updated_at_epoch: now / 1000 - 3600,
    ...extra,
});
const store = (value: unknown) =>
    sessionStorage.setItem(readerProgressStorageKey(context), JSON.stringify(value));
const saved = (extra: Record<string, unknown> = {}) =>
    readReaderProgressResponse(row(extra), context);

beforeEach(() => sessionStorage.clear());
afterEach(() => {
    jest.restoreAllMocks();
});

test('admits a native contextual row, raw opaque locator and healthy absence', () => {
    const locator = { cfi: 'synthetic', extension: [false, null] };
    expect(saved({ locator })?.locator).toBe(locator);
    expect(readReaderProgressResponse(null, context)).toBeNull();
});

test('normalizes an omitted server epoch to an explicit unknown without enabling recovery', () => {
    const response = row();
    Reflect.deleteProperty(response, 'updated_at_epoch');
    const admitted = readReaderProgressResponse(response, context);
    if (!admitted) throw new Error('Expected the contextual server row');
    expect(Object.hasOwn(admitted, 'updated_at_epoch')).toBe(true);
    expect(admitted.updated_at_epoch).toBeUndefined();
    store(pending());
    expect(recoverReaderProgress(context, admitted, now)).toBe(admitted);
});

test.each([
    ['wrong principal', row({ user_id: 78 })],
    ['missing principal', row({ user_id: undefined })],
    ['wrong item', row({ item_id: 8 })],
    ['wrong version', row({ version_id: 8 })],
    ['item-only version', row({ version_id: 0 })],
    ['string identity', row({ id: '3' })],
    ['wrong envelope', [row()]],
    ['false absence', false],
    ['missing response', undefined],
    ['invalid percent', row({ progress_percent: Infinity })],
    ['out-of-range percent', row({ progress_percent: 101 })],
    ['invalid epoch', row({ updated_at_epoch: '123' })],
])('rejects %s at the response boundary', (_label, response) => {
    expect(() => readReaderProgressResponse(response, context)).toThrow();
});

test.each([null, false, 0, 'opaque', ['cfi'], { page_number: 8 }])(
    'recovers admitted opaque locator %p without truthiness or alias conversion',
    (locator) => {
        store(pending({ locator }));
        expect(recoverReaderProgress(context, null, now)?.locator).toEqual(locator);
    },
);

test('recovery uses server epoch rather than interpreting site-local text as UTC', () => {
    store(pending());
    const server = saved();
    expect(recoverReaderProgress(context, server, now)).toMatchObject({
        id: 3,
        locator: { page: 8 },
        updated_at: '',
    });
    expect(recoverReaderProgress(context, saved({ updated_at_epoch: now / 1000 }), now)).toEqual(
        saved({ updated_at_epoch: now / 1000 }),
    );
});

test.each([null, undefined])('unknown server epoch %p keeps the server row', (epoch) => {
    store(pending());
    const server = saved({ updated_at_epoch: epoch });
    expect(recoverReaderProgress(context, server, now)).toBe(server);
    expect(sessionStorage.getItem(readerProgressStorageKey(context))).not.toBeNull();
});

test.each([
    { item_id: 9 },
    { version_id: 9 },
    { format: 'video' },
    { progress_percent: '8' },
    { progress_percent: -1 },
    { progress_percent: 101 },
    { observed_at: 'now' },
    { observed_at: now + 1 },
    { observed_at: now - 86400000 },
    { locator: undefined },
])('rejects invalid recovery fields %p without modifying storage', (extra) => {
    store(pending(extra));
    const before = sessionStorage.getItem(readerProgressStorageKey(context));
    const server = saved();
    expect(recoverReaderProgress(context, server, now)).toBe(server);
    expect(sessionStorage.getItem(readerProgressStorageKey(context))).toBe(before);
});

test('recovery is isolated by principal, item and version', () => {
    store(pending());
    expect(recoverReaderProgress({ ...context, userId: 78 }, null, now)).toBeNull();
    expect(recoverReaderProgress({ ...context, itemId: 9 }, null, now)).toBeNull();
    expect(recoverReaderProgress({ ...context, versionId: 9 }, null, now)).toBeNull();
    expect(readerProgressStorageKey({ ...context, userId: 0 })).toBe('');
});

test('unavailable or malformed tab storage does not block server progress', () => {
    const server = saved();
    sessionStorage.setItem(readerProgressStorageKey(context), '{bad');
    expect(recoverReaderProgress(context, server, now)).toBe(server);
    jest.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
        throw new Error('synthetic blocked storage');
    });
    expect(recoverReaderProgress(context, server, now)).toBe(server);
});

const write: PendingReaderProgress = {
    item_id: 1,
    version_id: 2,
    format: 'pdf',
    locator: { page: 8 },
    progress_percent: 8.1234,
    observed_at: now,
};
test('acknowledges only matching native response fields, allowing SQL decimal precision', () => {
    expect(() =>
        checkReaderProgressAcknowledgement(row({ progress_percent: 8.12 }), context, write),
    ).not.toThrow();
});
test('a nonfinite pending percentage cannot turn an invalid difference into success', () => {
    expect(() =>
        checkReaderProgressAcknowledgement(row({ progress_percent: 0 }), context, {
            ...write,
            progress_percent: NaN,
        }),
    ).toThrow('Invalid pending reader progress.');
});
test.each([
    {},
    null,
    row({ user_id: 78 }),
    row({ item_id: 9 }),
    row({ version_id: 9 }),
    row({ format: 'epub' }),
    row({ locator: { page: 7 } }),
    row({ progress_percent: 8.13 }),
])('retains an unconfirmed save on response %p', (response) => {
    expect(() => checkReaderProgressAcknowledgement(response, context, write)).toThrow();
});
