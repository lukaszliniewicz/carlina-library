import { describe, expect, it } from '@jest/globals';
import { readTranslationPrefill } from '../translationPrefill';
import { readCategoryRegistry } from '../../../utils/categoryRegistry';
import { categoryFixture } from '../../../utils/categoryTestFixture';

const types = [{ id: '5', slug: 'book' }];
const categories = readCategoryRegistry([
    categoryFixture({ id: 7, name: 'History', slug: 'history' }),
    categoryFixture({ id: 8, name: 'Research', slug: 'research' }),
]);
const source = () => ({
    id: 11,
    title: 'Work',
    description: '<p>About this work.</p>',
    tags: 'history',
    terms: {
        type: [{ name: 'Book', slug: 'book' }],
        content_category: [
            { name: 'History', slug: 'history' },
            { name: 'Research', slug: 'research' },
        ],
    },
    is_unlisted: false,
    access_level: 'members_only',
    visibility: 'private',
    authors_full: [
        { id: '21', name: 'Author', display_name: 'Printed name', role: 'author', slug: 'author' },
        {
            id: 22,
            name: 'Compiler',
            role: 'compiler',
            author_type: 'network',
            network_user_id: '99',
        },
        { id: 23, name: 'Institution', role: 'corporate_author' },
        { id: 24, name: 'Translator', role: 'translator' },
    ],
    parent_id: 3,
    collections: [4],
    references: [{ id: 6 }],
    publisher: 'Source publisher',
    language_code: 'en',
    thumbnail_path: 'source/cover.jpg',
    extra_data: { translation_provenance: {} },
    versions: [{ id: 9, source_value: 'source.pdf' }],
});
const read = (value: unknown) =>
    readTranslationPrefill(value, 11, types, 'free_library', categories);

describe('ordinary metadata translation template', () => {
    it('copies public and editor contributor shapes without inferring private Network identities', () => {
        const model = read(source());
        expect(model).toMatchObject({
            title: 'Work',
            typeId: '5',
            tags: 'history',
            accessLevel: 'members_only',
            visibility: 'private',
            categories: [7, 8],
        });
        expect(model.authors).toEqual([
            {
                id: 21,
                name: 'Author',
                display_name: 'Printed name',
                role: 'author',
                slug: 'author',
                photo_url: '',
            },
            {
                id: 22,
                name: 'Compiler',
                display_name: 'Compiler',
                role: 'compiler',
                slug: '',
                photo_url: '',
                type: 'network',
            },
            {
                id: 23,
                name: 'Institution',
                display_name: 'Institution',
                role: 'corporate_author',
                slug: '',
                photo_url: '',
            },
        ]);
        expect(model).not.toHaveProperty('versions');
        expect(model).not.toHaveProperty('collections');
        expect(model).not.toHaveProperty('references');
        expect(model).not.toHaveProperty('extra_data');
        expect(model.authors[1]).not.toHaveProperty('network_user_id');
        expect(model.authors[0]).not.toHaveProperty('type');
    });
    it('returns detached metadata and permits nullable empty optional text', () => {
        const input = source();
        const model = read(input);
        const author = input.authors_full[0];
        if (!author) throw new Error('Missing source author fixture.');
        author.name = 'Changed';
        input.terms.content_category.push({ name: 'Added', slug: 'research' });
        expect(model.authors[0]?.name).toBe('Author');
        expect(model.categories).toEqual([7, 8]);
        expect(read({ ...source(), tags: null, access_level: null })).toMatchObject({
            tags: '',
            accessLevel: 'default',
        });
    });
    it.each([
        null,
        [],
        { ...source(), id: 12 },
        { ...source(), id: '11' },
        { ...source(), title: {} },
        { ...source(), description: [] },
        { ...source(), tags: { text: 'history' } },
        { ...source(), is_unlisted: 1 },
        { ...source(), visibility: 'group' },
        { ...source(), access_level: {} },
        { ...source(), terms: { type: [{ slug: 'retired' }] } },
        { ...source(), authors_full: {} },
        { ...source(), authors_full: [{ id: '21x', name: 'Author', role: 'author' }] },
        { ...source(), authors_full: [{ id: true, name: 'Author', role: 'author' }] },
        { ...source(), authors_full: [{ author_id: 21, name: 'Author', author_role: 'author' }] },
        { ...source(), authors_full: [{ id: 21, name: 'Author', role: {}, photo_url: '' }] },
        {
            ...source(),
            authors_full: [
                { id: 21, name: 'Author', role: 'author', photo_url: 'javascript:void(0)' },
            ],
        },
        {
            ...source(),
            terms: { ...source().terms, content_category: { slug: 'history' } },
        },
        {
            ...source(),
            terms: {
                ...source().terms,
                content_category: [{ slug: 'history' }, { slug: 'history' }],
            },
        },
        {
            ...source(),
            terms: { ...source().terms, content_category: [{ slug: 7 }] },
        },
        {
            ...source(),
            terms: {
                ...source().terms,
                content_category: [{ name: 'Missing', slug: 'missing' }],
            },
        },
    ])('rejects malformed consumed metadata and unknown categories: %#', (input) => {
        expect(() => read(input)).toThrow();
    });
    it('requires one matching current type and canonical registry identities', () => {
        expect(() => readTranslationPrefill(source(), 11, [], 'free_library')).toThrow();
        expect(() =>
            readTranslationPrefill(source(), 11, [...types, ...types], 'free_library', categories),
        ).toThrow();
        expect(() =>
            readTranslationPrefill(
                source(),
                11,
                [{ id: '5junk', slug: 'book' }],
                'free_library',
                categories,
            ),
        ).toThrow();
        expect(() =>
            readTranslationPrefill(source(), 11, types, 'free_library', readCategoryRegistry([])),
        ).toThrow();
    });
});
