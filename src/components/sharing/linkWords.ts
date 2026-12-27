/** What the screens say about a link. */
import { __, sprintf } from '@wordpress/i18n';
import { formatDate } from '../../utils/date';
import type { ShareLink } from './shareLinksClient';

export const linkName = ({ name }: ShareLink): string =>
    name || __('Without a name', 'free-library');

/** Until when it opens, or why it does not. */
export function endSentence({ state, last_day: lastDay, ended_at: endedAt }: ShareLink): string {
    if (state === 'ended')
        /* translators: %s: date. */
        return sprintf(__('ended on %s', 'free-library'), formatDate(endedAt));
    if (state === 'over')
        /* translators: %s: date. */
        return sprintf(__('ran out on %s', 'free-library'), formatDate(lastDay));
    if (state === 'resting')
        return __(
            'rests: this is not published, or whoever made the link may not share it any more',
            'free-library',
        );
    return lastDay
        ? /* translators: %s: date. */
          sprintf(__('until %s', 'free-library'), formatDate(lastDay))
        : __('without an end', 'free-library');
}

export const usedSentence = ({ last_used_at: lastUsedAt }: ShareLink): string =>
    lastUsedAt
        ? /* translators: %s: date. */
          sprintf(__('last opened on %s', 'free-library'), formatDate(lastUsedAt))
        : __('not opened yet', 'free-library');

/** A day as a date field takes it, some months from now, on the same day of the month where there is one. */
export function dayAfterMonths(months: number, from: Date = new Date()): string {
    const day = new Date(from.getFullYear(), from.getMonth() + months, 1);
    const last = new Date(day.getFullYear(), day.getMonth() + 1, 0).getDate();
    day.setDate(Math.min(from.getDate(), last));
    const two = (value: number) => String(value).padStart(2, '0');
    return `${day.getFullYear()}-${two(day.getMonth() + 1)}-${two(day.getDate())}`;
}
