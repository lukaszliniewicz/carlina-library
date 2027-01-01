/** One proposed work in the review list. */
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import FauxCover from '../../FauxCover';
import type { ItemRef, Proposal } from './proposalsClient';
import { creditLine, filesLabels, listNames, otherCredits, remarks } from './proposalWords';
import { WorkDetails } from './WorkDetails';

interface Props {
    row: Proposal;
    /** Where the work's cover is, if it has one. */
    coverUrl: string;
    ticked: boolean;
    /** Whether "all of them" is chosen, which no single row can leave. */
    locked: boolean;
    working: boolean;
    onTick: (row: Proposal) => void;
    onEdit: (row: Proposal) => void;
    onSplit: (row: Proposal) => void;
    /** Go back to what stood there before an agent corrected it. */
    onUncheck: (row: Proposal) => void;
    onAttach: (row: Proposal, itemId: number) => void;
}

const linkClass =
    'inline-flex min-h-[44px] items-center text-sm font-bold fl-text-link disabled:cursor-not-allowed disabled:opacity-50 sm:min-h-0';

/** A publisher or a series that somebody entered for a scanned work. */
const filing = (row: Proposal) => ({
    publisher: row.edited.includes('publisher') ? row.publisher : null,
    ...(row.edited.includes('series') || row.edited.includes('series_index')
        ? { series: row.series, series_index: row.series_index }
        : {}),
});

export function ProposalRow(props: Props) {
    const { row, coverUrl, ticked, locked, working, onTick, onEdit, onSplit, onAttach } = props;
    const { onUncheck } = props;
    const [failedCover, setFailedCover] = useState('');
    const credit = creditLine(row);
    const named = (label: string) =>
        sprintf(
            /* translators: 1: an action such as Edit, 2: title of a work. */
            __('%1$s: %2$s', 'free-library'),
            label,
            row.title,
        );
    const notes = remarks(row, (item: ItemRef) =>
        row.state === 'open' &&
        !row.imported &&
        ['new_work', 'known_work'].includes(row.kind) &&
        'item_id' in item ? (
            <button
                type="button"
                className={linkClass}
                aria-label={sprintf(
                    /* translators: 1: title of a work, 2: title of an item. */
                    __('Add the files of %1$s to %2$s', 'free-library'),
                    row.title,
                    item.title,
                )}
                disabled={working}
                onClick={() => onAttach(row, item.item_id)}
            >
                {__('Add the files to it', 'free-library')}
            </button>
        ) : null,
    );
    return (
        <div className="flex gap-3 sm:gap-4">
            <label
                htmlFor={`fl-tick-${row.id}`}
                className="-m-2 flex h-11 w-9 shrink-0 cursor-pointer items-start p-2 pt-3"
            >
                <input
                    id={`fl-tick-${row.id}`}
                    type="checkbox"
                    checked={ticked || locked}
                    disabled={locked || working}
                    onChange={() => onTick(row)}
                />
                <span className="sr-only">
                    {sprintf(
                        /* translators: %s: title of a work. */
                        __('Select %s', 'free-library'),
                        row.title,
                    )}
                </span>
            </label>
            <div
                className="fl-cover-frame relative w-12 shrink-0 self-start rounded shadow-sm sm:w-14"
                aria-hidden="true"
            >
                <FauxCover
                    compact
                    item={{
                        id: parseInt(row.id.slice(0, 8), 16),
                        title: row.title,
                        ...(row.authors[0] ? { author_name: row.authors[0] } : {}),
                    }}
                />
                {row.cover && failedCover !== coverUrl && (
                    <img
                        src={coverUrl}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        className="absolute inset-0 h-full w-full object-cover"
                        onError={() => setFailedCover(coverUrl)}
                    />
                )}
            </div>
            <div className="min-w-0 flex-1 text-sm">
                <h3 className="m-0 text-base font-bold break-words fl-text-text" dir="auto">
                    {row.title}
                </h3>
                {(credit || row.isbn || row.doi) && (
                    <p className="m-0 mt-0.5 flex flex-wrap gap-x-4 break-words fl-text-text">
                        {credit && <span dir="auto">{credit}</span>}
                        {row.isbn && <span>ISBN {row.isbn}</span>}
                        {row.doi && <span>DOI {row.doi}</span>}
                    </p>
                )}
                {!row.imported && (
                    <p className="m-0 mt-0.5 break-words fl-text-muted">
                        {sprintf(
                            /* translators: 1: files such as "EPUB 1.2 MB and PDF 8.4 MB", 2: folder. */
                            __('%1$s in %2$s', 'free-library'),
                            listNames(filesLabels(row.files)),
                            row.folder || row.source.label,
                        )}
                    </p>
                )}
                {/* A scanned work shows its files, and of the rest only what its draft will be filed under. */}
                <WorkDetails
                    work={{
                        ...(row.imported
                            ? { ...row, isbn: null, doi: null }
                            : { ...filing(row), tags: row.tags }),
                        credits: otherCredits(row),
                    }}
                />
                {notes.map(({ key, line }) => (
                    <p key={key} className="m-0 mt-0.5 break-words fl-text-text">
                        {line}
                    </p>
                ))}
                {row.state === 'open' && (
                    <div className="mt-1 flex flex-wrap gap-x-5 gap-y-1">
                        <button
                            type="button"
                            id={`fl-edit-${row.id}`}
                            className={linkClass}
                            aria-label={named(__('Edit', 'free-library'))}
                            disabled={working}
                            onClick={() => onEdit(row)}
                        >
                            {__('Edit', 'free-library')}
                        </button>
                        {row.checked && Object.keys(row.checked.was).length > 0 && (
                            <button
                                type="button"
                                className={linkClass}
                                aria-label={named(
                                    __('Take back what the agent corrected', 'free-library'),
                                )}
                                disabled={working}
                                onClick={() => onUncheck(row)}
                            >
                                {__('Take back what the agent corrected', 'free-library')}
                            </button>
                        )}
                        {row.files.length > 1 && row.kind !== 'new_version' && (
                            <button
                                type="button"
                                className={linkClass}
                                aria-label={named(__('Separate the files', 'free-library'))}
                                disabled={working}
                                onClick={() => onSplit(row)}
                            >
                                {__('Separate the files', 'free-library')}
                            </button>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
}
