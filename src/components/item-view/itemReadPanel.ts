import type { ActionReadingCopy, ActionRecording } from './itemActionFiles';
import type { ReadingProgress } from '../../services/readingRecords';
import { FLOWING_FORMATS, PAGED_FORMATS } from '../../utils/libraryFiles';

/**
 * One of each kind. Text that adjusts to the screen comes first: it suits the phones
 * most readers use; the order never changes by device.
 */
const KINDS: readonly (readonly ActionReadingCopy['format'][])[] = [FLOWING_FORMATS, PAGED_FORMATS];

export interface ReadPanelCopies {
    /** One copy of each kind, in reading order. */
    readonly tiles: readonly ActionReadingCopy[];
    /** Readable copies that are not on a tile (earlier editions, other languages, extra copies). */
    readonly others: readonly ActionReadingCopy[];
}

const sameLanguage = (copy: { language_code: string }, itemLanguage: string): boolean =>
    !copy.language_code ||
    copy.language_code === 'und' ||
    !itemLanguage ||
    copy.language_code.toLowerCase().split('-')[0] === itemLanguage.toLowerCase().split('-')[0];

/**
 * The primary copy in the item's own language, then any primary copy, then the
 * first in the item's language, then the first.
 */
const chooseCopy = <T extends ActionReadingCopy | ActionRecording>(
    candidates: readonly T[],
    itemLanguage: string,
): T | undefined =>
    candidates.find((copy) => copy.is_primary && sameLanguage(copy, itemLanguage)) ??
    candidates.find((copy) => copy.is_primary) ??
    candidates.find((copy) => sameLanguage(copy, itemLanguage)) ??
    candidates[0];

/** The recording that "Listen" means; the player offers the others. */
export const selectRecording = (
    listenable: readonly ActionRecording[],
    itemLanguage: string,
): ActionRecording | undefined => chooseCopy(listenable, itemLanguage);

/**
 * The copy a reader means by "the EPUB" or "the PDF". Everything else stays
 * reachable under Other versions.
 */
export function selectReadCopies(
    readable: readonly ActionReadingCopy[],
    itemLanguage: string,
): ReadPanelCopies {
    const tiles: ActionReadingCopy[] = [];
    for (const formats of KINDS) {
        const format = formats.find((each) => readable.some((copy) => copy.format === each));
        const chosen = chooseCopy(
            readable.filter((copy) => copy.format === format),
            itemLanguage,
        );
        if (chosen) tiles.push(chosen);
    }
    const chosenIds = new Set(tiles.map((copy) => copy.id));
    return { tiles, others: readable.filter((copy) => !chosenIds.has(copy.id)) };
}

/**
 * Whether the item page shows the read panel instead of the sidebar actions:
 * a readable tile for someone allowed to read, or the login prompt for a
 * signed-out visitor who may not read but has something to read after login.
 * ItemView and ItemReadPanel share this one decision.
 */
export function selectReadingLayout(
    copies: ReadPanelCopies,
    state: {
        isLoggedIn: boolean;
        canRead: boolean;
        hasReadableFiles: boolean;
        summaryReadable: boolean;
    },
): boolean {
    if (state.canRead && copies.tiles.length > 0) return true;
    return !state.isLoggedIn && !state.canRead && (state.hasReadableFiles || state.summaryReadable);
}

export interface ContinueTarget<T = ActionReadingCopy> {
    readonly copy: T;
    readonly progress: ReadingProgress;
    /** 0 to 100. */
    readonly percent: number;
}

/**
 * Continue applies to the copy the saved place belongs to, whether or not it is
 * on a tile, so a reader who chose an earlier edition finds their way back to it.
 */
export function selectContinueTarget<T extends ActionReadingCopy | ActionRecording>(
    progress: ReadingProgress | null,
    readable: readonly T[],
): ContinueTarget<T> | null {
    if (!progress) return null;
    const copy = readable.find((candidate) => candidate.id === progress.version_id);
    if (!copy) return null;
    const percent = Number.isFinite(progress.progress_percent)
        ? Math.min(100, Math.max(0, progress.progress_percent))
        : 0;
    return { copy, progress, percent };
}
