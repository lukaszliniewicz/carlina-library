import { __ } from '@wordpress/i18n';
import type { ReaderContentEntry } from './readerNavigationTypes';

const isRecord = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);

/** Consume the SDK's normalized NCX/NAV fields, preserving generated URL identities. */
export const mapEpubTocEntries = (
    tocItems: unknown,
    parentKey = 'epub-toc',
): ReaderContentEntry[] => {
    if (!Array.isArray(tocItems)) return [];
    const nodes: readonly unknown[] = tocItems;
    return nodes
        .map((item: unknown, index) => {
            if (!isRecord(item)) return null;
            const id = `${parentKey}-${index}`;
            const children = mapEpubTocEntries(item.subitems, id);
            const href = typeof item.href === 'string' ? item.href.trim() : '';
            // A part heading without its own target is plain text, not a button
            // borrowing its first child's place.
            const locator = href ? { format: 'epub', href } : null;
            const label =
                (typeof item.label === 'string' ? item.label.trim() : '') ||
                href ||
                __('Untitled section', 'free-library');
            if (!locator && children.length === 0) return null;
            return { id, label, locator, children };
        })
        .filter((entry) => entry !== null);
};

// epub.js draws saved highlights as SVG marks over the chapter frame, in the
// host document, with one rect per line. The marks carry the reader's classes.
const savedHighlightMarks =
    '.free-library-epub-highlight rect,.free-library-epub-highlight-active rect,.free-library-epub-highlight-located rect';

/** The saved EPUB highlight at a point on the reader surface. It opens at a click on itself. */
export const savedEpubHighlightAt = (surface: ParentNode, x: number, y: number): Element | null => {
    const line = Array.from(surface.querySelectorAll(savedHighlightMarks)).find((mark) => {
        const rect = mark.getBoundingClientRect();
        return x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom;
    });
    return line?.closest('g') ?? line ?? null;
};
