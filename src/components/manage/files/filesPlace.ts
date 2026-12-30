/** The list as search parameters on Manage's own address: `&list=&place=&q=&sort=&page=`. */
import type { FileList, FilesQuery, Place, Sort } from './filesClient';

export const FILE_LISTS: FileList[] = [
    'all',
    'used',
    'unused',
    'trash',
    'missing',
    'working',
    'aside',
    'deleted',
];
/** Lists that most libraries have nothing in: they are offered when they hold something. */
export const SOMETIMES: FileList[] = ['working', 'aside', 'deleted'];
const PLACES: Place[] = [
    'server_public',
    'server_private',
    'google_drive',
    'bucket',
    'nextcloud',
    'media_library',
];
export const SORTS: Sort[] = ['size', 'date', 'name'];

/** What this tab adds to the keys that the Translations tab has too. */
export const FILES_KEYS = ['list', 'place', 'sort', 'storage'];

/** The page on which a person chooses where new files are stored: `&storage=1`. */
export const storageParams = (before: URLSearchParams, open: boolean): URLSearchParams => {
    const next = new URLSearchParams(before);
    if (open) next.set('storage', '1');
    else next.delete('storage');
    return next;
};

const known = <T extends string>(values: T[], value: string | null): T | undefined =>
    values.find((each) => each === value);

export function readFilesQuery(params: URLSearchParams): FilesQuery {
    const page = params.get('page') ?? '';
    return {
        list: known(FILE_LISTS, params.get('list')) ?? 'all',
        place: known(PLACES, params.get('place')) ?? '',
        q: (params.get('q') ?? '').slice(0, 100),
        sort: known(SORTS, params.get('sort')) ?? 'size',
        page: /^[1-9][0-9]{0,6}$/.test(page) ? Number(page) : 1,
    };
}

export function filesParams(before: URLSearchParams, query: FilesQuery): URLSearchParams {
    const next = new URLSearchParams(before);
    for (const key of [...FILES_KEYS, 'q', 'page']) next.delete(key);
    if (query.list !== 'all') next.set('list', query.list);
    if (query.place) next.set('place', query.place);
    if (query.q) next.set('q', query.q);
    if (query.sort !== 'size') next.set('sort', query.sort);
    if (query.page > 1) next.set('page', String(query.page));
    return next;
}
