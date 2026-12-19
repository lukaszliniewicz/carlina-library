import { expect, test } from '@jest/globals';
import { readQuickFilterFailure, readQuickFilterState } from '../quickFilterRecords';

const state = {
    schema_version: 1,
    revision: 'a'.repeat(64),
    enabled: false,
    filters: [
        { label: 'Books', icon: 'book', params: { type: 'book', language: 'en', custom: 'kept' } },
    ],
};

test('configuration admission preserves false, order, empty and unknown parameter keys', () => {
    const input = { ...state, filters: [...state.filters, { label: '', icon: '', params: {} }] };
    expect(readQuickFilterState(input)).toEqual(input);
    expect(readQuickFilterState(input)).not.toBe(input);
    const params: unknown = JSON.parse('{"0":"value","__proto__":"retained"}');
    const admitted = readQuickFilterState({ ...state, filters: [{ label: '', icon: '', params }] });
    expect(JSON.stringify(admitted?.filters)).toContain('"__proto__":"retained"');
    expect(JSON.stringify(admitted?.filters)).toContain('"0":"value"');
    expect(JSON.stringify(admitted?.filters)).not.toContain('draft-row');
});

test.each([
    [],
    { filters: [] },
    { ...state, schema_version: 2 },
    { ...state, enabled: '0' },
    { ...state, revision: 'A'.repeat(64) },
    { ...state, revision: 'a'.repeat(63) },
    { ...state, filters: [undefined] },
    { ...state, filters: new Array(1) },
    { ...state, filters: [{ label: 'A', icon: '', params: [] }] },
    { ...state, filters: [{ label: 'A', icon: '', params: { type: 1 } }] },
    { ...state, filters: [{ label: 'A', icon: '', params: {}, extra: true }] },
])('malformed or legacy configuration cannot become an empty replacement: %#', (input) => {
    expect(readQuickFilterState(input)).toBeNull();
});

test('only a complete cache-failure acknowledgment can claim known-written state', () => {
    const failure = {
        code: 'quick_filters_committed_cache_failed',
        data: { status: 500, configuration_written: true, state },
    };
    expect(readQuickFilterFailure(failure)).toEqual({ kind: 'saved-cache-failed', state });
    for (const data of [
        { status: 500, state },
        { status: 500, configuration_written: 'true', state },
        { status: 200, configuration_written: true, state },
        { status: 500, configuration_written: true, state: {} },
        { ...failure.data, raw_sql: 'private' },
    ])
        expect(readQuickFilterFailure({ ...failure, data })).toEqual({ kind: 'unconfirmed' });
    expect(
        readQuickFilterFailure({ code: 'quick_filters_principal_changed', data: { status: 403 } }),
    ).toEqual({ kind: 'principal' });
    expect(
        readQuickFilterFailure({ code: 'quick_filters_principal_changed', data: { status: 500 } }),
    ).toEqual({ kind: 'unconfirmed' });
});
