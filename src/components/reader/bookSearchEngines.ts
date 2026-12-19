import type { SearchBook, BookSearchResult } from './bookSearchTypes';
import type { PDFDocumentProxy, PDFPageProxy } from 'pdfjs-dist';
import type { TextItem } from 'pdfjs-dist/types/src/display/api';
import type { Book } from 'epubjs';
import type Navigation from 'epubjs/types/navigation';
import type { NavItem } from 'epubjs/types/navigation';
import type Section from 'epubjs/types/section';
import { __, sprintf } from '@wordpress/i18n';
import { searchableText, searchRanges } from '../../utils/searchText';

const matchExcerpt = (text: string, start: number, end: number) =>
    (start > 65 ? '…' : '') +
    text.slice(Math.max(0, start - 65), end + 100) +
    (end + 100 < text.length ? '…' : '');

const searchYield = () => new Promise<void>((resolve) => setTimeout(resolve, 0));

type PdfSearchDocument = Pick<PDFDocumentProxy, 'numPages'> & {
    getPage: (number: number) => Promise<Pick<PDFPageProxy, 'getTextContent'>>;
};
type EpubSearchSection = Pick<Section, 'url' | 'cfiFromRange'>;
type EpubSearchBook = Pick<Book, 'load'> & {
    spine: { each: (visit: (section: EpubSearchSection) => void) => void };
    navigation?: Pick<Navigation, 'toc'>;
};
interface PdfTextEntry {
    text: string;
    items: { index: number; start: number; end: number }[];
    mapped: ReturnType<typeof searchableText>;
}
interface EpubTextEntry {
    text: string;
    nodes: { node: Node; start: number; end: number }[];
    headings: { start: number; title: string }[];
    doc: Document;
    mapped: ReturnType<typeof searchableText>;
}

// A reader instance owns this cache. It cannot cross a book/version or survive teardown.
// Entries are bounded by the character budget; `maxEntries` also bounds how many are
// kept. EPUB entries retain a parsed Document, so they keep a small count cap, while
// PDF entries are text plus item offsets and the character budget bounds them alone:
// a count cap would evict each page of a long book before a repeated search reaches it.
function textCache<T extends { text: string }>(maxEntries = Number.POSITIVE_INFINITY) {
    const entries = new Map<number, T>();
    let size = 0;
    return {
        get(key: number) {
            const value = entries.get(key);
            if (value) {
                entries.delete(key);
                entries.set(key, value);
            }
            return value;
        },
        set(key: number, value: T) {
            if (value.text.length > 500_000) return;
            entries.set(key, value);
            size += value.text.length;
            while (entries.size > maxEntries || size > 1_000_000) {
                const oldest = entries.keys().next().value!;
                size -= entries.get(oldest)!.text.length;
                entries.delete(oldest);
            }
        },
    };
}
function progress(update: Parameters<SearchBook>[2]) {
    let last = 0;
    return (found: BookSearchResult[], scanned: number, total: number, textless?: number) => {
        const now = Date.now();
        if (scanned === 1 || scanned === total || found.length >= 200 || now - last >= 75) {
            update(found, scanned, total, textless);
            last = now;
        }
    };
}

export const pdfSearch = (pdf: PdfSearchDocument): SearchBook => {
    const cache = textCache<PdfTextEntry>();
    return async (query, signal, update) => {
        const found: BookSearchResult[] = [],
            report = progress(update);
        let textless = 0;
        for (let number = 1; number <= pdf.numPages; number++) {
            if (signal.aborted) return;
            let entry = cache.get(number);
            if (!entry) {
                const page = await pdf.getPage(number);
                if (signal.aborted) return;
                const content = await page.getTextContent();
                if (signal.aborted) return;
                let text = '';
                const items: { index: number; start: number; end: number }[] = [];
                let previous: TextItem | null = null;
                content.items.forEach((item, index) => {
                    if (!('str' in item) || typeof item.str !== 'string') return;
                    if (previous) {
                        // PDF.js declares transform members as any. Consume only
                        // the numeric positions, retaining NaN/nonadjacency for
                        // absent values instead of asserting a fixed tuple.
                        const currentTransform: readonly unknown[] | undefined = Array.isArray(
                            item.transform,
                        )
                            ? item.transform
                            : undefined;
                        const previousTransform: readonly unknown[] | undefined = Array.isArray(
                            previous.transform,
                        )
                            ? previous.transform
                            : undefined;
                        const height = Math.abs(
                            previous.height || Number(previousTransform?.[3]) || 0,
                        );
                        const adjacent =
                            height > 0 &&
                            currentTransform &&
                            previousTransform &&
                            Math.abs(Number(currentTransform[5]) - Number(previousTransform[5])) <
                                height * 0.2 &&
                            Number(currentTransform[4]) -
                                Number(previousTransform[4]) -
                                previous.width <
                                height * 0.15;
                        text += previous.hasEOL
                            ? '\n'
                            : adjacent || /\s$/.test(text) || /^\s/.test(item.str)
                              ? ''
                              : ' ';
                    }
                    items.push({ index, start: text.length, end: text.length + item.str.length });
                    text += item.str;
                    previous = item;
                });
                entry = { text, items, mapped: searchableText(text) };
                cache.set(number, entry);
            }
            if (!entry.text.trim()) textless++;
            for (const range of searchRanges(entry.text, [query], entry.mapped)) {
                if (found.length >= 200) break;
                const textRanges = entry.items
                    .filter((item) => item.end > range.start && item.start < range.end)
                    .map((item) => ({
                        index: item.index,
                        start: Math.max(0, range.start - item.start),
                        end: Math.min(item.end, range.end) - item.start,
                    }));
                found.push({
                    /* translators: %d: page number. */
                    label: sprintf(__('Page %d', 'free-library'), number),
                    excerpt: matchExcerpt(entry.text, range.start, range.end),
                    locator: { format: 'pdf', page: number, search_ranges: textRanges },
                });
            }
            if (signal.aborted) return;
            report(found, number, pdf.numPages, textless);
            if (found.length >= 200) return;
            await searchYield();
        }
    };
};

export const epubSearch = (book: EpubSearchBook): SearchBook => {
    const cache = textCache<EpubTextEntry>(16);
    const toc = (entries: readonly NavItem[]): NavItem[] =>
        entries.flatMap((entry) => [entry, ...toc(entry.subitems || [])]);
    return async (query, signal, update) => {
        if (signal.aborted) return;
        const sections: EpubSearchSection[] = [];
        book.spine.each((section) => sections.push(section));
        const found: BookSearchResult[] = [],
            report = progress(update);
        const navigation = toc(book.navigation?.toc || []);
        for (const [index, section] of sections.entries()) {
            if (signal.aborted) return;
            let entry = cache.get(index);
            if (!entry) {
                // Raw XML search does not prepare chapter illustrations or fonts.
                const loaded: unknown = await book.load(section.url);
                if (signal.aborted) return;
                if (!(loaded instanceof Document))
                    throw new Error('reader_search_document_unavailable');
                const doc = loaded;
                const walker = doc.createTreeWalker(doc.body || doc.documentElement, 4);
                const nodes: { node: Node; start: number; end: number }[] = [];
                const headings: { start: number; title: string }[] = [];
                let text = '',
                    node: Node | null,
                    previousBlock: Element | null = null;
                while ((node = walker.nextNode())) {
                    if (node.parentElement?.closest('script,style,noscript')) continue;
                    const block =
                        node.parentElement?.closest(
                            'p,div,section,article,li,h1,h2,h3,h4,h5,h6,blockquote,td',
                        ) || null;
                    if (block && block !== previousBlock && text && !text.endsWith('\n'))
                        text += '\n';
                    previousBlock = block;
                    if (
                        block?.matches('h1,h2,h3,h4,h5,h6') &&
                        headings[headings.length - 1]?.title !== block.textContent?.trim()
                    )
                        headings.push({
                            start: text.length,
                            title: block.textContent?.trim() || '',
                        });
                    const value = node.textContent || '';
                    nodes.push({ node, start: text.length, end: text.length + value.length });
                    text += value;
                }
                entry = { text, nodes, headings, doc, mapped: searchableText(text) };
                cache.set(index, entry);
            }
            for (const match of searchRanges(entry.text, [query], entry.mapped)) {
                if (found.length >= 200) break;
                const first = entry.nodes.find((node) => node.end > match.start),
                    last = entry.nodes.find((node) => node.end >= match.end);
                if (!first || !last) continue;
                const range = entry.doc.createRange();
                range.setStart(first.node, Math.max(0, match.start - first.start));
                range.setEnd(last.node, match.end - last.start);
                const chapter = [...entry.headings]
                    .reverse()
                    .find((heading) => heading.start <= match.start)?.title;
                const nav = navigation.find((item) => {
                    const [href = ''] = String(item.href).split('#');
                    return section.url.endsWith(href);
                });
                found.push({
                    /* translators: %d: section number. */
                    label:
                        chapter ||
                        nav?.label?.trim() ||
                        sprintf(
                            /* translators: %d: section number. */
                            __('Section %d', 'free-library'),
                            index + 1,
                        ),
                    excerpt: matchExcerpt(entry.text, match.start, match.end),
                    locator: { format: 'epub', cfi: section.cfiFromRange(range) },
                });
            }
            if (signal.aborted) return;
            report(found, index + 1, sections.length);
            if (found.length >= 200) return;
            await searchYield();
        }
    };
};
