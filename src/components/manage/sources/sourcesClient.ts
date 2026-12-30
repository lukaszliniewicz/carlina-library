/** The routes for sources: the folders, on this server or another one, that the Library reads. */
import type { Contributor } from './proposalsClient';
import { createSend, isRecord, type SessionSettings } from './sourcesTransport';

type ActivityState =
    | 'never_scanned'
    | 'importing'
    | 'scanning'
    | 'analysing'
    | 'grouping'
    | 'creating'
    | 'taking_back'
    | 'removing'
    | 'idle'
    | 'failed';

export type Every = 'off' | 'daily' | 'weekly';

/** An account that can have books of its own. */
export interface Owner {
    id: number;
    name: string;
}

export interface Source {
    source_id: string;
    label: string;
    /** Whose books it holds; null when they are everybody's. The name is empty once the account is gone. */
    owner: Owner | null;
    kind: string;
    /** Null when the Library cannot read how the source is set up. */
    place:
        | { alias: string; folder: string | null }
        | { server: string; account: string; folder: string | null }
        | { server: string; bucket: string; folder: string | null }
        | null;
    enabled: boolean;
    /** Whether the folder could be opened just now, or by the last scan where it is on another server. */
    reachable: boolean;
    /** What runs on the other server, or null for a folder on this one. */
    service: 'nextcloud' | 'webdav' | 's3' | 'gdrive' | null;
    /** How it answered. */
    answer: 'ready' | 'missing' | 'refused' | 'locked' | 'unreachable' | null;
    activity: { state: ActivityState; found: number | null; reason: string | null };
    last_scan: {
        scan_ref: string;
        finished_at: string;
        files: number;
        problems: number;
    } | null;
    files: { waiting: number; analysed: number; unsupported: number; failed: number };
    /** What the scans suggest, by kind, and what became of it. */
    proposals: {
        new_work: number;
        known_work: number;
        new_version: number;
        duplicate_file: number;
        other_format: number;
        deferred: number;
        accepted: number;
        applied: number;
        withdrawing: number;
        folders_waiting: number;
    };
    /**
     * Files that works in the Library read and that are gone or changed, and files the last
     * scan did not find, of which so many are missing that somebody has to say they are gone.
     */
    links: { gone: number; changed: number; unseen: number };
    /**
     * Its files on their way into the Library. After a run that left something behind it says
     * so until the next one; null when nothing was asked for or everything was copied.
     */
    copying: { state: 'copying' | 'stopped'; files: number; reason: string | null } | null;
    /** Whether missing details are looked up by DOI and ISBN; null when that cannot be read just now. */
    lookups: boolean | null;
    /** How often it is scanned without anybody asking. */
    every: Every;
    next_scan: string | null;
    /** For a list of books in a file, how far it has been read; null for folders. */
    import: {
        name: string;
        format: string;
        /** Works in the file, and how many of them are in the review by now. */
        records: number;
        read: number;
        /** Entries without a title. */
        left_out: number;
    } | null;
    /** For a folder that was uploaded from a computer, what was announced, and what is there while it is open. */
    upload?: (Amount & { open: boolean; here: Amount | null }) | null;
}

interface Amount {
    files: number;
    bytes: number;
}

/** Which bytes of which file these are, and what the sender calls itself. */
interface Piece {
    path: string;
    size: number;
    from: number;
    sender: string;
}

/** What is there of a folder that is being uploaded. */
interface Uploaded {
    open: boolean;
    files: { path: string; size: number }[];
    maximum_piece_bytes: number;
}

/** What a column of a list of books can hold. */
export const IMPORT_FIELDS = [
    'title',
    'subtitle',
    'authors',
    'editors',
    'translators',
    'contributors',
    'published',
    'publisher',
    'place',
    'edition',
    'publication',
    'series',
    'series_index',
    'container',
    'volume',
    'issue',
    'pages',
    'language',
    'isbn',
    'doi',
    'type',
    'tags',
    'description',
    'personal',
    'nothing',
] as const;
export type ImportField = (typeof IMPORT_FIELDS)[number];

/** A work of a list as it would arrive in the review. */
export interface ImportedWork {
    item_type: 'book' | 'article';
    needs_check: boolean;
    title: string;
    authors?: { name: string }[];
    contributors?: Contributor[];
    published?: string;
    language?: string;
    publisher?: string;
    place?: string;
    edition?: string;
    series?: string;
    series_index?: string;
    container?: string;
    volume?: string;
    issue?: string;
    pages?: string;
    isbn?: string[];
    doi?: string;
    tags?: string[];
}

/** What the Library made of an uploaded list. Nothing has been added yet. */
export interface Reading {
    upload: string;
    name: string;
    size_bytes: number;
    /** An earlier import of the same file. */
    before: { source_id: string; label: string; added_at: string } | null;
    format: string;
    encoding: string;
    /** Null for a format that names its fields itself. */
    layout: {
        delimiter: string;
        has_heading: boolean;
        columns: { heading: string; field: ImportField; samples: string[] }[];
    } | null;
    records: number;
    left_out: number;
    examples: ImportedWork[];
}

/** What a person said about the file. The rest is guessed. */
export interface ImportChoices {
    encoding?: string;
    delimiter?: string;
    has_heading?: boolean;
    fields?: ImportField[];
}

export interface SourcesAnswer {
    setup: 'ready' | 'needs_setup' | 'needs_upgrade' | 'unavailable';
    can_add: boolean;
    roots: { alias: string; ready: boolean }[];
    refused: { alias: string; reason: string }[];
    /** Whether another server can be connected, and what is missing. */
    connect: { ready: boolean; reason: 'no_key' | 'invalid_key' | 'no_curl' | null };
    sources: Source[];
    /** Who can own a source. Missing where people keep no books of their own, and for those who may not add. */
    owners?: Owner[];
    /** Items that lost a file when its source was removed. */
    without_source: number;
}

/** What removing a source would do. */
export interface Removal {
    /** Works in the review that nobody has added. */
    waiting: number;
    /** Drafts that nobody has edited: they go with the source. */
    drafts: number;
    /** Items that stay, published ones and others. */
    published: number;
    others: number;
}

/** What copying the files of a source into the Library means, and how far it is. */
export interface Copying {
    state: 'idle' | 'copying' | 'stopped';
    /** Why the last run ended early, as a sentence. */
    reason: string | null;
    /** Files that are still to copy, their size, and how many have none that is known. */
    files: number;
    bytes: number;
    unsized: number;
    /** Files that are in the Library already. */
    copied: number;
    /** Drafts that nobody has edited: they are not copied. */
    left_out: number;
    /** Changed files that wait until somebody accepts them. */
    waiting: number;
    to: 'server' | 'google_drive' | 'bucket' | 'nextcloud';
    /** Room where the copies go; null when nobody can say. */
    free: number | null;
    /** Files that the last run could not copy, by a sentence that says why. */
    failed: { reason: string; files: number }[];
}

interface Removed {
    source: Source;
    /** What became of the app password that a Nextcloud had given; null when there was none to withdraw. */
    app_password: 'withdrawn' | 'left' | null;
}

/** A server that is being connected. It is kept for a few minutes, for this person only. */
export interface Connection {
    id: string;
    state: 'waiting' | 'connected' | 'expired';
    /** While waiting: where the person allows access. */
    login_url?: string;
    /** Once connected. */
    server?: string;
    /** Once connected to S3 storage. */
    bucket?: string;
    /** Whose Google Drive it is. */
    account?: string;
}

export interface Bucket {
    bucket: string;
    accessKey: string;
    secret: string;
    /** Empty: the site finds it out. */
    region: string;
}

export interface Login {
    login: string;
    password: string;
}

export interface Blocked {
    /** `whole_drive`: in Google Drive, a folder has to be chosen. `uploads`: the Library keeps its own files there. */
    reason:
        | 'is_source'
        | 'contains_source'
        | 'inside_source'
        | 'nextcloud_data'
        | 'uploads'
        | 'whole_drive';
    label: string | null;
}

export interface FolderAnswer {
    /** Null for the root itself. */
    folder: string | null;
    /** Why this folder cannot be added, or null. */
    blocked: Blocked | null;
    folders: { name: string; folder: string; blocked: Blocked | null }[];
    /** There are more than are listed. */
    more: boolean;
}

function isSource(value: unknown): value is Source {
    return (
        isRecord(value) &&
        typeof value.source_id === 'string' &&
        typeof value.label === 'string' &&
        (value.place === null || isRecord(value.place)) &&
        isRecord(value.activity) &&
        isRecord(value.files) &&
        isRecord(value.proposals) &&
        isRecord(value.links)
    );
}

function isSources(value: unknown): value is SourcesAnswer {
    return (
        isRecord(value) &&
        typeof value.setup === 'string' &&
        Array.isArray(value.roots) &&
        Array.isArray(value.refused) &&
        isRecord(value.connect) &&
        Array.isArray(value.sources) &&
        value.sources.every(isSource)
    );
}

const isRemoval = (value: unknown): value is Removal =>
    isRecord(value) &&
    ['waiting', 'drafts', 'published', 'others'].every((key) => typeof value[key] === 'number');

const isCopying = (value: unknown): value is Copying =>
    isRecord(value) &&
    typeof value.state === 'string' &&
    ['files', 'bytes', 'unsized', 'copied', 'left_out', 'waiting'].every(
        (key) => typeof value[key] === 'number',
    ) &&
    (value.free === null || typeof value.free === 'number') &&
    Array.isArray(value.failed) &&
    value.failed.every(isRecord);

const isRemoved = (value: unknown): value is Removed => isRecord(value) && isSource(value.source);

function isFolder(value: unknown): value is FolderAnswer {
    return isRecord(value) && 'blocked' in value && Array.isArray(value.folders);
}

const isUploaded = (value: unknown): value is Uploaded =>
    isRecord(value) && Array.isArray(value.files) && typeof value.maximum_piece_bytes === 'number';

const isReceived = (value: unknown): value is { received: number; complete: boolean } =>
    isRecord(value) && typeof value.received === 'number' && typeof value.complete === 'boolean';

function isConnection(value: unknown): value is Connection {
    return isRecord(value) && typeof value.id === 'string' && typeof value.state === 'string';
}

function isReading(value: unknown): value is Reading {
    return (
        isRecord(value) &&
        typeof value.upload === 'string' &&
        typeof value.records === 'number' &&
        typeof value.left_out === 'number' &&
        (value.layout === null ||
            (isRecord(value.layout) && Array.isArray(value.layout.columns))) &&
        Array.isArray(value.examples)
    );
}

export type SourceAction = 'scan' | 'cancel' | 'pause' | 'resume';

/** Nothing is said of an owner where the books are everybody's. */
const ownedBy = (owner: number) => (owner > 0 ? { owner } : {});

export function createSourcesClient(settings: SessionSettings) {
    const send = createSend(settings);
    const inside = (folder: string | null) =>
        folder === null ? '' : `?folder=${encodeURIComponent(folder)}`;

    return {
        list: () => send('GET', 'sources', isSources),
        setup: () => send('POST', 'sources/setup', isRecord, { confirm: true }),
        folders: (alias: string, folder: string | null) => {
            const query = new URLSearchParams({ alias });
            if (folder !== null) query.set('folder', folder);
            return send('GET', `sources/folders?${query.toString()}`, isFolder);
        },
        add: (alias: string, folder: string | null, label: string, owner: number) =>
            send('POST', 'sources', isSource, { alias, folder, label, ...ownedBy(owner) }),
        /** Start to connect a server: a Nextcloud by its address alone, any WebDAV server with a login. */
        connect: (url: string, login?: Login) =>
            send('POST', 'sources/connections', isConnection, { url, ...login }),
        connectBucket: (url: string, { accessKey, region, ...bucket }: Bucket) =>
            send('POST', 'sources/connections', isConnection, {
                url,
                ...bucket,
                access_key: accessKey,
                ...(region ? { region } : {}),
            }),
        /** Use the Google Drive that the Library is connected to. */
        connectDrive: () =>
            send('POST', 'sources/connections', isConnection, { service: 'gdrive' }),
        connection: (id: string) => send('GET', `sources/connections/${id}`, isConnection),
        connectedFolders: (id: string, folder: string | null) =>
            send('GET', `sources/connections/${id}/folders${inside(folder)}`, isFolder),
        /** Give up a connection. What was allowed for it is taken back. */
        disconnect: (id: string) => send('DELETE', `sources/connections/${id}`, isRecord),
        addConnected: (connection: string, folder: string | null, label: string, owner: number) =>
            send('POST', 'sources', isSource, { connection, folder, label, ...ownedBy(owner) }),
        /** Say whose books a source holds, before any work has come from it. */
        setOwner: (sourceId: string, owner: number) =>
            send('PUT', `sources/${sourceId}/owner`, isSource, { owner }),
        reconnect: (sourceId: string, connection: string) =>
            send('POST', `sources/${sourceId}/reconnect`, isSource, { connection }),
        act: (sourceId: string, action: SourceAction) =>
            send('POST', `sources/${sourceId}/${action}`, isSource),
        lookUp: (sourceId: string, enabled: boolean) =>
            send('POST', `sources/${sourceId}/lookups`, isSource, { enabled }),
        schedule: (sourceId: string, every: Every) =>
            send('POST', `sources/${sourceId}/schedule`, isSource, { every }),
        /** Upload a list of books. It is only looked at, and forgotten after a day. */
        readFile: (file: File) => {
            const form = new FormData();
            form.append('file', file);
            return send('POST', 'sources/imports/files', isReading, form);
        },
        readAgain: (upload: string, choices: ImportChoices) =>
            send('POST', `sources/imports/files/${upload}`, isReading, { ...choices }),
        forgetFile: (upload: string) => send('DELETE', `sources/imports/files/${upload}`, isRecord),
        importFile: (upload: string, label: string, choices: ImportChoices, owner: number) =>
            send('POST', 'sources/imports', isSource, {
                upload,
                label,
                ...choices,
                ...ownedBy(owner),
            }),
        /** Make a source for a folder that will be uploaded. */
        startUpload: (label: string, { files, bytes }: Amount, owner: number) =>
            send('POST', 'sources/uploads', isSource, { label, files, bytes, ...ownedBy(owner) }),
        uploaded: (sourceId: string) => send('GET', `sources/${sourceId}/upload`, isUploaded),
        sendPiece: (
            sourceId: string,
            { path, size, from, sender }: Piece,
            piece: Blob,
            signal: AbortSignal,
        ) =>
            send(
                'PUT',
                `sources/${sourceId}/upload?${new URLSearchParams({ path, size: String(size), from: String(from), sender }).toString()}`,
                isReceived,
                piece,
                signal,
            ),
        /** Say that nothing more will come. The folder is scanned at once. */
        finishUpload: (sourceId: string) => send('POST', `sources/${sourceId}/upload`, isSource),
        copying: (sourceId: string) => send('GET', `sources/${sourceId}/copying`, isCopying),
        /** Copy the files of the items that somebody looks after. It goes on in the background. */
        copy: (sourceId: string) => send('POST', `sources/${sourceId}/copying`, isCopying),
        stopCopying: (sourceId: string) => send('DELETE', `sources/${sourceId}/copying`, isCopying),
        removal: (sourceId: string) => send('GET', `sources/${sourceId}/removal`, isRemoval),
        /**
         * Remove a source, with the number of items that stay as the person saw it. Without
         * it, a removal that stopped goes on.
         */
        remove: (sourceId: string, stay?: number) =>
            send(
                'DELETE',
                `sources/${sourceId}${stay === undefined ? '' : `?stay=${stay}`}`,
                isRemoved,
            ),
        /** Say that the files the named scan did not find are gone. */
        confirmAbsent: (sourceId: string, scanRef: string) =>
            send('POST', `sources/${sourceId}/confirm-absent`, isSource, { scan_ref: scanRef }),
    };
}

export type SourcesClient = ReturnType<typeof createSourcesClient>;
