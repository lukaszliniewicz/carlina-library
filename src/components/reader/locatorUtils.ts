const isLocatorRecord = (locator: unknown): locator is Record<string, unknown> =>
    typeof locator === 'object' && locator !== null && !Array.isArray(locator);

/** Locators stay opaque JSON; only checked primitive values become destinations. */
/** The PDF's printed page label for the locator's page, when the file carries labels. */
export const getPdfPageLabelFromLocator = (locator: unknown): string => {
    if (!isLocatorRecord(locator)) return '';
    const label = locator.page_label;
    return typeof label === 'string' ? label.trim() : '';
};

export const getPdfPageFromLocator = (locator: unknown): number => {
    if (!isLocatorRecord(locator)) return 0;
    const page = locator.page || locator.page_number || locator.pageNumber;
    if (typeof page !== 'number' && typeof page !== 'string') return 0;
    const number = Number(page);
    return Number.isSafeInteger(number) && number > 0 ? number : 0;
};

export const getEpubCfiFromLocator = (locator: unknown): string => {
    if (!isLocatorRecord(locator)) return '';
    const cfi = locator.cfi || locator.epub_cfi || locator.epubCfi;
    return typeof cfi === 'string' ? cfi : '';
};

export const getEpubHrefFromLocator = (locator: unknown): string => {
    if (!isLocatorRecord(locator)) return '';
    const href = locator.href || locator.epub_href || locator.epubHref;
    return typeof href === 'string' ? href : '';
};

export const getLocatorKey = (locator: unknown): string => {
    if (!locator || typeof locator !== 'object') return '';
    const cfi = getEpubCfiFromLocator(locator);
    if (cfi) return `epub:${cfi}`;
    const href = getEpubHrefFromLocator(locator);
    if (href) return `epub:${href}`;
    const page = getPdfPageFromLocator(locator);
    if (page) return `pdf:${page}`;
    try {
        const serialized = JSON.stringify(locator);
        return typeof serialized === 'string' ? serialized : '';
    } catch {
        return '';
    }
};
