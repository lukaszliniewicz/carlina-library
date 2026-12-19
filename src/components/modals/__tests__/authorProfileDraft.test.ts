import { describe, expect, it } from '@jest/globals';
import {
    authorProfilePayload,
    createAuthorProfileDraft,
    isAuthorNameValidationFailure,
    readAuthorProfileDraft,
    readAuthorProfileResult,
    readProfilePhoto,
} from '../authorProfileDraft';
import { readNetworkPreview, readNetworkUserSelection } from '../../../utils/networkUserResults';
import { authorProfileRow } from '../test-fixtures/authorProfileFixtures';
import { authorRow } from '../test-fixtures/bookLookupFixtures';

describe('complete canonical author edit draft', () => {
    it('keeps a supplied name literal without guessing structured names', () => {
        const name = 'de la Cruz, 李; a collective';
        const draft = createAuthorProfileDraft(name);
        expect(draft.simpleName).toBe(name);
        expect(draft.useStructured).toBe(false);
        expect(Object.values(draft.struct).every((field) => field === '')).toBe(true);
        expect(authorProfilePayload(draft).name).toBe(name);
    });

    it('preserves stored structured names, opaque alias types, empty values and canonical biography', () => {
        const raw = authorProfileRow({
            is_structured: true,
            first_name: '李',
            last_name: 'Doe',
            aliases: [
                { name: '', type: '' },
                { name: 'Alias', type: 'former-name-v9' },
            ],
            photo_path: 'authors/local-photo.jpg',
            photo_url: false,
        });
        const draft = readAuthorProfileDraft(raw, 'author-41');
        expect(draft.identity).toEqual({ id: 41, slug: 'author-41' });
        expect(draft.struct.first_name).toBe('李');
        expect(draft.photoUrl).toBeUndefined();
        expect(authorProfilePayload(draft)).toMatchObject({
            name: raw.name,
            bio: raw.bio,
            aliases: raw.aliases,
            is_structured: true,
            first_name: '李',
            last_name: 'Doe',
            photo_id: 0,
            photo_path: 'authors/local-photo.jpg',
        });
        expect(
            readAuthorProfileDraft(authorProfileRow({ aliases: [] }), 'author-41').aliases,
        ).toEqual([]);
    });

    it.each([
        ['missing aliases', { aliases: undefined }],
        ['failed aliases', { aliases: null }],
        ['sparse aliases', { aliases: new Array(1) }],
        ['malformed alias', { aliases: [{ name: 'A' }] }],
        ['coerced alias', { aliases: [{ name: 0, type: 'pseudonym' }] }],
        ['wrong slug', { slug: 'another-author' }],
        ['non-native identity', { id: '41' }],
        ['zero identity', { id: 0 }],
        ['missing name', { name: undefined }],
        ['missing canonical bio', { bio: undefined }],
        ['coerced boolean', { override_bio: '0' }],
        ['missing structured field', { first_name: undefined }],
        ['unknown entity', { entity_type: 'other' }],
        ['unknown type', { author_type: 'legacy' }],
        ['coerced linked identity', { network_user_id: '3' }],
        ['unsafe photo', { photo_url: 'javascript:bad' }],
        ['unsafe avatar', { network_user_avatar: 'https://user:secret@example.invalid/a' }],
    ])('rejects %s before producing any editable draft', (_label, changes) => {
        expect(() => readAuthorProfileDraft(authorProfileRow(changes), 'author-41')).toThrow();
    });

    it('admits a name needing repair and unavailable optional provider images', () => {
        const draft = readAuthorProfileDraft(
            authorProfileRow({ name: '', photo_url: null, network_user_avatar: false }),
            'author-41',
        );
        expect(draft.simpleName).toBe('');
        expect(draft.networkPhotoPreview).toBe('');
    });

    it('requires the loaded identity in a save acknowledgement while preserving admitted public detail fields', () => {
        const saved = { ...authorRow('Renamed', '41'), slug: 'renamed', bio: 'Saved biography' };
        expect(readAuthorProfileResult(saved, 41)).toMatchObject({
            id: 41,
            slug: 'renamed',
            bio: 'Saved biography',
        });
        expect(() => readAuthorProfileResult(saved, 42)).toThrow();
        expect(() =>
            readAuthorProfileResult({ code: 'db_error', data: { status: 500 } }, 41),
        ).toThrow();
        expect(() => readAuthorProfileResult({ ...saved, name: '' }, 41)).toThrow();
    });
});

describe('optional author media and pre-write refusal admission', () => {
    it('admits a selected user atomically and matches native/string IDs in optional previews', () => {
        expect(readNetworkUserSelection({ id: '12', label: 'Linked user', avatar: null })).toEqual({
            id: 12,
            name: 'Linked user',
            avatar: '',
        });
        expect(() =>
            readNetworkUserSelection({ id: 12, label: 'User', avatar: 'data:image/png,unsafe' }),
        ).toThrow();
        expect(
            readNetworkPreview(
                [{ id: '12', label: 'User', avatar: 'https://example.invalid/avatar.jpg' }],
                12,
            ),
        ).toBe('https://example.invalid/avatar.jpg');
        expect(readNetworkPreview([{ id: 12, label: 'User', avatar: false }], 12)).toBe('');
        expect(
            readNetworkPreview(
                [
                    { id: 12, label: 'User', avatar: 'https://example.invalid/a' },
                    { id: '12', label: 'User', avatar: 'https://example.invalid/b' },
                ],
                12,
            ),
        ).toBe('');
        expect(readNetworkPreview({ error: 'private detail' }, 12)).toBe('');
    });
    it('preserves current photo references and rejects invalid selection pairs', () => {
        expect(readProfilePhoto(19, 'https://example.invalid/photo')).toEqual({
            photoId: 19,
            photoUrl: 'https://example.invalid/photo',
        });
        expect(readProfilePhoto('authors/photo.jpg', '')).toEqual({
            photoId: 'authors/photo.jpg',
            photoUrl: undefined,
        });
        expect(() => readProfilePhoto(0, 'https://example.invalid/photo')).toThrow();
        expect(() => readProfilePhoto(19, 'javascript:bad')).toThrow();
    });
    it('allows a new save attempt only for the known pre-write name refusal', () => {
        expect(
            isAuthorNameValidationFailure({
                code: 'rest_author_name_required',
                data: { status: 400 },
            }),
        ).toBe(true);
        for (const value of [
            null,
            {},
            { code: 'rest_author_name_required', data: { status: '400' } },
            { code: 'db_error', data: { status: 500 } },
            { code: 'photo_conflict', data: { status: 409 } },
        ]) {
            expect(isAuthorNameValidationFailure(value)).toBe(false);
        }
    });
});
