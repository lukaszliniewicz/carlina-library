/** What an administrator changes in somebody's account: role, password, and closing it. */
import { useId, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { roles } from '../invitations/invitationWords';
import type { Role } from '../invitations/invitationsClient';
import { useSettings } from '../../contexts/SettingsContext';
import Icon from '../Icon';
import { dangerButtonClass, primaryButtonClass } from '../ui/buttonStyles';
import PasswordFields, { Tick } from './PasswordFields';
import type { Account, Handed, PeopleClient } from './peopleClient';
import { failure, fieldRefusals } from './reachWords';
import RoleChoice from './RoleChoice';

interface Change {
    account: Account;
    client: PeopleClient;
}

/** One change with a button of its own, and what the server said against it. */
function useChange() {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const run = async (change: () => Promise<void>) => {
        setBusy(true);
        setError('');
        try {
            await change();
        } catch (reason) {
            setError(fieldRefusals(reason).password ?? failure(reason));
        }
        setBusy(false);
    };
    return {
        busy,
        run,
        refusal: error && (
            <p role="alert" className="m-0 text-sm fl-text-danger">
                {error}
            </p>
        ),
    };
}

/** A part of the panel that stays closed until somebody wants it. */
export function Part({
    title,
    open = false,
    children,
}: {
    title: string;
    open?: boolean;
    children: React.ReactNode;
}) {
    return (
        <details open={open} className="group border-t fl-border-border">
            <summary className="flex min-h-[44px] cursor-pointer list-none items-center gap-2 text-sm font-bold fl-text-text [&::-webkit-details-marker]:hidden">
                <Icon
                    name="arrow-down-alt2"
                    className="-rotate-90 fl-text-muted transition-transform group-open:rotate-0"
                />
                {title}
            </summary>
            <div className="pb-4 ps-6">{children}</div>
        </details>
    );
}

export function RoleChange({
    account,
    client,
    onSaved,
}: Change & { onSaved: (account: Account) => void }) {
    const known = roles().find(({ role }) => role === account.role)?.role ?? null;
    const [role, setRole] = useState<Role | null>(known);
    const { busy, run, refusal } = useChange();
    return (
        <form
            className="max-w-2xl space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                if (role) void run(async () => onSaved(await client.setRole(account.id, role)));
            }}
        >
            <fieldset disabled={busy} className="mx-0 min-w-0 border-0 p-0">
                <RoleChoice value={role} onChange={setRole} titled />
            </fieldset>
            {refusal}
            <button
                type="submit"
                disabled={busy || !role || role === known}
                className={primaryButtonClass}
            >
                {__('Save the role', 'free-library')}
            </button>
        </form>
    );
}

export function PasswordChange({
    account,
    client,
    onSaved,
}: Change & { onSaved: (account: Account, password: string) => void }) {
    const [password, setPassword] = useState('');
    const [choose, setChoose] = useState(true);
    const [disconnect, setDisconnect] = useState(false);
    const { busy, run, refusal } = useChange();
    return (
        <form
            className="max-w-2xl space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                void run(async () =>
                    onSaved(
                        await client.setPassword(account.id, password, choose, disconnect),
                        password,
                    ),
                );
            }}
        >
            <p className="mb-4 mt-0 text-sm fl-text-muted">
                {__(
                    'For somebody who has forgotten theirs. Wherever they are logged in now, they have to log in again.',
                    'free-library',
                )}
            </p>
            <fieldset disabled={busy} className="mx-0 min-w-0 space-y-3 border-0 p-0">
                <PasswordFields
                    password={password}
                    onPassword={setPassword}
                    choose={choose}
                    onChoose={setChoose}
                />
                <Tick
                    label={__('Also disconnect their reading apps and assistants', 'free-library')}
                    hint={__(
                        'These have passwords of their own and go on working otherwise. Tick this when a device was lost.',
                        'free-library',
                    )}
                    checked={disconnect}
                    onChange={setDisconnect}
                />
            </fieldset>
            {refusal}
            <button type="submit" disabled={busy} className={primaryButtonClass}>
                {__('Set this password', 'free-library')}
            </button>
        </form>
    );
}

export function CloseAccount({
    account,
    client,
    onClosed,
}: Change & { onClosed: (handed: Handed) => void }) {
    const id = useId();
    const [sure, setSure] = useState(false);
    const { own_works: ownWorks } = useSettings();
    const { busy, run, refusal } = useChange();
    return (
        <form
            aria-describedby={`${id}-means`}
            className="max-w-2xl space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                void run(async () => onClosed(await client.close(account.id)));
            }}
        >
            <p id={`${id}-means`} className="mb-4 mt-0 text-sm fl-text-text">
                {sprintf(
                    /* translators: %s: name of a person. */
                    __(
                        'What %s read, noted and saved is deleted with the account, and links they gave to others stop working. Works and collections they added stay and become yours. This cannot be undone.',
                        'free-library',
                    ),
                    account.name,
                )}
                {ownWorks === true && (
                    <>
                        {' '}
                        {__(
                            'Private ones stay private, and you can open them from then on.',
                            'free-library',
                        )}
                    </>
                )}
            </p>
            <Tick
                label={__('Yes, close this account', 'free-library')}
                checked={sure}
                onChange={setSure}
            />
            {refusal}
            <button type="submit" disabled={busy || !sure} className={dangerButtonClass}>
                {__('Close the account', 'free-library')}
            </button>
        </form>
    );
}

/** What became of what they had added. */
export function closedSentence(name: string, { works, collections }: Handed): string {
    const closed = sprintf(
        /* translators: %s: name of a person. */
        __('The account of %s is closed.', 'free-library'),
        name,
    );
    const yours = [
        works &&
            sprintf(
                /* translators: %d: number of works. */
                _n('%d work', '%d works', works, 'free-library'),
                works,
            ),
        collections &&
            sprintf(
                /* translators: %d: number of collections. */
                _n('%d collection', '%d collections', collections, 'free-library'),
                collections,
            ),
    ].filter(Boolean);
    return yours.length
        ? `${closed} ${sprintf(
              /* translators: %s: such as "12 works, 1 collection". */
              __('Now yours: %s.', 'free-library'),
              yours.join(', '),
          )}`
        : closed;
}
