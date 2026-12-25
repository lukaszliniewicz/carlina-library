import { useEffect, useRef, useState } from '@wordpress/element';
import { useCatalogueRead } from '../../hooks/useCatalogueRead';
import { readSessionHeaders } from '../../utils/editorSession';
import { isLibraryReadSessionError, libraryReadResponse } from '../../utils/libraryReadRequest';
import { readContentsEntries, type ContentsEntriesPage, type ContentsEntry } from './records';

interface Further {
    /** The first page these rows continue; another question starts afresh. */
    of: ContentsEntriesPage;
    entries: readonly ContentsEntry[];
    page: number;
    status: 'idle' | 'loading' | 'error' | 'session';
}

/**
 * Entries of published contents lists: the first page follows the question, further ones are added on request.
 * While another question is read, the rows of the last one stay only if `keepLast` says so, and never when it fails.
 */
export function useContentsEntries(
    question: string,
    perPage: number,
    { enabled = true, keepLast = false } = {},
) {
    const query = `${question}&per_page=${perPage}`;
    const first = useCatalogueRead('tocs/entries', query, readContentsEntries, enabled);
    const holds =
        first.status !== 'error' &&
        (first.modelQuery === query || (keepLast && first.status === 'loading'));
    const model = holds ? first.model : null;
    const [added, setAdded] = useState<Further | null>(null);
    const request = useRef<AbortController | null>(null);
    useEffect(
        () => () => {
            request.current?.abort();
            request.current = null;
        },
        [model],
    );
    const further: Further | null =
        model === null
            ? null
            : added?.of === model
              ? added
              : { of: model, entries: [], page: 1, status: 'idle' };

    const loadMore = () => {
        if (!further || request.current || first.status !== 'ready' || !first.current()) return;
        const controller = new AbortController();
        const owns = () => request.current === controller && first.current();
        request.current = controller;
        setAdded({ ...further, status: 'loading' });
        void (async () => {
            try {
                const response = await libraryReadResponse({
                    path: `tocs/entries?${query}&page=${further.page + 1}`,
                    restUrl: first.restUrl,
                    headers: readSessionHeaders(first.session),
                    signal: controller.signal,
                });
                const next = readContentsEntries(response.data);
                if (!owns()) return;
                const known = new Set(
                    [...further.of.entries, ...further.entries].map((entry) => entry.key),
                );
                setAdded({
                    of: further.of,
                    entries: [
                        ...further.entries,
                        ...next.entries.filter((entry) => !known.has(entry.key)),
                    ],
                    page: further.page + 1,
                    status: 'idle',
                });
            } catch (error: unknown) {
                if (owns())
                    setAdded({
                        ...further,
                        status: isLibraryReadSessionError(error) ? 'session' : 'error',
                    });
            } finally {
                if (request.current === controller) request.current = null;
            }
        })();
    };

    return {
        status: first.status,
        retry: first.retry,
        entries: further ? [...further.of.entries, ...further.entries] : [],
        total: model?.total ?? 0,
        complete: model?.complete ?? true,
        /** The question the rows answer; it lags behind while a new one is read. */
        answered: first.modelQuery,
        hasMore:
            further !== null && further.status !== 'session' && further.page < further.of.pages,
        moreStatus: further?.status ?? 'idle',
        loadMore,
    };
}
