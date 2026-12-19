import { expect, test } from '@jest/globals';
import { readItemDetailFields } from '../itemDetailFields';

test('preserves modern false hints ahead of legacy true and retains absent-capability compatibility', () => {
    expect(
        readItemDetailFields({
            capabilities: { share: false, edit: false },
            can_share: true,
            can_edit: true,
        }),
    ).toMatchObject({ canShare: false, canEdit: false });
    expect(readItemDetailFields({ can_share: true, can_edit: true })).toMatchObject({
        canShare: true,
        canEdit: true,
    });
    expect(readItemDetailFields({ capabilities: null, can_share: true })).toMatchObject({
        canShare: true,
    });
    expect(readItemDetailFields({ capabilities: { share: true, edit: true } })).toMatchObject({
        canShare: true,
        canEdit: true,
    });
});

test.each([[], true, 'yes', 1, { share: 'yes', edit: 1 }])(
    'does not promote malformed present capability hints: %p',
    (capabilities) => {
        const result = readItemDetailFields({ capabilities, can_share: false, can_edit: false });
        expect(result.canShare).toBe(false);
        expect(result.canEdit).toBe(false);
        expect(
            readItemDetailFields({ capabilities, can_share: true, can_edit: true }),
        ).toMatchObject({
            canShare: false,
            canEdit: false,
        });
    },
);

test('admits display cells without coercing objects or mutating the server projection', () => {
    const poison = {
        toString: () => {
            throw new Error('Unexpected object coercion.');
        },
    };
    const item = Object.freeze({ slug: poison, description: poison, visibility: poison });
    expect(readItemDetailFields(item)).toMatchObject({ slug: '', description: '', visibility: '' });
    const valid = Object.freeze({
        slug: 'a-title',
        description: '<p>Authorized text</p>',
        visibility: 'private',
    });
    expect(readItemDetailFields(valid)).toMatchObject(valid);
    expect(readItemDetailFields(null)).toEqual(readItemDetailFields({}));
});
