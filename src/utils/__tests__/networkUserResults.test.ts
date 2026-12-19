import { describe, expect, it } from '@jest/globals';
import { readNetworkPreview, readNetworkUserResults } from '../networkUserResults';
const row = { id: '12', label: 'Linked 李', value: 'Linked 李', avatar: false };
describe('linked-user result admission', () => {
    it('uses the actual endpoint label and canonicalizes its identity', () => {
        expect(readNetworkUserResults([{ ...row, name: 'Unconsumed alternate' }])).toEqual([
            { id: 12, name: 'Linked 李', avatar: '' },
        ]);
        expect(readNetworkUserResults([])).toEqual([]);
    });
    it('normalizes protocol-relative avatars as HTTPS URLs', () => {
        expect(
            readNetworkUserResults([{ ...row, avatar: '//avatar.example.test/picture' }]),
        ).toEqual([{ id: 12, name: 'Linked 李', avatar: 'https://avatar.example.test/picture' }]);
    });
    it.each([
        null,
        {},
        new Array(1),
        Array.from({ length: 11 }, (_, index) => ({ ...row, id: index + 1 })),
        [{ ...row, label: undefined }],
        [{ ...row, label: '' }],
        [{ ...row, id: '012' }],
        [{ ...row, id: 0 }],
        [{ ...row, avatar: 'https://user:secret@example.invalid/a' }],
        [{ ...row, avatar: '//user:secret@example.invalid/a' }],
        [{ ...row, avatar: '///avatar.example.test/picture' }],
        [row, { ...row, id: 12 }],
    ])('refuses an incomplete, ambiguous or unsafe whole page: %p', (raw) => {
        expect(() => readNetworkUserResults(raw)).toThrow();
    });
    it('keeps an optional preview unavailable for any malformed/ambiguous page', () => {
        expect(readNetworkPreview([{ ...row, avatar: 'https://example.invalid/a.jpg' }], 12)).toBe(
            'https://example.invalid/a.jpg',
        );
        expect(
            readNetworkPreview(
                [
                    { ...row, avatar: 'javascript:bad' },
                    { ...row, avatar: 'https://example.invalid/b.jpg' },
                ],
                12,
            ),
        ).toBe('');
    });
});
