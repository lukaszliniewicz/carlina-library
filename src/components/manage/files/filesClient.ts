/** The routes for the Files tab: the numbers, one page of a list, a new look, deleting and moving. */
import { errorSentence } from '../sources/sourceWords';
import { createSend, isRecord, type SessionSettings } from '../sources/sourcesTransport';

export type Place =
    'server_public' | 'server_private' | 'google_drive' | 'bucket' | 'nextcloud' | 'media_library';
type Storage = 'server' | 'google_drive' | 'bucket' | 'nextcloud' | 'media_library';
/** Where a file can be stored, as a person chooses it. */
export type Destination = 'server' | 'google_drive' | 'bucket' | 'nextcloud';
export type FileList =
    'all' | 'used' | 'unused' | 'trash' | 'missing' | 'working' | 'aside' | 'deleted';
export type Sort = 'size' | 'name' | 'date';

interface Sum {
    files: number;
    bytes: number;
}

/** Why files were not deleted, in sentences to show, with how many each is true of. */
export type Kept = { reason: string; files: number }[];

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
    /** `movable` counts the files of a place that can be stored elsewhere. */
    places: (Sum & { place: Place; unsized: number; movable: Sum })[];
    lists: Record<Exclude<FileList, 'all'>, Sum>;
    /** Versions that are read from sources. Their files are not the Library's. */
    linked: number;
    /** The place chosen for new files, only while it cannot be used and the server takes them. */
    upload_fallback?: Exclude<Destination, 'server'>;
    deletion: {
        state: 'idle' | 'searching' | 'deleting';
        /** Still to do. */
        files: number;
        /** Done in the run that is under way, or in the last one. */
        deleted: number;
        kept: Kept;
    };
    moving: {
        state: 'idle' | 'moving';
        to: Destination | null;
        /** Still to do. */
        files: number;
        /** Done in the run that is under way, or in the last one. */
        moved: number;
        kept: Kept;
    };
}

/** What became of a request to delete or to move files. */
export interface FilesAnswer {
    accepted: number;
    refused: Kept;
    summary: FilesSummary;
}

/** Files that somebody chose, or all of one place. */
export type ToMove = { files: StoredFile[] } | { place: Place; files: number; bytes: number };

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
    state: 'present' | 'missing' | 'binned' | 'going' | 'leaving' | 'gone';
    standing: 'used' | 'unused' | 'trash' | 'working' | 'new' | 'aside' | 'deleted';
    uses_total: number;
    uses: FileUse[];
    can_delete: boolean;
    /** Why a file that nothing uses cannot be deleted here. */
    why_not: string | null;
    /** Why it stayed when somebody last asked for it to be deleted. */
    kept: string | null;
    can_move: boolean;
    /** It waits to be moved. */
    moving: boolean;
    /** It is the original of a file that was moved. */
    moved: boolean;
    deleted_at: string | null;
    deleted_by: string | null;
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
/** The most files that one request may name. */
const AT_ONCE = 200;

const isSum = (value: unknown): value is Sum =>
    isRecord(value) && typeof value.files === 'number' && typeof value.bytes === 'number';

const isKept = (value: unknown): value is Kept =>
    Array.isArray(value) &&
    value.every(
        (each) =>
            isRecord(each) && typeof each.reason === 'string' && typeof each.files === 'number',
    );

const isSummary = (value: unknown): value is FilesSummary => {
    if (!isRecord(value) || !isRecord(value.look) || !isRecord(value.lists)) return false;
    const { lists } = value;
    return (
        typeof value.look.state === 'string' &&
        Array.isArray(value.look.problems) &&
        Array.isArray(value.places) &&
        value.places.every(
            (place) => isSum(place) && isSum((place as { movable?: unknown }).movable),
        ) &&
        ['used', 'unused', 'trash', 'missing', 'working', 'aside', 'deleted'].every((list) =>
            isSum(lists[list]),
        ) &&
        typeof value.linked === 'number' &&
        isRecord(value.deletion) &&
        typeof value.deletion.files === 'number' &&
        isKept(value.deletion.kept) &&
        isRecord(value.moving) &&
        typeof value.moving.files === 'number' &&
        isKept(value.moving.kept)
    );
};

const isFilesAnswer = (value: unknown): value is FilesAnswer =>
    isRecord(value) &&
    typeof value.accepted === 'number' &&
    isKept(value.refused) &&
    isSummary(value.summary);

const isAsideAnswer = (value: unknown): value is { changed: number; summary: FilesSummary } =>
    isRecord(value) && typeof value.changed === 'number' && isSummary(value.summary);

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
    /** Ask for many files in as many requests as it takes, and add up the answers. */
    const ask = async (path: string, ids: number[], more: object = {}): Promise<FilesAnswer> => {
        const refused: Kept = [];
        let accepted = 0;
        let summary: FilesSummary | null = null;
        const refuse = (reason: string, files: number) => {
            const same = refused.find((each) => each.reason === reason);
            if (same) same.files += files;
            else refused.push({ reason, files });
        };
        for (let start = 0; ; start += AT_ONCE) {
            try {
                const answer = await send('POST', path, isFilesAnswer, {
                    ids: ids.slice(start, start + AT_ONCE),
                    ...more,
                });
                accepted += answer.accepted;
                for (const { reason, files } of answer.refused) refuse(reason, files);
                summary = answer.summary;
                if (start + AT_ONCE < ids.length) continue;
            } catch (reason) {
                if (!summary) throw reason;
                // The files before these are being worked on, so that is told, and why the rest is not.
                refuse(errorSentence(reason), ids.length - start);
            }
            return { accepted, refused, summary };
        }
    };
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
        /** Delete files for good. The Library looks once more whether anything uses them, and goes on in the background. */
        remove: (ids: number[]) => ask('stored-files/delete', ids),
        /** Store files elsewhere. The Library copies and compares each one in the background. */
        move: (what: ToMove, to: Destination): Promise<FilesAnswer> =>
            'place' in what
                ? send('POST', 'stored-files/move', isFilesAnswer, { place: what.place, to })
                : ask(
                      'stored-files/move',
                      what.files.map((file) => file.id),
                      { to },
                  ),
        /** Let go of what still waits. What has been moved stays moved. */
        stopMoving: () => send('DELETE', 'stored-files/move', isSummary),
        /** Take a file in Google Drive off the list of unused files, or put it back. */
        setAside: (id: number, aside: boolean) =>
            send('POST', 'stored-files/aside', isAsideAnswer, { ids: [id], aside }),
    };
}

export type FilesClient = ReturnType<typeof createFilesClient>;
