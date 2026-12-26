import { isRecord } from '../../utils/records';

export interface Chapter {
    /** Seconds from the beginning of the recording. */
    start: number;
    /** May be empty: a file can mark a chapter without naming it. */
    title: string;
}

/** In order, without two at the same second; anything else in the list is dropped. */
export function readChapters(value: unknown): Chapter[] {
    if (!Array.isArray(value)) return [];
    const chapters: Chapter[] = [];
    for (const row of value) {
        if (!isRecord(row) || typeof row.start !== 'number' || !Number.isFinite(row.start))
            continue;
        const before = chapters[chapters.length - 1];
        if (row.start < 0 || (before && row.start <= before.start)) continue;
        chapters.push({
            start: row.start,
            title: typeof row.title === 'string' ? row.title.trim() : '',
        });
    }
    return chapters;
}

/** Position in the list, or -1 before the first chapter and without any. */
export function chapterAt(chapters: readonly Chapter[], seconds: number): number {
    let low = 0;
    let high = chapters.length;
    while (low < high) {
        const middle = Math.floor((low + high) / 2);
        const chapter = chapters[middle];
        // A jump to a chapter may land a hair before it: browsers round to the nearest frame.
        if (chapter && chapter.start <= seconds + 0.25) low = middle + 1;
        else high = middle;
    }
    return low - 1;
}

export interface Stretch {
    start: number;
    end: number;
}

/** What the slider covers: the chapter one is in, or the whole recording without chapters. */
export function stretchAt(chapters: readonly Chapter[], index: number, duration: number): Stretch {
    const chapter = chapters[index];
    const next = chapters[index + 1];
    const end = Math.max(0, duration);
    if (!chapter) return { start: 0, end: next ? Math.min(next.start, end || next.start) : end };
    return { start: chapter.start, end: Math.max(chapter.start, next ? next.start : end) };
}
