import type { ReaderContentEntry } from './readerNavigationTypes';
import { getEpubHrefFromLocator } from './locatorUtils';
import { epubReference } from './readerShareLinks';

/**
 * Where a place sits among the contents entries of one EPUB file. epub.js names only the file
 * a page is in, so a book that keeps several chapters in one file (common in converted books)
 * needs the anchors themselves: the last entry whose anchor starts at or before the place.
 */

const flatten = (entries: readonly ReaderContentEntry[]): ReaderContentEntry[] =>
    entries.flatMap((entry) => [entry, ...flatten(entry.children)]);

/** The contents' anchors (fragments without '#'), by file, in contents order. */
export function epubTocFragmentsByDocument(
    entries: readonly ReaderContentEntry[],
): Map<string, string[]> {
    const byDocument = new Map<string, string[]>();
    for (const entry of flatten(entries)) {
        const reference = epubReference(getEpubHrefFromLocator(entry.locator));
        const fragment = reference?.fragment.replace(/^#/, '') ?? '';
        if (!reference?.document || !fragment) continue;
        const list = byDocument.get(reference.document) ?? [];
        if (!list.includes(fragment)) list.push(fragment);
        byDocument.set(reference.document, list);
    }
    return byDocument;
}

/** Whether `later` starts after `earlier` starts (a descendant starts after its ancestor). */
const startsAfter = (doc: Document, earlier: Element, later: Element): boolean => {
    const start = doc.createRange();
    start.setStart(earlier, 0);
    start.collapse(true);
    try {
        return start.comparePoint(later, 0) > 0;
    } catch {
        return false;
    }
};

/**
 * The anchor, among `fragments`, of the last element that starts at or before the
 * start of `range`. A selection may span several anchors; it belongs where it starts.
 */
export function epubTocFragmentAt(
    doc: Document,
    fragments: readonly string[],
    range: Range,
): string {
    let from: Range;
    try {
        from = range.cloneRange();
        from.collapse(true);
    } catch {
        return '';
    }
    let best: { fragment: string; element: Element } | null = null;
    for (const fragment of fragments) {
        const element = doc.getElementById(fragment);
        if (!element) continue;
        let before: boolean;
        try {
            before = from.comparePoint(element, 0) <= 0;
        } catch {
            continue;
        }
        if (!before) continue;
        if (!best || startsAfter(doc, best.element, element)) best = { fragment, element };
    }
    return best?.fragment ?? '';
}
