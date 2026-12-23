/** The person's reading apps on the server: read them, connect one, disconnect one. */
import { libraryRestTransport } from '../../utils/libraryRestTransport';

export interface ReadingApp {
    id: number;
    name: string;
    created_at: string;
    last_used_at: string | null;
}

export interface ReadingApps {
    apps: ReadingApp[];
    user_name: string;
    limit: number;
    addresses: { catalogue: string | null; public: string | null; position: string | null };
    /** The site is reached over HTTPS. */
    encrypted: boolean;
    /** The site can have these addresses at all. */
    available: boolean;
}

export interface ConnectedApp {
    app: ReadingApp;
    password: string;
}

/** A refusal; the server's sentence is already in the person's language. */
export class ReadingAppsError extends Error {
    constructor(
        message = '',
        readonly code = '',
    ) {
        super(message);
    }
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const isApp = (value: unknown): value is ReadingApp =>
    isRecord(value) &&
    typeof value.id === 'number' &&
    typeof value.name === 'string' &&
    typeof value.created_at === 'string' &&
    (value.last_used_at === null || typeof value.last_used_at === 'string');

const isAddress = (value: unknown) => value === null || typeof value === 'string';

const isApps = (value: unknown): value is ReadingApps =>
    isRecord(value) &&
    Array.isArray(value.apps) &&
    value.apps.every(isApp) &&
    typeof value.user_name === 'string' &&
    typeof value.limit === 'number' &&
    isRecord(value.addresses) &&
    isAddress(value.addresses.catalogue) &&
    isAddress(value.addresses.public) &&
    isAddress(value.addresses.position) &&
    typeof value.encrypted === 'boolean' &&
    typeof value.available === 'boolean';

const isConnected = (value: unknown): value is ConnectedApp =>
    isRecord(value) && isApp(value.app) && typeof value.password === 'string';

const isDone = (value: unknown): value is { deleted: true } =>
    isRecord(value) && value.deleted === true;

export function readingAppsClient(settings: { rest_url: string; rest_nonce: string }) {
    const send = async <T>(
        method: 'GET' | 'POST' | 'DELETE',
        path: string,
        admit: (value: unknown) => value is T,
        data?: Record<string, unknown>,
    ): Promise<T> => {
        let response: Awaited<ReturnType<typeof libraryRestTransport>>;
        try {
            response = await libraryRestTransport({
                restUrl: settings.rest_url,
                path,
                method,
                headers: { 'X-WP-Nonce': settings.rest_nonce },
                ...(data ? { data } : {}),
            });
        } catch {
            throw new ReadingAppsError();
        }
        if (response.ok && admit(response.data)) return response.data;
        const refusal = !response.ok && isRecord(response.data) ? response.data : {};
        throw new ReadingAppsError(
            typeof refusal.message === 'string' ? refusal.message : '',
            typeof refusal.code === 'string' ? refusal.code : '',
        );
    };
    return {
        read: () => send('GET', 'reading-apps', isApps),
        connect: (name: string) => send('POST', 'reading-apps', isConnected, { name }),
        disconnect: async (id: number) => {
            try {
                await send('DELETE', `reading-apps/${id}`, isDone);
            } catch (error) {
                // Already gone, for example because the first answer was lost on the way.
                if (!(error instanceof ReadingAppsError && error.code === 'reading_app_not_found'))
                    throw error;
            }
        },
    };
}
