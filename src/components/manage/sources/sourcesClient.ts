/** The routes for sources: the folders on the server that the Library reads. */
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

export interface Source {
    source_id: string;
    label: string;
    kind: string;
    /** Null when the server cannot read how the source is set up. */
    place: { alias: string; folder: string | null } | null;
    enabled: boolean;
    /** Whether the folder could be opened just now. */
    reachable: boolean;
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
}

export interface SourcesAnswer {
    setup: 'ready' | 'needs_setup' | 'needs_upgrade' | 'unavailable';
    can_add: boolean;
    roots: { alias: string; ready: boolean }[];
    refused: { alias: string; reason: string }[];
    sources: Source[];
}

export interface Blocked {
    reason: 'is_source' | 'contains_source' | 'inside_source' | 'nextcloud_data';
    label: string | null;
}

export interface FolderAnswer {
    alias: string;
    /** Null for the root itself. */
    folder: string | null;
    /** Why this folder cannot be added, or null. */
    blocked: Blocked | null;
    parent: string | null;
    folders: { name: string; folder: string; has_children: boolean; blocked: Blocked | null }[];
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
        Array.isArray(value.sources) &&
        value.sources.every(isSource)
    );
}

function isFolder(value: unknown): value is FolderAnswer {
    return isRecord(value) && typeof value.alias === 'string' && Array.isArray(value.folders);
}

export type SourceAction = 'scan' | 'cancel' | 'pause' | 'resume';

export function createSourcesClient(settings: SessionSettings) {
    const send = createSend(settings);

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
        act: (sourceId: string, action: SourceAction) =>
            send('POST', `sources/${sourceId}/${action}`, isSource),
        /** Say that the files the named scan did not find are gone. */
        confirmAbsent: (sourceId: string, scanRef: string) =>
            send('POST', `sources/${sourceId}/confirm-absent`, isSource, { scan_ref: scanRef }),
    };
}

export type SourcesClient = ReturnType<typeof createSourcesClient>;
