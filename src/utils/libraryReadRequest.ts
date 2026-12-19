import { libraryRestTransport } from './libraryRestTransport';

export interface LibraryReadOptions {
    restUrl: string;
    path: string;
    headers: Readonly<Record<string, string>>;
    signal: AbortSignal;
}
const invalid = () => new Error('The library response could not be loaded.');

export function isLibraryReadSessionError(error: unknown): boolean {
    return (
        typeof error === 'object' &&
        error !== null &&
        'code' in error &&
        error.code === 'rest_cookie_invalid_nonce' &&
        'data' in error &&
        typeof error.data === 'object' &&
        error.data !== null &&
        'status' in error.data &&
        error.data.status === 403
    );
}

/** Preserve the read owner's credentials instead of using global nonce refresh. */
export async function libraryReadResponse(options: LibraryReadOptions): Promise<{
    data: unknown;
    headers: Readonly<Pick<Headers, 'get'>>;
}> {
    const response = await libraryRestTransport({ ...options, method: 'GET' });
    if (!response.ok) {
        const error = invalid();
        const data = response.data;
        if (
            typeof data === 'object' &&
            data !== null &&
            'code' in data &&
            typeof data.code === 'string' &&
            'data' in data &&
            typeof data.data === 'object' &&
            data.data !== null &&
            'status' in data.data &&
            data.data.status === response.status
        ) {
            Object.assign(error, { code: data.code, data: { status: response.status } });
        }
        throw error;
    }
    return { data: response.data, headers: response.headers };
}

/** JSON-only consumers share exactly the same captured GET transport. */
export async function libraryReadRequest(options: LibraryReadOptions): Promise<unknown> {
    return (await libraryReadResponse(options)).data;
}
