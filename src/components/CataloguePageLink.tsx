import type { AnchorHTMLAttributes } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { prefixedListingHref } from '../utils/prefixedRoute';

type CataloguePageLinkProps = Omit<AnchorHTMLAttributes<HTMLAnchorElement>, 'href'> & {
    /** Catalogue query, starting with `?`. */
    search: string;
    /** Prefix language of a prefixed listing, or '' on a bare one. */
    prefix: string;
};

/**
 * A link to another page of the same catalogue listing.
 *
 * On a bare listing it is a router link, as before. On a prefixed listing
 * the href keeps the prefix, so a copied or new-tab link opens the same
 * language, while a plain click still moves the in-memory router.
 */
const CataloguePageLink = ({
    search,
    prefix,
    onClick,
    children,
    ...props
}: CataloguePageLinkProps) => {
    const navigate = useNavigate();
    if (!prefix)
        return (
            <Link to={search} onClick={onClick} {...props}>
                {children}
            </Link>
        );
    return (
        <a
            {...props}
            href={prefixedListingHref(prefix, search)}
            onClick={(event) => {
                onClick?.(event);
                if (
                    event.defaultPrevented ||
                    event.button !== 0 ||
                    event.metaKey ||
                    event.altKey ||
                    event.ctrlKey ||
                    event.shiftKey
                )
                    return;
                event.preventDefault();
                navigate(search);
            }}
        >
            {children}
        </a>
    );
};

export default CataloguePageLink;
