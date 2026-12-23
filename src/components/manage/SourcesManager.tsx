/**
 * The Sources tab in Library Management: the folders that the Library reads, on this
 * server and on others, what each scan found, the lists of books that were imported, and
 * adding another one.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import type { MutableRefObject, ReactNode } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { LoadingStatus } from '../ui/LoadingStatus';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import SelectField from '../ui/SelectField';
import { ChooseFolder } from './sources/ChooseFolder';
import { ConnectServer } from './sources/ConnectServer';
import { ImportFile } from './sources/ImportFile';
import { ImportRow } from './sources/ImportRow';
import { LinkedFiles } from './sources/LinkedFiles';
import { createLinksClient } from './sources/linksClient';
import { AllowFolders, AllowServers } from './sources/PrepareSite';
import { createProposalsClient } from './sources/proposalsClient';
import { ReviewList } from './sources/ReviewList';
import { placeParams, readPlace, type ReviewPlace } from './sources/reviewPlace';
import {
    type Every,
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
    moment,
    placeSentence,
    refusedSentence,
    serverOf,
    stateSentence,
    unseenSentence,
} from './sources/sourceWords';

/** How often a running scan is asked how far it is. */
const REFRESH_MS = 5000;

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
    onReconnect,
    onLookUp,
    onSchedule,
}: {
    source: Source;
    reviewAddress: string;
    filesAddress: string;
    working: boolean;
    onAct: (source: Source, action: SourceAction) => void;
    onGone: (source: Source) => void;
    /** Set for those who may connect servers. */
    onReconnect: ((source: Source) => void) | undefined;
    onLookUp: (source: Source, enabled: boolean) => void;
    onSchedule: (source: Source, every: Every) => void;
}) {
    const found = foundSentence(source);
    const lost = linksSentence(source);
    const unseen = isBusy(source) || !source.reachable ? 0 : source.links.unseen;
    const reconnect =
        ['refused', 'locked'].includes(source.answer ?? '') && serverOf(source)
            ? onReconnect
            : undefined;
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
    const lookUpLabel = __('Look up missing details online', 'free-library');
    const scheduleLabel = __('Scan automatically', 'free-library');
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
        <li className="flex flex-wrap items-start gap-x-6 gap-y-3 py-6">
            {/* The actions go below the text where a theme leaves little room for both. */}
            <div className="min-w-0 flex-1 basis-80">
                <h3
                    id={`fl-source-${source.source_id}`}
                    tabIndex={-1}
                    className="m-0 scroll-mt-20 text-lg font-bold break-words fl-text-text"
                >
                    {source.label}
                </h3>
                <p className="m-0 mt-1 text-sm break-words fl-text-muted">
                    {placeSentence(source)}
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
                <div className="mt-4 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                    <label htmlFor={`fl-every-${source.source_id}`} className="fl-text-text">
                        {scheduleLabel}
                    </label>
                    <SelectField
                        id={`fl-every-${source.source_id}`}
                        aria-label={named(scheduleLabel)}
                        shellClassName="max-w-44"
                        className="min-h-[44px]"
                        value={source.every}
                        disabled={working}
                        onChange={(event) => onSchedule(source, event.target.value as Every)}
                    >
                        <option value="off">{__('Never', 'free-library')}</option>
                        <option value="daily">{__('Every day', 'free-library')}</option>
                        <option value="weekly">{__('Every week', 'free-library')}</option>
                    </SelectField>
                    {source.enabled && source.next_scan && (
                        <span className="fl-text-muted">
                            {sprintf(
                                /* translators: %s: date and time. */
                                __('Next on %s', 'free-library'),
                                moment(source.next_scan),
                            )}
                        </span>
                    )}
                </div>
                <div className="mt-4 flex max-w-xl items-start gap-3 text-sm">
                    <input
                        id={`fl-lookups-${source.source_id}`}
                        type="checkbox"
                        className="mt-1"
                        aria-label={named(lookUpLabel)}
                        aria-describedby={`fl-lookups-${source.source_id}-sends`}
                        checked={source.lookups === true}
                        disabled={working || source.lookups === null}
                        onChange={(event) => onLookUp(source, event.target.checked)}
                    />
                    <div className="min-w-0">
                        <label
                            htmlFor={`fl-lookups-${source.source_id}`}
                            className="block cursor-pointer fl-text-text"
                        >
                            {lookUpLabel}
                        </label>
                        <p
                            id={`fl-lookups-${source.source_id}-sends`}
                            className="m-0 mt-1 fl-text-muted"
                        >
                            {__(
                                'Only the DOI or ISBN of a work is sent: to doi.org, Open Library and, if this site uses it, Google Books.',
                                'free-library',
                            )}
                        </p>
                    </div>
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {reconnect && (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        aria-label={named(__('Connect again', 'free-library'))}
                        disabled={working}
                        onClick={() => reconnect(source)}
                    >
                        {__('Connect again', 'free-library')}
                    </button>
                )}
                {anything && (
                    <Link
                        to={reviewAddress}
                        className={
                            waiting && !reconnect ? primaryButtonClass : secondaryButtonClass
                        }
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
                                // Whether another server answers is only known by asking it again.
                                !source.reachable && serverOf(source) === null,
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
    /** What is being added, or the source whose server is being connected again. */
    const [adding, setAdding] = useState<'list' | 'folder' | 'nextcloud' | 's3' | Source | null>(
        null,
    );
    /** The source, or "setup", whose action has not been answered yet. */
    const [working, setWorking] = useState<string | null>(null);
    const addButtons = useRef<HTMLDivElement>(null);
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

    const lookUp = (source: Source, enabled: boolean) =>
        change(source.source_id, () => client.lookUp(source.source_id, enabled));

    const schedule = (source: Source, every: Every) =>
        change(source.source_id, () => client.schedule(source.source_id, every));

    const discard = async (source: Source) => {
        const works = source.import?.read ?? 0;
        const agreed = await confirm({
            message: sprintf(
                /* translators: 1: name of an import, 2: number of works. */
                _n(
                    'Discard %1$s? Its %2$s work leaves the review. Nothing in the Library changes.',
                    'Discard %1$s? Its %2$s works leave the review. Nothing in the Library changes.',
                    works,
                    'free-library',
                ),
                source.label,
                count(works),
            ),
            confirmLabel: __('Discard', 'free-library'),
        });
        if (!agreed) return;
        setWorking(source.source_id);
        try {
            await client.discard(source.source_id);
            // It is gone, even if the list cannot be read again now.
            latest.current += 1;
            setAnswer(
                (before) =>
                    before && {
                        ...before,
                        sources: before.sources.filter(
                            (each) => each.source_id !== source.source_id,
                        ),
                    },
            );
        } catch (reason) {
            notify(errorSentence(reason), 'error');
        } finally {
            await load(true);
            setWorking(null);
            addButtons.current?.querySelector<HTMLElement>('button')?.focus();
        }
    };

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

    /** Back to the list, at what was pressed there. */
    const close = () => {
        setAdding(null);
        window.requestAnimationFrame(() => {
            if (typeof adding === 'string')
                addButtons.current?.querySelector<HTMLElement>(`[data-add="${adding}"]`)?.focus();
            else if (adding)
                list.current?.querySelector<HTMLElement>(`#fl-source-${adding.source_id}`)?.focus();
        });
    };
    /** Show a source that was just added, or connected again, and look for its files. */
    const begin = async (source: Source) => {
        put(source);
        close();
        await act(source.source_id, 'scan');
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
                imported={Boolean(reviewed.import)}
                addressOf={addressOf}
                go={go}
                leaveGuard={leaveGuard}
                onDirtyChange={onDirtyChange}
            />
        );
    if (adding === 'list')
        return (
            <ImportFile
                client={client}
                onCancel={close}
                onImported={(source) => {
                    put(source);
                    close();
                }}
            />
        );
    if (adding === 'folder')
        return answer.roots.length === 0 ? (
            <AllowFolders onCancel={close} />
        ) : (
            <ChooseFolder
                title={__('Add a folder', 'free-library')}
                roots={answer.roots.map(({ alias, ready }) => ({ id: alias, label: alias, ready }))}
                folders={client.folders}
                add={client.add}
                onCancel={close}
                onAdded={begin}
            />
        );
    if (adding)
        return answer.connect.ready ? (
            <ConnectServer
                client={client}
                {...(typeof adding === 'string'
                    ? { first: adding }
                    : { again: adding, first: adding.service ?? 'nextcloud' })}
                onCancel={close}
                onDone={begin}
            />
        ) : (
            <AllowServers
                title={
                    adding === 's3' || (typeof adding !== 'string' && adding.service === 's3')
                        ? __('Connect S3 storage', 'free-library')
                        : __('Connect a Nextcloud', 'free-library')
                }
                reason={answer.connect.reason}
                onCancel={close}
            />
        );

    const intro = (
        <p className="m-0 max-w-2xl text-sm fl-text-muted">
            {__(
                'A source is a folder of books, on this server, in a Nextcloud or in S3 storage, or a list of books in a file. The Library reads files where they are, groups them into works and suggests what to add. Nothing appears in the catalogue until you say so.',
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
            <div className="flex flex-col gap-4">
                {intro}
                {answer.can_add && (
                    <div ref={addButtons} className="flex flex-wrap gap-2">
                        {(
                            [
                                ['folder', __('Add a folder', 'free-library')],
                                ['nextcloud', __('Connect a Nextcloud', 'free-library')],
                                ['s3', __('Connect S3 storage', 'free-library')],
                                ['list', __('Import a list of books', 'free-library')],
                            ] as const
                        ).map(([what, label]) => (
                            <button
                                key={what}
                                type="button"
                                data-add={what}
                                className={secondaryButtonClass}
                                onClick={() => setAdding(what)}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                )}
            </div>
            {answer.sources.length > 0 && (
                <ul
                    ref={list}
                    className="m-0 mt-6 list-none divide-y divide-fl-border-border border-y p-0 fl-border-border"
                >
                    {answer.sources.map((source) => {
                        const reviewAddress = addressOf({
                            source: source.source_id,
                            filter: 'to_review',
                            q: '',
                            page: 1,
                        });
                        if (source.import)
                            return (
                                <ImportRow
                                    key={source.source_id}
                                    source={source}
                                    working={working !== null}
                                    reviewAddress={reviewAddress}
                                    onGoOn={(each) => void act(each.source_id, 'scan')}
                                    onDiscard={
                                        answer.can_add ? (each) => void discard(each) : undefined
                                    }
                                />
                            );
                        return (
                            <SourceRow
                                key={source.source_id}
                                source={source}
                                reviewAddress={reviewAddress}
                                filesAddress={addressOf({
                                    source: source.source_id,
                                    filter: 'files',
                                    q: '',
                                    page: 1,
                                })}
                                working={working !== null}
                                onAct={(each, action) => void act(each.source_id, action)}
                                onGone={(each) => void confirmGone(each)}
                                onReconnect={answer.can_add ? setAdding : undefined}
                                onLookUp={(each, enabled) => void lookUp(each, enabled)}
                                onSchedule={(each, every) => void schedule(each, every)}
                            />
                        );
                    })}
                </ul>
            )}
            {answer.can_add && (
                <div className="mt-8 space-y-4">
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
