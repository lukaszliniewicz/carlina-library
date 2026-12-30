/** Who sees a private work (ADR-0226), in a word on its card. */
import { __, _n, sprintf } from '@wordpress/i18n';
import Icon from './Icon';
import type { KeptWork } from '../utils/keptWork';

function words({ mine, people, link, from }: KeptWork): string {
    if (!mine)
        return from
            ? /* translators: %s: name of the person who shares the work. */
              sprintf(__('From %s', 'free-library'), from)
            : __('Shared with you', 'free-library');
    const who =
        people > 0
            ? sprintf(
                  /* translators: %d: with how many other people a work is shared. */
                  _n('You and %d person', 'You and %d people', people, 'free-library'),
                  people,
              )
            : __('Only you', 'free-library');
    return link
        ? /* translators: %s: who sees the work, such as "Only you" or "You and 2 people". */
          sprintf(__('%s, and whoever has the link', 'free-library'), who)
        : who;
}

export default function KeptBadge({ kept }: { kept: KeptWork }) {
    return (
        <span className="inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-xs font-medium fl-border-border fl-bg-sunken fl-text-text">
            <Icon name={kept.mine && kept.people === 0 && !kept.link ? 'lock' : 'groups'} />
            {words(kept)}
        </span>
    );
}
