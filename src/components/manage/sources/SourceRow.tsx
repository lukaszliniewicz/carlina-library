/** A folder of books in the Sources tab: what the scans found and what can be done with it. */
import type { ReactNode } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import SelectField from '../../ui/SelectField';
import type { Every, Owner, Source, SourceAction } from './sourcesClient';
import {
    copyingSentence,
    count,
    foundSentence,
    isBusy,
    linksSentence,
    moment,
    placeSentence,
    serverOf,
    stateSentence,
    unseenSentence,
} from './sourceWords';
import { OwnerOfSource } from './WhoseBooks';

/** Something to look at, with what can be done about it. The text is announced when it appears. */
export function Notice({ text, children }: { text: string; children: ReactNode }) {
    return (
        <div className={text ? 'mt-4' : undefined}>
            <p role="status" className="m-0 max-w-2xl text-sm fl-text-text">
                {text}
            </p>
            {text && children && <div className="mt-2">{children}</div>}
        </div>
    );
}

export function SourceRow({
    source,
    owners,
    working,
    reviewAddress,
    filesAddress,
    onAct,
    onGone,
    onReconnect,
    onLookUp,
    onSchedule,
    onOwner,
    onCopy,
    onStopCopying,
    onUpload,
    onUploaded,
    onRemove,
}: {
    source: Source;
    owners: Owner[];
    reviewAddress: string;
    filesAddress: string;
    working: boolean;
    onAct: (source: Source, action: SourceAction) => void;
    onGone: (source: Source) => void;
    /** Set for those who may connect servers. */
    onReconnect: ((source: Source) => void) | undefined;
    onLookUp: (source: Source, enabled: boolean) => void;
    onSchedule: (source: Source, every: Every) => void;
    /** These are set for those who may add sources. */
    onOwner: ((source: Source, owner: number) => void) | undefined;
    onCopy: ((source: Source) => void) | undefined;
    onStopCopying: ((source: Source) => void) | undefined;
    /** Go on with an upload that broke off, or do with what has arrived. */
    onUpload: ((source: Source) => void) | undefined;
    onUploaded: ((source: Source) => void) | undefined;
    onRemove: ((source: Source) => void) | undefined;
}) {
    const found = foundSentence(source);
    const lost = linksSentence(source);
    const copying = copyingSentence(source);
    const underway = source.copying?.state === 'copying';
    const unseen = isBusy(source) || !source.reachable ? 0 : source.links.unseen;
    const reconnect =
        ['refused', 'locked'].includes(source.answer ?? '') &&
        serverOf(source) &&
        source.service !== 'gdrive'
            ? onReconnect
            : undefined;
    /** One account serves every source in Google Drive, and the uploads. */
    const inSettings = onReconnect && source.service === 'gdrive' && source.answer === 'refused';
    /** Nothing new comes into an uploaded folder, so it is looked through once, and copied by itself. */
    const { upload } = source;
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
                <OwnerOfSource
                    source={source}
                    owners={owners}
                    working={working}
                    onOwner={onOwner}
                />
                <div role="status" className="mt-3 text-sm fl-text-text">
                    <p className="m-0">{stateSentence(source)}</p>
                    {found && <p className="m-0 mt-1">{found}</p>}
                    {copying && <p className="m-0 mt-1">{copying}</p>}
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
                {!upload && (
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
                )}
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
                {inSettings && (
                    <Link to="?tab=settings&section=google" className={primaryButtonClass}>
                        {__('Open the settings for Google', 'free-library')}
                    </Link>
                )}
                {upload?.open && onUpload && (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        aria-label={named(__('Go on with the upload', 'free-library'))}
                        disabled={working}
                        onClick={() => onUpload(source)}
                    >
                        {__('Go on with the upload', 'free-library')}
                    </button>
                )}
                {upload?.here?.files && onUploaded ? (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        aria-label={named(__('Use what is there', 'free-library'))}
                        disabled={working}
                        onClick={() => onUploaded(source)}
                    >
                        {__('Use what is there', 'free-library')}
                    </button>
                ) : null}
                {anything && (
                    <Link
                        to={reviewAddress}
                        className={
                            waiting && !reconnect && !inSettings
                                ? primaryButtonClass
                                : secondaryButtonClass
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
                            !upload?.open &&
                            (!upload || source.activity.state !== 'idle') &&
                            button(
                                'scan',
                                __('Scan now', 'free-library'),
                                secondaryButtonClass,
                                // Whether another server answers is only known by asking it again.
                                !source.reachable && serverOf(source) === null,
                            )}
                        {!upload && button('pause', __('Pause', 'free-library'), quietButtonClass)}
                    </>
                ) : (
                    button('resume', __('Resume', 'free-library'), secondaryButtonClass)
                )}
                {underway && onStopCopying && (
                    <button
                        type="button"
                        className={quietButtonClass}
                        aria-label={named(__('Stop copying', 'free-library'))}
                        disabled={working}
                        onClick={() => onStopCopying(source)}
                    >
                        {__('Stop copying', 'free-library')}
                    </button>
                )}
                {/* Before anything was added there is nothing to copy. */}
                {!underway && onCopy && source.proposals.applied > 0 && (!upload || copying) && (
                    <button
                        type="button"
                        className={quietButtonClass}
                        aria-label={named(__('Copy the files', 'free-library'))}
                        disabled={working}
                        onClick={() => onCopy(source)}
                    >
                        {__('Copy the files', 'free-library')}
                    </button>
                )}
                {onRemove && (
                    <button
                        type="button"
                        className={quietButtonClass}
                        aria-label={named(__('Remove', 'free-library'))}
                        disabled={working}
                        onClick={() => onRemove(source)}
                    >
                        {__('Remove', 'free-library')}
                    </button>
                )}
            </div>
        </li>
    );
}
