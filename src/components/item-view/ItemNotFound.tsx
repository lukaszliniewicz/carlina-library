import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, useNavigate } from 'react-router-dom';
import Icon from '../Icon';
import SearchField from '../ui/SearchField';

/** Words of a stale or mistyped item address, offered as a first search. */
export const slugSearchTerms = (slug: string | undefined) => {
    let decoded = slug ?? '';
    try {
        decoded = decodeURIComponent(decoded);
    } catch {
        // A malformed escape keeps the raw address.
    }
    return decoded.replace(/[-_]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200);
};

/** An unknown item address: say so, and let the reader search the catalogue from here. */
const ItemNotFound = ({ slug }: { slug: string | undefined }) => {
    const navigate = useNavigate();
    const [query, setQuery] = useState(() => slugSearchTerms(slug));
    return (
        <section className="mx-auto max-w-2xl px-4 py-12 text-center sm:py-20">
            <Icon name="search" className="text-4xl fl-text-muted" />
            <h1 className="mt-4 text-2xl font-bold fl-text-text sm:text-3xl">
                {__('Item not found', 'free-library')}
            </h1>
            <p className="mx-auto mt-3 max-w-xl fl-text-muted">
                {__(
                    'The link may be mistyped, or the item may have moved or been removed. Try searching the catalogue.',
                    'free-library',
                )}
            </p>
            <form
                role="search"
                className="mt-8 flex flex-col gap-2 rounded-lg border fl-border-border fl-bg-surface p-2 text-start shadow-sm sm:flex-row"
                onSubmit={(event) => {
                    event.preventDefault();
                    const terms = query.trim();
                    navigate(terms ? `/?q=${encodeURIComponent(terms)}` : '/');
                }}
            >
                <SearchField
                    shellClassName="flex-grow"
                    inputClassName="border-none py-2.5 fl-text-text focus:ring-0 sm:text-sm"
                    type="search"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    aria-label={__('Search library', 'free-library')}
                    placeholder={__('Search library…', 'free-library')}
                    maxLength={200}
                />
                <button
                    type="submit"
                    className="rounded-md px-6 py-2 text-sm font-medium shadow-sm transition-colors fl-bg-action fl-text-on-action hover:fl-bg-action-hover"
                >
                    {__('Search', 'free-library')}
                </button>
            </form>
            <Link
                to="/"
                className="mt-6 inline-flex items-center gap-1 font-medium fl-text-link hover:underline"
            >
                <Icon name="arrow-left-alt2" />
                {__('Return to Catalogue', 'free-library')}
            </Link>
        </section>
    );
};

export default ItemNotFound;
