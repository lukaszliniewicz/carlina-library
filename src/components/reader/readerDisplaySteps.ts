import { useEffect, useState } from '@wordpress/element';

export type LineSpacingStep = 'tight' | 'normal' | 'loose';
export type MarginStep = 'narrow' | 'normal' | 'wide';

export const LINE_SPACING_STEPS: Readonly<Record<LineSpacingStep, number>> = {
    tight: 1.4,
    normal: 1.65,
    loose: 1.9,
};

// Margins are in rem, as the engine's pageMargin is; phones get narrower values.
export const marginSteps = (compact: boolean): Readonly<Record<MarginStep, number>> =>
    compact ? { narrow: 0.5, normal: 1, wide: 1.75 } : { narrow: 0.75, normal: 1.5, wide: 2.5 };

// Ties go to the smaller value so a snapped number never drifts upwards.
export function nearestStep<T extends string>(
    steps: Readonly<Record<T, number>>,
    value: number,
): T {
    const names = Object.keys(steps) as T[];
    const first = names[0];
    if (first === undefined) throw new Error('nearestStep needs at least one step');
    if (!Number.isFinite(value)) return 'normal' in steps ? ('normal' as T) : first;
    let best = first;
    for (const name of names) {
        const distance = Math.abs(steps[name] - value);
        const bestDistance = Math.abs(steps[best] - value);
        if (distance < bestDistance || (distance === bestDistance && steps[name] < steps[best]))
            best = name;
    }
    return best;
}

/** Phones and tablets held upright get the phone layout: a top bar, a bottom bar and sheets. */
/** The text size of an EPUB, in per cent. */
export const EPUB_FONT_SIZE = { min: 80, max: 180, step: 10 } as const;
export const stepEpubFontSize = (size: number, direction: -1 | 1): number =>
    Math.min(
        EPUB_FONT_SIZE.max,
        Math.max(EPUB_FONT_SIZE.min, size + direction * EPUB_FONT_SIZE.step),
    );

export const READER_COMPACT_QUERY = '(max-width: 899px)';

export function isCompactReaderScreen(): boolean {
    return (
        typeof window !== 'undefined' &&
        typeof window.matchMedia === 'function' &&
        window.matchMedia(READER_COMPACT_QUERY).matches
    );
}

export type PdfBackdrop = 'auto' | 'grey' | 'warm' | 'dark';
export const PDF_BACKDROPS: readonly PdfBackdrop[] = ['auto', 'grey', 'warm', 'dark'];

const PDF_BACKDROP_COLOURS: Record<PdfBackdrop, { light: string; dark: string }> = {
    auto: { light: '#e5e7eb', dark: '#0d141c' },
    grey: { light: '#e5e7eb', dark: '#e5e7eb' },
    warm: { light: '#a9875d', dark: '#a9875d' },
    dark: { light: '#1f2937', dark: '#1f2937' },
};

export function pdfBackdropColour(backdrop: PdfBackdrop, mode: 'light' | 'dark'): string {
    return PDF_BACKDROP_COLOURS[backdrop][mode];
}

/** Follows {@link READER_COMPACT_QUERY}, so values that depend on the layout change with it. */
export function useCompactReaderScreen(): boolean {
    const [compact, setCompact] = useState(isCompactReaderScreen);
    useEffect(() => {
        if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') return;
        const query = window.matchMedia(READER_COMPACT_QUERY);
        const update = () => setCompact(query.matches);
        update();
        query.addEventListener?.('change', update);
        return () => query.removeEventListener?.('change', update);
    }, []);
    return compact;
}
