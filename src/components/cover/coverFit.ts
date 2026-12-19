/**
 * How an image sits in a reader-facing cover frame, a 2:3 portrait like a book jacket.
 *
 * `fill`: close enough to a jacket (book scans, A4 pages, 3:4 photos) to fill the
 * frame, losing at most about a tenth of one dimension.
 * `framed`: too far off (square logos, video stills, long strips). The whole image
 * is shown over a blurred copy of itself, so nothing important is cropped and the
 * frame never shows empty bars.
 */
export type CoverFit = 'fill' | 'framed';

const MIN_FILL_RATIO = 0.58;
const MAX_FILL_RATIO = 0.8;

/** The fit for known pixel dimensions, or null when they are unknown or unusable. */
export function coverFit(width?: number, height?: number): CoverFit | null {
    if (
        typeof width !== 'number' ||
        typeof height !== 'number' ||
        !Number.isFinite(width) ||
        !Number.isFinite(height) ||
        width <= 0 ||
        height <= 0
    ) {
        return null;
    }
    const ratio = width / height;
    return ratio >= MIN_FILL_RATIO && ratio <= MAX_FILL_RATIO ? 'fill' : 'framed';
}
