/**
 * The Files tab (ADR-0197): every file that the Library has stored, what uses it and how much
 * room it takes. The list is as old as the last look, which runs every day. What nothing uses
 * can be deleted for good (ADR-0199), and what an item uses can be stored elsewhere (ADR-0201),
 * always by a person and after one question.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { Link, useSearchParams } from 'react-router-dom';
import { __, _x } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import FilterChip from '../ui/FilterChip';
import { LoadingStatus } from '../ui/LoadingStatus';
import SearchField from '../ui/SearchField';
import SelectField from '../ui/SelectField';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { Pages } from './sources/Pages';
import type { SessionSettings } from './sources/sourcesTransport';
import { errorSentence, size } from './sources/sourceWords';
import { type Chosen, ChosenBar, ChoosePage, type Purpose } from './files/ChooseFiles';
import { DeleteFiles } from './files/DeleteFiles';
import { FileRow } from './files/FileRow';
import {
    createFilesClient,
    FILES_PER_PAGE,
    type FileList,
    type FilesAnswer,
    type FilesPage,
    type FilesQuery,
    type FilesSummary,
    type Kept,
    type Place,
    type Sort,
    type StoredFile,
    type ToMove,
} from './files/filesClient';
import {
    FILE_LISTS,
    filesParams,
    readFilesQuery,
    SOMETIMES,
    SORTS,
    storageParams,
} from './files/filesPlace';
import {
    deletionSentence,
    emptySentence,
    filesNumber,
    listLabel,
    listSentence,
    lookSentence,
    movingSentence,
    placeLabel,
    sortLabel,
} from './files/fileWords';
import { MoveFiles } from './files/MoveFiles';
import { RunProgress } from './files/RunProgress';
import { createStorageClient, destinationOf, type StorageAnswer } from './files/storageClient';
import { Totals } from './files/Totals';
import { destinationSentence } from './files/PlacesForFiles';
import { fallbackSentence, WhereFilesGo } from './files/WhereFilesGo';

const REFRESH_MS = 4000;
const NONE: Chosen = new Map();
/** The lists whose files somebody may want to delete, and the one whose files can be moved. */
const PURPOSES: Partial<Record<FileList, Purpose>> = {
    unused: 'delete',
    trash: 'delete',
    used: 'move',
};
const fieldClass =
    'min-h-[44px] w-full rounded-md border px-3 py-2 text-sm fl-border-control-border fl-bg-surface fl-text-text';

/** What became of the last request on this page. A run that was found under way counts as asked for. */
type Asked = Omit<FilesAnswer, 'summary'>;
const FOUND: Asked = { accepted: 1, refused: [] };
/** What stayed: what was refused at once and, when the run is over, what it left. */
const keptOf = ({ accepted, refused }: Asked, run: { state: string; kept: Kept }): Kept =>
    accepted && run.state === 'idle' ? [...refused, ...run.kept] : refused;

export default function FilesManager() {
    const settings = useSettings();
    const { notify } = useNotifications();
    const [params, setParams] = useSearchParams();
    const { rest_url: url, rest_nonce: nonce } = settings as unknown as SessionSettings;
    const client = useMemo(
        () => createFilesClient({ rest_url: url, rest_nonce: nonce }),
        [url, nonce],
    );
    const places = useMemo(
        () => createStorageClient({ rest_url: url, rest_nonce: nonce }),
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
    const [chosen, setChosen] = useState<Chosen>(NONE);
    const [choices, setChoices] = useState<StorageAnswer['choices']>([]);
    /** Why the places could not be read, so that nothing can be chosen for moving. */
    const [unread, setUnread] = useState('');
    const [question, setQuestion] = useState<'delete' | ToMove | null>(null);
    /** Null while nobody has deleted or moved anything here. */
    const [deletion, setDeletion] = useState<Asked | null>(null);
    const [move, setMove] = useState<Asked | null>(null);
    const [working, setWorking] = useState(false);
    const holder = useRef<HTMLUListElement>(null);
    /** The page that was shown before this one, to know a page that was turned. */
    const turned = useRef(page);
    /** How many answers were shown, to know one that was overtaken on its way. */
    const answers = useRef(0);
    const deleted = useRef<HTMLDivElement>(null);
    const moved = useRef<HTMLDivElement>(null);
    const bar = useRef<HTMLButtonElement>(null);
    /** Where the keyboard goes on once a question is answered. */
    const onward = useRef<typeof moved | typeof bar | null>(null);

    const tell = useCallback((answer: FilesSummary) => {
        answers.current += 1;
        setSummary(answer);
    }, []);

    useEffect(() => setSearch(q), [q]);
    useEffect(() => setChosen(NONE), [list]);

    const looked = summary?.look.finished_at ?? null;
    const deleting = (summary?.deletion.state ?? 'idle') !== 'idle';
    const moving = (summary?.moving.state ?? 'idle') !== 'idle';
    // Whoever comes back while files are being deleted or moved sees how it ends.
    useEffect(() => {
        if (deleting) setDeletion((before) => (before?.accepted ? before : FOUND));
        if (moving) setMove((before) => (before?.accepted ? before : FOUND));
    }, [deleting, moving]);
    useEffect(() => {
        let live = true;
        const before = answers.current;
        client.summary().then(
            (answer) => live && before === answers.current && tell(answer),
            (reason: unknown) => live && setError(errorSentence(reason)),
        );
        return () => {
            live = false;
        };
    }, [client, attempt, tell]);
    // Files can be chosen for moving when there is another place that takes them.
    useEffect(() => {
        if (list !== 'used') return undefined;
        let live = true;
        setUnread('');
        places.read().then(
            (answer) => live && setChoices(answer.choices),
            (reason: unknown) => live && setUnread(errorSentence(reason)),
        );
        return () => {
            live = false;
        };
    }, [places, list, attempt]);
    // The rows are read again when a look, a deletion or a move has finished.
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
    }, [client, looked, deleting, moving, list, place, q, sort, page, at, attempt]);
    // What was chosen is as the list shows it now, and a file that may not go any more is not chosen.
    useEffect(() => {
        const again = files?.rows ?? [];
        const may = PURPOSES[list] === 'move' ? 'can_move' : 'can_delete';
        setChosen((before) => {
            if (!again.some(({ id }) => before.has(id))) return before;
            const after = new Map(before);
            for (const file of again) {
                if (!after.has(file.id)) continue;
                if (file[may]) after.set(file.id, file);
                else after.delete(file.id);
            }
            return after;
        });
    }, [files, list]);
    useEffect(() => {
        const target = question ? null : onward.current?.current;
        if (!target) return;
        onward.current = null;
        target.focus();
    }, [question, params]);
    useEffect(() => {
        if (turned.current !== page && files?.at === at) {
            turned.current = page;
            holder.current?.focus();
        }
    }, [page, files, at]);

    const looking = summary?.look.state === 'looking';
    const running = looking || deleting || moving;
    useEffect(() => {
        if (!running) return undefined;
        let busy = false;
        let live = true;
        const timer = window.setInterval(() => {
            if (busy || document.visibilityState !== 'visible') return;
            busy = true;
            // The work goes on without this page, so a question that failed is asked again.
            client
                .summary()
                .then(
                    (answer) => live && tell(answer),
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
        // An answer on its way is older than the one an action has given meanwhile, and is dropped.
    }, [client, running, summary, tell]);

    const go = useCallback(
        (next: FilesQuery) => setParams((before) => filesParams(before, next)),
        [setParams],
    );
    const addressOf = (number: number) =>
        `?${filesParams(params, { ...query, page: number }).toString()}`;
    const change = (part: Partial<FilesQuery>) => go({ ...query, ...part, page: 1 });

    const look = async () => {
        setAsking(true);
        const before = answers.current;
        try {
            const answer = await client.look();
            if (before === answers.current) tell(answer);
            // Something newer is shown, and neither says all of it.
            else setAttempt((value) => value + 1);
        } catch (reason) {
            notify(errorSentence(reason), 'error');
        } finally {
            setAsking(false);
        }
    };

    const setAside = async (file: StoredFile, aside: boolean) => {
        setWorking(true);
        try {
            const { changed, summary: answer } = await client.setAside(file.id, aside);
            tell(answer);
            setAttempt((value) => value + 1);
            // Otherwise something uses it by now, as the list will show.
            if (changed > 0)
                notify(
                    aside
                        ? __('The file is off the list. It stays in Google Drive.', 'free-library')
                        : __('The file is on the list again.', 'free-library'),
                    'success',
                );
        } catch (reason) {
            notify(errorSentence(reason), 'error');
        } finally {
            setWorking(false);
        }
    };

    const stopMoving = async () => {
        setWorking(true);
        try {
            const answer = await client.stopMoving();
            // The button goes. The keyboard stays there, unless it has gone somewhere else meanwhile.
            const root = moved.current?.getRootNode() as Document | ShadowRoot | undefined;
            if (moved.current?.contains(root?.activeElement ?? null)) moved.current.focus();
            tell(answer);
        } catch (reason) {
            notify(errorSentence(reason), 'error');
        } finally {
            setWorking(false);
        }
    };

    const pages = Math.max(1, Math.ceil((files?.total ?? 0) / FILES_PER_PAGE));
    // A list can have become shorter than the page that an address names.
    const beyond = files?.at === at && page > pages;
    useEffect(() => {
        if (beyond) go({ list, place, q, sort, page: pages });
    }, [beyond, go, list, place, q, sort, pages]);

    const failure = (reason: string) => (
        <p role="alert" className="m-0 mt-6 text-sm fl-text-danger">
            {reason}{' '}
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
    const failed = error && failure(error);
    /** Show what a request has started, on the list. */
    const started = ({ summary: now, accepted, refused }: FilesAnswer, keep: typeof setMove) => {
        onward.current = keep === setMove ? moved : deleted;
        tell(now);
        keep({ accepted, refused });
        setChosen(NONE);
        setQuestion(null);
        setAttempt((value) => value + 1);
    };
    const cancel = () => {
        // The page about places looks after itself.
        if (!params.has('storage')) onward.current = bar;
        setQuestion(null);
    };
    if (question && question !== 'delete')
        return (
            <MoveFiles
                client={client}
                what={question}
                choices={choices}
                onCancel={cancel}
                onAsked={(answer) => {
                    setParams((before) => storageParams(before, false));
                    started(answer, setMove);
                }}
            />
        );
    if (params.has('storage'))
        return (
            <WhereFilesGo
                client={places}
                places={summary?.places ?? []}
                filesIn={(where) =>
                    `?${filesParams(params, { list: 'all', place: where, q: '', sort: 'size', page: 1 }).toString()}`
                }
                onMove={(what, offered) => {
                    setChoices(offered);
                    setQuestion(what);
                }}
                onClose={() => {
                    setParams((before) => storageParams(before, false));
                    setAttempt((value) => value + 1);
                }}
            />
        );
    if (!summary) return failed || <LoadingStatus label={__('Loading files…', 'free-library')} />;

    if (question)
        return (
            <DeleteFiles
                client={client}
                files={[...chosen.values()]}
                onCancel={cancel}
                onAsked={(answer) => started(answer, setDeletion)}
            />
        );

    const lists = FILE_LISTS.filter(
        (each) =>
            !SOMETIMES.includes(each) ||
            list === each ||
            (each !== 'all' && summary.lists[each].files > 0),
    );
    const canMove = (file: StoredFile) =>
        file.can_move &&
        choices.some(({ id, usable }) => usable && id !== destinationOf(file.place));
    const purpose = PURPOSES[list] ?? null;
    const choosable =
        purpose === null
            ? []
            : (files?.rows ?? []).filter((file) =>
                  purpose === 'move' ? canMove(file) : file.can_delete,
              );
    const waiting = files !== null && files.at !== at;
    return (
        <section aria-label={__('Files', 'free-library')}>
            <p className="m-0 max-w-2xl text-sm fl-text-muted">
                {__(
                    'Every file that the Library keeps, where it is stored and what uses it. Nothing is deleted unless you delete it here.',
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

            <p
                className={`m-0 mt-4 max-w-2xl text-sm ${summary.upload_fallback ? 'fl-text-danger' : 'fl-text-text'}`}
            >
                {summary.upload_fallback
                    ? fallbackSentence(summary.upload_fallback)
                    : destinationSentence(settings.upload_storage ?? 'server')}{' '}
                <Link
                    to={`?${storageParams(params, true).toString()}`}
                    className="inline-flex min-h-[44px] items-center font-bold fl-text-link sm:min-h-0"
                >
                    {_x('Change', 'where new files are stored', 'free-library')}
                </Link>
            </p>

            {deletion && (
                <RunProgress
                    holder={deleted}
                    sentence={
                        deletion.accepted || deleting ? deletionSentence(summary.deletion) : ''
                    }
                    kept={keptOf(deletion, summary.deletion)}
                />
            )}
            {move && (
                <RunProgress
                    holder={moved}
                    sentence={move.accepted || moving ? movingSentence(summary.moving) : ''}
                    kept={keptOf(move, summary.moving)}
                    onStop={moving ? () => void stopMoving() : undefined}
                    stopping={working}
                />
            )}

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

                    {failed || (list === 'used' && unread && failure(unread))}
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
                            <ChoosePage
                                purpose={purpose ?? 'delete'}
                                files={choosable}
                                chosen={chosen}
                                disabled={waiting}
                                onChange={setChosen}
                            />
                            <ul
                                ref={holder}
                                tabIndex={-1}
                                aria-label={listLabel(list)}
                                className="m-0 mt-2 list-none p-0"
                            >
                                {files.rows.map((file) => (
                                    <FileRow
                                        key={file.id}
                                        file={file}
                                        among={list}
                                        // A list in which nothing can be moved has no empty column.
                                        purpose={
                                            purpose === 'move' && !choosable.length ? null : purpose
                                        }
                                        choosable={choosable.includes(file)}
                                        chosen={chosen.has(file.id)}
                                        busy={waiting || working}
                                        onChoose={(row) => {
                                            const after = new Map(chosen);
                                            if (!after.delete(row.id)) after.set(row.id, row);
                                            setChosen(after);
                                        }}
                                        onAside={(row, aside) => void setAside(row, aside)}
                                    />
                                ))}
                            </ul>
                            <Pages page={page} pages={pages} addressOf={addressOf} />
                        </div>
                    )}
                    <ChosenBar
                        button={bar}
                        purpose={purpose ?? 'delete'}
                        chosen={chosen}
                        onGo={() =>
                            setQuestion(
                                purpose === 'move' ? { files: [...chosen.values()] } : 'delete',
                            )
                        }
                        onClear={() => setChosen(NONE)}
                    />
                </>
            )}
        </section>
    );
}
