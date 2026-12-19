import { describe, expect, it } from '@jest/globals';
import { readAIImport } from '../aiImportData';

const categories = new Set([2, 5]);
const read = (value: unknown) => readAIImport(JSON.stringify(value), categories);
describe('pasted metadata admission', () => {
    it('copies supported metadata, zeros, Unicode names and structured credits without identity claims', () => {
        const raw = {
            title: 'A title',
            description: '<p>A summary.</p>',
            date: 1984,
            volume: 0,
            pages: 0,
            isbn: 9780306406157,
            doi: '10.1/example',
            language: 'en',
            authors: [
                'Doe, 李',
                {
                    name: 'A. Writer',
                    role: 'Editor',
                    first_name: 'A.',
                    last_name: 'Writer',
                    birth_year: 1900,
                    bio_summary: 'A biography',
                    id: 73,
                    network_user_id: 8,
                },
            ],
            category_ids: ['2', 5, 2],
            tags: ['history', '0'],
            edition: 0,
            url: ' https://publisher.example/book ',
            visibility: 'public',
            type_term_id: 99,
            extra_data: { private: 'Never forwarded' },
        };
        const result = read(raw);
        expect(result).toMatchObject({
            title: raw.title,
            description: raw.description,
            date_display: '1984',
            part_detail_1: '0',
            extent: '0',
            identifier_1: '9780306406157',
            identifier_2: raw.doi,
            language: 'en',
            selectedCategories: [2, 5],
            tags: 'history, 0',
            ai_source_url: 'https://publisher.example/book',
            extra_data: { edition: '0' },
        });
        expect(result.authors).toEqual([
            { name: 'Doe, 李', role: 'Author', type: 'custom' },
            {
                name: 'A. Writer',
                role: 'Editor',
                type: 'custom',
                first_name: 'A.',
                last_name: 'Writer',
                date_of_birth: '1900',
                bio: 'A biography',
            },
        ]);
        expect(result).not.toHaveProperty('visibility');
        expect(result).not.toHaveProperty('type_term_id');
        expect(result.authors).not.toBe(raw.authors);
    });
    it('admits null omissions and fenced JSON without clearing absent extension fields', () => {
        const result = readAIImport(
            '```json\n{"authors":null,"edition":null,"date":null}\n```',
            categories,
        );
        expect(result.authors).toEqual([]);
        expect(result.extra_data).toEqual({});
        expect(result.date_display).toBe('');
        expect(result.selectedCategories).toEqual([]);
    });
    it('keeps recommendation intent and explicit structured names', () => {
        expect(
            read({
                authors: [{ first_name: 'Jane', last_name: 'Doe' }],
                recommendation_reason: 'A review',
            }),
        ).toMatchObject({
            authors: [
                {
                    name: 'Jane Doe',
                    role: 'Author',
                    type: 'custom',
                    first_name: 'Jane',
                    last_name: 'Doe',
                },
            ],
            is_recommendation: true,
            submission_reason: 'A review',
        });
    });
    it.each([
        null,
        [],
        'string',
        { title: {} },
        { description: [] },
        { authors: {} },
        { authors: [null] },
        { authors: [{}] },
        { authors: [{ name: {} }] },
        { authors: [{ name: 'A', birth_year: {} }] },
        { tags: [null] },
        { tags: [{}] },
        { tags: {} },
        { category_ids: {} },
        { category_ids: [0] },
        { category_ids: [-1] },
        { category_ids: [3] },
        { category_ids: ['02'] },
        { category_ids: ['2\n'] },
        { category_ids: [2.5] },
        { category_ids: [Number.MAX_SAFE_INTEGER + 1] },
        { url: 'javascript:alert(1)' },
        { url: 'https://user:pass@host.example/a' },
        { volume: {} },
        { edition: [] },
        { recommendation_reason: {} },
    ])('refuses malformed consumed fields before returning a partial draft %#', (value) => {
        expect(() => read(value)).toThrow();
    });
    it.each(['[]', 'null', '{"title":"A"} trailing', 'intro {"title":"A"}', '{"title":'])(
        'refuses incomplete or surrounding non-JSON input %#',
        (input) => {
            expect(() => readAIImport(input, categories)).toThrow();
        },
    );
});
