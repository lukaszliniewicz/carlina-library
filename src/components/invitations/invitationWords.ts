/** What the screens say about an invitation and about who can do what. */
import { __, _x, sprintf } from '@wordpress/i18n';
import { formatDate } from '../../utils/date';
import type { Invitation, Role } from './invitationsClient';

const ownWorks = () => window.freeLibrarySettings?.own_works === true;

export const roles = (): { role: Role; label: string; can: string }[] => [
    {
        role: 'subscriber',
        label: _x('Reader', 'role of an account', 'free-library'),
        can: __('Reads, keeps bookmarks and makes notes.', 'free-library'),
    },
    {
        role: 'contributor',
        label: __('Contributor', 'free-library'),
        can: ownWorks()
            ? __('Also adds books of their own, and chooses who else sees them.', 'free-library')
            : __(
                  'Also suggests works, which a librarian looks at before others see them.',
                  'free-library',
              ),
    },
    {
        role: 'editor',
        label: __('Librarian', 'free-library'),
        can: ownWorks()
            ? __(
                  'Also adds, changes and publishes everything in the library except what others keep to themselves, and everything else that this site publishes.',
                  'free-library',
              )
            : __(
                  'Also adds, changes and publishes everything in the library, and everything else that this site publishes.',
                  'free-library',
              ),
    },
];

export const roleName = (role: Role): string =>
    roles().find((each) => each.role === role)?.label ?? role;

/** What became of it. */
export function stateSentence(invitation: Invitation): string {
    const { state, used_at: usedAt, user_name: userName, ends_at: endsAt } = invitation;
    if (state === 'used')
        return userName
            ? sprintf(
                  /* translators: 1: name of a person, 2: date. */
                  __('used by %1$s on %2$s', 'free-library'),
                  userName,
                  formatDate(usedAt),
              )
            : /* translators: %s: date. */
              sprintf(__('used on %s', 'free-library'), formatDate(usedAt));
    if (state === 'ended') return __('taken back', 'free-library');
    if (state === 'over')
        /* translators: %s: date. */
        return sprintf(__('ran out on %s', 'free-library'), formatDate(endsAt));
    if (state === 'resting')
        return __('rests: whoever made it is no administrator any more', 'free-library');
    /* translators: %s: date. */
    return sprintf(__('open until %s', 'free-library'), formatDate(endsAt));
}

export function mailSentence({ mail, email }: Invitation): string {
    if (mail === 'sent')
        /* translators: %s: mail address. */
        return sprintf(__('sent to %s', 'free-library'), email);
    if (mail === 'failed')
        /* translators: %s: mail address. */
        return sprintf(__('could not be sent to %s', 'free-library'), email);
    return '';
}
