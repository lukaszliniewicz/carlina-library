import { __, _n, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import Icon from '../Icon';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useBookSearch } from './useBookSearch';
import type { BookMetadata, BookPrefill } from './bookSearchResults';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

interface BookSearchModalProps {
    isOpen: boolean;
    editorScope: string;
    onClose: () => void;
    onSelect: (prefill: BookPrefill) => void;
}

const BookSearchModal = ({ isOpen, editorScope, onClose, onSelect }: BookSearchModalProps) => {
    const { notify } = useNotifications();
    const lookup = useBookSearch(isOpen, editorScope);
    const { query, searchBy, api, exact, isLoading, isBusy, selecting, hasError, isEmpty } = lookup;
    const results = lookup.result?.books ?? [];
    const page = lookup.result?.pagination.current_page ?? 1;
    const totalPages = lookup.result?.pagination.total_pages ?? 0;
    const handleClose = () => {
        lookup.dismiss();
        onClose();
    };
    const handleSelect = (book: BookMetadata) => {
        void lookup.select(book, (prefill) => {
            onSelect(prefill);
            if (prefill.detailsUnavailable) {
                notify(
                    __(
                        'Could not fetch additional book details. The search result has been kept.',
                        'free-library',
                    ),
                    'info',
                );
            }
            handleClose();
        });
    };
    return (
        <Modal
            title={__('Identify Book', 'free-library')}
            isOpen={isOpen}
            onClose={handleClose}
            className="free-library-modal-large"
            trapFocus
        >
            <form
                className="fl-bg-sunken p-4 rounded-lg border fl-border-border mb-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    event.stopPropagation();
                    void lookup.search();
                }}
            >
                <div className="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <div className="md:col-span-2">
                        <label
                            htmlFor="book-search-term"
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('Search Term', 'free-library')}
                        </label>
                        <input
                            id="book-search-term"
                            type="text"
                            disabled={isBusy}
                            value={query}
                            onChange={(e) => lookup.setQuery(e.target.value)}
                            placeholder={__('Enter Title, Author, or ISBN...', 'free-library')}
                            className="w-full p-2 border fl-border-control-border rounded"
                        />
                    </div>
                    <div>
                        <label
                            htmlFor="book-search-by"
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('Search By', 'free-library')}
                        </label>
                        <select
                            id="book-search-by"
                            disabled={isBusy}
                            value={searchBy}
                            onChange={(e) => {
                                const value = e.target.value;
                                if (
                                    value === 'all' ||
                                    value === 'title' ||
                                    value === 'author' ||
                                    value === 'isbn'
                                )
                                    lookup.setSearchBy(value);
                            }}
                            className="w-full p-2 border fl-border-control-border rounded"
                        >
                            <option value="all">
                                {__('Title, author or ISBN', 'free-library')}
                            </option>
                            <option value="title">{__('Title', 'free-library')}</option>
                            <option value="author">{__('Author', 'free-library')}</option>
                            <option value="isbn">{__('ISBN', 'free-library')}</option>
                        </select>
                    </div>
                    <div>
                        <label
                            htmlFor="book-search-source"
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('Source', 'free-library')}
                        </label>
                        <select
                            id="book-search-source"
                            disabled={isBusy}
                            value={api}
                            onChange={(e) => {
                                const value = e.target.value;
                                if (
                                    value === 'auto' ||
                                    value === 'google' ||
                                    value === 'openlibrary'
                                )
                                    lookup.setApi(value);
                            }}
                            className="w-full p-2 border fl-border-control-border rounded"
                        >
                            <option value="auto">{__('Automatic', 'free-library')}</option>
                            <option value="google">{__('Google Books', 'free-library')}</option>
                            <option value="openlibrary">
                                {__('Open Library', 'free-library')}
                            </option>
                        </select>
                    </div>
                </div>

                <div className="flex justify-between items-center mt-3">
                    <label
                        htmlFor="book-exact-match"
                        className="flex items-center text-sm fl-text-muted"
                    >
                        <input
                            id="book-exact-match"
                            disabled={isBusy}
                            type="checkbox"
                            checked={exact}
                            onChange={(e) => lookup.setExact(e.target.checked)}
                            className="mr-2 rounded fl-text-link"
                        />
                        {__('Exact Phrase Match', 'free-library')}
                    </label>

                    <button
                        className={`${primaryButtonClass} px-6`}
                        type="submit"
                        disabled={isBusy || !query.trim()}
                    >
                        {isLoading ? (
                            <>
                                <Icon name="update" className="animate-spin" />
                                <span className="sr-only">{__('Searching…', 'free-library')}</span>
                            </>
                        ) : (
                            __('Search', 'free-library')
                        )}
                    </button>
                </div>
            </form>

            {hasError && (
                <div
                    role="alert"
                    className="mb-4 rounded-lg border fl-border-control-border fl-bg-warning-surface p-3 text-sm fl-text-warning"
                >
                    <p>
                        {lookup.failedSelection
                            ? __(
                                  "The book's contributors could not be matched safely. Retry, or add the book manually.",
                                  'free-library',
                              )
                            : __(
                                  'Book search is temporarily unavailable. Please try again.',
                                  'free-library',
                              )}
                    </p>
                    <button
                        type="button"
                        className="mt-2 font-semibold underline"
                        disabled={isBusy}
                        onClick={() =>
                            lookup.failedSelection
                                ? handleSelect(lookup.failedSelection)
                                : void lookup.retry()
                        }
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </div>
            )}
            <div className="space-y-4 max-h-[50vh] overflow-y-auto pr-2" aria-busy={isBusy}>
                <p role="status" className="sr-only">
                    {isLoading
                        ? __('Searching…', 'free-library')
                        : results.length > 0
                          ? sprintf(
                                /* translators: %d: number of books found. */
                                _n(
                                    '%d book found.',
                                    '%d books found.',
                                    results.length,
                                    'free-library',
                                ),
                                results.length,
                            )
                          : isEmpty
                            ? __('No books found.', 'free-library')
                            : ''}
                </p>
                {results.map((book, index) => (
                    <div
                        key={`${book.provider}:${book.isbn}:${index}`}
                        aria-busy={selecting === book}
                        className="grid grid-cols-[auto_minmax(0,1fr)] gap-3 p-3 sm:flex sm:gap-4 sm:p-4 border fl-border-border rounded-lg hover:fl-border-control-border hover:shadow-sm transition-all fl-bg-surface"
                    >
                        {/* Thumbnail */}
                        <div className="flex-shrink-0 w-12 h-16 sm:w-16 sm:h-24 fl-bg-sunken rounded overflow-hidden border fl-border-border">
                            {book.thumbnail_url ? (
                                <img
                                    src={book.thumbnail_url}
                                    alt=""
                                    loading="lazy"
                                    decoding="async"
                                    className="w-full h-full object-cover"
                                />
                            ) : (
                                <div className="w-full h-full flex items-center justify-center fl-text-muted">
                                    <Icon name="book" className="text-2xl" />
                                </div>
                            )}
                        </div>

                        {/* Info */}
                        <div className="flex-grow min-w-0">
                            <h4 className="font-bold fl-text-text text-base sm:text-lg leading-tight mb-1">
                                {book.title}
                            </h4>
                            <p className="text-sm fl-text-muted mb-1">
                                {book.author ? (
                                    <span className="font-medium fl-text-text">{book.author}</span>
                                ) : (
                                    <span className="italic fl-text-muted">
                                        {__('Unknown Author', 'free-library')}
                                    </span>
                                )}
                                {book.year !== '' && <span className="mx-2 fl-text-muted">•</span>}
                                {book.year !== '' && <span>{book.year}</span>}
                            </p>
                            <div className="text-xs fl-text-muted flex flex-wrap gap-2 mt-2">
                                {book.isbn13 && (
                                    <span className="fl-bg-sunken px-2 py-0.5 rounded">
                                        ISBN-13: {book.isbn13}
                                    </span>
                                )}
                                {book.isbn10 && (
                                    <span className="fl-bg-sunken px-2 py-0.5 rounded">
                                        ISBN-10: {book.isbn10}
                                    </span>
                                )}
                                {book.publisher && (
                                    <span className="fl-bg-sunken px-2 py-0.5 rounded">
                                        {book.publisher}
                                    </span>
                                )}
                            </div>
                            {selecting === book && (
                                <div
                                    role="status"
                                    className="mt-3 flex items-center gap-2 text-sm font-semibold fl-text-link"
                                >
                                    <Icon
                                        name="update"
                                        className="flex-shrink-0 animate-spin motion-reduce:animate-none"
                                    />
                                    <span>{__('Fetching book details…', 'free-library')}</span>
                                </div>
                            )}
                        </div>

                        {/* Action */}
                        <div className="col-span-2 flex justify-end sm:block flex-shrink-0 self-center">
                            <button
                                className={secondaryButtonClass}
                                type="button"
                                disabled={isBusy}
                                onClick={() => handleSelect(book)}
                            >
                                {__('Select', 'free-library')}
                            </button>
                        </div>
                    </div>
                ))}

                {isEmpty && (
                    <div className="text-center py-10 fl-text-muted">
                        {__(
                            'No books found. Try a different title, author or ISBN.',
                            'free-library',
                        )}
                    </div>
                )}
            </div>

            {totalPages > 1 && (
                <div className="flex justify-center items-center gap-4 mt-6 pt-4 border-t fl-border-border">
                    <button
                        className={secondaryButtonClass}
                        type="button"
                        disabled={isBusy || page === 1}
                        onClick={() => void lookup.page(page - 1)}
                    >
                        &laquo; {__('Prev', 'free-library')}
                    </button>
                    <span className="text-sm fl-text-muted">
                        {sprintf(
                            /* translators: 1: current page number, 2: total number of pages. */
                            __('Page %1$d of %2$d', 'free-library'),
                            page,
                            totalPages,
                        )}
                    </span>
                    <button
                        className={secondaryButtonClass}
                        type="button"
                        disabled={isBusy || page >= Math.min(totalPages, 1000)}
                        onClick={() => void lookup.page(page + 1)}
                    >
                        {__('Next', 'free-library')} &raquo;
                    </button>
                </div>
            )}
        </Modal>
    );
};

export default BookSearchModal;
