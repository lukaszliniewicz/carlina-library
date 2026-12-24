/**
 * The Files tab (ADR-0197): every file that the Library has stored, what uses it and how much
 * room it takes. It only looks. The list is as old as the last look, which runs every day.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { useSearchParams } from 'react-router-dom';
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import FilterChip from '../ui/FilterChip';
import { LoadingStatus } from '../ui/LoadingStatus';
import SearchField from '../ui/SearchField';
import SelectField from '../ui/SelectField';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { Pages } from './sources/Pages';
import type { SessionSettings } from './sources/sourcesTransport';
import { count, errorSentence, size } from './sources/sourceWords';
import { FileRow } from './files/FileRow';
import {
    createFilesClient,
    FILES_PER_PAGE,
    type FileList,
    type FilesPage,
    type FilesQuery,
    type FilesSummary,
    type Place,
    type Sort,
} from './files/filesClient';
import { FILE_LISTS, filesParams, readFilesQuery, SORTS } from './files/filesPlace';
import {
    emptySentence,
    filesNumber,
    listLabel,
    listSentence,
    lookSentence,
    placeLabel,
    sortLabel,
} from './files/fileWords';

const REFRESH_MS = 4000;
const fieldClass =
    'min-h-[44px] w-full rounded-md border px-3 py-2 text-sm fl-border-control-border fl-bg-surface fl-text-text';

/** How much is stored in each place. */
function Totals({ places, linked }: FilesSummary) {
    const files = places.reduce((sum, place) => sum + place.files, 0);
    const bytes = places.reduce((sum, place) => sum + place.bytes, 0);
    const unsized = places.reduce((sum, place) => sum + place.unsized, 0);
    const cell = 'whitespace-nowrap py-2 ps-4 text-end tabular-nums sm:ps-6';
    return (
        <div className="mt-6 max-w-xl text-sm fl-text-text">
            <table className="w-full border-collapse">
                <caption className="sr-only">
                    {__('Stored files and their size, by place', 'free-library')}
                </caption>
                <thead className="sr-only">
                    <tr>
                        <th scope="col">{__('Place', 'free-library')}</th>
                        <th scope="col">{__('Files', 'free-library')}</th>
                        <th scope="col">{__('Size', 'free-library')}</th>
                    </tr>
                </thead>
                <tbody>
                    {places.map((place) => (
                        <tr key={place.place} className="border-b fl-border-border">
                            <th scope="row" className="py-2 text-start font-normal">
                                {placeLabel(place.place)}
                            </th>
                            <td className={cell}>{filesNumber(place.files)}</td>
                            <td className={cell}>
                                {place.files > 0 && place.unsized === place.files
                                    ? _x('not known', 'size of files', 'free-library')
                                    : size(place.bytes)}
                            </td>
                        </tr>
                    ))}
                    {places.length > 1 && (
                        <tr className="font-bold">
                            <th scope="row" className="py-2 text-start">
                                {__('Together', 'free-library')}
                            </th>
                            <td className={cell}>{filesNumber(files)}</td>
                            <td className={cell}>{size(bytes)}</td>
                        </tr>
                    )}
                </tbody>
            </table>
            {unsized > 0 && (
                <p className="m-0 mt-2 fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of files. */
                        _n(
                            'The size of %s file is not known and not counted.',
                            'The sizes of %s files are not known and not counted.',
                            unsized,
                            'free-library',
                        ),
                        count(unsized),
                    )}
                </p>
            )}
            {linked > 0 && (
                <p className="m-0 mt-2 fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of files. */
                        _n(
                            '%s more file is read from a source. It stays there and is not listed here.',
                            '%s more files are read from sources. They stay there and are not listed here.',
                            linked,
                            'free-library',
                        ),
                        count(linked),
                    )}
                </p>
            )}
        </div>
    );
}

export default function FilesManager() {
    const settings = useSettings();
    const { notify } = useNotifications();
    const [params, setParams] = useSearchParams();
    const { rest_url: url, rest_nonce: nonce } = settings as unknown as SessionSettings;
    const client = useMemo(
        () => createFilesClient({ rest_url: url, rest_nonce: nonce }),
        [url, nonce],
    );
    const [summary, setSummary] = useState<FilesSummary | null>(null);
    const [files, setFiles] = useState<(FilesPage & { at: string }) | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [asking, setAsking] = useState(false);
    const query = readFilesQuery(params);
    const { list, place, q, sort, page } = query;
    const at = JSON.stringify([list, place, q, sort, page]);
    const [search, setSearch] = useState(q);
    const holder = useRef<HTMLUListElement>(null);
    /** The page that was shown before this one, to know a page that was turned. */
    const turned = useRef(page);

    useEffect(() => setSearch(q), [q]);

    const looked = summary?.look.finished_at ?? null;
    useEffect(() => {
        let live = true;
        client.summary().then(
            (answer) => live && setSummary(answer),
            (reason: unknown) => live && setError(errorSentence(reason)),
        );
        return () => {
            live = false;
        };
    }, [client, attempt]);
    // The rows are read again when a look has finished.
    useEffect(() => {
        if (!looked) return undefined;
        let live = true;
        setError('');
        client.page({ list, place, q, sort, page }).then(
            (answer) => live && setFiles({ ...answer, at }),
            (reason: unknown) => live && setError(errorSentence(reason)),
        );
        return () => {
            live = false;
        };
    }, [client, looked, list, place, q, sort, page, at, attempt]);
    useEffect(() => {
        if (turned.current !== page && files?.at === at) {
            turned.current = page;
            holder.current?.focus();
        }
    }, [page, files, at]);

    const looking = summary?.look.state === 'looking';
    useEffect(() => {
        if (!looking) return undefined;
        let busy = false;
        let live = true;
        const timer = window.setInterval(() => {
            if (busy || document.visibilityState !== 'visible') return;
            busy = true;
            // A look goes on without this page, so a question that failed is asked again.
            client
                .summary()
                .then(
                    (answer) => live && setSummary(answer),
                    () => undefined,
                )
                .finally(() => {
                    busy = false;
                });
        }, REFRESH_MS);
        return () => {
            live = false;
            window.clearInterval(timer);
        };
    }, [client, looking]);

    const go = useCallback(
        (next: FilesQuery) => setParams((before) => filesParams(before, next)),
        [setParams],
    );
    const addressOf = (number: number) =>
        `?${filesParams(params, { ...query, page: number }).toString()}`;
    const change = (part: Partial<FilesQuery>) => go({ ...query, ...part, page: 1 });

    const look = async () => {
        setAsking(true);
        try {
            setSummary(await client.look());
        } catch (reason) {
            notify(errorSentence(reason), 'error');
        } finally {
            setAsking(false);
        }
    };

    const pages = Math.max(1, Math.ceil((files?.total ?? 0) / FILES_PER_PAGE));
    // A list can have become shorter than the page that an address names.
    const beyond = files?.at === at && page > pages;
    useEffect(() => {
        if (beyond) go({ list, place, q, sort, page: pages });
    }, [beyond, go, list, place, q, sort, pages]);

    const failed = error && (
        <p role="alert" className="m-0 mt-6 text-sm fl-text-danger">
            {error}{' '}
            <button
                type="button"
                className="font-bold underline"
                onClick={() => {
                    setError('');
                    setAttempt((value) => value + 1);
                }}
            >
                {__('Try again', 'free-library')}
            </button>
        </p>
    );
    if (!summary) return failed || <LoadingStatus label={__('Loading files…', 'free-library')} />;

    const lists = FILE_LISTS.filter(
        (each) => each !== 'working' || list === each || summary.lists.working.files > 0,
    );
    const waiting = files !== null && files.at !== at;
    return (
        <section aria-label={__('Files', 'free-library')}>
            <p className="m-0 max-w-2xl text-sm fl-text-muted">
                {__(
                    'Every file that the Library keeps on this server, in Google Drive or in the media library, and what uses it. Nothing is changed or deleted here.',
                    'free-library',
                )}
            </p>
            <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3">
                <button
                    type="button"
                    className={secondaryButtonClass}
                    disabled={asking || looking}
                    onClick={() => void look()}
                >
                    {summary.look.state === 'never'
                        ? __('Look through the files', 'free-library')
                        : __('Look again', 'free-library')}
                </button>
                <p role="status" className="m-0 text-sm fl-text-text">
                    {lookSentence(summary.look)}
                </p>
            </div>
            {summary.look.problems.map(({ storage, reason }) => (
                <p
                    key={`${storage} ${reason}`}
                    className="m-0 mt-4 max-w-2xl text-sm fl-text-danger"
                >
                    {reason}
                </p>
            ))}

            {looked && (
                <>
                    <Totals {...summary} />
                    <div className="mt-8 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                        <div
                            role="group"
                            aria-label={__('Show', 'free-library')}
                            className="flex flex-wrap gap-2"
                        >
                            {lists.map((each: FileList) => (
                                <FilterChip
                                    key={each}
                                    pressed={list === each}
                                    count={each === 'all' ? undefined : summary.lists[each].files}
                                    onClick={() => change({ list: each })}
                                >
                                    {listLabel(each)}
                                </FilterChip>
                            ))}
                        </div>
                        <form
                            role="search"
                            className="flex max-w-md flex-1 basis-72 items-center gap-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                change({ q: search.trim() });
                            }}
                        >
                            <SearchField
                                type="search"
                                maxLength={100}
                                value={search}
                                aria-label={__('Search files and titles', 'free-library')}
                                placeholder={__('File or title', 'free-library')}
                                shellClassName="min-w-0 flex-1"
                                inputClassName="rounded-md border px-3 py-2 text-sm fl-border-control-border fl-bg-surface fl-text-text"
                                onChange={(event) => setSearch(event.target.value)}
                            />
                            <button type="submit" className={secondaryButtonClass}>
                                {__('Search', 'free-library')}
                            </button>
                        </form>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-3">
                        {(summary.places.length > 1 || place) && (
                            <SelectField
                                shellClassName="sm:!w-72"
                                className={fieldClass}
                                aria-label={__('Place', 'free-library')}
                                value={place}
                                onChange={(event) =>
                                    change({ place: event.target.value as Place | '' })
                                }
                            >
                                <option value="">{__('Every place', 'free-library')}</option>
                                {summary.places.map((each) => (
                                    <option key={each.place} value={each.place}>
                                        {placeLabel(each.place)}
                                    </option>
                                ))}
                            </SelectField>
                        )}
                        <SelectField
                            shellClassName="sm:!w-48"
                            className={fieldClass}
                            aria-label={__('Order', 'free-library')}
                            value={sort}
                            onChange={(event) => change({ sort: event.target.value as Sort })}
                        >
                            {SORTS.map((each) => (
                                <option key={each} value={each}>
                                    {sortLabel(each)}
                                </option>
                            ))}
                        </SelectField>
                    </div>
                    {listSentence(list) && (
                        <p className="m-0 mt-4 max-w-2xl text-sm fl-text-text">
                            {listSentence(list)}
                        </p>
                    )}

                    {failed}
                    {!files && !error && (
                        <LoadingStatus label={__('Loading files…', 'free-library')} />
                    )}
                    {files && !error && !beyond && (
                        <div aria-busy={waiting} className={waiting ? 'opacity-60' : undefined}>
                            <p role="status" className="m-0 mt-4 text-sm fl-text-muted">
                                {files.total
                                    ? [
                                          filesNumber(files.total),
                                          files.bytes > 0 && size(files.bytes),
                                      ]
                                          .filter(Boolean)
                                          .join(', ')
                                    : q || place
                                      ? __('Nothing here matches.', 'free-library')
                                      : emptySentence(list)}
                            </p>
                            <ul
                                ref={holder}
                                tabIndex={-1}
                                aria-label={listLabel(list)}
                                className="m-0 mt-2 list-none p-0"
                            >
                                {files.rows.map((file) => (
                                    <FileRow key={file.id} file={file} among={list} />
                                ))}
                            </ul>
                            <Pages page={page} pages={pages} addressOf={addressOf} />
                        </div>
                    )}
                </>
            )}
        </section>
    );
}
