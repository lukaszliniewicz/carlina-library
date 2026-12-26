import { useEffect, useRef, useState, type RefObject } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { readerGenreLabel } from '../../utils/entryGenres';
import { AlsoIn, Credits, EntryPage, EntryTitle, SignInChanged, VolumeTitle } from './EntryParts';
import type { useContentsEntries } from './useContentsEntries';

const FIRST_SHOWN = 5;

interface ContentsSearchResultsProps {
    read: ReturnType<typeof useContentsEntries>;
    terms: string[];
    headingId: string;
    headingRef: RefObject<HTMLHeadingElement>;
}

/** Papers and chapters for the same question as the list of items, in a group of their own. */
const ContentsSearchResults = ({
    read,
    terms,
    headingId,
    headingRef,
}: ContentsSearchResultsProps) => {
    const [openedFor, setOpenedFor] = useState('');
    const list = useRef<HTMLOListElement>(null);
    const focusFrom = useRef<number | null>(null);
    const opened = openedFor === read.answered;
    const shown = opened ? read.entries : read.entries.slice(0, FIRST_SHOWN);
    const canShowMore = read.entries.length > shown.length || read.hasMore;
    useEffect(() => {
        // The button may be gone once everything is shown, so the keyboard goes on at the first new row.
        const from = focusFrom.current;
        if (from === null || shown.length <= from) return;
        focusFrom.current = null;
        list.current?.children[from]?.querySelector('a')?.focus();
    }, [shown.length]);
    const showMore = () => {
        focusFrom.current = shown.length;
        setOpenedFor(read.answered);
        if (read.entries.length <= shown.length) read.loadMore();
    };

    if (read.status === 'error' && read.entries.length === 0)
        return (
            <p role="alert" className="mt-8 text-sm fl-text-muted">
                {__('Tables of contents could not be searched.', 'free-library')}{' '}
                <button type="button" className="underline" onClick={read.retry}>
                    {__('Retry', 'free-library')}
                </button>
            </p>
        );
    if (read.status === 'session' && read.entries.length === 0) return <SignInChanged />;
    if (read.entries.length === 0) return null;
    return (
        <section
            className="mt-10"
            aria-labelledby={headingId}
            aria-busy={read.status === 'loading'}
        >
            <h2
                id={headingId}
                ref={headingRef}
                tabIndex={-1}
                className="m-0 scroll-mt-24 text-xl font-bold fl-text-text focus:outline-none"
            >
                {__('Papers and chapters', 'free-library')}
            </h2>
            <p className="mb-3 mt-1 text-sm fl-text-muted">
                {__('Found in the tables of contents of books and journals.', 'free-library')}
            </p>
            {/* eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers. */}
            <ol
                ref={list}
                role="list"
                className="fl-toc-list m-0 list-none divide-y divide-fl-border-border rounded-lg border fl-border-border fl-bg-surface p-0"
            >
                {shown.map((entry) => (
                    <li key={entry.key} className="flex items-baseline gap-4 px-4 py-3 sm:px-5">
                        <div className="min-w-0 flex-1 break-words leading-snug">
                            <EntryTitle entry={entry} terms={terms} />
                            {(entry.credits.length > 0 || readerGenreLabel(entry.genre)) && (
                                <p className="m-0 mt-0.5 text-sm fl-text-muted">
                                    {readerGenreLabel(entry.genre)}
                                    {entry.credits.length > 0 &&
                                        readerGenreLabel(entry.genre) &&
                                        ' · '}
                                    <Credits credits={entry.credits} terms={terms} />
                                </p>
                            )}
                            <p className="m-0 mt-1 text-sm fl-text-muted">
                                <VolumeTitle item={entry.item} terms={terms} />
                                {entry.item.date && ` · ${entry.item.date}`}
                            </p>
                            <AlsoIn entry={entry} />
                        </div>
                        <EntryPage page={entry.page} />
                    </li>
                ))}
            </ol>
            {read.moreStatus === 'error' && (
                <p role="alert" className="mb-0 mt-3 text-sm fl-text-danger">
                    {__('Could not load more. Please try again.', 'free-library')}
                </p>
            )}
            {read.moreStatus === 'session' && <SignInChanged />}
            {canShowMore ? (
                <button
                    type="button"
                    onClick={showMore}
                    disabled={read.moreStatus === 'loading'}
                    className="mt-3 rounded-md border fl-border-control-border fl-bg-surface px-4 py-2 text-sm font-medium fl-text-text hover:fl-bg-sunken disabled:opacity-60"
                >
                    {read.moreStatus === 'loading'
                        ? __('Loading…', 'free-library')
                        : __('Show more papers and chapters', 'free-library')}
                </button>
            ) : (
                !read.complete && (
                    <p className="mb-0 mt-3 text-sm fl-text-muted">
                        {__('There may be more. Add a word to narrow the search.', 'free-library')}
                    </p>
                )
            )}
        </section>
    );
};

export default ContentsSearchResults;
