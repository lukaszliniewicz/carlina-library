/** The speed one listens at, for every recording on this device. */
export const LISTENING_SPEEDS: readonly number[] = [0.75, 1, 1.25, 1.5, 1.75, 2];

const speedKey = 'freeLibraryListeningSpeed';

export function readListeningSpeed(): number {
    try {
        const value = Number(localStorage.getItem(speedKey));
        return LISTENING_SPEEDS.includes(value) ? value : 1;
    } catch {
        return 1;
    }
}

export function rememberListeningSpeed(value: number): void {
    try {
        if (value === 1) localStorage.removeItem(speedKey);
        else localStorage.setItem(speedKey, String(value));
    } catch {
        /* The speed holds for this page all the same. */
    }
}
