import { isRecord } from '../../utils/records';

/** One file of a recording that has several. */
export interface Part {
    /** Seconds from the beginning of the whole. */
    start: number;
    duration: number;
}

/** Each file begins where the last one ends. A list that says otherwise is not one to play by. */
export function readParts(value: unknown): Part[] {
    if (!Array.isArray(value)) return [];
    const parts: Part[] = [];
    for (const row of value) {
        if (!isRecord(row) || typeof row.start !== 'number' || typeof row.duration !== 'number')
            return [];
        const last = parts[parts.length - 1];
        const from = last ? last.start + last.duration : 0;
        if (!(row.duration >= 0) || !(Math.abs(row.start - from) < 1)) return [];
        parts.push({ start: row.start, duration: row.duration });
    }
    return parts.length > 1 ? parts : [];
}

/** Which file plays at a moment of the whole; the first one where there is only one. */
export function partAt(parts: readonly Part[], seconds: number): number {
    let index = 0;
    while (index + 1 < parts.length && (parts[index + 1]?.start ?? Infinity) <= seconds) index += 1;
    return index;
}

/** The address of one file: that of the recording, and which of its files. */
export const partAddress = (address: string, parts: readonly Part[], index: number): string =>
    parts.length ? `${address}${address.includes('?') ? '&' : '?'}part=${index + 1}` : address;
