import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { itemPath } from '../../utils/itemPath';
import { absoluteLibraryUrl, fullDate } from '../../utils/libraryAddress';
import { productName } from '../../utils/productName';
import { getReadingAnnotationTypeLabel } from './readingLabels';
import { getReaderLocatorPlace, getReadingAnnotationLocationSortKey } from './readingLocator';
import { getReadingAnnotationTags, getReadingDate, getReadingResourceKey } from './readingModel';
import { READING_PAGE_SIZE } from './workspaceRead';
import { readReadingAnnotations, ReadingAnnotation } from './workspaceRecords';

const READING_EXPORT_MAX_ITEMS = 5000;
const READING_EXPORT_MAX_REQUESTS = 51;

export class ReadingExportLimitError extends Error {}

const checkAbort = (signal: AbortSignal) => {
    if (signal.aborted) throw new DOMException('Aborted', 'AbortError');
};

/** Collect a complete bounded export before exposing any new rows or output. */
export async function readAnnotationExport({
    buildPath,
    signal,
}: {
    buildPath: (offset: number) => string;
    signal: AbortSignal;
}): Promise<ReadingAnnotation[]> {
    checkAbort(signal);
    const annotations: ReadingAnnotation[] = [];
    const ids = new Set<number>();
    let offset = 0;
    let requests = 0;
    let hasMore = true;
    while (hasMore) {
        checkAbort(signal);
        if (requests++ >= READING_EXPORT_MAX_REQUESTS) throw new ReadingExportLimitError();
        const response = await apiFetch<unknown>({ path: buildPath(offset), signal });
        checkAbort(signal);
        const page = readReadingAnnotations(response);
        if (page.length > READING_PAGE_SIZE) throw new Error('Invalid reading export page.');
        const added = page.filter((annotation) => !ids.has(annotation.id));
        if (page.length === READING_PAGE_SIZE && added.length === 0) {
            throw new Error('Reading export pagination made no progress.');
        }
        if (annotations.length + added.length > READING_EXPORT_MAX_ITEMS) {
            throw new ReadingExportLimitError();
        }
        annotations.push(...added);
        added.forEach((annotation) => ids.add(annotation.id));
        offset += page.length;
        hasMore = page.length === READING_PAGE_SIZE;
    }
    return annotations;
}

const localDateStamp = (date: Date): string =>
    [date.getFullYear(), date.getMonth() + 1, date.getDate()]
        .map((part, index) => String(part).padStart(index ? 2 : 4, '0'))
        .join('-');

const readerUrl = (annotation: ReadingAnnotation): string => {
    if (annotation.version_id > 0) {
        return absoluteLibraryUrl(
            `/reader/${annotation.version_id}/`,
            `?annotation=${annotation.id}`,
        );
    }
    return annotation.item?.slug ? absoluteLibraryUrl(itemPath(annotation.item.slug)) : '';
};

const quote = (text?: string | null): string[] => {
    const value = (text || '').replace(/\r\n?/g, '\n').trim();
    return value ? value.split('\n').map((line) => `> ${line}`.trimEnd()) : [];
};

const typeLine = (annotation: ReadingAnnotation, place: string, date: Date | null): string =>
    [getReadingAnnotationTypeLabel(annotation.annotation_type), place, date ? fullDate(date) : '']
        .filter(Boolean)
        .join(', ');

/** Keep member text from becoming Markdown structure at the start of a line. */
const escapeBlockLine = (line: string): string => {
    const numbered = line.match(/^([ \t]{0,3}\d+)\.(?=[ \t]|$)/);
    if (numbered) return `${numbered[1]}\\.${line.slice(numbered[0].length)}`;
    return /^([ \t]{0,3})([#>\-*+`])/.test(line)
        ? line.replace(/^([ \t]{0,3})([#>\-*+`])/, '$1\\$2')
        : line;
};

const escapeBlockText = (text: string): string => text.split('\n').map(escapeBlockLine).join('\n');

/** The PDF page, or the page the EPUB reader showed, after any chapter heading. */
const exportPageLabel = (annotation: ReadingAnnotation): string => {
    const { page, displayed } = getReaderLocatorPlace(annotation.locator);
    if (page > 0) {
        return sprintf(
            /* translators: %s: PDF page number, in a line such as "Highlight, page 3, 6 December 2026". */
            __('page %s', 'free-library'),
            String(page),
        );
    }
    if (displayed) {
        return sprintf(
            /* translators: 1: page shown in the e-book reader, 2: number of pages. */
            __('page %1$s of %2$s', 'free-library'),
            String(displayed.page),
            String(displayed.total),
        );
    }
    return '';
};

const entryLines = (annotation: ReadingAnnotation): string[] => {
    const pageLabel = exportPageLabel(annotation);
    const citation = (annotation.citation_text || '').trim();
    const note = (annotation.note || '').replace(/\r\n?/g, '\n').trim();
    const tags = getReadingAnnotationTags(annotation);
    const link = readerUrl(annotation);
    return [
        typeLine(
            annotation,
            pageLabel,
            getReadingDate(annotation.updated_at) || getReadingDate(annotation.created_at),
        ),
        ...(citation ? escapeBlockText(citation).split('\n') : []),
        ...quote(annotation.selected_text),
        ...(note
            ? [
                  sprintf(
                      /* translators: %s: the member's note. */
                      __('Note: %s', 'free-library'),
                      escapeBlockText(note),
                  ),
              ]
            : []),
        ...(tags.length
            ? [
                  sprintf(
                      /* translators: %s: comma-separated tags. */
                      __('Tags: %s', 'free-library'),
                      tags.join(', '),
                  ),
              ]
            : []),
        ...(link ? [link] : []),
    ];
};

const bookLines = (annotations: ReadingAnnotation[], now: Date): string[] => {
    const [first] = annotations;
    if (!first) return [];
    const title = first.item?.title || __('Untitled resource', 'free-library');
    const slug = first.item?.slug;
    const libraryName =
        window.freeLibrarySettings?.presentation?.catalogue_name?.trim() ||
        sprintf(
            /* translators: %s: Library name. */
            __('the %s', 'free-library'),
            productName(),
        );
    const ordered = [...annotations].sort((a, b) => {
        const keyA = getReadingAnnotationLocationSortKey(a);
        const keyB = getReadingAnnotationLocationSortKey(b);
        return keyA < keyB ? -1 : keyA > keyB ? 1 : a.id - b.id;
    });
    // Entries without a chapter in a PDF carry their page instead, and come first
    // so that none of them reads as part of the chapter above it.
    const pdfLoose = ordered.filter(
        (a) => !getReaderLocatorPlace(a.locator).chapter && a.format === 'pdf',
    );
    const epubLoose = ordered.filter(
        (a) => !getReaderLocatorPlace(a.locator).chapter && a.format !== 'pdf',
    );
    const chapters = new Map<string, ReadingAnnotation[]>();
    ordered.forEach((a) => {
        const { chapter } = getReaderLocatorPlace(a.locator);
        if (chapter) chapters.set(chapter, [...(chapters.get(chapter) || []), a]);
    });
    const lines = [
        sprintf(
            /* translators: %s: book title. */
            __('# My notes: %s', 'free-library'),
            title,
        ),
        '',
        ...(slug ? [absoluteLibraryUrl(itemPath(slug))] : []),
        sprintf(
            /* translators: 1: full date of the export, 2: name of the library. */
            __('Exported %1$s from %2$s', 'free-library'),
            fullDate(now),
            libraryName,
        ),
        '',
    ];
    const section = (heading: string, entries: ReadingAnnotation[]) => {
        if (heading) lines.push(`## ${heading}`, '');
        entries.forEach((entry) => lines.push(...entryLines(entry), ''));
    };
    section('', pdfLoose);
    chapters.forEach((entries, chapter) => section(chapter, entries));
    if (epubLoose.length) section(__('Elsewhere in the book', 'free-library'), epubLoose);
    return lines;
};

/** The notes as one document, a book at a time, that still reads well pasted elsewhere. */
export function formatReadingAnnotationsAsMarkdown(
    annotations: ReadingAnnotation[],
    now: Date = new Date(),
): string {
    const books = new Map<string, ReadingAnnotation[]>();
    annotations.forEach((annotation, index) => {
        const key = getReadingResourceKey(annotation) || `entry:${index}`;
        books.set(key, [...(books.get(key) || []), annotation]);
    });
    const lines = [...books.values()].flatMap((book) => bookLines(book, now));
    return `${lines.join('\n').trim()}\n`;
}

export function readingExportFileName(
    annotations: ReadingAnnotation[],
    now: Date = new Date(),
): string {
    const keys = new Set(
        annotations.map((a, index) => getReadingResourceKey(a) || `entry:${index}`),
    );
    const slug = keys.size === 1 ? annotations[0]?.item?.slug : '';
    return `my-notes-${slug ? `${slug}-` : ''}${localDateStamp(now)}.md`;
}
