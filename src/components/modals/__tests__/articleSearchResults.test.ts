import { execFileSync } from 'node:child_process';
import { describe, expect, it } from '@jest/globals';
import {
    articleCitationHtml,
    readArticleSearchResults,
    type ArticleMetadata,
} from '../articleSearchResults';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing articleSearchResults fixture value.');
    return value;
}

const article: ArticleMetadata = {
    openalex_id: 'https://openalex.org/W1',
    title: '<img src=x onerror="bad()"> &amp; "quoted"',
    author_names: ['Doe, 李', "O'Brien & É"],
    author: 'Unused legacy display projection',
    journal: "<b>Journal</b> & 'more'",
    volume: '0',
    issue: '',
    pages: '0–9',
    year: 0,
    doi: '10.1000/example',
};
const reply = (row: unknown = article) => ({
    articles: [row],
    pagination: { total_pages: 2, current_page: 1 },
});

describe('article metadata admission', () => {
    it('consumes a payload emitted by the actual PHP controller and preserves author boundaries', () => {
        const emitted = execFileSync(
            'php',
            ['tests/article-lookup-provider-regression.php', '--emit-payload'],
            {
                encoding: 'utf8',
            },
        );
        const value: unknown = JSON.parse(emitted);
        expect(readArticleSearchResults(value, 1)).toMatchObject({
            articles: [
                {
                    title: 'Literal <em>title</em>',
                    author_names: ['Doe, 李', 'Jane É'],
                    journal: 'Current Journal',
                    volume: '0',
                    pages: '0–9',
                    year: 0,
                },
            ],
            pagination: { total_pages: 2, current_page: 1 },
        });
    });

    it('copies admitted rows and names while tolerating unused additive response fields', () => {
        const source = { ...reply(), unused: { provider: 'opaque' } };
        const admitted = readArticleSearchResults(source, 1);
        expect(required(admitted.articles[0])).toEqual(article);
        expect(required(admitted.articles[0])).not.toBe(article);
        expect(required(admitted.articles[0]).author_names).not.toBe(article.author_names);
        expect(admitted).not.toHaveProperty('unused');
        expect(
            readArticleSearchResults(
                { articles: [], pagination: { total_pages: 0, current_page: 8 } },
                8,
            ).articles,
        ).toEqual([]);
    });

    it.each([
        null,
        [],
        {},
        { ...reply(), articles: {} },
        { ...reply(), articles: new Array(1) },
        {
            ...reply(),
            articles: Array.from({ length: 11 }, (_, index) => ({
                ...article,
                openalex_id: `https://openalex.org/W${index}`,
            })),
        },
        { ...reply(), articles: [article, article] },
        { ...reply(), pagination: { total_pages: 1001, current_page: 1 } },
        { ...reply(), pagination: { total_pages: -1, current_page: 1 } },
        { ...reply(), pagination: { total_pages: '2', current_page: 1 } },
        { ...reply(), pagination: { total_pages: 2, current_page: 2 } },
        reply({ ...article, openalex_id: 'javascript:bad()' }),
        reply({ ...article, openalex_id: 'https://openalex.org/W1\n' }),
        reply({ ...article, title: null }),
        reply({ ...article, journal: {} }),
        reply({ ...article, author: ['wrong'] }),
        reply({ ...article, author_names: 'Doe, 李' }),
        reply({ ...article, author_names: ['  '] }),
        reply({ ...article, author_names: new Array(1) }),
        reply({ ...article, year: '2026' }),
        reply({ ...article, year: 10000 }),
        reply({ ...article, year: -1 }),
        reply({ ...article, year: 1.5 }),
        reply({ ...article, pages: 12 }),
    ])('rejects a malformed or mismatched response %#', (value) => {
        expect(() => readArticleSearchResults(value, 1)).toThrow(
            'Invalid article lookup response.',
        );
    });

    it('escapes plain provider text exactly once and permits only the deliberate journal emphasis', () => {
        const html = articleCitationHtml(article);
        const element = document.createElement('div');
        element.innerHTML = html;
        expect(Array.from(element.querySelectorAll('*')).map((node) => node.tagName)).toEqual([
            'EM',
        ]);
        expect(element.textContent).toBe(
            `${article.author_names.join(', ')} (0). ${article.title}. ${article.journal}.`,
        );
        expect(html).toContain('&amp;amp;');
        expect(html).toContain('&quot;');
        expect(html).toContain('&#39;');
        expect(html).not.toContain(article.author);
    });
});
