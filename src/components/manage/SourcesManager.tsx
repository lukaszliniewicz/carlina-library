/**
 * The Sources tab in Library Management: the folders on the server that the Library
 * reads, what each scan found, and adding another folder.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import type { MutableRefObject, ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { LoadingStatus } from '../ui/LoadingStatus';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { AddFolder } from './sources/AddFolder';
import { LinkedFiles } from './sources/LinkedFiles';
import { createLinksClient } from './sources/linksClient';
import { createProposalsClient } from './sources/proposalsClient';
import { ReviewList } from './sources/ReviewList';
import { placeParams, readPlace, type ReviewPlace } from './sources/reviewPlace';
import {
    createSourcesClient,
    type Source,
    type SourceAction,
    type SourcesAnswer,
} from './sources/sourcesClient';
import {
    count,
    errorSentence,
    foundSentence,
    isBusy,
    linksSentence,
    placeName,
    refusedSentence,
    stateSentence,
    unseenSentence,
} from './sources/sourceWords';

/** How often a running scan is asked how far it is. */
const REFRESH_MS = 5000;

const CONFIG_LINE =
    "define( 'CARLINA_LIBRARY_SOURCE_ROOTS', array( 'books' => '/path/to/your/books' ) );";

/** Something to look at, with what can be done about it. The text is announced when it appears. */
function Notice({ text, children }: { text: string; children: ReactNode }) {
    return (
        <div className={text ? 'mt-4' : undefined}>
            <p role="status" className="m-0 max-w-2xl text-sm fl-text-text">
                {text}
            </p>
            {text && children && <div className="mt-2">{children}</div>}
        </div>
    );
}

function SourceRow({
    source,
    working,
    reviewAddress,
    filesAddress,
    onAct,
    onGone,
}: {
    source: Source;
    reviewAddress: string;
    filesAddress: string;
    working: boolean;
    onAct: (source: Source, action: SourceAction) => void;
    onGone: (source: Source) => void;
}) {
    const found = foundSentence(source);
    const lost = linksSentence(source);
    const unseen = isBusy(source) || !source.reachable ? 0 : source.links.unseen;
    const waiting = source.proposals.new_work + source.proposals.new_version;
    const anything = Object.entries(source.proposals).some(
        ([kind, number]) => kind !== 'folders_waiting' && number > 0,
    );
    const named = (label: string) =>
        sprintf(
            /* translators: 1: an action such as Scan now, 2: name of the source. */
            __('%1$s: %2$s', 'free-library'),
            label,
            source.label,
        );
    const button = (action: SourceAction, label: string, className: string, disabled = false) => (
        <button
            type="button"
            className={className}
            aria-label={named(label)}
            disabled={working || disabled}
            onClick={() => onAct(source, action)}
        >
            {label}
        </button>
    );
    return (
        <li className="flex flex-col gap-3 py-6 sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0">
                <h3
                    id={`fl-source-${source.source_id}`}
                    tabIndex={-1}
                    className="m-0 scroll-mt-20 text-lg font-bold break-words fl-text-text"
                >
                    {source.label}
                </h3>
                <p className="m-0 mt-1 text-sm break-words fl-text-muted">
                    {source.place
                        ? sprintf(
                              /* translators: %s: folder on the server, such as books/fiction. */
                              __('%s on this server', 'free-library'),
                              placeName(source.place.alias, source.place.folder),
                          )
                        : __('Its settings cannot be read.', 'free-library')}
                </p>
                <div role="status" className="mt-3 text-sm fl-text-text">
                    <p className="m-0">{stateSentence(source)}</p>
                    {found && <p className="m-0 mt-1">{found}</p>}
                </div>
                <Notice text={unseen > 0 ? unseenSentence(unseen) : ''}>
                    {source.enabled && (
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            aria-label={named(__('They are gone', 'free-library'))}
                            disabled={working}
                            onClick={() => onGone(source)}
                        >
                            {__('They are gone', 'free-library')}
                        </button>
                    )}
                </Notice>
                <Notice text={lost}>
                    <Link
                        to={filesAddress}
                        className={secondaryButtonClass}
                        aria-label={named(__('See these files', 'free-library'))}
                    >
                        {__('See these files', 'free-library')}
                    </Link>
                </Notice>
            </div>
            <div className="flex shrink-0 flex-wrap items-center gap-2">
                {anything && (
                    <Link
                        to={reviewAddress}
                        className={waiting ? primaryButtonClass : secondaryButtonClass}
                        aria-label={named(__('Review', 'free-library'))}
                    >
                        {waiting
                            ? sprintf(
                                  /* translators: %s: number of works. */
                                  _n('Review %s work', 'Review %s works', waiting, 'free-library'),
                                  count(waiting),
                              )
                            : __('Review', 'free-library')}
                    </Link>
                )}
                {source.enabled ? (
                    <>
                        {/* Only the search for files can be stopped; reading them is paused. */}
                        {source.activity.state === 'scanning' &&
                            button('cancel', __('Stop', 'free-library'), secondaryButtonClass)}
                        {!isBusy(source) &&
                            button(
                                'scan',
                                __('Scan now', 'free-library'),
                                secondaryButtonClass,
                                !source.reachable,
                            )}
                        {button('pause', __('Pause', 'free-library'), quietButtonClass)}
                    </>
                ) : (
                    button('resume', __('Resume', 'free-library'), secondaryButtonClass)
                )}
            </div>
        </li>
    );
}

/** What to put into wp-config.php before a folder can be chosen. */
function AllowFolders() {
    const { notify } = useNotifications();
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(CONFIG_LINE);
            notify(__('Copied.', 'free-library'), 'success');
        } catch {
            notify(
                __('Copying did not work. Select the line and copy it.', 'free-library'),
                'error',
            );
        }
    };
    return (
        <div className="max-w-2xl">
            <p className="text-sm fl-text-text">
                {__(
                    'First tell the site which folders on the server it may read. Add this line to wp-config.php with the full path of your folder, then load this page again. You can name several folders.',
                    'free-library',
                )}
            </p>
            <pre className="mt-3 overflow-x-auto rounded-md border p-3 text-sm fl-border-border fl-bg-sunken fl-text-text">
                <code>{CONFIG_LINE}</code>
            </pre>
            <button type="button" className={`${secondaryButtonClass} mt-3`} onClick={copy}>
                {__('Copy the line', 'free-library')}
            </button>
        </div>
    );
}

interface Props {
    /** Set while the tab is open: whether it may be left, asking first about unsaved corrections. */
    leaveGuard?: MutableRefObject<(() => Promise<boolean>) | null>;
    onDirtyChange?: (dirty: boolean) => void;
}

const SourcesManager = ({ leaveGuard, onDirtyChange }: Props) => {
    const settings = useSettings();
    const [params, setParams] = useSearchParams();
    const { confirm, notify } = useNotifications();
    const client = useMemo(
        () => createSourcesClient({ rest_url: settings.rest_url, rest_nonce: settings.rest_nonce }),
        [settings.rest_url, settings.rest_nonce],
    );
    const proposals = useMemo(
        () =>
            createProposalsClient({ rest_url: settings.rest_url, rest_nonce: settings.rest_nonce }),
        [settings.rest_url, settings.rest_nonce],
    );
    const links = useMemo(
        () => createLinksClient({ rest_url: settings.rest_url, rest_nonce: settings.rest_nonce }),
        [settings.rest_url, settings.rest_nonce],
    );
    const place = readPlace(params);
    const go = useCallback(
        (next: ReviewPlace) => setParams((before) => placeParams(before, next)),
        [setParams],
    );
    const addressOf = (next: ReviewPlace | null) => `?${placeParams(params, next).toString()}`;
    const [answer, setAnswer] = useState<SourcesAnswer | null>(null);
    const reviewed = answer?.sources.find((each) => each.source_id === place?.source);
    const reviewing = reviewed !== undefined;
    const [error, setError] = useState('');
    const [adding, setAdding] = useState(false);
    /** The source, or "setup", whose action has not been answered yet. */
    const [working, setWorking] = useState<string | null>(null);
    const addButton = useRef<HTMLButtonElement>(null);
    const list = useRef<HTMLUListElement>(null);
    const latest = useRef(0);
    const refreshing = useRef(false);

    const load = useCallback(
        async (quiet = false) => {
            const turn = ++latest.current;
            if (!quiet) setError('');
            try {
                const value = await client.list();
                if (turn === latest.current) {
                    setAnswer(value);
                    setError('');
                }
            } catch (reason) {
                // A missed refresh of a running scan is made up by the next one.
                if (turn === latest.current && !quiet) setError(errorSentence(reason));
            }
        },
        [client],
    );

    // Read again on the way back from the review: the numbers have changed there.
    useEffect(() => {
        void load();
        return () => {
            latest.current += 1;
        };
    }, [load, reviewing]);

    // The link back goes with the review: the reader finds themselves at the source they came from.
    const reviewedId = reviewed?.source_id;
    const cameFrom = useRef<string | undefined>(undefined);
    useEffect(() => {
        if (!reviewedId && cameFrom.current)
            list.current?.querySelector<HTMLElement>(`#fl-source-${cameFrom.current}`)?.focus();
        cameFrom.current = reviewedId;
    }, [reviewedId]);

    const watching = !reviewing && Boolean(answer?.sources.some(isBusy));
    useEffect(() => {
        if (!watching) return undefined;
        const timer = window.setInterval(() => {
            // On a slow server a second request would make the first one's answer stale.
            if (refreshing.current || document.visibilityState !== 'visible') return;
            refreshing.current = true;
            void load(true).finally(() => {
                refreshing.current = false;
            });
        }, REFRESH_MS);
        return () => window.clearInterval(timer);
    }, [watching, load]);

    /** Show a source as the server just described it. A reading on its way would be older. */
    const put = (source: Source) => {
        latest.current += 1;
        setAnswer(
            (before) =>
                before && {
                    ...before,
                    sources: before.sources.some((each) => each.source_id === source.source_id)
                        ? before.sources.map((each) =>
                              each.source_id === source.source_id ? source : each,
                          )
                        : [...before.sources, source],
                },
        );
    };

    const change = async (sourceId: string, ask: () => Promise<Source>) => {
        setWorking(sourceId);
        try {
            put(await ask());
        } catch (reason) {
            notify(errorSentence(reason), 'error');
            await load(true);
        } finally {
            setWorking(null);
        }
    };
    const act = (sourceId: string, action: SourceAction) =>
        change(sourceId, () => client.act(sourceId, action));

    const confirmGone = async (source: Source) => {
        const scan = source.last_scan?.scan_ref;
        if (!scan) return;
        const agreed = await confirm({
            message: sprintf(
                /* translators: %s: number of files. */
                _n(
                    'Is %s file gone for good? The Library looks for it once more. A work that uses it stays, but cannot be read until the file is back. A work that you have not added yet leaves the review.',
                    'Are %s files gone for good? The Library looks for them once more. Works that use them stay, but cannot be read until the files are back. Works that you have not added yet leave the review.',
                    source.links.unseen,
                    'free-library',
                ),
                count(source.links.unseen),
            ),
            confirmLabel: __('They are gone', 'free-library'),
        });
        if (agreed)
            await change(source.source_id, () => client.confirmAbsent(source.source_id, scan));
    };

    const setUp = async () => {
        const agreed = await confirm({
            message: __(
                'This adds the tables that sources need to the database of the site. Nothing that is there now changes.',
                'free-library',
            ),
            confirmLabel: __('Set up sources', 'free-library'),
        });
        if (!agreed) return;
        setWorking('setup');
        try {
            await client.setup();
            await load();
        } catch (reason) {
            notify(errorSentence(reason), 'error');
        } finally {
            setWorking(null);
        }
    };

    const close = () => {
        setAdding(false);
        window.requestAnimationFrame(() => addButton.current?.focus());
    };

    if (error && !answer)
        return (
            <div role="alert" className="py-6 text-sm fl-text-danger">
                {error}{' '}
                <button type="button" className="font-bold underline" onClick={() => void load()}>
                    {__('Try again', 'free-library')}
                </button>
            </div>
        );
    if (!answer) return <LoadingStatus label={__('Loading sources…', 'free-library')} />;
    if (place && reviewed && place.filter === 'files')
        return (
            <LinkedFiles
                client={links}
                place={place}
                label={reviewed.label}
                addressOf={addressOf}
            />
        );
    if (place && reviewed)
        return (
            <ReviewList
                client={proposals}
                place={place}
                label={reviewed.label}
                addressOf={addressOf}
                go={go}
                leaveGuard={leaveGuard}
                onDirtyChange={onDirtyChange}
            />
        );
    if (adding)
        return (
            <AddFolder
                client={client}
                roots={answer.roots}
                onCancel={close}
                onAdded={async (source) => {
                    put(source);
                    close();
                    await act(source.source_id, 'scan');
                }}
            />
        );

    const intro = (
        <p className="m-0 max-w-2xl text-sm fl-text-muted">
            {__(
                'A source is a folder of books on this server. The Library reads the files where they are, groups them into works and suggests what to add. Nothing appears in the catalogue until you say so.',
                'free-library',
            )}
        </p>
    );

    if (answer.setup !== 'ready')
        return (
            <section className="space-y-5" aria-label={__('Sources', 'free-library')}>
                {intro}
                {answer.setup === 'unavailable' && (
                    <p role="alert" className="text-sm fl-text-danger">
                        {__(
                            'The tables for sources cannot be read. Look in the error log of the site.',
                            'free-library',
                        )}
                    </p>
                )}
                {answer.setup !== 'unavailable' &&
                    (answer.can_add ? (
                        <button
                            type="button"
                            className={primaryButtonClass}
                            disabled={working === 'setup'}
                            onClick={() => void setUp()}
                        >
                            {answer.setup === 'needs_upgrade'
                                ? __('Update sources', 'free-library')
                                : __('Set up sources', 'free-library')}
                        </button>
                    ) : (
                        <p className="text-sm fl-text-text">
                            {__('An administrator has to set up sources first.', 'free-library')}
                        </p>
                    ))}
            </section>
        );

    return (
        <section aria-label={__('Sources', 'free-library')}>
            <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                {intro}
                {answer.can_add && answer.roots.length > 0 && (
                    <button
                        ref={addButton}
                        type="button"
                        className={`${answer.sources.length ? secondaryButtonClass : primaryButtonClass} shrink-0`}
                        onClick={() => setAdding(true)}
                    >
                        {__('Add a folder', 'free-library')}
                    </button>
                )}
            </div>
            {answer.sources.length > 0 && (
                <ul
                    ref={list}
                    className="m-0 mt-6 list-none divide-y divide-fl-border-border border-y p-0 fl-border-border"
                >
                    {answer.sources.map((source) => (
                        <SourceRow
                            key={source.source_id}
                            source={source}
                            reviewAddress={addressOf({
                                source: source.source_id,
                                filter: 'to_review',
                                q: '',
                                page: 1,
                            })}
                            filesAddress={addressOf({
                                source: source.source_id,
                                filter: 'files',
                                q: '',
                                page: 1,
                            })}
                            working={working !== null}
                            onAct={(each, action) => void act(each.source_id, action)}
                            onGone={(each) => void confirmGone(each)}
                        />
                    ))}
                </ul>
            )}
            {answer.can_add && (
                <div className="mt-8 space-y-4">
                    {answer.roots.length === 0 && <AllowFolders />}
                    {answer.refused.map(({ alias, reason }) => (
                        <p key={`${alias} ${reason}`} className="text-sm fl-text-muted">
                            {refusedSentence(alias, reason)}
                        </p>
                    ))}
                </div>
            )}
        </section>
    );
};

export default SourcesManager;
