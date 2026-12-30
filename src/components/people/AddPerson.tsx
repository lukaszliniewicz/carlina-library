/** Making an account for somebody, with a password to pass on. */
import { useEffect, useId, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { Role } from '../invitations/invitationsClient';
import { inputClass } from '../sharing/NewAddress';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import PasswordFields from './PasswordFields';
import type { Account, PeopleClient, ReachNumbers } from './peopleClient';
import ReachChoice from './ReachChoice';
import { fieldRefusals, failure } from './reachWords';
import RoleChoice from './RoleChoice';

export default function AddPerson({
    client,
    onMade,
    onCancel,
}: {
    client: PeopleClient;
    onMade: (account: Account, password: string) => void;
    onCancel: () => void;
}) {
    const id = useId();
    const [typed, setTyped] = useState({ display_name: '', login: '', email: '', password: '' });
    const [role, setRole] = useState<Role>('subscriber');
    const [reach, setReach] = useState<ReachNumbers | null>(null);
    const [choose, setChoose] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [refused, setRefused] = useState<Record<string, string>>({});
    const first = useRef<HTMLInputElement>(null);
    const form = useRef<HTMLFormElement>(null);
    useEffect(() => first.current?.focus(), []);
    useEffect(() => {
        form.current?.querySelector<HTMLInputElement>('[aria-invalid="true"]')?.focus();
    }, [refused]);

    const save = async () => {
        setBusy(true);
        setError('');
        setRefused({});
        try {
            const made = await client.create({
                display_name: typed.display_name.trim(),
                login: typed.login.trim(),
                email: typed.email.trim(),
                password: typed.password,
                role,
                // Librarians always see everything.
                reach: role === 'editor' ? null : reach,
                choose,
            });
            onMade(made, typed.password);
        } catch (reason) {
            const fields = fieldRefusals(reason);
            setRefused(fields);
            setError(fields.password ?? (Object.keys(fields).length ? '' : failure(reason)));
            setBusy(false);
        }
    };
    const field = (
        name: 'display_name' | 'login' | 'email',
        label: string,
        hint: string,
        more: React.InputHTMLAttributes<HTMLInputElement> = {},
    ) => (
        <div>
            <label htmlFor={`${id}-${name}`} className="block text-sm font-semibold fl-text-text">
                {label}
            </label>
            <input
                id={`${id}-${name}`}
                ref={name === 'display_name' ? first : undefined}
                autoComplete="off"
                value={typed[name]}
                aria-describedby={`${id}-${name}-hint`}
                aria-invalid={refused[name] ? true : undefined}
                onChange={(event) => setTyped({ ...typed, [name]: event.target.value })}
                className={`${inputClass} mt-1`}
                {...more}
            />
            <p
                id={`${id}-${name}-hint`}
                className={`m-0 mt-1 text-xs leading-relaxed ${refused[name] ? 'fl-text-danger' : 'fl-text-muted'}`}
            >
                {refused[name] ?? hint}
            </p>
        </div>
    );
    return (
        <form
            ref={form}
            aria-labelledby={`${id}-title`}
            className="mb-8 mt-4 max-w-2xl space-y-5"
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
        >
            <h4 id={`${id}-title`} className="mb-4 mt-0 text-base font-bold fl-text-text">
                {__('Add somebody', 'free-library')}
            </h4>
            <fieldset disabled={busy} className="mx-0 min-w-0 space-y-5 border-0 p-0">
                {field(
                    'display_name',
                    __('Name', 'free-library'),
                    __('As others see it here.', 'free-library'),
                    { required: true, maxLength: 100 },
                )}
                {field(
                    'login',
                    __('User name', 'free-library'),
                    __(
                        'They log in with it, and it stays the same. Plain letters, digits, hyphens, underscores or full stops.',
                        'free-library',
                    ),
                    { required: true, maxLength: 60, autoCapitalize: 'none', spellCheck: false },
                )}
                <PasswordFields
                    password={typed.password}
                    onPassword={(password) => setTyped({ ...typed, password })}
                    choose={choose}
                    onChoose={setChoose}
                />
                <RoleChoice value={role} onChange={setRole} />
                {role !== 'editor' && (
                    <ReachChoice value={reach} onChange={setReach} client={client} />
                )}
                {field(
                    'email',
                    __('Mail address, if they have one', 'free-library'),
                    __(
                        'With one they can ask for a new password themselves, where this library sends mail.',
                        'free-library',
                    ),
                    { type: 'email' },
                )}
            </fieldset>
            {error && (
                <p role="alert" className="m-0 text-sm fl-text-danger">
                    {error}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <button type="submit" disabled={busy} className={primaryButtonClass}>
                    {__('Make the account', 'free-library')}
                </button>
                <button
                    type="button"
                    disabled={busy}
                    onClick={onCancel}
                    className={secondaryButtonClass}
                >
                    {__('Cancel', 'free-library')}
                </button>
            </div>
        </form>
    );
}
