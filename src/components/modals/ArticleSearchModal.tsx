import { __, sprintf } from '@wordpress/i18n';
import Modal from '../Modal';
import Icon from '../Icon';
import { useArticleSearch } from './useArticleSearch';
import type { ArticleMetadata } from './articleSearchResults';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';

interface ArticleSearchModalProps {
    isOpen: boolean;
    editorScope: string;
    onClose: () => void;
    onSelect: (articleData: ArticleMetadata) => void;
}

const ArticleSearchModal = ({
    isOpen,
    editorScope,
    onClose,
    onSelect,
}: ArticleSearchModalProps) => {
    const lookup = useArticleSearch(isOpen, editorScope);
    const { query, searchBy, result, isLoading } = lookup;
    const page = result?.pagination.current_page ?? 1;
    const totalPages = result?.pagination.total_pages ?? 0;
    const close = () => {
        lookup.dismiss();
        onClose();
    };

    return (
        <Modal
            title={__('Identify Article (OpenAlex)', 'free-library')}
            isOpen={isOpen}
            onClose={close}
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
                <div className="grid grid-cols-1 md:grid-cols-3 gap-4 items-end">
                    <div className="md:col-span-2">
                        <label
                            htmlFor="article-search-term"
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('Search Term', 'free-library')}
                        </label>
                        <input
                            id="article-search-term"
                            type="text"
                            value={query}
                            onChange={(e) => lookup.setQuery(e.target.value)}
                            placeholder={__('Enter Title or DOI...', 'free-library')}
                            className="w-full p-2 border fl-border-control-border rounded"
                        />
                    </div>
                    <div>
                        <label
                            htmlFor="article-search-by"
                            className="block text-xs font-bold fl-text-muted uppercase mb-1"
                        >
                            {__('Search By', 'free-library')}
                        </label>
                        <select
                            id="article-search-by"
                            value={searchBy}
                            onChange={(e) => {
                                const value = e.target.value;
                                if (value === 'title' || value === 'author' || value === 'doi')
                                    lookup.setSearchBy(value);
                            }}
                            className="w-full p-2 border fl-border-control-border rounded"
                        >
                            <option value="title">{__('Title', 'free-library')}</option>
                            <option value="doi">{__('DOI', 'free-library')}</option>
                            <option value="author">{__('Author', 'free-library')}</option>
                        </select>
                    </div>
                </div>
                <div className="flex justify-end mt-3">
                    <button
                        type="submit"
                        className={`${primaryButtonClass} px-6`}
                        disabled={isLoading || !query.trim()}
                    >
                        {isLoading ? (
                            <>
                                <Icon name="update" className="animate-spin" />
                                {__('Searching…', 'free-library')}
                            </>
                        ) : (
                            __('Search', 'free-library')
                        )}
                    </button>
                </div>
            </form>

            {lookup.hasError && (
                <div role="alert" className="mb-4 fl-text-text">
                    <p>
                        {__(
                            'Article lookup is temporarily unavailable. Please try again.',
                            'free-library',
                        )}
                    </p>
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        onClick={() => void lookup.retry()}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </div>
            )}

            <div aria-busy={isLoading} className="space-y-4 max-h-[50vh] overflow-y-auto pr-2">
                {result?.articles.map((article) => (
                    <div
                        key={article.openalex_id}
                        className="flex gap-4 p-4 border fl-border-border rounded-lg hover:fl-border-control-border hover:shadow-sm transition-all fl-bg-surface"
                    >
                        <div className="flex-grow min-w-0">
                            <h5 className="font-bold fl-text-text text-lg mb-1 leading-tight">
                                {article.title}
                            </h5>
                            <p className="text-sm fl-text-muted mb-2">
                                <span className="font-medium">
                                    {article.author_names.join(', ')}
                                </span>
                                {article.year !== '' && (
                                    <>
                                        <span className="fl-text-muted mx-2">•</span>
                                        <span>{article.year}</span>
                                    </>
                                )}
                            </p>
                            <div className="text-xs fl-text-muted flex flex-wrap gap-2 items-center fl-bg-sunken p-2 rounded border fl-border-border">
                                <Icon name="media-document" className="fl-text-muted" />
                                {article.journal && (
                                    <span className="italic font-medium fl-text-text">
                                        {article.journal}
                                    </span>
                                )}
                                {article.volume && (
                                    <span>
                                        {sprintf(
                                            /* translators: %s: volume number of a journal article. */
                                            __('Vol. %s', 'free-library'),
                                            article.volume,
                                        )}
                                    </span>
                                )}
                                {article.issue && (
                                    <span>
                                        {sprintf(
                                            /* translators: %s: issue number of a journal article. */
                                            __('Issue %s', 'free-library'),
                                            article.issue,
                                        )}
                                    </span>
                                )}
                                {article.pages && (
                                    <span>
                                        {sprintf(
                                            /* translators: %s: page range of a journal article. */
                                            __('pp. %s', 'free-library'),
                                            article.pages,
                                        )}
                                    </span>
                                )}
                                {article.doi && (
                                    <a
                                        href={`https://doi.org/${article.doi}`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="fl-text-link hover:underline ml-auto"
                                    >
                                        DOI: {article.doi}
                                    </a>
                                )}
                            </div>
                        </div>
                        <div className="flex-shrink-0 self-center">
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                disabled={isLoading}
                                onClick={() => {
                                    const selected = lookup.takeArticle(article);
                                    if (!selected) return;
                                    onSelect(selected);
                                    close();
                                }}
                            >
                                {__('Select', 'free-library')}
                            </button>
                        </div>
                    </div>
                ))}
                {lookup.isEmpty && (
                    <div className="text-center py-10 fl-text-muted">
                        {__('No results found.', 'free-library')}
                    </div>
                )}
            </div>

            {totalPages > 1 && (
                <div className="flex justify-center items-center gap-4 mt-6 pt-4 border-t fl-border-border">
                    <button
                        className={secondaryButtonClass}
                        type="button"
                        disabled={isLoading || page === 1}
                        onClick={() => void lookup.search(page - 1)}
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
                        disabled={isLoading || page >= totalPages}
                        onClick={() => void lookup.search(page + 1)}
                    >
                        {__('Next', 'free-library')} &raquo;
                    </button>
                </div>
            )}
        </Modal>
    );
};

export default ArticleSearchModal;
