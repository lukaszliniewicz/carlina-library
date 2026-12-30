interface LibraryRestOptions {
    restUrl: string;
    path: string;
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    headers: Readonly<Record<string, string>>;
    signal?: AbortSignal;
    /** Sent as JSON, or as it is when it is a form with a file or a piece of one. */
    data?: unknown;
}
const invalid = () => new Error('The library response could not be loaded.');

/** Put a path and its query on the REST address, which has a query of its own under plain permalinks. */
function extendRestUrl(endpoint: URL, path: URL): void {
    const restRoute = endpoint.searchParams.get('rest_route');
    if (restRoute !== null) {
        endpoint.searchParams.set(
            'rest_route',
            `${restRoute.replace(/\/?$/, '/')}${path.pathname.slice(1)}`,
        );
    } else endpoint.pathname = `${endpoint.pathname.replace(/\/?$/, '/')}${path.pathname.slice(1)}`;
    // Replace endpoint defaults, then retain repeated native fields such as exclude[].
    for (const key of new Set(path.searchParams.keys())) endpoint.searchParams.delete(key);
    path.searchParams.forEach((value, key) => endpoint.searchParams.append(key, value));
}

/** The address of a route, for what the browser fetches by itself, such as an image. */
export function libraryRestUrl(restUrl: string, path: string): string {
    const endpoint = new URL(restUrl, window.location.origin);
    extendRestUrl(endpoint, new URL(path, `${window.location.origin}/`));
    return endpoint.toString();
}

/** Transport only: callers retain operation validation, current authority and outcome decoding. */
export async function libraryRestTransport(options: LibraryRestOptions): Promise<{
    ok: boolean;
    status: number;
    data: unknown;
    headers: Readonly<Pick<Headers, 'get'>>;
}> {
    if (
        typeof options.restUrl !== 'string' ||
        !options.restUrl.trim() ||
        typeof options.path !== 'string' ||
        !options.path.trim() ||
        /^(?:[a-z][a-z\d+.-]*:|\/\/)/i.test(options.path) ||
        !['GET', 'POST', 'PUT', 'PATCH', 'DELETE'].includes(options.method) ||
        (options.data !== undefined &&
            options.method !== 'POST' &&
            options.method !== 'PUT' &&
            options.method !== 'PATCH')
    )
        throw invalid();
    const endpoint = new URL(options.restUrl, window.location.origin);
    const path = new URL(options.path, `${window.location.origin}/`);
    if (
        endpoint.origin !== window.location.origin ||
        !['http:', 'https:'].includes(endpoint.protocol) ||
        endpoint.username ||
        endpoint.password ||
        options.restUrl.includes('#') ||
        path.origin !== window.location.origin ||
        options.path.includes('#')
    )
        throw invalid();
    extendRestUrl(endpoint, path);
    let body: string | FormData | Blob | undefined;
    if (options.data instanceof FormData || options.data instanceof Blob) body = options.data;
    else if (options.data !== undefined) {
        try {
            body = JSON.stringify(options.data);
        } catch {
            throw invalid();
        }
        if (body === undefined) throw invalid();
    }
    const response = await fetch(endpoint.toString(), {
        method: options.method,
        credentials: 'same-origin',
        redirect: 'error',
        headers: {
            Accept: 'application/json',
            // The browser names the type of a form itself, with the boundary it chose.
            ...(typeof body === 'string' ? { 'Content-Type': 'application/json' } : {}),
            ...(body instanceof Blob ? { 'Content-Type': 'application/octet-stream' } : {}),
            ...options.headers,
        },
        ...(options.signal === undefined ? {} : { signal: options.signal }),
        ...(body === undefined ? {} : { body }),
    });
    let data: unknown;
    try {
        data = await response.json();
    } catch {
        throw invalid();
    }
    return { ok: response.ok, status: response.status, data, headers: response.headers };
}
