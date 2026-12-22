/** The way through a long list, as links to its other pages. */
import { Link } from 'react-router-dom';
import { __, sprintf } from '@wordpress/i18n';
import { count } from './sourceWords';

export function Pages({
    page,
    pages,
    addressOf,
}: {
    page: number;
    pages: number;
    addressOf: (page: number) => string;
}) {
    if (pages < 2) return null;
    return (
        <nav
            aria-label={__('Pages', 'free-library')}
            className="mt-5 flex items-center gap-5 text-sm"
        >
            {page > 1 && (
                <Link to={addressOf(page - 1)} className="font-bold fl-text-link">
                    {__('Previous', 'free-library')}
                </Link>
            )}
            <span className="fl-text-muted">
                {sprintf(
                    /* translators: 1: page number, 2: number of pages. */
                    __('Page %1$s of %2$s', 'free-library'),
                    count(page),
                    count(pages),
                )}
            </span>
            {page < pages && (
                <Link to={addressOf(page + 1)} className="font-bold fl-text-link">
                    {__('Next', 'free-library')}
                </Link>
            )}
        </nav>
    );
}
