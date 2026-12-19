import type { ReaderPageMode } from './readerSizing';

export type EpubColumnMode = ReaderPageMode | 'auto';
export type EpubReadingWidth = 'comfortable' | 'wide' | 'full';
interface EpubLayoutPreferences {
    pageMode: EpubColumnMode;
    readingWidth?: EpubReadingWidth;
    /** Text size as a percentage of the 16 px base font. */
    fontSize?: number;
    /** Page margin in rem, as the EPUB appearance applies it. */
    pageMargin?: number;
}

/**
 * Columns come only from the available width; the reading-width cap follows
 * the text size instead. "Normal" is a 34em measure per column and "Wide"
 * 44em, each plus the horizontal padding the appearance applies (and the
 * column gap, twice the margin, between columns); "Full" is the available
 * width. At the default 100% text size and 1.5rem margins the one-column
 * Normal cap is 592px.
 */
export const resolveEpubLayout = (preferences: EpubLayoutPreferences, availableWidth: number) => {
    const available = Math.max(1, Math.floor(Number.isFinite(availableWidth) ? availableWidth : 1));
    const columns: 1 | 2 =
        preferences.pageMode === 'single'
            ? 1
            : preferences.pageMode === 'spread'
              ? available >= 640
                  ? 2
                  : 1
              : available >= 1000
                ? 2
                : 1;
    const fontSize =
        preferences.fontSize !== undefined &&
        Number.isFinite(preferences.fontSize) &&
        preferences.fontSize > 0
            ? preferences.fontSize
            : 100;
    const pageMargin =
        preferences.pageMargin !== undefined &&
        Number.isFinite(preferences.pageMargin) &&
        preferences.pageMargin >= 0
            ? preferences.pageMargin
            : 1.5;
    const fontPx = (16 * fontSize) / 100;
    const paddingPx = Math.round(pageMargin * 16);
    const measureEm =
        preferences.readingWidth === 'wide' ? 44 : preferences.readingWidth === 'full' ? null : 34;
    const cap =
        measureEm === null
            ? available
            : columns === 2
              ? 2 * measureEm * fontPx + 2 * paddingPx + 2 * paddingPx
              : measureEm * fontPx + 2 * paddingPx;
    const width = Math.min(available, cap);
    // Even widths avoid half-pixel page strides in a spread, including inside a sidebar layout.
    return { columns, width: columns === 2 ? width - (width % 2) : width };
};
