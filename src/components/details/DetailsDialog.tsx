/** What an item says of itself, where each detail came from, and others in their place (ADR-0222). */
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import { isRecord } from '../../utils/records';
import { arrival } from '../form/OriginNotes';
import Icon from '../Icon';
import Modal from '../Modal';
import { useBookSearch } from '../modals/useBookSearch';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import {
    detailLabel,
    originWords,
    providerName,
    readDetails,
    readFound,
    shown,
    type FoundBook,
    type ItemDetails,
} from './details';

/** What to say when something was refused. The server's own words where they are about this dialog. */
function refusal(reason: unknown): string {
    const code = isRecord(reason) && typeof reason.code === 'string' ? reason.code : '';
    if (code === 'author_name_ambiguous')
        return __(
            'Several people in the library have the name of one of these authors. Leave the authors out here, and choose the right person in the form.',
            'free-library',
        );
    if (code === 'not_found')
        return __('No catalogue knows this ISBN. Search by title instead.', 'free-library');
    if (code.startsWith('details_') && isRecord(reason) && typeof reason.message === 'string')
        return reason.message;
    return code.startsWith('book_')
        ? __('Book search is temporarily unavailable. Please try again.', 'free-library')
        : __('That did not work. Please try again.', 'free-library');
}

const Picture = ({ url, className }: { url: string; className: string }) =>
    url ? (
        <img
            src={url}
            alt=""
            className={`rounded border fl-border-border object-contain ${className}`}
        />
    ) : (
        <span
            className={`flex items-center justify-center rounded border fl-border-border fl-bg-sunken fl-text-muted ${className}`}
        >
            <Icon name="book" className="text-2xl" />
        </span>
    );

function Overview({ details }: { details: ItemDetails }) {
    const rows = details.fields.filter(({ value }) => value.length > 0);
    return (
        <div className="gap-6 sm:flex">
            <div className="mb-4 w-28 flex-shrink-0 text-sm">
                <Picture url={details.cover.url} className="h-40 w-28" />
                {details.cover.origin && (
                    <p className="mb-0 mt-2 fl-text-muted">{originWords(details.cover.origin)}</p>
                )}
            </div>
            <dl className="m-0 min-w-0 flex-1 divide-y divide-fl-border-border">
                {rows.map(({ field, value, origin }) => (
                    <div key={field} className="gap-4 py-2 sm:flex">
                        <dt className="w-32 flex-shrink-0 text-sm font-semibold fl-text-muted">
                            {detailLabel(field, details.labels)}
                        </dt>
                        <dd className="m-0 min-w-0">
                            <span className="line-clamp-3 break-words fl-text-text">
                                {shown(field, value)}
                            </span>
                            {origin && (
                                <span className="block text-sm fl-text-muted">
                                    {originWords(origin)}
                                </span>
                            )}
                        </dd>
                    </div>
                ))}
            </dl>
        </div>
    );
}

function Results({
    itemId,
    first,
    onChoose,
    busy,
}: {
    itemId: number;
    /** What to look for at once. */
    first: string;
    onChoose: (isbn: string, provider: string) => void;
    busy: boolean;
}) {
    const lookup = useBookSearch(true, `details:${itemId}`);
    const { query, setQuery, searchBy, setSearchBy, search } = lookup;
    const id = useId();
    // The search the person came for starts by itself, once.
    const started = useRef(false);
    useEffect(() => {
        setQuery(first);
        // With other words in it, a catalogue finds other works of the author before this one.
        setSearchBy('title');
    }, [first, setQuery, setSearchBy]);
    useEffect(() => {
        if (started.current || !first || query !== first || searchBy !== 'title') return;
        started.current = true;
        void search();
    }, [first, query, search, searchBy]);
    const books = lookup.result?.books ?? [];
    return (
        <>
            <form
                className="mb-4 flex flex-wrap items-end gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    void lookup.search();
                }}
            >
                <div className="min-w-0 flex-1 basis-64">
                    <label htmlFor={id} className="text-sm font-semibold fl-text-text">
                        {__('Title, author or ISBN', 'free-library')}
                    </label>
                    <input
                        id={id}
                        type="search"
                        value={lookup.query}
                        maxLength={200}
                        onChange={(event) => {
                            setQuery(event.target.value);
                            setSearchBy('all');
                        }}
                        className="mt-1 block min-h-[44px] w-full rounded-md border fl-border-control-border px-3"
                    />
                </div>
                <button
                    type="submit"
                    className={secondaryButtonClass}
                    disabled={lookup.isBusy || busy || !lookup.query.trim()}
                >
                    {__('Search', 'free-library')}
                </button>
            </form>
            <p role="status" className="text-sm fl-text-muted">
                {lookup.isLoading
                    ? __('Searching…', 'free-library')
                    : lookup.hasError
                      ? __(
                            'Book search is temporarily unavailable. Please try again.',
                            'free-library',
                        )
                      : lookup.isEmpty
                        ? __(
                              'No books found. Only books with an ISBN can be found here.',
                              'free-library',
                          )
                        : books.length > 0
                          ? sprintf(
                                /* translators: %d: number of books found. */
                                _n(
                                    '%d book found.',
                                    '%d books found.',
                                    books.length,
                                    'free-library',
                                ),
                                books.length,
                            )
                          : ''}
            </p>
            <ul className="m-0 list-none divide-y divide-fl-border-border p-0">
                {books.map((book, index) => (
                    <li key={`${book.isbn}:${index}`} className="flex items-start gap-3 py-3">
                        <Picture url={book.thumbnail_url} className="h-20 w-14 flex-shrink-0" />
                        <div className="min-w-0 flex-1 text-sm">
                            <p className="m-0 text-base font-semibold fl-text-text">{book.title}</p>
                            <p className="m-0 fl-text-muted">
                                {[book.author, book.year].filter(Boolean).join(', ')}
                            </p>
                            <p className="m-0 fl-text-muted">
                                {[providerName(book.provider), book.isbn].join(', ')}
                            </p>
                        </div>
                        <button
                            type="button"
                            disabled={busy}
                            className={secondaryButtonClass}
                            onClick={() => onChoose(book.isbn, book.provider)}
                        >
                            {__('Compare', 'free-library')}
                        </button>
                    </li>
                ))}
            </ul>
        </>
    );
}

function Comparison({
    details,
    book,
    chosen,
    onToggle,
}: {
    details: ItemDetails;
    book: FoundBook;
    chosen: ReadonlySet<string>;
    onToggle: (field: string) => void;
}) {
    const id = useId();
    const now = new Map(details.fields.map((detail) => [detail.field, detail.value]));
    const found = new Map(book.found.map((detail) => [detail.field, detail]));
    const said = (field: string) => shown(field, found.get(field)?.value ?? '');
    const same = book.found.filter((detail) => detail.same);
    return (
        <>
            <div className="mb-4 flex items-start gap-3 rounded-md p-3 fl-bg-sunken">
                <Picture url={said('cover')} className="h-28 w-20 flex-shrink-0" />
                <div className="min-w-0 text-sm fl-text-muted">
                    <p className="m-0 text-base font-semibold fl-text-text">{said('title')}</p>
                    <p className="m-0">{said('authors')}</p>
                    <p className="m-0">
                        {[said('publisher'), said('published')].filter(Boolean).join(', ')}
                    </p>
                    <p className="m-0">
                        {said('isbn') && `ISBN ${said('isbn')}`}
                        {book.link && (
                            <>
                                {' · '}
                                <a href={book.link} target="_blank" rel="noopener noreferrer">
                                    {__('Page of the book', 'free-library')}
                                </a>
                            </>
                        )}
                    </p>
                </div>
            </div>
            <fieldset className="m-0 border-0 p-0">
                <legend className="mb-1 p-0 font-semibold fl-text-text">
                    {__('What to take over', 'free-library')}
                </legend>
                <ul className="m-0 list-none divide-y divide-fl-border-border p-0">
                    {book.found
                        .filter((detail) => !detail.same)
                        .map(({ field, provider }) => {
                            const before =
                                field === 'cover'
                                    ? details.cover.url
                                    : shown(field, now.get(field) ?? '');
                            return (
                                <li key={field}>
                                    <label
                                        htmlFor={`${id}-${field}`}
                                        className="flex cursor-pointer items-start gap-3 py-3"
                                    >
                                        <input
                                            id={`${id}-${field}`}
                                            type="checkbox"
                                            className="mt-1"
                                            checked={chosen.has(field)}
                                            onChange={() => onToggle(field)}
                                        />
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-sm font-semibold fl-text-muted">
                                                {detailLabel(field, details.labels)}
                                            </span>
                                            {field === 'cover' ? (
                                                <span className="mt-1 flex items-center gap-3">
                                                    {before && (
                                                        <>
                                                            <Picture
                                                                url={before}
                                                                className="h-28 w-20"
                                                            />
                                                            <Icon
                                                                name="arrow-right-alt2"
                                                                className="fl-text-muted"
                                                            />
                                                        </>
                                                    )}
                                                    <Picture
                                                        url={said(field)}
                                                        className="h-28 w-20"
                                                    />
                                                </span>
                                            ) : (
                                                <>
                                                    <span className="line-clamp-4 break-words fl-text-text">
                                                        {said(field)}
                                                    </span>
                                                    <span className="line-clamp-2 break-words text-sm fl-text-muted">
                                                        {before
                                                            ? sprintf(
                                                                  /* translators: %s: value of a detail as it is now, such as a title. */
                                                                  __('Now: %s', 'free-library'),
                                                                  before,
                                                              )
                                                            : __('Now empty', 'free-library')}
                                                    </span>
                                                </>
                                            )}
                                            <span className="sr-only">
                                                {providerName(provider)}
                                            </span>
                                        </span>
                                    </label>
                                </li>
                            );
                        })}
                </ul>
            </fieldset>
            {same.length > 0 && (
                <p className="mt-2 text-sm fl-text-muted">
                    {sprintf(
                        /* translators: %s: names of details, such as "Title, Date". */
                        __('The same in both: %s', 'free-library'),
                        same.map(({ field }) => detailLabel(field, details.labels)).join(', '),
                    )}
                </p>
            )}
        </>
    );
}

interface DetailsDialogProps {
    itemId: number;
    /** `changed` when something was replaced, so that the page can show it. */
    onClose: (changed: boolean) => void;
}

export default function DetailsDialog({ itemId, onClose }: DetailsDialogProps) {
    const [details, setDetails] = useState<ItemDetails | null>(null);
    const [book, setBook] = useState<FoundBook | null>(null);
    const [searching, setSearching] = useState(false);
    const [chosen, setChosen] = useState<ReadonlySet<string>>(new Set());
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [said, setSaid] = useState('');
    const changed = useRef(false);
    const mounted = useRef(true);
    const path = `items/${itemId}/details`;

    /** One request at a time. Whatever comes back after the dialog has gone is dropped. */
    const ask = useCallback(
        async (request: () => Promise<unknown>, failed: () => void = () => {}) => {
            setBusy(true);
            setError('');
            setSaid('');
            try {
                await request();
            } catch (reason) {
                if (!mounted.current) return;
                setError(refusal(reason));
                failed();
            } finally {
                if (mounted.current) setBusy(false);
            }
        },
        [],
    );
    const read = useCallback(async () => {
        const answer = readDetails(await apiFetch<unknown>({ path }));
        if (mounted.current) setDetails(answer);
        return answer;
    }, [path]);
    useEffect(() => {
        mounted.current = true;
        void ask(read);
        return () => {
            mounted.current = false;
        };
    }, [ask, read]);

    const valueOf = (field: string) =>
        shown(field, details?.fields.find((detail) => detail.field === field)?.value ?? '');
    const compare = (isbn: string, provider: string) =>
        ask(
            async () => {
                const answer = readFound(
                    await apiFetch<unknown>({
                        path: `${path}/lookup`,
                        method: 'POST',
                        data: { isbn, provider },
                    }),
                );
                if (!mounted.current || !details) return;
                setBook(answer);
                // What is empty is filled; what would be replaced is for the person to say.
                setChosen(
                    new Set(
                        answer.found
                            .filter(({ field, same }) =>
                                same
                                    ? false
                                    : field === 'cover'
                                      ? !details.cover.url
                                      : !valueOf(field),
                            )
                            .map(({ field }) => field),
                    ),
                );
            },
            () => setSearching(true),
        );
    const lookUp = () => {
        const isbn = valueOf('isbn').replace(/[\s-]/g, '');
        if (/^(?:\d{13}|\d{9}[\dXx])$/.test(isbn)) void compare(isbn, 'google');
        else setSearching(true);
    };
    const take = () =>
        ask(async () => {
            if (!details || !book) return;
            const marks = new Map(details.fields.map(({ field, mark }) => [field, mark]));
            marks.set('cover', details.cover.mark);
            try {
                const answer = readDetails(
                    await apiFetch<unknown>({
                        path,
                        method: 'POST',
                        data: {
                            token: book.token,
                            take: Object.fromEntries(
                                [...chosen].map((field) => [field, marks.get(field) ?? '']),
                            ),
                        },
                    }),
                );
                changed.current = true;
                // Closed meanwhile: the page has to hear of it all the same.
                if (!mounted.current) return onClose(true);
                setDetails(answer);
                setBook(null);
                setSearching(false);
                setSaid(
                    sprintf(
                        /* translators: %s: names of details, such as "Publisher, Cover". */
                        __('Taken over: %s', 'free-library'),
                        [...chosen].map((field) => detailLabel(field, answer.labels)).join(', '),
                    ),
                );
            } catch (reason) {
                // Whoever was faster is shown before anything is chosen again.
                if (isRecord(reason) && reason.code === 'details_changed') {
                    const latest = await read();
                    const same = new Map(
                        latest.fields.map(({ field, value, mark }) => [
                            field,
                            mark === marks.get(field) ? null : shown(field, value),
                        ]),
                    );
                    if (mounted.current)
                        setBook({
                            ...book,
                            found: book.found.map((detail) => {
                                const now = same.get(detail.field) ?? null;
                                return now === null
                                    ? detail
                                    : {
                                          ...detail,
                                          same: shown(detail.field, detail.value) === now,
                                      };
                            }),
                        });
                }
                throw reason;
            }
        });
    const toggle = (field: string) =>
        setChosen((before) => {
            const next = new Set(before);
            if (!next.delete(field)) next.add(field);
            return next;
        });
    const back = () => {
        setError('');
        if (book) setBook(null);
        else setSearching(false);
    };

    return (
        <Modal
            title={__('Details and cover', 'free-library')}
            isOpen
            onClose={() => onClose(changed.current)}
            className="free-library-modal-large"
        >
            <p role="status" className={said || (busy && !searching) ? 'mb-3 text-sm' : 'sr-only'}>
                {said || (busy ? __('One moment…', 'free-library') : '')}
            </p>
            {error && (
                <p
                    role="alert"
                    className="mb-4 rounded-md border p-3 text-sm fl-border-control-border fl-bg-warning-surface fl-text-warning"
                >
                    {error}
                </p>
            )}
            {details && !book && !searching && <Overview details={details} />}
            {details && !book && searching && (
                <Results
                    itemId={itemId}
                    first={valueOf('title').slice(0, 200)}
                    onChoose={(isbn, provider) => void compare(isbn, provider)}
                    busy={busy}
                />
            )}
            {details && book && (
                <Comparison details={details} book={book} chosen={chosen} onToggle={toggle} />
            )}
            {details?.added && !book && !searching && (
                <p className="mb-0 mt-4 text-sm fl-text-muted">{arrival(details.added)}</p>
            )}
            <div className="mt-6 flex flex-wrap items-center gap-2 border-t pt-4 fl-border-border">
                {book ? (
                    <>
                        <button
                            type="button"
                            className={primaryButtonClass}
                            disabled={busy || chosen.size === 0}
                            onClick={() => void take()}
                        >
                            {__('Take over what is ticked', 'free-library')}
                        </button>
                        <button
                            type="button"
                            className={quietButtonClass}
                            disabled={busy}
                            onClick={() => {
                                setBook(null);
                                setSearching(true);
                            }}
                        >
                            {__('Another book', 'free-library')}
                        </button>
                    </>
                ) : (
                    !searching &&
                    details && (
                        <>
                            {details.books && (
                                <button
                                    type="button"
                                    className={primaryButtonClass}
                                    disabled={busy}
                                    onClick={lookUp}
                                >
                                    <Icon name="search" />
                                    {__('Look it up', 'free-library')}
                                </button>
                            )}
                            <Link to={`/edit-item/${itemId}`} className={secondaryButtonClass}>
                                {__('Edit Item', 'free-library')}
                            </Link>
                        </>
                    )
                )}
                {(book || searching) && (
                    <button
                        type="button"
                        className={quietButtonClass}
                        disabled={busy}
                        onClick={back}
                    >
                        {__('Back', 'free-library')}
                    </button>
                )}
            </div>
        </Modal>
    );
}
