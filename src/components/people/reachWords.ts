/** What the screens say about what somebody sees. */
import { __, _n, sprintf } from '@wordpress/i18n';
import type { Reach, ReachNumbers } from './peopleClient';

const NAMED = 3;

export function reachSentence(reach: Reach | null): string {
    if (!reach) return __('sees everything', 'free-library');
    const names = [...reach.collections, ...reach.categories].map(({ name }) => name);
    if (!names.length) return __('sees only what is shared with them', 'free-library');
    const shown = names.slice(0, NAMED).join(', ');
    const more = names.length - NAMED;
    return more > 0
        ? sprintf(
              /* translators: 1: names of collections and categories, 2: number of further ones. */
              _n(
                  'sees only %1$s and %2$d more',
                  'sees only %1$s and %2$d more',
                  more,
                  'free-library',
              ),
              shown,
              more,
          )
        : /* translators: %s: names of collections and categories. */
          sprintf(__('sees only %s', 'free-library'), shown);
}

export const reachNumbers = (reach: Reach | null): ReachNumbers | null =>
    reach && {
        collections: reach.collections.map(({ id }) => id),
        categories: reach.categories.map(({ id }) => id),
    };

/** What the server says about a refusal, or that it did not work. */
export const failure = (reason: unknown): string => {
    const message = (reason as { message?: unknown } | null)?.message;
    return typeof message === 'string' && message !== 'Unexpected answer'
        ? message
        : __('That did not work. Try again in a moment.', 'free-library');
};

/** What is wrong with single fields, by their names. */
export const fieldRefusals = (reason: unknown): Record<string, string> => {
    const fields = (reason as { data?: { fields?: unknown } } | null)?.data?.fields;
    return typeof fields === 'object' && fields !== null
        ? Object.fromEntries(
              Object.entries(fields).filter(
                  (each): each is [string, string] => typeof each[1] === 'string',
              ),
          )
        : {};
};
