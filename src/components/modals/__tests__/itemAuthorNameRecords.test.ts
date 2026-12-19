import { expect, test } from '@jest/globals';
import { readAuthorAlias, readAuthorAliases } from '../authorProfileDraft';
import {
    readAddedAuthorAlias,
    readAuthorAliasFailure,
    readItemAuthorAliases,
} from '../itemAuthorNameRecords';
import { authorProfileRow } from '../test-fixtures/authorProfileFixtures';

test('single and list alias admission keep empty and opaque stored types', () => {
    const aliases = [
        { name: '', type: '' },
        { name: 'Old name', type: 'legacy-kind-v9' },
    ];
    expect(readAuthorAlias(aliases[1])).toEqual({ name: 'Old name', type: 'legacy-kind-v9' });
    expect(readAuthorAliases(aliases)).toEqual(aliases);
});

test.each<[string, unknown]>([
    ['absent', undefined],
    ['failed', null],
    ['not a list', {}],
    ['sparse', new Array(1)],
    ['missing type', [{ name: 'A' }]],
    ['coerced name', [{ name: 0, type: 'pseudonym' }]],
])('alias lists reject %s data', (_label, raw) => {
    expect(() => readAuthorAliases(raw)).toThrow();
});

test.each([41, '41'])('profile aliases admit canonical native identity %p', (id) => {
    expect(readItemAuthorAliases(authorProfileRow({ id }), 41, 'author-41')).toEqual([
        { name: 'An earlier name', type: 'former-name-v9' },
    ]);
});

test.each([{ id: 42 }, { id: '041' }, { slug: 'replacement' }, { aliases: null }])(
    'profile aliases reject target or projection drift %p',
    (change) => {
        expect(() => readItemAuthorAliases(authorProfileRow(change), 41, 'author-41')).toThrow();
    },
);

const alias = { name: 'Canonical saved name', type: 'pseudonym' };
const acknowledgement = () => ({
    author: authorProfileRow({ id: '41', aliases: [alias] }),
    alias,
    created: true,
});

test.each([true, false])(
    'an addition admits its exact persisted alias with created=%p',
    (created) => {
        expect(readAddedAuthorAlias({ ...acknowledgement(), created }, 41)).toEqual({
            alias,
            created,
        });
    },
);

test.each<[string, unknown]>([
    ['plain profile', authorProfileRow()],
    [
        'wrong author',
        { ...acknowledgement(), author: authorProfileRow({ id: 42, aliases: [alias] }) },
    ],
    ['missing persisted alias', { ...acknowledgement(), author: authorProfileRow() }],
    ['malformed alias', { ...acknowledgement(), alias: { name: 'A' } }],
    ['blank alias', { ...acknowledgement(), alias: { name: '', type: '' } }],
    ['coerced result', { ...acknowledgement(), created: 1 }],
    ['missing result', { ...acknowledgement(), created: undefined }],
])('an addition rejects %s acknowledgement', (_label, raw) => {
    expect(() => readAddedAuthorAlias(raw, 41)).toThrow();
});

test.each<[unknown, number, ReturnType<typeof readAuthorAliasFailure>]>([
    [{ code: 'rest_author_alias_invalid', data: { status: 400 } }, 400, 'validation'],
    [{ code: 'rest_author_aliases_state_unavailable', data: { status: 503 } }, 503, 'unavailable'],
    [{ code: 'rest_author_alias_principal_changed', data: { status: 403 } }, 403, 'session'],
    [{ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 403, 'session'],
    [{ code: 'rest_author_alias_target_changed', data: { status: 409 } }, 409, 'target'],
    [{ code: 'rest_author_alias_identity_required', data: { status: 400 } }, 400, 'target'],
    [{ code: 'rest_author_alias_invalid', data: { status: 500 } }, 500, 'unconfirmed'],
    [{ code: 'rest_author_alias_invalid', data: { status: '400' } }, 400, 'unconfirmed'],
    [{ code: 'rest_author_alias_principal_changed', data: { status: 500 } }, 500, 'unconfirmed'],
    [{ code: 'rest_author_alias_invalid', data: { status: 400 } }, 500, 'unconfirmed'],
    [{ code: 'rest_author_aliases_state_unavailable', data: { status: 503 } }, 500, 'unconfirmed'],
    [{ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 401, 'unconfirmed'],
    [new Error('Transport failed'), 500, 'unconfirmed'],
])('classifies native failure %p over HTTP %i as %s', (raw, status, expected) => {
    expect(readAuthorAliasFailure(raw, status)).toBe(expected);
});
