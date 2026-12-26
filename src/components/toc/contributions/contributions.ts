/** What the entries of one contents list are, and where else the same work is printed. */
import { createSend, isRecord, type SessionSettings } from '../../manage/sources/sourcesTransport';
import type { EntryGenre } from '../../../utils/entryGenres';

export interface SameWork {
    version_id: number;
    entry_id: string;
    label: string;
    item: { id: number; title: string; date_display: string; language_code: string };
}
export interface EntryFacts {
    id: string;
    genre: string;
    same_as: SameWork[];
    /** Places in items that this person may not edit. */
    same_as_hidden: number;
}
export interface Contributions {
    version_id: number;
    entries: EntryFacts[];
}
export interface FactChange {
    id: string;
    genre?: EntryGenre | '';
    same_as?: { version_id: number; entry_id: string } | null;
}

/** The server takes this many in one request. */
const AT_ONCE = 500;

const isText = (value: unknown): value is string => typeof value === 'string';
const isCount = (value: unknown): value is number =>
    Number.isSafeInteger(value) && Number(value) >= 0;

const isSameWork = (value: unknown): value is SameWork =>
    isRecord(value) &&
    isCount(value.version_id) &&
    isText(value.entry_id) &&
    isText(value.label) &&
    isRecord(value.item) &&
    isCount(value.item.id) &&
    isText(value.item.title) &&
    isText(value.item.date_display) &&
    isText(value.item.language_code);

const isFacts = (value: unknown): value is EntryFacts =>
    isRecord(value) &&
    isText(value.id) &&
    isText(value.genre) &&
    Array.isArray(value.same_as) &&
    value.same_as.every(isSameWork) &&
    isCount(value.same_as_hidden);

const isContributions =
    (versionId: number) =>
    (value: unknown): value is Contributions =>
        isRecord(value) &&
        value.version_id === versionId &&
        Array.isArray(value.entries) &&
        value.entries.every(isFacts);

const path = (versionId: number) => `tocs/versions/${versionId}/contributions`;

export const readContributions = (settings: SessionSettings, versionId: number) =>
    createSend(settings)('GET', path(versionId), isContributions(versionId));

export async function describeEntries(
    settings: SessionSettings,
    versionId: number,
    changes: readonly FactChange[],
): Promise<Contributions> {
    const send = createSend(settings);
    let answer: Contributions | null = null;
    for (let from = 0; from < changes.length; from += AT_ONCE)
        answer = await send('PUT', path(versionId), isContributions(versionId), {
            entries: changes.slice(from, from + AT_ONCE),
        });
    return answer ?? readContributions(settings, versionId);
}
