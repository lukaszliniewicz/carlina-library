import { __, _n, sprintf } from '@wordpress/i18n';
import { useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import FauxCover from '../FauxCover';
import CoverImage from '../cover/CoverImage';
import type { LibraryListItem } from '../../utils/itemListRecords';
import {
    continueLabel,
    getReadingProgressLocationLabel,
    readingFormatLabel,
} from './readingLocator';
import {
    clampReadingPercent,
    formatReadingAnnotationDate,
    getReadingItemId,
    getReadingProgressReaderPath,
    type CurrentRead,
} from './readingModel';
import { getCurrentReadKey } from './readingSelectors';
import { primaryButtonClass, quietButtonClass } from '../ui/buttonStyles';

interface ContinueReadingStripProps {
    /** Newest first, each with a reader path; one entry per book. */
    reads: readonly CurrentRead[];
    /** Saved books by id, for their covers. */
    books: ReadonlyMap<number, LibraryListItem>;
    readerDestination: (path: string) => string;
}

const SHOWN = 2;

function StripCover({ read, book }: { read: CurrentRead; book: LibraryListItem | undefined }) {
    const [failed, setFailed] = useState(false);
    const title = book?.title || read.item?.title || '';
    const src = book?.thumbnail_url || '';
    return (
        <span className="fl-cover-frame block w-[68px] flex-none rounded shadow-sm">
            {src && !failed ? (
                <CoverImage
                    src={src}
                    srcSet={book?.thumbnail_image?.srcset}
                    sizes="68px"
                    alt=""
                    onError={() => setFailed(true)}
                />
            ) : (
                <FauxCover
                    item={
                        book
                            ? {
                                  id: book.id,
                                  title,
                                  item_author: book.item_author,
                                  authors_full: book.authors_full,
                                  date_display: book.date_display,
                              }
                            : { title }
                    }
                    compact
                />
            )}
        </span>
    );
}

/** The books a member is in the middle of, at the top of My Books. */
export default function ContinueReadingStrip({
    reads,
    books,
    readerDestination,
}: ContinueReadingStripProps) {
    const [expanded, setExpanded] = useState(false);
    if (reads.length === 0) return null;
    const shown = expanded ? reads : reads.slice(0, SHOWN);
    return (
        <section aria-labelledby="my-books-continue" className="space-y-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h3 id="my-books-continue" className="m-0 text-lg font-bold fl-text-text">
                    {__('Continue reading', 'free-library')}
                </h3>
                {reads.length > SHOWN && (
                    <button
                        type="button"
                        aria-expanded={expanded}
                        onClick={() => setExpanded((current) => !current)}
                        className={quietButtonClass}
                    >
                        {expanded
                            ? __('Show fewer', 'free-library')
                            : sprintf(
                                  /* translators: %d: number of books the member has started. */
                                  _n(
                                      'All %d current read',
                                      'All %d current reads',
                                      reads.length,
                                      'free-library',
                                  ),
                                  reads.length,
                              )}
                    </button>
                )}
            </div>
            <div className="grid gap-3 md:grid-cols-2">
                {shown.map((read) => {
                    const book = books.get(getReadingItemId(read));
                    const title =
                        book?.title || read.item?.title || __('Untitled resource', 'free-library');
                    const percent = clampReadingPercent(Number(read.progress_percent));
                    const isRecording = read.format === 'audio';
                    const format = readingFormatLabel(read.format);
                    const location = getReadingProgressLocationLabel(read);
                    const lastRead = formatReadingAnnotationDate(
                        read.last_read_at || read.updated_at,
                    );
                    const line = [
                        format,
                        // The bar is decorative; the share read is said in words when no page is.
                        location && location !== format ? location : `${Math.round(percent)}%`,
                        lastRead
                            ? isRecording
                                ? sprintf(
                                      /* translators: %s: date the member last listened to the book. */
                                      __('listened %s', 'free-library'),
                                      lastRead,
                                  )
                                : sprintf(
                                      /* translators: %s: date the member last read the book. */
                                      __('read %s', 'free-library'),
                                      lastRead,
                                  )
                            : '',
                    ].filter(Boolean);
                    const destination = readerDestination(getReadingProgressReaderPath(read));
                    return (
                        <div
                            key={getCurrentReadKey(read)}
                            className="flex min-w-0 gap-4 rounded-xl border fl-border-border fl-bg-sunken p-4"
                        >
                            <StripCover read={read} book={book} />
                            <div className="flex min-w-0 flex-1 flex-col">
                                <span className="line-clamp-2 font-bold fl-text-text">{title}</span>
                                {line.length > 0 && (
                                    <span className="fl-metadata-row flex flex-wrap items-center text-sm fl-text-muted">
                                        {line.map((part, index) => (
                                            <span
                                                key={index}
                                                className={
                                                    index > 0
                                                        ? 'fl-metadata-item whitespace-nowrap'
                                                        : 'whitespace-nowrap'
                                                }
                                            >
                                                {part}
                                            </span>
                                        ))}
                                    </span>
                                )}
                                <span
                                    aria-hidden="true"
                                    className="mt-2 block h-1.5 overflow-hidden rounded-full fl-bg-surface"
                                >
                                    <span
                                        className="block h-full rounded-full fl-bg-action"
                                        style={{ width: `${percent}%` }}
                                    />
                                </span>
                                <Link
                                    to={destination}
                                    aria-label={continueLabel(isRecording, title)}
                                    className={`mt-3 self-start ${primaryButtonClass}`}
                                >
                                    {__('Continue', 'free-library')}
                                </Link>
                            </div>
                        </div>
                    );
                })}
            </div>
        </section>
    );
}
