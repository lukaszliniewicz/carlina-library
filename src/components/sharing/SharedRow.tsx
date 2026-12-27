/** One work in what a link opens. */
import { useMemo, useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import CoverImage from '../cover/CoverImage';
import FauxCover from '../FauxCover';
import { withShareTokenFragment } from '../../hooks/useShareToken';
import { readItemCardPresentation } from '../../utils/itemCardPresentation';
import { itemPath } from '../../utils/itemPath';

export function SharedRow({ item, token }: { item: unknown; token: string }) {
    const [broken, setBroken] = useState(false);
    const card = useMemo(() => {
        try {
            return readItemCardPresentation(item, false);
        } catch {
            return null;
        }
    }, [item]);
    if (!card?.slug) return null;
    const { thumbnailImage: image, thumbnailUrl, title, author, date } = card;
    return (
        <li>
            <Link
                to={withShareTokenFragment(itemPath(card.slug), token)}
                className="flex items-center gap-4 border-b fl-border-border py-3 fl-text-text no-underline hover:fl-bg-sunken"
            >
                <span className="fl-cover-frame block w-14 flex-shrink-0 rounded shadow-sm">
                    {thumbnailUrl && !broken ? (
                        <CoverImage
                            src={thumbnailUrl}
                            srcSet={image?.srcset}
                            sizes="56px"
                            width={image?.width}
                            height={image?.height}
                            alt=""
                            onError={() => setBroken(true)}
                        />
                    ) : (
                        <FauxCover
                            item={{
                                id: card.id,
                                title,
                                item_author: author,
                                authors_full: card.credits,
                                date_display: date,
                            }}
                            compact
                        />
                    )}
                </span>
                <span className="min-w-0">
                    <span className="block break-words font-semibold leading-snug">{title}</span>
                    <span className="mt-1 block break-words text-sm fl-text-muted">
                        {[author, date].filter(Boolean).join(', ')}
                    </span>
                </span>
            </Link>
        </li>
    );
}
