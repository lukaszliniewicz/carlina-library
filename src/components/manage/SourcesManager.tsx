/**
 * The Sources tab in Library Management: the folders that the Library reads, on this
 * server and on others, what each scan found, the lists of books that were imported, and
 * adding another one.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import type { MutableRefObject } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { LoadingStatus } from '../ui/LoadingStatus';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { ChooseFolder } from './sources/ChooseFolder';
import { ConnectDrive } from './sources/ConnectDrive';
import { ConnectServer } from './sources/ConnectServer';
import { CopyFiles } from './sources/CopyFiles';
import { ImportFile } from './sources/ImportFile';
import { ImportRow } from './sources/ImportRow';
import { LinkedFiles } from './sources/LinkedFiles';
import { createLinksClient } from './sources/linksClient';
import { AllowFolders, AllowServers } from './sources/PrepareSite';
import { createProposalsClient } from './sources/proposalsClient';
import { LeavingRow, RemoveSource } from './sources/RemoveSource';
import { ReviewList } from './sources/ReviewList';
import { placeParams, readPlace, REMOVED, type ReviewPlace } from './sources/reviewPlace';
import { Notice, SourceRow } from './sources/SourceRow';
import { UploadFolder } from './sources/UploadFolder';
import {
    type Copying,
    type Every,
    createSourcesClient,
    type Source,
    type SourceAction,
    type SourcesAnswer,
} from './sources/sourcesClient';
import {
    count,
    errorSentence,
    isBusy,
    isCopying,
    isLeaving,
    refusedSentence,
    withoutSourceSentence,
} from './sources/sourceWords';

/** How often a running scan is asked how far it is. */
const REFRESH_MS = 5000;

/** What a source is connected again as. Google Drive is connected in the settings. */
const serverKind = ({ service }: Source) =>
    service && service !== 'gdrive' ? service : 'nextcloud';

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
    const reviewing = reviewed !== undefined || place?.source === REMOVED;
    const [error, setError] = useState('');
    /** What is being added, or the source whose server is being connected again. */
    const [adding, setAdding] = useState<
        'upload' | 'list' | 'folder' | 'nextcloud' | 's3' | 'gdrive' | Source | null
    >(null);
    const [removing, setRemoving] = useState<Source | null>(null);
    /** The source whose files are to be copied into the Library. */
    const [copying, setCopying] = useState<Source | null>(null);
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
    const reviewedId = place?.source === REMOVED ? REMOVED : reviewed?.source_id;
    const removedLink = useRef<HTMLAnchorElement>(null);
    const cameFrom = useRef<string | undefined>(undefined);
    useEffect(() => {
        if (!reviewedId && cameFrom.current === REMOVED) removedLink.current?.focus();
        else if (!reviewedId && cameFrom.current)
            list.current?.querySelector<HTMLElement>(`#fl-source-${cameFrom.current}`)?.focus();
        cameFrom.current = reviewedId;
    }, [reviewedId]);

    const watching =
        !reviewing && Boolean(answer?.sources.some((each) => isBusy(each) || isCopying(each)));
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

    /** Say when a source that was being removed is gone. */
    const leaving = useRef(new Map<string, string>());
    useEffect(() => {
        if (!answer) return;
        const listed = new Map(answer.sources.map((each) => [each.source_id, each]));
        for (const [id, label] of leaving.current)
            if (!listed.has(id))
                notify(
                    sprintf(
                        /* translators: %s: name of a source. */
                        __('%s was removed.', 'free-library'),
                        label,
                    ),
                    'success',
                );
        leaving.current = new Map(
            answer.sources.filter(isLeaving).map((each) => [each.source_id, each.label]),
        );
    }, [answer, notify]);

    /** Say when every file of a source has been copied. What was left behind stands in its row. */
    const underway = useRef(new Set<string>());
    useEffect(() => {
        if (!answer) return;
        for (const each of answer.sources)
            if (underway.current.has(each.source_id) && !each.copying && !isLeaving(each))
                notify(
                    sprintf(
                        /* translators: %s: name of a source. */
                        __('The files of %s are in the Library.', 'free-library'),
                        each.label,
                    ),
                    'success',
                );
        underway.current = new Set(answer.sources.filter(isCopying).map((each) => each.source_id));
    }, [answer, notify]);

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

    const setOwner = (source: Source, owner: number) =>
        change(source.source_id, () => client.setOwner(source.source_id, owner));

    /** The answers about copying do not describe the source, so it is changed here as they say. */
    const withCopying = (source: Source, { state, files, reason }: Copying): Source => ({
        ...source,
        copying: state === 'idle' ? null : { state, files, reason },
    });
    const stopCopying = (source: Source) =>
        change(source.source_id, async () =>
            withCopying(source, await client.stopCopying(source.source_id)),
        );

    const goOnRemoving = (source: Source) =>
        change(source.source_id, async () => (await client.remove(source.source_id)).source);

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
        setRemoving(null);
        setCopying(null);
        const row = copying ?? removing ?? adding;
        window.requestAnimationFrame(() => {
            if (typeof row === 'string')
                addButtons.current?.querySelector<HTMLElement>(`[data-add="${row}"]`)?.focus();
            else if (row)
                list.current?.querySelector<HTMLElement>(`#fl-source-${row.source_id}`)?.focus();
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
    if (place && (place.source === REMOVED || (reviewed && place.filter === 'files')))
        return (
            <LinkedFiles
                client={links}
                place={place}
                label={reviewed?.label ?? null}
                addressOf={addressOf}
            />
        );
    if (copying)
        return (
            <CopyFiles
                client={client}
                source={copying}
                onCancel={close}
                onStarted={(started) => {
                    put(withCopying(copying, started));
                    close();
                }}
            />
        );
    if (removing)
        return (
            <RemoveSource
                client={client}
                // As the list has it now: copying its files may have ended meanwhile.
                source={
                    answer.sources.find((each) => each.source_id === removing.source_id) ?? removing
                }
                onCancel={close}
                onCopy={() => {
                    setCopying(removing);
                    setRemoving(null);
                }}
                onRemoved={(source) => {
                    if (source) {
                        put(source);
                        close();
                        return;
                    }
                    // Its row goes too, so the focus moves to what stays.
                    setRemoving(null);
                    setAnswer(
                        (current) =>
                            current && {
                                ...current,
                                sources: current.sources.filter(
                                    (other) => other.source_id !== removing.source_id,
                                ),
                            },
                    );
                    void load(true).then(() =>
                        window.requestAnimationFrame(() =>
                            addButtons.current?.querySelector<HTMLElement>('[data-add]')?.focus(),
                        ),
                    );
                }}
            />
        );
    if (place && reviewed)
        return (
            <ReviewList
                client={proposals}
                place={place}
                label={reviewed.label}
                owner={reviewed.owner}
                imported={Boolean(reviewed.import)}
                addressOf={addressOf}
                go={go}
                leaveGuard={leaveGuard}
                onDirtyChange={onDirtyChange}
            />
        );
    const owners = answer.owners ?? [];
    if (adding === 'list')
        return (
            <ImportFile
                client={client}
                owners={owners}
                onCancel={close}
                onImported={(source) => {
                    put(source);
                    close();
                }}
            />
        );
    if (adding === 'upload' || (typeof adding === 'object' && adding?.upload))
        return (
            <UploadFolder
                client={client}
                owners={owners}
                {...(typeof adding === 'string' ? {} : { again: adding })}
                leaveGuard={leaveGuard}
                onDirtyChange={onDirtyChange}
                onCancel={() => {
                    close();
                    // What has arrived stands in its row.
                    void load(true);
                }}
                onSent={(source, refused) => {
                    put(source);
                    close();
                    if (refused.length)
                        notify(
                            sprintf(
                                /* translators: %s: names of files. */
                                _n(
                                    'The server did not take this file, because of its name: %s',
                                    'The server did not take these files, because of their names: %s',
                                    refused.length,
                                    'free-library',
                                ),
                                refused.slice(0, 10).join(', '),
                            ),
                            'error',
                        );
                }}
            />
        );
    if (adding === 'folder')
        return answer.roots.length === 0 ? (
            <AllowFolders onCancel={close} />
        ) : (
            <ChooseFolder
                title={__('Add a folder on the server', 'free-library')}
                roots={answer.roots.map(({ alias, ready }) => ({ id: alias, label: alias, ready }))}
                folders={client.folders}
                owners={owners}
                add={client.add}
                onCancel={close}
                onAdded={begin}
            />
        );
    if (adding === 'gdrive' && answer.connect.ready)
        return <ConnectDrive client={client} owners={owners} onCancel={close} onDone={begin} />;
    if (adding)
        return answer.connect.ready && adding !== 'gdrive' ? (
            <ConnectServer
                client={client}
                owners={owners}
                {...(typeof adding === 'string'
                    ? { first: adding }
                    : { again: adding, first: serverKind(adding) })}
                onCancel={close}
                onDone={begin}
            />
        ) : (
            <AllowServers
                title={
                    {
                        s3: __('Connect S3 storage', 'free-library'),
                        gdrive: __('Use Google Drive', 'free-library'),
                        nextcloud: __('Connect a Nextcloud', 'free-library'),
                        webdav: __('Connect a WebDAV server', 'free-library'),
                    }[typeof adding === 'string' ? adding : serverKind(adding)]
                }
                reason={answer.connect.reason}
                onCancel={close}
            />
        );

    const intro = (
        <p className="m-0 max-w-2xl text-sm fl-text-muted">
            {__(
                'A source is a folder of books, uploaded from your computer, on this server, in a Nextcloud, in S3 storage or in Google Drive, or a list of books in a file. The Library groups the files into works and suggests what to add. Nothing appears in the catalogue until you say so.',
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
                                ['upload', __('Upload a folder', 'free-library')],
                                ['folder', __('Add a folder on the server', 'free-library')],
                                ['nextcloud', __('Connect a Nextcloud', 'free-library')],
                                ['s3', __('Connect S3 storage', 'free-library')],
                                ['gdrive', __('Use Google Drive', 'free-library')],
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
                        if (isLeaving(source))
                            return (
                                <LeavingRow
                                    key={source.source_id}
                                    source={source}
                                    working={working !== null}
                                    onGoOn={
                                        answer.can_add
                                            ? (each) => void goOnRemoving(each)
                                            : undefined
                                    }
                                />
                            );
                        if (source.import)
                            return (
                                <ImportRow
                                    key={source.source_id}
                                    source={source}
                                    owners={owners}
                                    working={working !== null}
                                    reviewAddress={reviewAddress}
                                    onOwner={
                                        answer.can_add
                                            ? (each, owner) => void setOwner(each, owner)
                                            : undefined
                                    }
                                    onGoOn={(each) => void act(each.source_id, 'scan')}
                                    onRemove={answer.can_add ? setRemoving : undefined}
                                />
                            );
                        return (
                            <SourceRow
                                key={source.source_id}
                                source={source}
                                owners={owners}
                                onOwner={
                                    answer.can_add
                                        ? (each, owner) => void setOwner(each, owner)
                                        : undefined
                                }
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
                                onCopy={answer.can_add ? setCopying : undefined}
                                onStopCopying={
                                    answer.can_add ? (each) => void stopCopying(each) : undefined
                                }
                                onUpload={answer.can_add ? setAdding : undefined}
                                onUploaded={
                                    answer.can_add
                                        ? (each) =>
                                              void change(each.source_id, () =>
                                                  client.finishUpload(each.source_id),
                                              )
                                        : undefined
                                }
                                onRemove={answer.can_add ? setRemoving : undefined}
                            />
                        );
                    })}
                </ul>
            )}
            <Notice text={withoutSourceSentence(answer.without_source)}>
                <Link
                    ref={removedLink}
                    to={addressOf({ source: REMOVED, filter: 'files', q: '', page: 1 })}
                    className={secondaryButtonClass}
                >
                    {__('See these items', 'free-library')}
                </Link>
            </Notice>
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
