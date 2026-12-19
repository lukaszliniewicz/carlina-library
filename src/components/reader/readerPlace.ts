import { __, sprintf } from '@wordpress/i18n';
import {
    getEpubHrefFromLocator,
    getPdfPageFromLocator,
    getPdfPageLabelFromLocator,
} from './locatorUtils';
import type { ReaderContentEntry } from './readerNavigationTypes';
import { epubReference } from './readerShareLinks';

export const READER_PLACE_CHAPTER_MAX = 200;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const normalise = (value: string): string =>
    Array.from(value.replace(/\s+/g, ' ').trim())
        .slice(0, READER_PLACE_CHAPTER_MAX)
        .join('')
        .trim();

export function savedReaderChapter(locator: unknown): string {
    return isRecord(locator) && typeof locator.chapter === 'string'
        ? normalise(locator.chapter)
        : '';
}

const flatten = (entries: readonly ReaderContentEntry[]): ReaderContentEntry[] =>
    entries.flatMap((entry) => [entry, ...flatten(entry.children)]);

const documentOf = (href: unknown): string => epubReference(href)?.document ?? '';
const fragmentOf = (href: unknown): string => epubReference(href)?.fragment.replace(/^#/, '') ?? '';

/**
 * The entry a place is in, among the contents entries of its file. A file's top-level
 * entries are its chapters; their sections stay under them. With one, that is the chapter.
 * With several (a converted book in one file), the anchor the engine saw at the place picks
 * the chapter; without one the reader cannot tell, and names none rather than a wrong one.
 */
function fileEntryFor(
    inFile: readonly ReaderContentEntry[],
    locator: unknown,
): ReaderContentEntry | undefined {
    // A file's top-level entries are the ones no other entry of the file contains;
    // mark the nested entries once instead of rebuilding each entry's subtree per pair.
    const nested = new Set<ReaderContentEntry>();
    for (const entry of inFile) for (const child of flatten(entry.children)) nested.add(child);
    const tops = inFile.filter((entry) => !nested.has(entry));
    if (tops.length === 1) return tops[0];
    const anchor =
        isRecord(locator) && typeof locator.toc_fragment === 'string' ? locator.toc_fragment : '';
    if (!anchor) return undefined;
    const at = inFile.find((entry) => fragmentOf(getEpubHrefFromLocator(entry.locator)) === anchor);
    if (!at) return undefined;
    const owner = new Map<ReaderContentEntry, ReaderContentEntry>();
    for (const top of tops) {
        owner.set(top, top);
        for (const child of flatten(top.children)) owner.set(child, top);
    }
    return owner.get(at);
}

/** The contents entry the reader is in: the entry for this file or page, or the nearest before it. */
export function readerContentEntryFor(
    format: 'pdf' | 'epub',
    locator: unknown,
    contents: readonly ReaderContentEntry[],
    spine?: readonly string[],
): ReaderContentEntry | undefined {
    const entries = flatten(contents);
    if (format === 'epub') {
        const current = documentOf(getEpubHrefFromLocator(locator));
        if (!current) return undefined;
        const documents = entries.map((entry) => documentOf(getEpubHrefFromLocator(entry.locator)));
        const inFile = entries.filter((_entry, index) => documents[index] === current);
        if (inFile.length) return fileEntryFor(inFile, locator);
        const order = (spine ?? []).map(documentOf);
        const position = order.indexOf(current);
        if (position < 0) return undefined;
        let best = -1;
        let bestEntry: ReaderContentEntry | undefined;
        entries.forEach((entry, index) => {
            const at = order.indexOf(documents[index] ?? '');
            // Strictly greater keeps the first entry in pre-order on a tie.
            if (documents[index] && at >= 0 && at < position && at > best) {
                best = at;
                bestEntry = entry;
            }
        });
        return bestEntry;
    }
    const page = getPdfPageFromLocator(locator);
    if (!page) return undefined;
    let bestPage = 0;
    let bestEntry: ReaderContentEntry | undefined;
    for (const entry of entries) {
        const entryPage = getPdfPageFromLocator(entry.locator);
        // Later entries win ties: the deeper heading is the more specific place.
        if (entryPage && entryPage <= page && entryPage >= bestPage) {
            bestPage = entryPage;
            bestEntry = entry;
        }
    }
    return bestEntry;
}

export function readerChapterFor(
    format: 'pdf' | 'epub',
    locator: unknown,
    contents: readonly ReaderContentEntry[],
    spine?: readonly string[],
): string {
    const saved = savedReaderChapter(locator);
    if (saved) return saved;
    const entry = readerContentEntryFor(format, locator, contents, spine);
    return entry ? normalise(entry.label) : '';
}

const positive = (value: unknown): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0 ? value : 0;

export function readerPlaceDetail(
    format: 'pdf' | 'epub',
    locator: unknown,
    options: { sentenceStart?: boolean } = {},
): string {
    if (!isRecord(locator)) return '';
    const upper = options.sentenceStart === true;
    if (format === 'epub') {
        const displayed = locator.displayed;
        const page = isRecord(displayed) ? positive(displayed.page) : 0;
        const total = isRecord(displayed) ? positive(displayed.total) : 0;
        if (!page || !total) return '';
        return upper
            ? sprintf(
                  /* translators: 1: page within the current chapter, 2: pages in that chapter. Sentence case, starts a line. */
                  __('Page %1$s of %2$s', 'free-library'),
                  String(page),
                  String(total),
              )
            : sprintf(
                  /* translators: 1: page within the current chapter, 2: pages in that chapter. Lower case, follows a chapter title. */
                  __('page %1$s of %2$s', 'free-library'),
                  String(page),
                  String(total),
              );
    }
    const visible = Array.isArray(locator.visible_pages)
        ? (locator.visible_pages as unknown[]).map(positive)
        : [];
    const first = visible[0] ?? 0;
    const last = visible[visible.length - 1] ?? 0;
    const count = positive(locator.page_count);
    if (visible.length > 1 && visible.every(Boolean)) {
        const total = count || 0;
        if (total)
            return upper
                ? sprintf(
                      /* translators: 1: first visible page, 2: last visible page, 3: pages in the document. Sentence case. */
                      __('Pages %1$s–%2$s of %3$s', 'free-library'),
                      String(first),
                      String(last),
                      String(total),
                  )
                : sprintf(
                      /* translators: 1: first visible page, 2: last visible page, 3: pages in the document. Lower case, follows a chapter title. */
                      __('pages %1$s–%2$s of %3$s', 'free-library'),
                      String(first),
                      String(last),
                      String(total),
                  );
    }
    const page = getPdfPageFromLocator(locator);
    if (!page) return '';
    const printedLabel = getPdfPageLabelFromLocator(locator);
    if (printedLabel && printedLabel !== String(page)) {
        if (count)
            return upper
                ? sprintf(
                      /* translators: 1: physical page number, 2: the page's printed label, 3: pages in the document. Sentence case. */
                      __('Page %1$s (%2$s) of %3$s', 'free-library'),
                      String(page),
                      printedLabel,
                      String(count),
                  )
                : sprintf(
                      /* translators: 1: physical page number, 2: the page's printed label, 3: pages in the document. Lower case, follows a chapter title. */
                      __('page %1$s (%2$s) of %3$s', 'free-library'),
                      String(page),
                      printedLabel,
                      String(count),
                  );
        return upper
            ? sprintf(
                  /* translators: 1: physical page number, 2: the page's printed label. Sentence case. */
                  __('Page %1$s (%2$s)', 'free-library'),
                  String(page),
                  printedLabel,
              )
            : sprintf(
                  /* translators: 1: physical page number, 2: the page's printed label. Lower case, follows a chapter title. */
                  __('page %1$s (%2$s)', 'free-library'),
                  String(page),
                  printedLabel,
              );
    }
    if (count)
        return upper
            ? sprintf(
                  /* translators: 1: current page, 2: pages in the document. Sentence case. */
                  __('Page %1$s of %2$s', 'free-library'),
                  String(page),
                  String(count),
              )
            : sprintf(
                  /* translators: 1: current page, 2: pages in the document. Lower case, follows a chapter title. */
                  __('page %1$s of %2$s', 'free-library'),
                  String(page),
                  String(count),
              );
    return upper
        ? sprintf(
              /* translators: %s: current page number. Sentence case. */
              __('Page %s', 'free-library'),
              String(page),
          )
        : sprintf(
              /* translators: %s: current page number. Lower case, follows a chapter title. */
              __('page %s', 'free-library'),
              String(page),
          );
}

export function withReaderPlaceChapter(locator: unknown, chapter: string): unknown {
    const clean = normalise(chapter);
    return isRecord(locator) && clean ? { ...locator, chapter: clean } : locator;
}
