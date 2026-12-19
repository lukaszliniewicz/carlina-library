import { MY_LIBRARY_ROUTE } from '../../utils/libraryReturn';

/** Place a library-relative destination under the configured catalogue address. */
export const resolveLibraryDestination = (
    routeBaseUrl: string | undefined,
    destination: string,
): string => {
    if (
        !routeBaseUrl ||
        destination.startsWith('?') ||
        destination.startsWith('#') ||
        /^[a-z][a-z\d+.-]*:/i.test(destination)
    ) {
        return destination;
    }

    const base = routeBaseUrl.replace(/\/+$/, '');
    const relative = destination.replace(/^\/+/, '');
    return relative ? `${base}/${relative}` : `${base}/`;
};

/**
 * My Library's own route for the current query. The legacy share token is
 * dropped: it is a bearer credential, never part of a return address.
 */
export const libraryListRoute = (search: string): string => {
    const query = new URLSearchParams(search);
    query.delete('share_token');
    const value = query.toString();
    return `${MY_LIBRARY_ROUTE}${value ? `?${value}` : ''}`;
};
