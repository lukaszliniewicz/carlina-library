import apiFetch from '@wordpress/api-fetch';
import { isRecord } from '../utils/records';

/** Stars of the person who is signed in, by item. */
export type Ratings = Readonly<Record<number, number>>;

/** What this page knows of them; null until they are read, or when they could not be. */
let known: Ratings | null = null;
let reading = false;
let failed = false;
let writes: Promise<unknown> = Promise.resolve();
const listeners = new Set<() => void>();

const show = (next: Ratings | null) => {
    known = next;
    listeners.forEach((listener) => listener());
};

export const subscribeToRatings = (listener: () => void): (() => void) => {
    listeners.add(listener);
    return () => {
        listeners.delete(listener);
    };
};

export const ratingsNow = (): Ratings | null => known;

export function readRatings(value: unknown): Ratings {
    const rows = isRecord(value) ? value.ratings : null;
    if (!isRecord(rows)) throw new Error('Invalid ratings response.');
    const ratings: Record<number, number> = {};
    for (const [key, stars] of Object.entries(rows)) {
        const id = Number(key);
        if (!Number.isSafeInteger(id) || id <= 0) throw new Error('Invalid ratings response.');
        if (typeof stars !== 'number' || !Number.isInteger(stars) || stars < 1 || stars > 5)
            throw new Error('Invalid ratings response.');
        ratings[id] = stars;
    }
    return ratings;
}

async function read(): Promise<void> {
    reading = true;
    try {
        show(readRatings(await apiFetch<unknown>({ path: 'users/me/ratings' })));
        failed = false;
    } catch {
        failed = true;
    } finally {
        reading = false;
    }
}

/** Read them once for the whole page, however many cards ask. */
export const loadRatings = (): void => {
    if (known === null && !reading && !failed) void read();
};

/** Show the new stars at once and save them, one after another; false when they could not be saved. */
export function saveRating(itemId: number, stars: number): Promise<boolean> {
    const next: Record<number, number> = { ...known };
    if (stars > 0) next[itemId] = stars;
    else delete next[itemId];
    show(next);
    const write = writes.then(async () => {
        try {
            const answer = await apiFetch<unknown>({
                path: `users/me/ratings/${itemId}`,
                method: 'PUT',
                data: { stars },
            });
            if (isRecord(answer) && answer.item_id === itemId && answer.stars === stars)
                return true;
        } catch {
            // What the library has kept is read again below.
        }
        await read();
        return false;
    });
    writes = write;
    return write;
}
