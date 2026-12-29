import apiFetch from '@wordpress/api-fetch';
import { isRecord } from '../../utils/records';

interface Folder {
    readonly name: string;
    /** Path within the source. */
    readonly path: string;
    readonly works: number;
}

export interface Level {
    readonly source: { readonly id: string; readonly name: string };
    readonly folder: string;
    readonly folders: readonly Folder[];
    /** The works that lie here, by title. */
    readonly works: readonly number[];
    /** How many works lie here and below. */
    readonly total: number;
}

interface Source {
    readonly id: string;
    readonly name: string;
    readonly works: number;
}

export interface Sources {
    readonly sources: readonly Source[];
    /** How many could not be read. */
    readonly unread: number;
}

const invalid = (): never => {
    throw new Error('Invalid folders response.');
};
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const count = (value: unknown): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0 ? value : invalid();
const record = (value: unknown): Record<string, unknown> => (isRecord(value) ? value : invalid());
const list = (value: unknown): unknown[] => (Array.isArray(value) ? value : invalid());

function readFolders(value: unknown): Level | Sources {
    const row = record(value);
    if (row.sources !== undefined)
        return {
            sources: list(row.sources).map((each) => {
                const source = record(each);
                return {
                    id: text(source.id),
                    name: text(source.name),
                    works: count(source.works),
                };
            }),
            unread: count(row.unread),
        };
    const source = record(row.source);
    return {
        source: { id: text(source.id), name: text(source.name) },
        folder: text(row.folder),
        folders: list(row.folders).map((each) => {
            const folder = record(each);
            return {
                name: text(folder.name),
                path: text(folder.path),
                works: count(folder.works),
            };
        }),
        works: list(row.works).map(count),
        total: count(row.total),
    };
}

const query = (source: string, folder: string, more: Record<string, string> = {}): string =>
    new URLSearchParams({
        ...(source ? { source } : {}),
        ...(folder ? { folder } : {}),
        ...more,
    }).toString();

/** The page of a folder. Without a source it is the page to begin with. */
export const folderPath = (source = '', folder = ''): string => {
    const address = query(source, folder);
    return `/folders${address ? `?${address}` : ''}`;
};

export const askFolder = async (source: string, folder: string, signal: AbortSignal) =>
    readFolders(
        await apiFetch<unknown>({ path: `source-folders?${query(source, folder)}`, signal }),
    );

/** Every work in a folder and below it. */
export const askWorksBelow = async (source: string, folder: string): Promise<number[]> =>
    list(
        record(
            await apiFetch<unknown>({
                path: `source-folders?${query(source, folder, { deep: '1' })}`,
            }),
        ).works,
    ).map(count);
