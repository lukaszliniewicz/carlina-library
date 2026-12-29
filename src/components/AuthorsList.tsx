import { useInitialViewReady } from '../hooks/useInitialViewReady';
import { useState, useMemo } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { useDebounce } from '../hooks/useDebounce';
import Icon from './Icon';
import SearchField from './ui/SearchField';
import SelectField from './ui/SelectField';
import { CardGridSkeleton } from './ui/Skeleton';
import { AUTHOR_DIRECTORY_PAGE_SIZE as PAGE_SIZE } from './authors-list/records';
import { useAuthorDirectoryRead } from './authors-list/useAuthorDirectoryRead';
import { useSettings } from '../contexts/SettingsContext';
import { readEditorSession } from '../utils/editorSession';

const biographyExcerpt = (html: string) => {
    const plain = String(html || '')
        .replace(/<[^>]*>/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
    const decoder = document.createElement('textarea');
    decoder.innerHTML = plain;
    return decoder.value;
};

const AuthorsList = () => {
    const settings = useSettings();
    const [searchQuery, setSearchQuery] = useState('');
    const [order, setOrder] = useState<'name' | 'works'>('name');
    const search = useDebounce(searchQuery.trim(), 350);
    const query = searchQuery.trim();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings.rest_url;
    const scope = useMemo(
        () => ({ query, order, restUrl, session: { isLoggedIn, userId, nonce } }),
        [query, order, restUrl, isLoggedIn, userId, nonce],
    );
    const { authors, total, page, status, retire, retry, previous, next } = useAuthorDirectoryRead(
        scope,
        search,
    );
    useInitialViewReady(status !== 'loading');
    const pending = status === 'loading';
    const error =
        status === 'session'
            ? __(
                  'Your session could not be verified. Reload the library to continue.',
                  'free-library',
              )
            : status === 'error'
              ? __('Could not load authors. Please try again.', 'free-library')
              : '';
    const pageCount = Math.max(1, Math.ceil((total || 0) / PAGE_SIZE));

    return (
        <div className="@container max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 font-sans">
            <div className="flex flex-col @xl:flex-row justify-between items-start mb-8 gap-4 border-b fl-border-border pb-6">
                <div>
                    <h1 className="text-3xl font-bold fl-text-text">
                        {__('Authors', 'free-library')}
                    </h1>
                    <p className="fl-text-muted mt-2">
                        {__('The people whose work is in the library.', 'free-library')}
                    </p>
                    {total !== null && (
                        <p className="text-sm fl-text-muted mt-2" role="status">
                            {sprintf(
                                /* translators: %d: total number of matching contributors. */
                                _n('%d contributor', '%d contributors', total, 'free-library'),
                                total,
                            )}
                        </p>
                    )}
                </div>
                <div className="flex w-full flex-col gap-3 @md:flex-row @xl:mt-1 @xl:w-auto">
                    <SelectField
                        shellClassName="@md:w-44"
                        className="w-full rounded-lg border py-2 fl-border-control-border fl-bg-surface"
                        aria-label={__('Sort', 'free-library')}
                        value={order}
                        disabled={status === 'session'}
                        onChange={(event) => {
                            retire();
                            setOrder(event.target.value === 'works' ? 'works' : 'name');
                        }}
                    >
                        <option value="name">{__('By name', 'free-library')}</option>
                        <option value="works">{__('Most works first', 'free-library')}</option>
                    </SelectField>
                    <SearchField
                        type="search"
                        aria-label={__('Find an author', 'free-library')}
                        placeholder={__('Find an author…', 'free-library')}
                        value={searchQuery}
                        disabled={status === 'session'}
                        onChange={(event) => {
                            if (event.target.value.trim() !== query) retire();
                            setSearchQuery(event.target.value);
                        }}
                        shellClassName="w-full @xl:w-72"
                        inputClassName="pr-4 py-2 border fl-border-control-border fl-bg-surface rounded-lg"
                    />
                </div>
            </div>
            {error && (
                <div
                    role="alert"
                    className="mb-6 rounded-lg border fl-border-border fl-bg-danger-surface p-4 fl-text-danger"
                >
                    <p>{error}</p>
                    <button
                        type="button"
                        className="mt-2 font-semibold underline"
                        onClick={status === 'session' ? () => window.location.reload() : retry}
                    >
                        {status === 'session'
                            ? __('Reload library', 'free-library')
                            : __('Try again', 'free-library')}
                    </button>
                </div>
            )}
            <div aria-busy={pending}>
                {pending && !authors.length ? (
                    <CardGridSkeleton
                        label={__('Loading authors…', 'free-library')}
                        className="grid grid-cols-1 gap-4 @3xl:grid-cols-2 @6xl:grid-cols-3"
                        avatar
                    />
                ) : authors.length ? (
                    <div
                        className={`grid grid-cols-1 @3xl:grid-cols-2 @6xl:grid-cols-3 gap-4 ${pending ? 'opacity-60' : ''}`}
                    >
                        {authors.map((author) => {
                            const bio = biographyExcerpt(author.bio);
                            const photo = author.photo_url || author.network_user_avatar;
                            return (
                                <Link
                                    key={author.id}
                                    to={`/author/${author.slug}`}
                                    className="group flex items-start gap-4 p-5 fl-bg-surface border fl-border-border rounded-xl hover:fl-border-control-border hover:shadow-sm transition-all"
                                >
                                    <div className="flex-shrink-0">
                                        {photo ? (
                                            <img
                                                src={photo.replace(/sz=w\d+/, 'sz=w160')}
                                                alt=""
                                                loading="lazy"
                                                decoding="async"
                                                className="w-16 !h-16 rounded-full object-cover fl-avatar"
                                            />
                                        ) : (
                                            <div className="w-16 h-16 rounded-full fl-bg-sunken flex items-center justify-center fl-text-muted">
                                                <Icon
                                                    name={
                                                        author.entity_type === 'organization'
                                                            ? 'groups'
                                                            : 'businessman'
                                                    }
                                                    className="text-2xl"
                                                />
                                            </div>
                                        )}
                                    </div>
                                    <div className="min-w-0 flex-1">
                                        <h2 className="text-base font-bold fl-text-text break-words group-hover:fl-text-link">
                                            {author.name}
                                        </h2>
                                        {author.works !== null && (
                                            <p className="mt-1 text-sm fl-text-muted">
                                                {author.works
                                                    ? sprintf(
                                                          /* translators: %d: number of works. */
                                                          _n(
                                                              '%d work',
                                                              '%d works',
                                                              author.works,
                                                              'free-library',
                                                          ),
                                                          author.works,
                                                      )
                                                    : __('No works', 'free-library')}
                                            </p>
                                        )}
                                        {bio && (
                                            <p className="mt-2 text-sm leading-relaxed line-clamp-2 fl-text-muted">
                                                {bio}
                                            </p>
                                        )}
                                        <p className="mt-3 text-xs font-semibold fl-text-link">
                                            {__('View profile', 'free-library')}{' '}
                                            <span aria-hidden="true">→</span>
                                        </p>
                                    </div>
                                </Link>
                            );
                        })}
                    </div>
                ) : (
                    !error && (
                        <p className="py-12 text-center fl-text-muted">
                            {__('No authors found matching your search.', 'free-library')}
                        </p>
                    )
                )}
            </div>
            {total !== null && total > PAGE_SIZE && (
                <nav
                    aria-label={__('Author pages', 'free-library')}
                    className="mt-8 flex flex-wrap items-center justify-between gap-3 border-t fl-border-border pt-5"
                >
                    <p className="text-sm fl-text-muted">
                        {sprintf(
                            /* translators: 1: current page, 2: total pages. */
                            __('Page %1$d of %2$d', 'free-library'),
                            page,
                            pageCount,
                        )}
                    </p>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            className="button fl-secondary-control"
                            disabled={pending || page <= 1}
                            onClick={previous}
                        >
                            {__('Previous', 'free-library')}
                        </button>
                        <button
                            type="button"
                            className="button fl-secondary-control"
                            disabled={pending || page >= pageCount}
                            onClick={next}
                        >
                            {__('Next', 'free-library')}
                        </button>
                    </div>
                </nav>
            )}
        </div>
    );
};

export default AuthorsList;
