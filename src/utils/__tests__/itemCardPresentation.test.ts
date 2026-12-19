import { expect, it } from '@jest/globals';
import { readItemCardPresentation } from '../itemCardPresentation';

const fixture = (changes: Record<string, unknown> = {}) => ({
    id: 9,
    title: 'A book',
    description: '<p>Permitted description</p>',
    slug: 'a-book',
    permalink: 'https://library.example/library/item/a-book',
    library_permalink: 'https://library.example/library/item/a-book',
    item_author: 'Printed credit',
    date_display: ' 1999 ',
    terms: { type: [{ name: 'Book', slug: 'book' }] },
    ...changes,
});

it('admits canonical view fields and copies responsive images and complete credits', () => {
    const credit = { name: 'Writer', display_name: 'Printed writer', role: 'author' };
    const image = {
        src: '/cover.jpg',
        srcset: '/cover.jpg 300w, /cover-large.jpg 600w',
        sizes: '(max-width: 600px) 50vw, 300px',
        width: 300,
        height: 400,
        alt: 'Cover',
    };
    const value = Object.freeze(
        fixture({
            authors_full: [credit],
            thumbnail_image: image,
            resource_languages: ['en', 'de'],
        }),
    );
    const result = readItemCardPresentation(value, true);
    expect(result).toMatchObject({
        title: 'A book',
        date: '1999',
        author: 'Printed credit',
        typeLabel: 'Book',
        languages: ['en', 'de'],
    });
    expect(result.thumbnailImage).toEqual(image);
    credit.name = 'Changed';
    image.alt = 'Changed';
    expect(result.credits[0]?.name).toBe('Writer');
    expect(result.thumbnailImage?.alt).toBe('Cover');
});

it.each([
    null,
    [],
    fixture({ id: '9' }),
    fixture({ title: {} }),
    fixture({ description: {} }),
    fixture({ authors_full: [{ name: 'Writer' }, null] }),
    fixture({ terms: { type: [{ name: {} }] } }),
    fixture({ thumbnail_image: { src: '/cover.jpg', srcset: [] } }),
    fixture({ is_recommendation: 'true' }),
    fixture({ is_recommendation: true, recommendation_kind: 'editorial', recommendation: {} }),
])('refuses malformed consumed fields without returning partial presentation: %p', (value) => {
    expect(() => readItemCardPresentation(value)).toThrow();
});

it('keeps metadata-only roots without thumbnails or content hints becoming grants', () => {
    const result = readItemCardPresentation(
        fixture({
            content_summary: { readable: true },
            capabilities: { read_content: false },
            terms: [],
            thumbnail_url: null,
        }),
    );
    expect(result.thumbnailImage).toBeNull();
    expect(result.thumbnailUrl).toBeNull();
    expect(result.typeLabel).toBe('');
    expect(result).not.toHaveProperty('capabilities');
});

it('does not consume edit-only image or unproduced credit aliases', () => {
    const value = fixture({ item_author: null });
    for (const key of ['image_url', 'author_name'])
        Object.defineProperty(value, key, {
            get: () => {
                throw new Error('Retired field read.');
            },
        });
    const result = readItemCardPresentation(value);
    expect(result.author).toBe('');
    expect(result.thumbnailUrl).toBeNull();
});

it('reads complete canonical language-code lists only when coverage is displayed', () => {
    const hidden = fixture();
    Object.defineProperty(hidden, 'resource_languages', {
        get: () => {
            throw new Error('Unconsumed field read.');
        },
    });
    expect(readItemCardPresentation(hidden).languages).toEqual([]);
    for (const resourceLanguages of [[{ language: 'en' }], ['en', 'en'], ['en', null], [' en ']])
        expect(() =>
            readItemCardPresentation(fixture({ resource_languages: resourceLanguages }), true),
        ).toThrow();
});

it.each(['javascript:alert(1)', 'https://name:password@example.test/item'])(
    'refuses unsafe canonical navigation rather than guessing a local target: %s',
    (permalink) => {
        expect(() => readItemCardPresentation(fixture({ permalink }))).toThrow();
    },
);
