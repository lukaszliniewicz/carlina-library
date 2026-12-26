import { isRecord } from '../../utils/records';

/** So close to the end, the next visit begins again at the beginning. */
const NEARLY_OVER = 10;

/** Two libraries on one address each have a file number 8. */
const visitorKey = (versionId: number) =>
    `freeLibraryListening:${window.freeLibrarySettings?.rest_url ?? ''}:${versionId}`;

export interface ListeningLocator {
    format: 'audio';
    seconds: number;
    duration: number | null;
}

const tenth = (value: number) => Math.round(value * 10) / 10;

export const listeningLocator = (seconds: number, duration: number): ListeningLocator => ({
    format: 'audio',
    seconds: tenth(Math.max(0, seconds)),
    duration: duration > 0 ? tenth(duration) : null,
});

export const listeningPercent = (seconds: number, duration: number): number =>
    duration > 0 ? Math.round(Math.min(1, Math.max(0, seconds / duration)) * 10000) / 100 : 0;

/** Seconds from a saved locator, or null when it holds no place in a recording. */
export const savedSeconds = (locator: unknown): number | null =>
    isRecord(locator) &&
    typeof locator.seconds === 'number' &&
    Number.isFinite(locator.seconds) &&
    locator.seconds >= 0
        ? locator.seconds
        : null;

/** Where to go on: at the saved place, or at the beginning once it was heard to the end. */
export function startFrom(locator: unknown): number {
    const seconds = savedSeconds(locator);
    if (seconds === null) return 0;
    const duration = isRecord(locator) ? locator.duration : null;
    return typeof duration === 'number' && duration > 0 && seconds >= duration - NEARLY_OVER
        ? 0
        : seconds;
}

/** Somebody without an account keeps the place in the browser, and nowhere else. */
export function readVisitorPlace(versionId: number): unknown {
    try {
        return JSON.parse(localStorage.getItem(visitorKey(versionId)) || 'null');
    } catch {
        return null;
    }
}

export function keepVisitorPlace(versionId: number, locator: ListeningLocator): void {
    try {
        localStorage.setItem(visitorKey(versionId), JSON.stringify(locator));
    } catch {
        /* Private windows and full stores: the recording plays on. */
    }
}
