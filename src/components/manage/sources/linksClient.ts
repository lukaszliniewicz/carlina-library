/** The routes for files that works in the Library read from a source: which are gone or changed. */
import type { Draft } from './proposalsClient';
import { createSend, isRecord, type SessionSettings } from './sourcesTransport';

export interface LinkedFile {
    id: string;
    /** Sent back when the file is accepted: a link that has moved on is refused. */
    revision: number;
    state: 'gone' | 'changed';
    source: { id: string; label: string };
    /** Within the source; null while the settings of the source cannot be read. */
    folder: string | null;
    file: string;
    item: NonNullable<Draft['item']>;
    since: string;
    /** Why the changed file may be another book, or null. */
    maybe_other: 'format' | 'identifiers' | null;
    may_accept: boolean;
}

export interface LinkedFilesPage {
    total: number;
    rows: LinkedFile[];
    counts: { gone: number; changed: number };
}

interface Accepted {
    done: number;
    failed: { id: string; reason: string }[];
}

export const LINKS_PER_PAGE = 50;
/** The most that one request reads or accepts. */
export const LINKS_AT_ONCE = 200;

const isLinkedFile = (value: unknown): value is LinkedFile =>
    isRecord(value) &&
    typeof value.id === 'string' &&
    typeof value.revision === 'number' &&
    (value.state === 'gone' || value.state === 'changed') &&
    typeof value.file === 'string' &&
    isRecord(value.item);

const isPage = (value: unknown): value is LinkedFilesPage =>
    isRecord(value) &&
    typeof value.total === 'number' &&
    isRecord(value.counts) &&
    Array.isArray(value.rows) &&
    value.rows.every(isLinkedFile);

const isAccepted = (value: unknown): value is Accepted =>
    isRecord(value) && typeof value.done === 'number' && Array.isArray(value.failed);

export function createLinksClient(settings: SessionSettings) {
    const send = createSend(settings);
    const page = (query: Record<string, string>) =>
        send('GET', `source-links?${new URLSearchParams(query).toString()}`, isPage);
    return {
        page: (source: string, number: number) =>
            page({ source, page: String(number), per_page: String(LINKS_PER_PAGE) }),
        /** Every changed file that this person may accept and that is still the same book. */
        acceptable: async (source: string): Promise<LinkedFile[]> => {
            const found: LinkedFile[] = [];
            for (let number = 1; ; number += 1) {
                const { rows } = await page({
                    source,
                    state: 'changed',
                    page: String(number),
                    per_page: String(LINKS_AT_ONCE),
                });
                found.push(...rows.filter((row) => row.may_accept && !row.maybe_other));
                if (rows.length < LINKS_AT_ONCE) return found;
            }
        },
        accept: (rows: LinkedFile[]) =>
            send('POST', 'source-links/accept', isAccepted, {
                rows: rows.map(({ id, revision }) => ({ id, revision })),
            }),
    };
}

export type LinksClient = ReturnType<typeof createLinksClient>;
