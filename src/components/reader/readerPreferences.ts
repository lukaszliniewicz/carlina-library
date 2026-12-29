import { EPUB_FONT_NAMES } from './epubFonts';
import type { EpubAppearance } from './epubAppearance';
import type { ReaderPdfFitMode } from './readerSizing';
import {
    LINE_SPACING_STEPS,
    PDF_BACKDROPS,
    isCompactReaderScreen,
    marginSteps,
    nearestStep,
    type LineSpacingStep,
    type MarginStep,
    type PdfBackdrop,
} from './readerDisplaySteps';
const key = 'free-library-reading-preferences-v1';
// Written only when a reader picks a fit, never for the default.
const pdfFitKey = 'free-library-pdf-fit-v1';
const pdfBackdropKey = 'free-library-pdf-backdrop-v1';

export type PdfFitScope = 'paged' | 'scroll';

const readPdfFitChoices = (): Record<string, unknown> => {
    const value: unknown = JSON.parse(localStorage.getItem(pdfFitKey) || '{}');
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? { ...value } : {};
};

export function readPdfFitChoice(scope: PdfFitScope): ReaderPdfFitMode | null {
    try {
        const choice = readPdfFitChoices()[scope];
        return choice === 'height' || choice === 'page' || choice === 'width' ? choice : null;
    } catch {
        return null;
    }
}

export function savePdfFitChoice(scope: PdfFitScope, mode: ReaderPdfFitMode) {
    let choices: Record<string, unknown> = {};
    try {
        choices = readPdfFitChoices();
    } catch {
        /* A damaged value is replaced. */
    }
    try {
        localStorage.setItem(pdfFitKey, JSON.stringify({ ...choices, [scope]: mode }));
    } catch {
        /* Storage is optional; the choice still applies until the reader closes. */
    }
}

/** Reset to default forgets the reader's own fits, so the fit follows the screen again. */
export function clearPdfFitChoices() {
    try {
        localStorage.removeItem(pdfFitKey);
    } catch {
        /* Storage is optional. */
    }
}

export function readPdfBackdrop(): PdfBackdrop {
    try {
        const value = localStorage.getItem(pdfBackdropKey);
        return PDF_BACKDROPS.find((backdrop) => backdrop === value) ?? 'auto';
    } catch {
        return 'auto';
    }
}

export function savePdfBackdrop(backdrop: PdfBackdrop): void {
    try {
        localStorage.setItem(pdfBackdropKey, backdrop);
    } catch {
        /* Storage is optional; the choice still applies until the reader closes. */
    }
}

const hideControlsKey = 'free-library-reader-hide-controls-v1';

/** Phones: whether the controls hide while the reader reads. On unless the reader turned it off. */
export function readReaderHideControls(): boolean {
    try {
        return localStorage.getItem(hideControlsKey) !== 'off';
    } catch {
        return true;
    }
}

export function saveReaderHideControls(hide: boolean): void {
    try {
        if (hide) localStorage.removeItem(hideControlsKey);
        else localStorage.setItem(hideControlsKey, 'off');
    } catch {
        /* Storage is optional; the choice still applies until the reader closes. */
    }
}

const singleKeysKey = 'free-library-reader-single-keys-v1';
/** What was chosen on this page, where the browser keeps nothing. */
let singleKeysHere: boolean | undefined;

/** Whether single letters do something in the reader. On unless somebody turned them off. */
export function readReaderSingleKeys(): boolean {
    if (singleKeysHere !== undefined) return singleKeysHere;
    try {
        return localStorage.getItem(singleKeysKey) !== 'off';
    } catch {
        return true;
    }
}

export function saveReaderSingleKeys(use: boolean): void {
    try {
        if (use) localStorage.removeItem(singleKeysKey);
        else localStorage.setItem(singleKeysKey, 'off');
        singleKeysHere = undefined;
    } catch {
        singleKeysHere = use;
    }
}

const inRange = (value: unknown, min: number, max: number): value is number =>
    typeof value === 'number' && Number.isFinite(value) && value >= min && value <= max;

const MARGIN_NAMES: readonly MarginStep[] = ['narrow', 'normal', 'wide'];

/**
 * Saved reading preferences. Margins come back as a step name, never a number, because the
 * same name means narrower margins on a phone: the engine works out the number for the
 * layout it is in, and again whenever the layout changes.
 */
export function readReaderPreferences(): Partial<Omit<EpubAppearance, 'pageMargin'>> & {
    margins?: MarginStep;
} {
    try {
        const value = JSON.parse(localStorage.getItem(key) || '{}');
        const result: Partial<Omit<EpubAppearance, 'pageMargin'>> & { margins?: MarginStep } = {};
        if (Object.hasOwn(EPUB_FONT_NAMES, value.font)) result.font = value.font;
        if (inRange(value.fontSize, 80, 180)) result.fontSize = value.fontSize;
        // A saved step name wins over the number; numbers from older versions snap to a step.
        if (Object.hasOwn(LINE_SPACING_STEPS, value.lineSpacing))
            result.lineHeight = LINE_SPACING_STEPS[value.lineSpacing as LineSpacingStep];
        else if (inRange(value.lineHeight, 1.2, 2.2))
            result.lineHeight =
                LINE_SPACING_STEPS[nearestStep(LINE_SPACING_STEPS, value.lineHeight)];
        if (MARGIN_NAMES.includes(value.margins)) result.margins = value.margins as MarginStep;
        else if (inRange(value.pageMargin, 0.5, 4))
            // Older versions saved their default on every open (1 on phones, 1.5 elsewhere):
            // those are Normal, not a choice. Other numbers snap on the wide scale.
            result.margins =
                value.pageMargin === 1 || value.pageMargin === 1.5
                    ? 'normal'
                    : nearestStep(marginSteps(false), value.pageMargin);
        if (['auto', 'single', 'spread'].includes(value.pageMode)) result.pageMode = value.pageMode;
        if (['comfortable', 'wide', 'full'].includes(value.readingWidth))
            result.readingWidth = value.readingWidth;
        if (['neutral', 'warm', 'cool', 'dark'].includes(value.surfaceTone))
            result.surfaceTone = value.surfaceTone;
        if (
            typeof value.customBackground === 'string' &&
            /^#[0-9a-f]{6}$/i.test(value.customBackground)
        )
            result.customBackground = value.customBackground;
        return result;
    } catch {
        return {};
    }
}
export function saveReaderPreferences(
    value: EpubAppearance,
    compact: boolean = isCompactReaderScreen(),
) {
    try {
        const {
            font,
            fontSize,
            lineHeight,
            pageMargin,
            pageMode,
            readingWidth,
            surfaceTone,
            customBackground,
        } = value;
        localStorage.setItem(
            key,
            JSON.stringify({
                font,
                fontSize,
                lineHeight,
                pageMargin,
                // Names are what current bundles read; numbers stay for older cached bundles.
                lineSpacing: nearestStep(LINE_SPACING_STEPS, lineHeight),
                margins: nearestStep(marginSteps(compact), pageMargin),
                pageMode,
                readingWidth,
                surfaceTone,
                customBackground,
            }),
        );
    } catch {
        /* Storage is optional; reading controls still work. */
    }
}
