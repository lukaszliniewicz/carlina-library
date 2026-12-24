/** The routes for the Files tab: the numbers, one page of a list, and a new look. */
import { createSend, isRecord, type SessionSettings } from '../sources/sourcesTransport';

export type Place = 'server_public' | 'server_private' | 'google_drive' | 'media_library';
export type Storage = 'server' | 'google_drive' | 'media_library';
export type FileList = 'all' | 'used' | 'unused' | 'trash' | 'missing' | 'working';
export type Sort = 'size' | 'name' | 'date';

interface Sum {
    files: number;
    bytes: number;
}

export interface FilesSummary {
    look: {
        state: 'never' | 'looking' | 'done';
        started_at: string | null;
        /** When the last look that was finished ended, also while another one runs. */
        finished_at: string | null;
        /** What the look that runs has found so far. */
        files: number;
        /** What could not be read, in sentences to show. */
        problems: { storage: Storage; reason: string }[];
    };
    places: (Sum & { place: Place; unsized: number })[];
    lists: Record<Exclude<FileList, 'all'>, Sum>;
    /** Versions that are read from sources. Their files are not the Library's. */
    linked: number;
}

export interface FileUse {
    role:
        | 'file'
        | 'cover'
        | 'photo'
        | 'subtitle_archive'
        | 'course'
        | 'earlier_cover'
        | 'original'
        | 'trash'
        | 'leaving'
        | 'upload'
        | 'other';
    owner: 'item' | 'author' | 'course' | 'library';
    title: string | null;
    url: string | null;
    edit_url: string | null;
}

export interface StoredFile {
    id: number;
    name: string;
    place: Place;
    folder: string | null;
    drive_url: string | null;
    size: number | null;
    modified_at: string | null;
    visibility: 'public' | 'private' | null;
    state: 'present' | 'missing' | 'binned';
    standing: 'used' | 'unused' | 'trash' | 'working' | 'new';
    uses_total: number;
    uses: FileUse[];
}

export interface FilesPage {
    total: number;
    bytes: number;
    rows: StoredFile[];
}

export interface FilesQuery {
    list: FileList;
    place: Place | '';
    q: string;
    sort: Sort;
    page: number;
}

export const FILES_PER_PAGE = 50;

const isSum = (value: unknown): value is Sum =>
    isRecord(value) && typeof value.files === 'number' && typeof value.bytes === 'number';

const isSummary = (value: unknown): value is FilesSummary => {
    if (!isRecord(value) || !isRecord(value.look) || !isRecord(value.lists)) return false;
    const { lists } = value;
    return (
        typeof value.look.state === 'string' &&
        Array.isArray(value.look.problems) &&
        Array.isArray(value.places) &&
        value.places.every(isSum) &&
        ['used', 'unused', 'trash', 'missing', 'working'].every((list) => isSum(lists[list])) &&
        typeof value.linked === 'number'
    );
};

const isStoredFile = (value: unknown): value is StoredFile =>
    isRecord(value) &&
    typeof value.id === 'number' &&
    typeof value.name === 'string' &&
    typeof value.place === 'string' &&
    typeof value.uses_total === 'number' &&
    Array.isArray(value.uses) &&
    value.uses.every(isRecord);

const isPage = (value: unknown): value is FilesPage =>
    isSum({ ...(isRecord(value) ? value : {}), files: 0 }) &&
    isRecord(value) &&
    typeof value.total === 'number' &&
    Array.isArray(value.rows) &&
    value.rows.every(isStoredFile);

export function createFilesClient(settings: SessionSettings) {
    const send = createSend(settings);
    return {
        summary: () => send('GET', 'stored-files/summary', isSummary),
        look: () => send('POST', 'stored-files/look', isSummary),
        page: ({ list, place, q, sort, page }: FilesQuery) => {
            const query = new URLSearchParams({
                list,
                sort,
                // The largest and the newest first; names from the beginning.
                order: sort === 'name' ? 'asc' : 'desc',
                page: String(page),
                per_page: String(FILES_PER_PAGE),
            });
            if (place) query.set('place', place);
            if (q) query.set('q', q);
            return send('GET', `stored-files?${query.toString()}`, isPage);
        },
    };
}
