/** Who sees a private work, where people have books of their own (ADR-0226). */
import { isRecord } from './records';

/** A private work as its owner reads of it, or somebody it is shared with. */
export interface KeptWork {
    readonly mine: boolean;
    /** With how many people it is shared. */
    readonly people: number;
    /** Whether a secret link opens it. */
    readonly link: boolean;
    /** Who shares it. */
    readonly from: string;
}

export function readKeptWork(value: unknown): KeptWork | null {
    if (value === undefined || value === null) return null;
    if (
        !isRecord(value) ||
        typeof value.mine !== 'boolean' ||
        typeof value.link !== 'boolean' ||
        typeof value.people !== 'number' ||
        !Number.isSafeInteger(value.people) ||
        value.people < 0
    )
        throw new Error('Invalid item card response.');
    return {
        mine: value.mine,
        people: value.people,
        link: value.link,
        from: typeof value.from === 'string' ? value.from : '',
    };
}
