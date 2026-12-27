/** The routes for what an agent checked: its runs, and taking one back. */
import { createSend, isRecord, type SessionSettings } from './sourcesTransport';

export interface CheckRun {
    run: string;
    state: 'open' | 'done' | 'undone';
    date: string;
    /** Whose agent it was. */
    by: string;
    /** Null for a check of every source. */
    source: string | null;
    counts: {
        checked: number;
        changed: number;
        unsure: number;
        waiting: number;
        /** Works that taking it back would go through, also after it stopped halfway. */
        to_undo: number;
    };
}

interface Undone {
    /** Works whose details are again as they were. */
    undone: number;
    /** Works that kept the changes, because they are in the Library already. */
    left_added: number;
    /** Works still to go through. */
    to_undo: number;
    more: boolean;
}

const COUNTS = ['checked', 'changed', 'unsure', 'waiting', 'to_undo'];

const isRun = (value: unknown): value is CheckRun => {
    if (!isRecord(value) || !isRecord(value.counts)) return false;
    const { counts } = value;
    return (
        typeof value.run === 'string' &&
        typeof value.state === 'string' &&
        typeof value.date === 'string' &&
        typeof value.by === 'string' &&
        (value.source === null || typeof value.source === 'string') &&
        COUNTS.every((name) => typeof counts[name] === 'number')
    );
};

const isRuns = (value: unknown): value is { runs: CheckRun[] } =>
    isRecord(value) && Array.isArray(value.runs) && value.runs.every(isRun);

const isUndone = (value: unknown): value is Undone =>
    isRecord(value) &&
    typeof value.undone === 'number' &&
    typeof value.left_added === 'number' &&
    typeof value.to_undo === 'number' &&
    typeof value.more === 'boolean';

export function createChecksClient(settings: SessionSettings) {
    const send = createSend(settings);
    return {
        runs: (source: string) =>
            send('GET', `source-checks?${new URLSearchParams({ source }).toString()}`, isRuns),
        /** One request may do a part and say so. */
        undo: (run: string) => send('POST', `source-checks/${run}/undo`, isUndone),
    };
}

export type ChecksClient = ReturnType<typeof createChecksClient>;
