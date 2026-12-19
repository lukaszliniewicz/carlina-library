import { __, sprintf } from '@wordpress/i18n';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import type { RefProxy } from 'pdfjs-dist/types/src/display/api';
import type { ReaderContentEntry } from './readerNavigationTypes';

export type PdfOutlineDocument = Pick<PDFDocumentProxy, 'getDestination' | 'getPageIndex'>;

const field = (value: unknown, key: string): unknown =>
    value !== null && typeof value === 'object' ? Reflect.get(value, key) : undefined;

const isPageReference = (value: unknown): value is RefProxy => {
    const num = field(value, 'num');
    const gen = field(value, 'gen');
    return (
        typeof num === 'number' &&
        Number.isSafeInteger(num) &&
        num > 0 &&
        typeof gen === 'number' &&
        Number.isSafeInteger(gen) &&
        gen >= 0
    );
};

/** SDK destinations begin with either a page reference or a zero-based page index. */
const resolvePdfOutlinePage = async (
    pdfDocument: PdfOutlineDocument,
    dest: unknown,
    pageCount: number,
    isCurrent: () => boolean,
) => {
    if (!isCurrent() || !dest) return 0;
    try {
        const destination: unknown =
            typeof dest === 'string' ? await pdfDocument.getDestination(dest) : dest;
        if (!isCurrent() || !Array.isArray(destination)) return 0;
        const reference: unknown = destination[0];
        const index = isPageReference(reference)
            ? await pdfDocument.getPageIndex(reference)
            : reference;
        return isCurrent() &&
            typeof index === 'number' &&
            Number.isSafeInteger(index) &&
            index >= 0 &&
            index < pageCount
            ? index + 1
            : 0;
    } catch {
        return 0;
    }
};

export const resolvePdfOutlineEntries = async (
    pdfDocument: PdfOutlineDocument,
    outlineItems: unknown,
    pageCount: number,
    parentKey = 'pdf-outline',
    isCurrent = () => true,
): Promise<ReaderContentEntry[]> => {
    if (
        !isCurrent() ||
        !Number.isSafeInteger(pageCount) ||
        pageCount <= 0 ||
        !Array.isArray(outlineItems)
    )
        return [];

    const entries = await Promise.all(
        outlineItems.map(async (item: unknown, index) => {
            if (!isCurrent()) return null;
            const id = `${parentKey}-${index}`;
            const children = await resolvePdfOutlineEntries(
                pdfDocument,
                field(item, 'items'),
                pageCount,
                id,
                isCurrent,
            );
            const page = await resolvePdfOutlinePage(
                pdfDocument,
                field(item, 'dest'),
                pageCount,
                isCurrent,
            );
            if (!isCurrent()) return null;
            const fallbackLocator = children.find((child) => child.locator)?.locator || null;
            const locator = page ? { format: 'pdf', page, page_count: pageCount } : fallbackLocator;
            let fallbackLabel: string = __('Untitled section', 'free-library');
            if (page) {
                /* translators: %s: page number. */
                fallbackLabel = sprintf(__('Page %s', 'free-library'), String(page));
            }
            const label = String(field(item, 'title') || '').trim() || fallbackLabel;
            if (!locator && children.length === 0) return null;
            return { id, label, locator: locator || {}, children };
        }),
    );
    return entries.filter((entry) => entry !== null);
};
