import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useSyncExternalStore } from '@wordpress/element';
import StarRating from './comments/StarRating';
import { useNotifications } from '../contexts/NotificationsContext';
import { useSettings } from '../contexts/SettingsContext';
import { loadRatings, ratingsNow, saveRating, subscribeToRatings } from '../services/ratings';

/** One's own stars for an item: null where nobody rates, or until they are known. */
const useMyStars = (itemId: number): number | null => {
    const settings = useSettings();
    const used = settings.personal_ratings === true && Boolean(settings.is_logged_in);
    const ratings = useSyncExternalStore(subscribeToRatings, ratingsNow, ratingsNow);
    useEffect(() => {
        if (used) loadRatings();
    }, [used]);
    return used && ratings ? (ratings[itemId] ?? 0) : null;
};

/** The stars somebody gave, on a card; nothing where there are none. */
export const MyStars = ({ itemId }: { itemId: number }) => {
    const stars = useMyStars(itemId);
    if (!stars) return null;
    return (
        <span className="fl-metadata-item">
            <StarRating
                rating={stars}
                readOnly
                small
                label={sprintf(
                    /* translators: %d: stars that the reader gave this item, 1 to 5. */
                    __('My rating: %d of 5', 'free-library'),
                    stars,
                )}
            />
        </span>
    );
};

/** Rate an item for oneself. Nobody else sees it, and no review is asked for. */
const MyRating = ({ itemId, className = '' }: { itemId: number; className?: string }) => {
    const stars = useMyStars(itemId);
    const { notify } = useNotifications();
    if (stars === null) return null;

    const rate = async (next: number) => {
        if (next === stars) return;
        if (!(await saveRating(itemId, next)))
            notify(__('The rating could not be saved. Please try again.', 'free-library'), 'error');
    };

    return (
        <div className={`flex flex-wrap items-center gap-x-3 gap-y-1 text-sm ${className}`}>
            <span aria-hidden="true" className="fl-text-muted">
                {__('My rating', 'free-library')}
            </span>
            <StarRating
                rating={stars}
                label={__('My rating', 'free-library')}
                onChange={(next) => void rate(next)}
            />
            {stars > 0 && (
                <button
                    type="button"
                    className="fl-text-link hover:underline"
                    onClick={() => void rate(0)}
                >
                    {__('Clear', 'free-library')}
                </button>
            )}
        </div>
    );
};

export default MyRating;
