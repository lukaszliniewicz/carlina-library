import { describe, expect, test } from '@jest/globals';
import { readPublicToc, readPublicTocReferences } from '../publicToc';

const reference = { id: 7, format: 'pdf', label: 'PDF', language: 'en' } as const;
const entry = (number = 1, patch: Record<string, unknown> = {}) => ({
    id: `toc_${number.toString(16).padStart(24, '0')}`,
    label: `Section ${number}`,
    contributors: [],
    target: { type: 'pdf', page: number },
    children: [],
    ...patch,
});
const response = (patch: Record<string, unknown> = {}) => ({
    version_id: 7,
    content_revision: 0,
    state: 'published',
    entries: [entry()],
    ...patch,
});

describe('checked public TOC projection', () => {
    test('retains native revision zero and metadata-only targets, with copied frozen entries', () => {
        const contributor = { name: '', role: 'author', author_id: 17, author_url: null };
        const source = entry(1, {
            contributors: [contributor],
            children: [entry(2)],
            kind: 'part',
        });
        const parsed = readPublicToc(response({ entries: [source] }), reference);
        expect(parsed.revision).toBe(0);
        expect(parsed.entryCount).toBe(2);
        expect(parsed.entries[0]?.reader_path).toBe('');
        expect(parsed.entries[0]?.contributors[0]).toEqual({
            name: '',
            author_name: '',
            role: 'author',
            author_url: '',
        });
        contributor.name = 'Changed externally';
        source.label = 'Changed externally';
        expect(parsed.entries[0]?.label).toBe('Section 1');
        expect(parsed.entries[0]?.contributors[0]?.name).toBe('');
        expect(Object.isFrozen(parsed.entries)).toBe(true);
        expect(Object.isFrozen(parsed.entries[0]?.children)).toBe(true);
        expect(Object.isFrozen(parsed.entries[0]?.target)).toBe(true);
    });
    test('carries the resolved author name beside an empty typed credit name', () => {
        const contributor = {
            name: '',
            author_name: 'Ada Lovelace',
            role: 'author',
            author_url: '',
        };
        const parsed = readPublicToc(
            response({ entries: [entry(1, { contributors: [contributor] })] }),
            reference,
        );
        expect(parsed.entries[0]?.contributors[0]).toEqual(contributor);
    });
    test('native empty state is valid without claiming physical publication absence', () => {
        expect(readPublicToc(response({ state: 'empty', entries: [] }), reference).entries).toEqual(
            [],
        );
    });
    test('only the exact requested version and entry can own a reader path', () => {
        const row = entry();
        const path = `/reader/7?toc=${row.id}`;
        expect(
            readPublicToc(response({ entries: [{ ...row, reader_path: path }] }), reference)
                .entries[0]?.reader_path,
        ).toBe(path);
        for (const invalid of [
            `/reader/8?toc=${row.id}`,
            `${path}&extra=1`,
            'https://example.test/reader/7',
            `${path}#private`,
        ])
            expect(() =>
                readPublicToc(response({ entries: [{ ...row, reader_path: invalid }] }), reference),
            ).toThrow();
    });
    test('EPUB targets retain their current representation without following the internal href', () => {
        const parsed = readPublicToc(
            response({
                entries: [
                    entry(1, { target: { type: 'epub', href: 'Text/section.xhtml#opening' } }),
                ],
            }),
            { ...reference, format: 'epub' },
        );
        expect(parsed.entries[0]?.target).toEqual({
            type: 'epub',
            href: 'Text/section.xhtml#opening',
        });
    });
    test.each([
        { version_id: 8 },
        { version_id: '7' },
        { content_revision: -1 },
        { content_revision: 1.5 },
        { state: 'draft' },
        { state: { toString: (): string => 'published' } },
        { entries: null },
        { entries: [] },
        { state: 'empty' },
        { entries: [entry(1, { target: null })] },
        { entries: [entry(1, { label: [] })] },
        { entries: [entry(1, { id: 'toc_other' })] },
        { entries: [entry(1), entry(1)] },
        { entries: [entry(1, { contributors: null })] },
        { entries: [entry(1, { contributors: [{ name: 'Name', role: 'bad' }] })] },
        { entries: [entry(1, { target: { type: 'pdf', page: 0 } })] },
        { entries: [entry(1, { target: { type: 'pdf', page: 1, page_label: null } })] },
        { entries: [entry(1, { target: { type: 'epub', href: 'Text/a.xhtml' } })] },
        { entries: [entry(1, { children: {} })] },
        { entries: [entry(1, { kind: 'chapter' })] },
    ])(
        'rejects unavailable or malformed replies without returning a shortened outline: %p',
        (patch) => {
            expect(() => readPublicToc(response(patch), reference)).toThrow();
        },
    );
    test('enforces the same complete-tree limits as canonical publication', () => {
        const chain = (levels: number): Record<string, unknown> =>
            entry(levels, { children: levels > 1 ? [chain(levels - 1)] : [] });
        expect(readPublicToc(response({ entries: [chain(8)] }), reference).entryCount).toBe(8);
        expect(() => readPublicToc(response({ entries: [chain(9)] }), reference)).toThrow();
        expect(
            readPublicToc(
                response({ entries: Array.from({ length: 512 }, (_, index) => entry(index + 1)) }),
                reference,
            ).entryCount,
        ).toBe(512);
        expect(() =>
            readPublicToc(
                response({ entries: Array.from({ length: 513 }, (_, index) => entry(index + 1)) }),
                reference,
            ),
        ).toThrow();
        const contributors = Array.from({ length: 20 }, () => ({
            name: 'Name',
            role: 'contributor',
        }));
        expect(
            readPublicToc(response({ entries: [entry(1, { contributors })] }), reference).entries[0]
                ?.contributors,
        ).toHaveLength(20);
        expect(() =>
            readPublicToc(
                response({
                    entries: [entry(1, { contributors: [...contributors, contributors[0]] })],
                }),
                reference,
            ),
        ).toThrow();
    });
});

test('public references preserve current-copy and format compatibility and stable preferred order', () => {
    const values = [
        { id: 7, format: 'pdf', is_primary: true, language_code: 'de' },
        { id: 8, file_type: 'application/epub+zip', language_code: 'en' },
        { id: 9, format: 'pdf', readiness_status: 'pending' },
        { id: 10, format: 'pdf', superseded_by: 11 },
        { id: 11, format: 'pdf', version_role: 'transcript' },
        { id: 7, format: 'pdf', language_code: 'de' },
    ];
    const refs = readPublicTocReferences(values, 'en');
    expect(refs.map((value) => value.id)).toEqual([8, 7]);
    values[1]!.language_code = 'Changed';
    expect(refs[0]?.language).toBe('en');
    expect(Object.isFrozen(refs[0])).toBe(true);
    expect(() => readPublicTocReferences([{ id: 1.5, format: 'pdf' }], '')).toThrow();
});

test.each([
    null,
    {},
    true,
    'copies',
    [null],
    [
        { id: 7, format: 'pdf' },
        { id: 8, format: {} },
    ],
])('refuses malformed public version input without exposing a partial list: %p', (versions) =>
    expect(() => readPublicTocReferences(versions, 'en')).toThrow(),
);

test('admits canonical native number strings and nullable text without object coercion', () => {
    const version = Object.freeze({
        id: '7',
        file_type: 'pdf',
        language_code: null,
        is_primary: '1',
        label: 'Reviewed copy',
    });
    expect(readPublicTocReferences(Object.freeze([version]), 'en')).toEqual([
        { id: 7, format: 'pdf', label: 'PDF · Reviewed copy', language: '' },
    ]);
    const poison = {
        toString: () => {
            throw new Error('Unexpected object coercion.');
        },
    };
    for (const key of [
        'id',
        'original_filename',
        'is_primary',
        'variant_label',
        'label',
        'readiness_status',
    ])
        expect(() =>
            readPublicTocReferences([{ id: 7, format: 'pdf', [key]: poison }], 'en'),
        ).toThrow('Invalid public table of contents.');
});
