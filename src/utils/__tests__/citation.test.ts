import { describe, expect, test } from '@jest/globals';
import {
    generateApaCitation,
    generateApaCitationText,
    generateBibtexContent,
    generateCslJsonContent,
    generateReaderCitationText,
    generateRisContent,
} from '../citation';
import { citationHtmlToText, decodeCitationEntities } from '../citationText';

describe('citation text component admission', () => {
    test.each([
        ['&AMP;&lt;&#x1f642;&#128578;', '&<🙂🙂'],
        ['&amp;amp;', '&amp;'],
        ['&#0; &#x0; &#xD800; &#1114112;', '&#0; &#x0; &#xD800; &#1114112;'],
        ['&unknown; &#x; &#;', '&unknown; &#x; &#;'],
    ])('decodes %s once while retaining invalid entities', (source, expected) => {
        expect(decodeCitationEntities(source)).toBe(expected);
    });

    test('keeps comma-separated given names and native contributor order', () => {
        expect(
            generateApaCitationText({
                title: 'Record',
                date_display: '2026',
                authors_full: [
                    { name: 'One, Alice' },
                    { name: 'Two, Bob' },
                    { name: 'Three, Carol Ann' },
                ],
            }),
        ).toBe('One, A., Two, B., & Three, C. A. (2026). Record.');
    });
});

const translated = {
    title: 'Faith &amp; freedom',
    date_display: '2026',
    publisher: 'Books &amp; Research',
    terms: { type: [{ slug: 'book' }] },
    authors_full: [
        { name: 'Gustav Adolf Wislicenus', role: 'author' },
        { name: 'Maria Ann Smith', role: 'translator' },
        { name: 'Other Person', role: 'translation_editor' },
    ],
};

describe('consumed citation metadata', () => {
    test.each([null, undefined, false, 3, [], { title: {} }, { title: Number.NaN }])(
        'unavailable input %p has no fabricated citation or export',
        (value) => {
            expect(generateApaCitation(value)).toBe('');
            expect(generateApaCitationText(value)).toBe('');
            expect(generateRisContent(value)).toBeNull();
        },
    );

    test.each([
        { authors_full: {} },
        { authors_full: [null] },
        { authors_full: [{ name: 'Known person' }, { name: {} }] },
        { authors_full: [{ name: 'Known person', role: [] }] },
        { authors_full: [{ name: ' ' }] },
        { terms: { type: {} } },
        { terms: { type: [{ slug: 'book' }, null] } },
        { terms: { type: [{ slug: {} }] } },
    ])('a malformed selected credit or type list is never partly exported (%p)', (fields) => {
        const input = { ...translated, ...fields };
        expect(generateApaCitation(input)).toBe('');
        expect(generateRisContent(input)).toBeNull();
    });

    test('optional cells never coerce objects, arrays or non-finite numbers', () => {
        const poisoned = {
            toString: () => {
                throw new Error('Unowned metadata must not be coerced.');
            },
        };
        const input = {
            title: 'Known book',
            authors_full: [{ name: 'Jane Doe' }],
            date_display: poisoned,
            publisher: poisoned,
            identifier_1: [],
            identifier_2: poisoned,
            description: poisoned,
            permalink: poisoned,
            extent: Number.POSITIVE_INFINITY,
            extra_data: { edition: poisoned, place_of_publication: [] },
            terms: { type: [{ slug: 'book' }] },
        };
        expect(generateApaCitationText(input)).toBe('Doe, J. (n.d.). Known book.');
        const ris = generateRisContent(input);
        expect(ris).toContain('TI  - Known book\nAU  - Jane Doe\n');
        expect(ris).not.toMatch(/\[object|Infinity|NaN|PB  -|PY  -|SN  -|DO  -|AB  -|UR  -/);
    });

    test('structured names retain complete credits without mutating the input', () => {
        const input = {
            title: 'Known book',
            date_display: 2026,
            authors_full: [{ first_name: 'Jane', middle_name: 'Anne', last_name: 'Doe' }],
            terms: [],
        };
        const before = JSON.stringify(input);
        expect(generateApaCitationText(input)).toBe('Doe, J. A. (2026). Known book.');
        expect(generateRisContent(input)).toContain('AU  - Jane Anne Doe\nPY  - 2026\n');
        expect(JSON.stringify(input)).toBe(before);
    });

    test('RIS description remains plain text with decoded metadata and no markup', () => {
        const ris = generateRisContent({
            ...translated,
            description: '<p>A &amp; B <em>review</em>.</p><img src="/synthetic-image" />',
        });
        expect(ris).toContain('AB  - A & B review.\n');
        expect(ris).not.toMatch(/<p>|<img|<em>|synthetic-image/);
    });
});

describe('canonical date and publisher claims', () => {
    const stale = {
        ...translated,
        date: '1991-01-02',
        date_start: '1992-01-02',
        date_created: '1993-01-02',
        publication_date: '1994-01-02',
        book_publication_date: '1995-01-02',
        publisher_name: 'Retired publisher name',
        book_publisher: 'Retired publisher',
    };

    test.each(['', null, undefined])('does not revive cleared or missing claims (%s)', (value) => {
        const item = { ...stale, date_display: value, publisher: value };
        expect(generateApaCitationText(item)).toContain('(n.d.)');
        expect(generateApaCitationText(item)).not.toContain('199');
        expect(generateApaCitationText(item)).not.toContain('Retired');
        expect(generateRisContent(item)).not.toMatch(/^(?:PY|PB)  -/m);
    });

    test('canonical claims win over contradictory aliases', () => {
        expect(generateApaCitationText(stale)).toBe(generateApaCitationText(translated));
        expect(generateRisContent(stale)).toBe(generateRisContent(translated));
    });

    test.each([
        ['1983', '1983'],
        ['1983-05', 'May 1983'],
        ['1983-05-12', 'May 12, 1983'],
        ['Spring 1983', 'Spring 1983'],
        ['2026-02-30', '2026-02-30'],
        ['<b>Spring 1983</b>', '<b>Spring 1983</b>'],
    ])('video citations preserve the precision and text of %s', (date, expected) => {
        const item = { ...translated, date_display: date, terms: { type: [{ slug: 'video' }] } };
        expect(generateApaCitationText(item)).toContain(`(${expected})`);
        const container = document.createElement('div');
        container.innerHTML = generateApaCitation(item);
        expect(container.querySelector('b')).toBeNull();
    });
});
describe('Citation role and output boundaries', () => {
    test('credits translators after the title, with initials before the surname', () => {
        expect(generateApaCitation(translated)).toBe(
            'Wislicenus, G. A. (2026). <em>Faith &amp; freedom</em> (M. A. Smith, Trans.). Books &amp; Research.',
        );
        expect(generateApaCitationText(translated)).toBe(
            'Wislicenus, G. A. (2026). Faith & freedom (M. A. Smith, Trans.). Books & Research.',
        );
        expect(generateApaCitationText(translated)).not.toContain('Other');
    });
    test('keeps multiple translators distinct from original authors', () => {
        const citation = generateApaCitationText({
            ...translated,
            authors_full: [
                ...translated.authors_full,
                { name: 'Joe Brown', author_role: 'Translator' },
            ],
        });
        expect(citation).toContain('(M. A. Smith & J. Brown, Trans.)');
    });
    test('public role, legacy relationship role, and author-less editions work', () => {
        const item = {
            ...translated,
            authors_full: [{ name: 'Jane Doe', author_role: 'translator' }],
        };
        expect(generateApaCitationText(item)).toBe(
            'Faith & freedom (J. Doe, Trans.). (2026). Books & Research.',
        );
        expect(
            generateApaCitationText({
                ...item,
                authors_full: [],
                authors: [{ name: 'Jane Doe', role: 'translator' }],
            }),
        ).toBe(generateApaCitationText(item));
    });
    test('retains corporate names and structured personal names', () => {
        const citation = generateApaCitationText({
            ...translated,
            authors_full: [
                { name: 'Research &amp; Books', entity_type: 'organization', role: 'author' },
                {
                    name: 'Fallback',
                    first_name: 'Jane',
                    middle_name: 'Anne',
                    last_name: 'van Dijk',
                    role: 'translator',
                },
            ],
        });
        expect(citation).toContain('Research & Books. (2026).');
        expect(citation).toContain('(J. A. van Dijk, Trans.)');
    });
    test('escaped metadata never becomes executable citation HTML', () => {
        const item = {
            title: '<img src=x onerror=bad()> &amp; facts',
            date_display: '2026',
            authors_full: [],
        };
        const html = generateApaCitation(item);
        const node = document.createElement('div');
        node.innerHTML = html;
        expect(node.querySelector('img')).toBeNull();
        expect(generateApaCitationText(item)).toContain('<img src=x onerror=bad()> & facts');
        expect(node.textContent).toBe(generateApaCitationText(item));
    });
    test('converts old saved HTML emphasis and entities to text without parsing arbitrary tags', () => {
        expect(citationHtmlToText('A &amp; B. <em>Title</em>.')).toBe('A & B. Title.');
        expect(citationHtmlToText('&lt;em&gt;literal&lt;/em&gt;')).toBe('<em>literal</em>');
    });
    test('RIS types an interview as video and skips structural units', () => {
        const base = {
            title: 'Record',
            date_display: '2026',
            authors_full: [{ name: 'Jane Doe' }],
        };
        expect(generateRisContent({ ...base, terms: { type: [{ slug: 'interview' }] } })).toContain(
            'TY  - VIDEO',
        );
        for (const slug of ['occurrence', 'sub-session']) {
            expect(generateRisContent({ ...base, terms: { type: [{ slug }] } })).toBeNull();
        }
    });
    test('RIS translator/editor credits are not exported as authors', () => {
        const ris = generateRisContent({
            ...translated,
            authors_full: [...translated.authors_full, { name: 'Jan Editor', role: 'editor' }],
        });
        expect(ris).toContain('AU  - Gustav Adolf Wislicenus');
        expect(ris).toContain('A4  - Maria Ann Smith');
        expect(ris).toContain('ED  - Jan Editor');
        expect(ris).not.toContain('AU  - Maria');
        expect(ris).not.toContain('AU  - Other');
    });
    test('RIS decodes metadata ampersands and keeps embedded newlines inside one field', () => {
        const ris = generateRisContent({
            ...translated,
            title: 'Faith &amp; freedom\nER  - forged',
            extra_data: { place_of_publication: 'A &amp; B' },
        });
        expect(ris).toContain('TI  - Faith & freedom ER  - forged\n');
        expect(ris).toContain('PB  - Books & Research\n');
        expect(ris).toContain('CY  - A & B\n');
        expect(ris).not.toContain('&amp;');
    });
    test('does not guess the original publication year', () => {
        expect(generateApaCitationText(translated)).not.toContain('Original work');
        expect(
            generateApaCitationText({ ...translated, original_publication_date: '1854' }),
        ).toContain('(Original work published 1854)');
    });
});

describe('Canonical journal-title citations', () => {
    const article = {
        title: 'An article',
        date_display: '2026',
        terms: { type: [{ slug: 'article' }] },
        authors_full: [{ name: 'Jane Doe', role: 'author' }],
    };

    test('APA and RIS use the canonical journal title when a retired alias conflicts', () => {
        const item = {
            ...article,
            container_title: 'Research &amp; Books',
            article_journal: 'Retired Journal',
        };
        expect(generateApaCitationText(item)).toContain('Research & Books');
        expect(generateRisContent(item)).toContain('JO  - Research & Books\n');
        expect(generateApaCitationText(item)).not.toContain('Retired Journal');
        expect(generateRisContent(item)).not.toContain('Retired Journal');
    });

    test.each(['', null, undefined])(
        'an unset canonical journal title (%s) never resurrects the retired alias',
        (containerTitle) => {
            const item = {
                ...article,
                container_title: containerTitle,
                article_journal: 'Retired Journal',
            };
            expect(generateApaCitationText(item)).toBe('Doe, J. (2026). An article.');
            expect(generateRisContent(item)).not.toContain('JO  -');
            expect(generateRisContent(item)).not.toContain('Retired Journal');
        },
    );
});

describe('Canonical part and extent citations', () => {
    const article = {
        title: 'An article',
        date_display: '2026',
        container_title: 'Journal',
        terms: { type: [{ slug: 'article' }] },
        authors_full: [{ name: 'Jane Doe', role: 'author' }],
        periodical_volume: 'Retired volume',
        periodical_issue: 'Retired issue',
        periodical_pages: 'Retired pages',
        volume: 'Old child volume',
        issue: 'Old child issue',
        pages: 'Old child pages',
    };

    test('canonical designations and page ranges reach APA and RIS', () => {
        const item = { ...article, part_detail_1: '12', part_detail_2: '3', extent: '10-20' };
        expect(generateApaCitationText(item)).toBe(
            'Doe, J. (2026). An article. Journal, 12(3), 10-20.',
        );
        expect(generateRisContent(item)).toContain('VL  - 12\nIS  - 3\nSP  - 10\nEP  - 20\n');
        expect(generateRisContent(item)).not.toMatch(/Retired|Old child/);
    });

    test.each(['', null, undefined])(
        'unset canonical fields (%s) do not revive aliases',
        (value) => {
            const item = { ...article, part_detail_1: value, part_detail_2: value, extent: value };
            expect(generateApaCitationText(item)).toBe('Doe, J. (2026). An article. Journal.');
            expect(generateRisContent(item)).not.toMatch(
                /VL  -|IS  -|SP  -|EP  -|Retired|Old child/,
            );
            const book = { ...translated, extent: value, book_page_count: '999' };
            expect(generateRisContent(book)).not.toContain('EP  -');
        },
    );

    test('zero designations remain explicit and canonical book extent reaches RIS', () => {
        const item = { ...article, part_detail_1: '0', part_detail_2: '0', extent: '0' };
        expect(generateApaCitationText(item)).toContain('Journal, 0(0), 0.');
        expect(generateRisContent(item)).toContain('VL  - 0\nIS  - 0\nSP  - 0\n');
        expect(
            generateRisContent({ ...translated, extent: '240', book_page_count: '999' }),
        ).toContain('EP  - 240\n');
    });

    test('canonical designations remain escaped in citation HTML', () => {
        const item = {
            ...article,
            part_detail_1: '<img src=x>',
            part_detail_2: 'A&B',
            extent: '5-6',
        };
        const node = document.createElement('div');
        node.innerHTML = generateApaCitation(item);
        expect(node.querySelector('img')).toBeNull();
        expect(node.textContent).toContain('<img src=x>(A&B), 5-6.');
    });
});

describe('Canonical identifier exports', () => {
    test('book DOI is distinct from canonical ISBN', () => {
        const item = {
            ...translated,
            identifier_1: '9780000000002',
            identifier_2: '10.1234/book',
            book_isbn: '9780000000019',
            periodical_issn: '10.9999/retired',
        };
        const ris = generateRisContent(item);
        expect(ris).toContain('SN  - 9780000000002\n');
        expect(ris).toContain('DO  - 10.1234/book\n');
        expect(ris?.match(/^SN  -/gm)).toHaveLength(1);
        expect(ris).not.toMatch(/SN  - 10\.|retired|9780000000019/);
        expect(generateApaCitationText(item)).toContain('https://doi.org/10.1234/book');
        expect(generateRisContent({ ...item, identifier_1: '' })).not.toMatch(/SN  -/);
    });

    test.each(['', null, undefined])('unset canonical ISBN (%s) stays unset', (value) => {
        expect(
            generateRisContent({
                ...translated,
                identifier_1: value,
                book_isbn: '9780000000019',
            }),
        ).not.toMatch(/SN  -|9780000000019/);
    });

    test.each(['article', 'journal-article', 'periodical', 'periodical-issue', 'issue'])(
        '%s exports canonical ISSN and DOI as distinct fields',
        (slug) => {
            const ris = generateRisContent({
                title: 'A publication',
                terms: { type: [{ slug }] },
                identifier_1: '1234-567X',
                identifier_2: '10.1234/publication',
                periodical_issn: '10.9999/retired',
            });
            const type = ['article', 'journal-article'].includes(slug) ? 'JOUR' : 'JFULL';
            expect(ris).toContain(`TY  - ${type}\n`);
            expect(ris).toContain('SN  - 1234-567X\n');
            expect(ris).toContain('DO  - 10.1234/publication\n');
            expect(ris).not.toContain('retired');
        },
    );

    test.each(['', null, undefined])(
        'unset canonical identifiers (%s) never revive ISSN aliases',
        (value) => {
            for (const slug of ['article', 'periodical']) {
                const item = {
                    title: 'A publication',
                    terms: { type: [{ slug }] },
                    identifier_1: value,
                    identifier_2: value,
                    periodical_issn: '10.9999/retired',
                };
                expect(generateRisContent(item)).not.toMatch(/SN  -|DO  -|retired/);
                expect(generateApaCitationText(item)).not.toContain('retired');
            }
            expect(
                generateRisContent({
                    ...translated,
                    identifier_2: value,
                    periodical_issn: '10.9999/retired',
                }),
            ).not.toMatch(/DO  -|retired/);
        },
    );
});

describe('generateReaderCitationText', () => {
    const book = (authors: unknown[], extra: Record<string, unknown> = {}) => ({
        title: 'Quest for Free-Religion and more',
        date_display: '2020-05-01',
        authors_full: authors,
        ...extra,
    });
    const williams = { name: 'Rowan Williams', first_name: 'Rowan', last_name: 'Williams' };
    const brown = { name: 'Ann Brown', first_name: 'Ann', last_name: 'Brown' };
    const jones = { name: 'Tom Jones', first_name: 'Tom', last_name: 'Jones' };
    const address = 'https://example.org/book/1';

    test('uses the page when given, after the reference and address', () => {
        const text = generateReaderCitationText(book([williams]), {
            address,
            page: 12,
            chapter: 'Ignored',
        });
        const reference = generateApaCitationText(book([williams]));
        expect(text).toBe(`${reference} ${address}\n\nIn the text: (Williams, 2020, p. 12)`);
    });

    test('uses the chapter when there is no page, and neither otherwise', () => {
        expect(
            generateReaderCitationText(book([williams]), { address, chapter: ' Discussion  1 ' }),
        ).toMatch(/\n\nIn the text: \(Williams, 2020, Discussion 1\)$/);
        expect(generateReaderCitationText(book([williams]), { address })).toMatch(
            /\n\nIn the text: \(Williams, 2020\)$/,
        );
    });

    test('one, two and three authors', () => {
        expect(generateReaderCitationText(book([williams, brown]), { address })).toMatch(
            /\(Williams & Brown, 2020\)$/,
        );
        expect(generateReaderCitationText(book([williams, brown, jones]), { address })).toMatch(
            /\(Williams et al\., 2020\)$/,
        );
    });

    test('a two-author reference takes the comma before the ampersand', () => {
        expect(generateApaCitationText(book([williams, brown]))).toBe(
            'Williams, R., & Brown, A. (2020). Quest for Free-Religion and more.',
        );
    });

    test('an editor-only work is cited in text by its editors, as its reference is', () => {
        const edited = book([], {
            authors_full: [
                { name: 'Ann Brown', first_name: 'Ann', last_name: 'Brown', role: 'editor' },
            ],
        });
        expect(generateApaCitationText(edited)).toContain('Brown, A. (Ed.).');
        expect(generateReaderCitationText(edited, { address })).toMatch(
            /\n\nIn the text: \(Brown, 2020\)$/,
        );
    });

    test('corporate authors stay whole', () => {
        expect(
            generateReaderCitationText(book([{ name: 'World Council of Churches' }]), { address }),
        ).toMatch(/\(World Council of Churches, 2020\)$/);
    });

    test('without authors the first four title words stand in', () => {
        expect(generateReaderCitationText(book([]), { address })).toMatch(
            /\("Quest for Free-Religion and…", 2020\)$/,
        );
        expect(generateReaderCitationText(book([], { title: 'Short title' }), { address })).toMatch(
            /\("Short title", 2020\)$/,
        );
    });

    test('no year gives n.d.', () => {
        expect(
            generateReaderCitationText(book([williams], { date_display: '' }), { address }),
        ).toMatch(/\(Williams, n\.d\.\)$/);
    });

    test('an empty address leaves no trailing space', () => {
        const text = generateReaderCitationText(book([williams]), { address: '  ' });
        const reference = generateApaCitationText(book([williams]));
        expect(text.startsWith(`${reference}\n\n`)).toBe(true);
    });

    test('unusable items give nothing', () => {
        expect(generateReaderCitationText(null, { address })).toBe('');
    });
});

describe('BibTeX and CSL-JSON exports', () => {
    const book = {
        id: 12,
        title: 'Faith & freedom',
        date_display: '2026',
        publisher: 'Books & Research',
        identifier_1: '978-0-00-000000-0',
        identifier_2: '10.1000/xyz',
        permalink: 'https://library.example/item/faith/',
        terms: { type: [{ slug: 'book' }] },
        authors_full: [{ first_name: 'Jane', middle_name: 'Anne', last_name: 'Doe' }],
    };

    test('BibTeX carries the admitted metadata and drops field delimiters', () => {
        const bib = generateBibtexContent({ ...book, title: 'Faith {&} freedom' });
        expect(bib).toContain('@book{doe2026faith,');
        expect(bib).toContain('  author = {Doe, Jane Anne}');
        expect(bib).toContain('  title = {Faith & freedom}');
        expect(bib).toContain('  year = {2026}');
        expect(bib).toContain('  doi = {10.1000/xyz}');
        expect(bib).toContain('  isbn = {978-0-00-000000-0}');
    });

    test('CSL-JSON is one parseable item with structured names and the issued year', () => {
        expect(JSON.parse(generateCslJsonContent(book) ?? 'null')).toMatchObject({
            id: '12',
            type: 'book',
            title: 'Faith & freedom',
            author: [{ family: 'Doe', given: 'Jane Anne' }],
            issued: { 'date-parts': [[2026]] },
            DOI: '10.1000/xyz',
            ISBN: '978-0-00-000000-0',
        });
    });

    test.each([null, undefined, false, 3, [], { title: {} }])(
        'unavailable input %p has no BibTeX or CSL export',
        (value) => {
            expect(generateBibtexContent(value)).toBeNull();
            expect(generateCslJsonContent(value)).toBeNull();
        },
    );
});
