import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import {
    formatReadingAnnotationsAsMarkdown,
    readAnnotationExport,
    readingExportFileName,
    ReadingExportLimitError,
} from '../readingExport';
import { ReadingAnnotation } from '../workspaceRecords';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const row = (id: number): ReadingAnnotation => ({
    id,
    item_id: id,
    version_id: id + 10000,
    format: 'pdf',
    annotation_type: 'note',
    locator: { page: 1 },
    note: null,
    created_at: '2026-10-15 10:00:00',
    updated_at: '2026-10-15 10:00:00',
});
const rows = (start: number, count: number) =>
    Array.from({ length: count }, (_, index) => row(start + index));
const options = () => ({
    buildPath: (offset: number) => `reader/annotations?limit=100&offset=${offset}`,
    signal: new AbortController().signal,
});
beforeEach(() => {
    fetchMock.mockReset();
});

test('reads a fresh complete snapshot from offset zero in server order', async () => {
    fetchMock
        .mockResolvedValueOnce(rows(1, 100))
        .mockResolvedValueOnce(rows(101, 100))
        .mockResolvedValueOnce(rows(201, 5));
    const result = await readAnnotationExport(options());
    expect(result.map(({ id }) => id)).toEqual(
        Array.from({ length: 205 }, (_, index) => index + 1),
    );
    expect(fetchMock.mock.calls.map(([{ path }]) => path)).toEqual([
        'reader/annotations?limit=100&offset=0',
        'reader/annotations?limit=100&offset=100',
        'reader/annotations?limit=100&offset=200',
    ]);
});

test('a healthy empty current filter is a complete empty snapshot', async () => {
    fetchMock.mockResolvedValue([]);
    expect(await readAnnotationExport(options())).toEqual([]);
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

test.each([{}, null, [{ ...row(101), note: {} }], [row(101), row(101)], rows(101, 101)])(
    'refuses malformed or oversized pages without accepting a partial result',
    async (response) => {
        fetchMock.mockResolvedValue(response);
        await expect(readAnnotationExport(options())).rejects.toThrow();
        expect(fetchMock).toHaveBeenCalledTimes(1);
    },
);

test('a full repeated page stops immediately rather than requesting indefinitely', async () => {
    fetchMock.mockResolvedValue(rows(1, 100));
    await expect(readAnnotationExport(options())).rejects.toThrow('no progress');
    expect(fetchMock).toHaveBeenCalledTimes(2);
});

test('the request bound also stops slowly advancing overlapping pages', async () => {
    let calls = 0;
    fetchMock.mockImplementation(async () =>
        calls++ === 0 ? rows(1, 100) : [...rows(2, 99), row(100 + calls)],
    );
    await expect(readAnnotationExport(options())).rejects.toBeInstanceOf(ReadingExportLimitError);
    expect(fetchMock).toHaveBeenCalledTimes(51);
});

test('exactly 5000 records succeed with an empty lookahead; a 5001st record refuses output', async () => {
    const page = (path: string) => Number(new URLSearchParams(path.split('?')[1]).get('offset'));
    fetchMock.mockImplementation(async ({ path }) => {
        const offset = page(String(path));
        return offset < 5000 ? rows(offset + 1, 100) : [];
    });
    expect(await readAnnotationExport(options())).toHaveLength(5000);
    expect(fetchMock).toHaveBeenCalledTimes(51);
    fetchMock.mockClear();
    fetchMock.mockImplementation(async ({ path }) => {
        const offset = page(String(path));
        return offset < 5000 ? rows(offset + 1, 100) : [row(5001)];
    });
    await expect(readAnnotationExport(options())).rejects.toBeInstanceOf(ReadingExportLimitError);
    expect(fetchMock).toHaveBeenCalledTimes(51);
});

test('a late malformed page discards the earlier successful page', async () => {
    fetchMock.mockResolvedValueOnce(rows(1, 100)).mockResolvedValueOnce({});
    await expect(readAnnotationExport(options())).rejects.toThrow();
    expect(fetchMock).toHaveBeenCalledTimes(2);
});

test('ignored transport cancellation cannot return records or launch another page', async () => {
    let finish: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementation(
        () =>
            new Promise((resolve) => {
                finish = resolve;
            }),
    );
    const controller = new AbortController();
    const result = readAnnotationExport({ ...options(), signal: controller.signal });
    await Promise.all([
        expect(result).rejects.toMatchObject({ name: 'AbortError' }),
        controller.abort(),
        finish(rows(101, 100)),
    ]);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await expect(
        readAnnotationExport({ ...options(), signal: controller.signal }),
    ).rejects.toMatchObject({ name: 'AbortError' });
    expect(fetchMock).toHaveBeenCalledTimes(1);
});

describe('Markdown export', () => {
    const now = new Date(2026, 11, 6, 12);
    const entry = (id: number, patch: Partial<ReadingAnnotation>): ReadingAnnotation => ({
        id,
        item_id: 7,
        version_id: 70,
        format: 'epub',
        annotation_type: 'highlight',
        locator: { chapter: 'Chapter 1', cfi: `epubcfi(/6/${id})` },
        created_at: '2026-10-15 10:00:00',
        updated_at: '2026-10-15 10:00:00',
        item: { id: 7, title: 'The Book', slug: 'the-book' },
        ...patch,
    });
    const originalSettings = window.freeLibrarySettings;
    const originalLang = document.documentElement.lang;
    beforeEach(() => {
        document.documentElement.lang = 'en-GB';
        window.freeLibrarySettings = {
            library_page_url: 'https://library.example/library/',
        } as typeof window.freeLibrarySettings;
    });
    afterEach(() => {
        window.freeLibrarySettings = originalSettings;
        document.documentElement.lang = originalLang;
    });

    test('groups by chapter with full links and dates, and no percentage', () => {
        const markdown = formatReadingAnnotationsAsMarkdown(
            [
                entry(2, {
                    note: 'Remember this',
                    tags: ['peace', 'hope'],
                    selected_text: 'Second line\nthird line',
                    locator: { chapter: ' Chapter\n 1 ', cfi: 'epubcfi(/6/4)', progress: 40 },
                }),
                entry(1, { selected_text: 'First', sort_key: 'epub:a' }),
                entry(4, {
                    format: 'pdf',
                    annotation_type: 'bookmark',
                    version_id: 71,
                    locator: { page: 12 },
                }),
                entry(3, { locator: { cfi: 'epubcfi(/6/9)' }, annotation_type: 'bookmark' }),
            ],
            now,
        );
        expect(markdown).toBe(
            [
                '# My notes: The Book',
                '',
                'https://library.example/library/item/the-book',
                'Exported 6 December 2026 from the Carlina Library',
                '',
                'Bookmark, page 12, 15 October 2026',
                'https://library.example/library/reader/71/?annotation=4',
                '',
                '## Chapter 1',
                '',
                'Highlight, 15 October 2026',
                '> First',
                'https://library.example/library/reader/70/?annotation=1',
                '',
                'Highlight, 15 October 2026',
                '> Second line',
                '> third line',
                'Note: Remember this',
                'Tags: peace, hope',
                'https://library.example/library/reader/70/?annotation=2',
                '',
                '## Elsewhere in the book',
                '',
                'Bookmark, 15 October 2026',
                'https://library.example/library/reader/70/?annotation=3',
                '',
            ].join('\n'),
        );
        expect(markdown).not.toContain('%');
    });

    test('a citation prints its text, and several books each get a heading', () => {
        const markdown = formatReadingAnnotationsAsMarkdown(
            [
                entry(1, { annotation_type: 'citation', citation_text: 'Doe (2020), p. 4.' }),
                entry(2, { item_id: 8, item: { id: 8, title: 'Other', slug: 'other' } }),
            ],
            now,
        );
        expect(markdown).toContain('Citation, 15 October 2026\nDoe (2020), p. 4.\nhttps');
        expect(markdown.match(/^# My notes: /gm)).toHaveLength(2);
        expect(markdown.indexOf('The Book')).toBeLessThan(markdown.indexOf('Other'));
    });

    test('file names follow the book count and the local date', () => {
        expect(readingExportFileName([entry(1, {})], now)).toBe('my-notes-the-book-2026-12-06.md');
        expect(
            readingExportFileName(
                [entry(1, {}), entry(2, { item_id: 8, item: { id: 8, title: 'O', slug: 'o' } })],
                now,
            ),
        ).toBe('my-notes-2026-12-06.md');
    });

    test('a chapter heading keeps the PDF page and the EPUB displayed page', () => {
        const markdown = formatReadingAnnotationsAsMarkdown(
            [
                entry(1, {
                    format: 'pdf',
                    locator: { chapter: 'Chapter 2', page: 9 },
                }),
                entry(2, {
                    locator: {
                        chapter: 'Chapter 2',
                        cfi: 'epubcfi(/6/4)',
                        displayed: { page: 3, total: 10 },
                    },
                }),
            ],
            now,
        );
        expect(markdown).toContain('Highlight, page 9, 15 October 2026');
        expect(markdown).toContain('Highlight, page 3 of 10, 15 October 2026');
    });

    test('note and citation lines cannot become Markdown structure', () => {
        const markdown = formatReadingAnnotationsAsMarkdown(
            [
                entry(1, {
                    annotation_type: 'citation',
                    citation_text: '# Heading\n> quoted\n1. first',
                }),
                entry(2, {
                    note: 'Remember\n- dash item\n* star item\n+ plus item\n```\ncode',
                }),
            ],
            now,
        );
        expect(markdown).toContain('\\# Heading');
        expect(markdown).toContain('\\> quoted');
        expect(markdown).toContain('1\\. first');
        expect(markdown).toContain('\\- dash item');
        expect(markdown).toContain('\\* star item');
        expect(markdown).toContain('\\+ plus item');
        expect(markdown).toContain('\\```');
        expect(markdown).not.toMatch(/^# Heading$/m);
        expect(markdown).not.toMatch(/^- dash item$/m);
    });

    test('links are absolute without a configured base', () => {
        window.freeLibrarySettings = {} as typeof window.freeLibrarySettings;
        expect(formatReadingAnnotationsAsMarkdown([entry(1, {})], now)).toContain(
            `${window.location.origin}/reader/70/?annotation=1`,
        );
    });

    test('a note keeps its own runs of blank lines', () => {
        const markdown = formatReadingAnnotationsAsMarkdown(
            [entry(1, { note: 'First paragraph\n\n\nSecond paragraph' })],
            now,
        );
        expect(markdown).toContain('First paragraph\n\n\nSecond paragraph');
    });
});
