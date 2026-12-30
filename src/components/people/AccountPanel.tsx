/** The open row of one account that is looked after here. */
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { CloseAccount, Part, PasswordChange, RoleChange } from './AccountChange';
import type { Account, Handed, PeopleClient } from './peopleClient';

export default function AccountPanel({
    account,
    client,
    reach,
    onRole,
    onPassword,
    onClosed,
    onBack,
}: {
    account: Account;
    client: PeopleClient;
    /** The form for what they see, unless their role sees everything. */
    reach: ReactNode;
    onRole: (account: Account) => void;
    onPassword: (account: Account, password: string) => void;
    onClosed: (handed: Handed) => void;
    onBack: () => void;
}) {
    return (
        <div className="mb-2 mt-2">
            {reach && (
                <Part title={__('What they see', 'free-library')} open>
                    {reach}
                </Part>
            )}
            <Part title={__('Role', 'free-library')} open={!reach}>
                <RoleChange account={account} client={client} onSaved={onRole} />
            </Part>
            <Part title={__('New password', 'free-library')}>
                <PasswordChange account={account} client={client} onSaved={onPassword} />
            </Part>
            <Part title={__('Close the account', 'free-library')}>
                <CloseAccount account={account} client={client} onClosed={onClosed} />
            </Part>
            <button type="button" className={secondaryButtonClass} onClick={onBack}>
                {__('Back to the list', 'free-library')}
            </button>
        </div>
    );
}
