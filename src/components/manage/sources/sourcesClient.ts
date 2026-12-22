/** The routes for sources: the folders, on this server or another one, that the Library reads. */
import { createSend, isRecord, type SessionSettings } from './sourcesTransport';

type ActivityState =
    | 'never_scanned'
    | 'scanning'
    | 'analysing'
    | 'grouping'
    | 'creating'
    | 'taking_back'
    | 'idle'
    | 'failed';

export type Every = 'off' | 'daily' | 'weekly';

export interface Source {
    source_id: string;
    label: string;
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
    service: 'nextcloud' | 'webdav' | 's3' | null;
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
    /** Whether missing details are looked up by DOI and ISBN; null when that cannot be read just now. */
    lookups: boolean | null;
    /** How often it is scanned without anybody asking. */
    every: Every;
    next_scan: string | null;
}

export interface SourcesAnswer {
    setup: 'ready' | 'needs_setup' | 'needs_upgrade' | 'unavailable';
    can_add: boolean;
    roots: { alias: string; ready: boolean }[];
    refused: { alias: string; reason: string }[];
    /** Whether another server can be connected, and what is missing. */
    connect: { ready: boolean; reason: 'no_key' | 'invalid_key' | 'no_curl' | null };
    sources: Source[];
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
    reason: 'is_source' | 'contains_source' | 'inside_source' | 'nextcloud_data';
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

function isFolder(value: unknown): value is FolderAnswer {
    return isRecord(value) && 'blocked' in value && Array.isArray(value.folders);
}

function isConnection(value: unknown): value is Connection {
    return isRecord(value) && typeof value.id === 'string' && typeof value.state === 'string';
}

export type SourceAction = 'scan' | 'cancel' | 'pause' | 'resume';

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
        add: (alias: string, folder: string | null, label: string) =>
            send('POST', 'sources', isSource, { alias, folder, label }),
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
        connection: (id: string) => send('GET', `sources/connections/${id}`, isConnection),
        connectedFolders: (id: string, folder: string | null) =>
            send('GET', `sources/connections/${id}/folders${inside(folder)}`, isFolder),
        /** Give up a connection. What was allowed for it is taken back. */
        disconnect: (id: string) => send('DELETE', `sources/connections/${id}`, isRecord),
        addConnected: (connection: string, folder: string | null, label: string) =>
            send('POST', 'sources', isSource, { connection, folder, label }),
        reconnect: (sourceId: string, connection: string) =>
            send('POST', `sources/${sourceId}/reconnect`, isSource, { connection }),
        act: (sourceId: string, action: SourceAction) =>
            send('POST', `sources/${sourceId}/${action}`, isSource),
        lookUp: (sourceId: string, enabled: boolean) =>
            send('POST', `sources/${sourceId}/lookups`, isSource, { enabled }),
        schedule: (sourceId: string, every: Every) =>
            send('POST', `sources/${sourceId}/schedule`, isSource, { every }),
        /** Say that the files the named scan did not find are gone. */
        confirmAbsent: (sourceId: string, scanRef: string) =>
            send('POST', `sources/${sourceId}/confirm-absent`, isSource, { scan_ref: scanRef }),
    };
}

export type SourcesClient = ReturnType<typeof createSourcesClient>;
