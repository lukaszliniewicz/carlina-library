/**
 * The routes for sources: the folders on the server that the Library reads. Every
 * request carries the person's own session, and the server decides each one again.
 */
import { libraryRestTransport } from '../../../utils/libraryRestTransport';

type ActivityState = 'never_scanned' | 'scanning' | 'analysing' | 'grouping' | 'idle' | 'failed';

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
    last_scan: { finished_at: string; files: number; problems: number } | null;
    files: { waiting: number; analysed: number; unsupported: number; failed: number };
    /** What the scans suggest and nobody has decided yet, by kind. */
    proposals: {
        new_work: number;
        known_work: number;
        new_version: number;
        duplicate_file: number;
        deferred: number;
        folders_waiting: number;
    };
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

/** A refusal with the server's own sentence, which is already in the person's language. */
export class SourcesError extends Error {
    readonly code: string;
    constructor(code: string, message = '') {
        super(message);
        this.code = code;
    }
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

function isSource(value: unknown): value is Source {
    return (
        isRecord(value) &&
        typeof value.source_id === 'string' &&
        typeof value.label === 'string' &&
        (value.place === null || isRecord(value.place)) &&
        isRecord(value.activity) &&
        isRecord(value.files) &&
        isRecord(value.proposals)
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

export function createSourcesClient(settings: { rest_url: string; rest_nonce: string }) {
    async function send<T>(
        method: 'GET' | 'POST',
        path: string,
        admit: (value: unknown) => value is T,
        data?: Record<string, unknown>,
    ): Promise<T> {
        let response: Awaited<ReturnType<typeof libraryRestTransport>>;
        try {
            response = await libraryRestTransport({
                restUrl: settings.rest_url,
                path,
                method,
                headers: { 'X-WP-Nonce': settings.rest_nonce },
                ...(data === undefined ? {} : { data }),
            });
        } catch {
            throw new SourcesError('offline');
        }
        if (!response.ok) {
            const refusal = isRecord(response.data) ? response.data : {};
            throw new SourcesError(
                typeof refusal.code === 'string' ? refusal.code : 'unknown',
                typeof refusal.message === 'string' ? refusal.message : '',
            );
        }
        if (!admit(response.data)) throw new SourcesError('malformed');
        return response.data;
    }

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
    };
}

export type SourcesClient = ReturnType<typeof createSourcesClient>;
