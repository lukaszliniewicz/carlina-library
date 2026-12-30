import { expect, test } from '@jest/globals';
import { readAuthorProfileRecord } from '../records';

const profile = { id: '7', name: 'Printed author name', slug: 'printed-author' };

test.each([undefined, null, false])(
    'admits the public profile with an unavailable avatar (%s)',
    (photo) => {
        const result = readAuthorProfileRecord({ ...profile, photo_url: photo });
        expect(result).toEqual({
            id: 7,
            name: 'Printed author name',
            slug: 'printed-author',
            photo_url: '',
            bio: '',
            photo_credit: null,
            bio_credit: null,
            network_user_link: '',
            network_profile_url: '',
            identifiers: [],
        });
    },
);

test('projects only consumed fields and preserves formatted bio and admitted links', () => {
    const result = readAuthorProfileRecord({
        ...profile,
        author_type: 'network',
        photo_url: 'https://images.example.invalid/photo.jpg',
        bio: '<p>A formatted <em>biography</em>.</p>',
        network_user_link: 'https://example.invalid/member/printed-author/',
        network_profile_url: 'https://example.invalid/author/printed-author/',
        network_user_id: 19,
        identifiers: [{ scheme: 'viaf', value: '1', url: 'https://viaf.org/viaf/1' }],
        internal_metadata: 'unused',
    });
    expect(result.bio).toBe('<p>A formatted <em>biography</em>.</p>');
    expect(result.network_user_link).toBe('https://example.invalid/member/printed-author/');
    expect(result.network_profile_url).toBe('https://example.invalid/author/printed-author/');
    expect(result.identifiers).toEqual([{ scheme: 'viaf', url: 'https://viaf.org/viaf/1' }]);
    expect(Object.keys(result).sort()).toEqual([
        'author_type',
        'bio',
        'bio_credit',
        'id',
        'identifiers',
        'name',
        'network_profile_url',
        'network_user_link',
        'photo_credit',
        'photo_url',
        'slug',
    ]);
});

test.each([
    { label: 'zero ID', fields: { id: 0 } },
    { label: 'empty name', fields: { name: '' } },
    { label: 'non-text bio', fields: { bio: 42 } },
    {
        label: 'non-text photo',
        fields: { photo_url: { url: 'https://example.invalid/photo.jpg' } },
    },
    { label: 'invalid photo URL', fields: { photo_url: 'not a URL' } },
    { label: 'invalid link protocol', fields: { network_user_link: 'javascript:invalid' } },
    {
        label: 'credential-bearing link',
        fields: { network_profile_url: 'https://user:password@example.invalid/profile' },
    },
    {
        label: 'non-text link',
        fields: { network_user_link: { href: 'https://example.invalid/profile' } },
    },
    {
        label: 'invalid link of an identifier',
        fields: { identifiers: [{ scheme: 'viaf', value: '1', url: 'javascript:invalid' }] },
    },
])('rejects $label without echoing metadata', ({ fields }) => {
    expect(() => readAuthorProfileRecord({ ...profile, ...fields })).toThrow(
        'Invalid author profile response.',
    );
});

test('requires the acknowledged author identity', () => {
    expect(() => readAuthorProfileRecord(profile, 8)).toThrow('Invalid author profile response.');
});

test('distinguishes absent courses from explicit empty or malformed projections', () => {
    expect(readAuthorProfileRecord(profile)).not.toHaveProperty('lms_courses');
    expect(readAuthorProfileRecord({ ...profile, lms_courses: null })).not.toHaveProperty(
        'lms_courses',
    );
    expect(readAuthorProfileRecord({ ...profile, lms_courses: [] }).lms_courses).toEqual([]);
    expect(
        readAuthorProfileRecord({ ...profile, lms_courses: [{ course_id: 1 }] }).lms_courses,
    ).toEqual([]);
});
