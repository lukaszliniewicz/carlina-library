/** Who has an account here, what each one sees, and inviting somebody. */
import { __ } from '@wordpress/i18n';
import InvitationsManager from '../invitations/InvitationsManager';
import AccountsList from './AccountsList';
import PrivateWorks from './PrivateWorks';

export default function PeopleManager({
    invitations,
    accountsHere,
    privateWorks,
    me,
    address,
}: {
    /** Missing where something else takes people in. */
    invitations: boolean | undefined;
    /** Accounts are made and changed here, without WordPress. */
    accountsHere: boolean;
    /** People keep books of their own here, and this person may look at them. */
    privateWorks: boolean;
    /** The account of whoever is looking. */
    me: number;
    /** Where people find the library. */
    address: string;
}) {
    return (
        <div className="space-y-10">
            <div>
                <h2 className="m-0 text-2xl font-bold fl-text-text">
                    {__('People', 'free-library')}
                </h2>
                {invitations !== undefined && (
                    <p className="m-0 mt-2 max-w-2xl text-sm leading-relaxed fl-text-muted">
                        {__(
                            'Everybody with an account sees the whole library, unless you choose collections and categories for them.',
                            'free-library',
                        )}{' '}
                        {privateWorks
                            ? __(
                                  'Librarians and administrators always see everything, except what people keep private.',
                                  'free-library',
                              )
                            : __(
                                  'Librarians and administrators always see everything.',
                                  'free-library',
                              )}
                    </p>
                )}
            </div>
            {invitations !== undefined && <AccountsList adding={accountsHere} address={address} />}
            {privateWorks && <PrivateWorks me={me} />}
            {invitations && <InvitationsManager />}
            {invitations === false && (
                <section>
                    <h3 className="m-0 text-lg font-bold fl-text-text">
                        {__('Invitations', 'free-library')}
                    </h3>
                    <p className="m-0 mt-2 text-sm fl-text-muted">
                        {__(
                            'Invitations are switched off. You can switch them on in the settings of the library.',
                            'free-library',
                        )}
                    </p>
                </section>
            )}
        </div>
    );
}
