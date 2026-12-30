/** "My account": one's picture, name and password, and what is connected to the account. */
import { useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { UserRound } from 'lucide-react';
import { useSettings } from '../../contexts/SettingsContext';
import { formatDate } from '../../utils/date';
import Icon from '../Icon';
import { LEAST, Tick } from '../people/PasswordFields';
import { failure, fieldRefusals } from '../people/reachWords';
import { inputClass } from '../sharing/NewAddress';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { LoadingStatus } from '../ui/LoadingStatus';
import {
    accountClient,
    type AccountClient,
    type AnsweredAccount,
    type OwnAccount,
} from './accountClient';

/** Said on the page that is loaded again after a new password, which ends what this page knows of the login. */
const NEW_PASSWORD = 'free_library_new_password';
const remembered = (): boolean => {
    try {
        const was = window.sessionStorage.getItem(NEW_PASSWORD) !== null;
        window.sessionStorage.removeItem(NEW_PASSWORD);
        return was;
    } catch {
        return false;
    }
};
const loadAgain = () => {
    try {
        window.sessionStorage.setItem(NEW_PASSWORD, '1');
    } catch {
        // Then the page is loaded again without a word.
    }
    window.location.reload();
};

/** One thing after another: a second change while one is under way could not say which of them failed. */
type Run = (part: string, change: () => Promise<AnsweredAccount>, done: string) => Promise<boolean>;
interface PartProps {
    account: OwnAccount;
    client: AccountClient;
    busy: boolean;
    run: Run;
    /** What was wrong with the fields of this part. */
    refused: Record<string, string>;
}

function Field({
    label,
    hint = '',
    refused,
    ...input
}: {
    label: string;
    hint?: string;
    refused: string | undefined;
} & React.InputHTMLAttributes<HTMLInputElement>) {
    const id = useId();
    const under = refused ?? hint;
    return (
        <div>
            <label htmlFor={id} className="block text-sm font-semibold fl-text-text">
                {label}
            </label>
            <input
                id={id}
                aria-invalid={refused ? true : undefined}
                aria-describedby={under ? `${id}-under` : undefined}
                className={`${inputClass} mt-1`}
                {...input}
            />
            {under && (
                <p
                    id={`${id}-under`}
                    role={refused ? 'alert' : undefined}
                    className={`m-0 mt-1 text-xs leading-relaxed ${refused ? 'fl-text-danger' : 'fl-text-muted'}`}
                >
                    {under}
                </p>
            )}
        </div>
    );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
    const id = useId();
    return (
        <section aria-labelledby={id} className="border-t fl-border-border py-6 first:border-t-0">
            <h3 id={id} className="m-0 mb-4 text-lg font-bold fl-text-text">
                {title}
            </h3>
            {children}
        </section>
    );
}

function Picture({ account, client, busy, run }: PartProps) {
    const file = useRef<HTMLInputElement>(null);
    return (
        <div className="flex flex-wrap items-center gap-4">
            {account.photo ? (
                <img
                    src={account.photo}
                    alt=""
                    className="h-24 w-24 shrink-0 rounded-full object-cover"
                />
            ) : (
                <span className="flex h-24 w-24 shrink-0 items-center justify-center rounded-full fl-bg-sunken fl-text-muted">
                    <Icon name={UserRound} className="h-10 w-10" />
                </span>
            )}
            <div className="min-w-0 flex-1 basis-56">
                <div className="flex flex-wrap gap-2">
                    <button
                        type="button"
                        disabled={busy}
                        className={secondaryButtonClass}
                        onClick={() => file.current?.click()}
                    >
                        {account.photo
                            ? __('Choose another picture', 'free-library')
                            : __('Choose a picture', 'free-library')}
                    </button>
                    {account.photo && (
                        <button
                            type="button"
                            disabled={busy}
                            className={quietButtonClass}
                            onClick={() =>
                                void run(
                                    'picture',
                                    client.removePhoto,
                                    __('The picture is gone.', 'free-library'),
                                )
                            }
                        >
                            {__('Remove it', 'free-library')}
                        </button>
                    )}
                </div>
                <input
                    ref={file}
                    type="file"
                    hidden
                    accept="image/jpeg,image/png,image/webp,image/gif"
                    aria-label={__('Picture', 'free-library')}
                    onChange={(event) => {
                        const chosen = event.target.files?.[0];
                        event.target.value = '';
                        if (chosen)
                            void run(
                                'picture',
                                () => client.setPhoto(chosen),
                                __('Your picture is saved.', 'free-library'),
                            );
                    }}
                />
                <p className="m-0 mt-2 text-xs leading-relaxed fl-text-muted">
                    {__(
                        'The middle of the picture is kept, as a square, without the place and time that a camera writes into it. Whoever knows its address can open it.',
                        'free-library',
                    )}
                </p>
            </div>
        </div>
    );
}

function NameAndAddress({ account, client, busy, run, refused }: PartProps) {
    const [name, setName] = useState(account.name);
    const [email, setEmail] = useState(account.email);
    const [password, setPassword] = useState('');
    const moved = email.trim() !== account.email;
    const save = async () => {
        const saved = await run(
            'name',
            () =>
                client.change({
                    display_name: name,
                    ...(moved ? { email: email.trim(), password } : {}),
                }),
            __('Saved.', 'free-library'),
        );
        if (saved) setPassword('');
    };
    return (
        <form
            className="space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
        >
            <Field
                label={__('Your name', 'free-library')}
                hint={sprintf(
                    /* translators: %s: user name. */
                    __('As others see it here. You log in as %s.', 'free-library'),
                    account.login,
                )}
                refused={refused.display_name}
                required
                maxLength={100}
                autoComplete="name"
                value={name}
                onChange={(event) => setName(event.target.value)}
            />
            <Field
                label={__('Mail address', 'free-library')}
                refused={refused.email}
                type="email"
                // One that is there can be changed, not left empty.
                required={account.email !== ''}
                autoComplete="email"
                value={email}
                onChange={(event) => setEmail(event.target.value)}
            />
            {moved && (
                <Field
                    label={__('Your present password', 'free-library')}
                    hint={__('Needed for another mail address.', 'free-library')}
                    refused={refused.password}
                    type="password"
                    required
                    autoComplete="current-password"
                    value={password}
                    onChange={(event) => setPassword(event.target.value)}
                />
            )}
            <button type="submit" disabled={busy} className={primaryButtonClass}>
                {__('Save', 'free-library')}
            </button>
        </form>
    );
}

function Password({ account, client, busy, run, refused }: PartProps) {
    const [present, setPresent] = useState('');
    const [next, setNext] = useState('');
    const [shown, setShown] = useState(false);
    const save = async () => {
        const changed = await run(
            'password',
            () => client.change({ new_password: next, password: present }),
            __('Your password is new.', 'free-library'),
        );
        if (changed) loadAgain();
    };
    const type = shown ? 'text' : 'password';
    return (
        <form
            className="space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
        >
            {/* For whatever keeps passwords in this browser. */}
            <input
                type="text"
                className="hidden"
                readOnly
                autoComplete="username"
                aria-hidden="true"
                value={account.login}
            />
            <Field
                label={__('Your present password', 'free-library')}
                refused={refused.password}
                type={type}
                required
                autoComplete="current-password"
                value={present}
                onChange={(event) => setPresent(event.target.value)}
            />
            <Field
                label={__('New password', 'free-library')}
                hint={__('At least 12 characters.', 'free-library')}
                refused={refused.new_password}
                type={type}
                required
                minLength={LEAST}
                autoComplete="new-password"
                value={next}
                onChange={(event) => setNext(event.target.value)}
            />
            <Tick
                label={__('Show what I type', 'free-library')}
                checked={shown}
                onChange={setShown}
            />
            <button type="submit" disabled={busy} className={primaryButtonClass}>
                {__('Change the password', 'free-library')}
            </button>
        </form>
    );
}

function Connected({ account, client, busy, run }: PartProps) {
    return (
        <>
            {account.connections.length > 0 ? (
                <ul className="m-0 list-none divide-y fl-border-border p-0">
                    {account.connections.map((each) => (
                        <li
                            key={`${each.kind}-${each.id}`}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1 py-2"
                        >
                            <span className="min-w-0 flex-1 basis-56 break-words">
                                <span className="block font-semibold fl-text-text">
                                    {each.name}
                                </span>
                                <span className="block text-sm fl-text-muted">
                                    {each.last_used
                                        ? sprintf(
                                              /* translators: %s: date. */
                                              __('last used on %s', 'free-library'),
                                              formatDate(each.last_used),
                                          )
                                        : __('not used yet', 'free-library')}
                                </span>
                            </span>
                            <button
                                type="button"
                                disabled={busy}
                                className={quietButtonClass}
                                aria-label={sprintf(
                                    /* translators: %s: name of a reading app or an assistant. */
                                    __('Disconnect %s', 'free-library'),
                                    each.name,
                                )}
                                onClick={() =>
                                    void run(
                                        'connected',
                                        async () => {
                                            const now = await client.disconnect(each);
                                            const others = account.connections.filter(
                                                (other) => other !== each,
                                            );
                                            return {
                                                ...now,
                                                connections: now.connections ?? others,
                                            };
                                        },
                                        sprintf(
                                            /* translators: %s: name of a reading app or an assistant. */
                                            __('%s is disconnected.', 'free-library'),
                                            each.name,
                                        ),
                                    )
                                }
                            >
                                {__('Disconnect', 'free-library')}
                            </button>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="m-0 text-sm fl-text-muted">
                    {__('No reading app or assistant is connected.', 'free-library')}
                </p>
            )}
            {account.connections.length > 0 && (
                <p className="m-0 mt-2 text-sm fl-text-muted">
                    {__(
                        'Each has a password of its own, so a new password for you does not disconnect it.',
                        'free-library',
                    )}
                </p>
            )}
            {account.elsewhere > 0 && (
                <div className="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                    <p className="m-0 min-w-0 flex-1 basis-56 text-sm fl-text-text">
                        {sprintf(
                            /* translators: %d: number of browsers. */
                            _n(
                                'You are also logged in in %d other browser.',
                                'You are also logged in in %d other browsers.',
                                account.elsewhere,
                                'free-library',
                            ),
                            account.elsewhere,
                        )}
                    </p>
                    <button
                        type="button"
                        disabled={busy}
                        className={secondaryButtonClass}
                        onClick={() =>
                            void run(
                                'connected',
                                client.logOutElsewhere,
                                __('You are logged out everywhere else.', 'free-library'),
                            )
                        }
                    >
                        {__('Log out there', 'free-library')}
                    </button>
                </div>
            )}
        </>
    );
}

export default function AccountTab({ client }: { client?: AccountClient }) {
    const settings = useSettings();
    const own = useMemo(() => client ?? accountClient(settings), [client, settings]);
    const [account, setAccount] = useState<OwnAccount | null>(null);
    const [unread, setUnread] = useState(false);
    const [busy, setBusy] = useState(false);
    const [refused, setRefused] = useState<{ part: string; fields: Record<string, string> }>({
        part: '',
        fields: {},
    });
    const [error, setError] = useState({ part: '', text: '' });
    const [said, setSaid] = useState({ part: '', text: '' });
    // What is connected may be missing in an answer. Then what was there before stands.
    const take = (now: AnsweredAccount) =>
        setAccount((before) => ({
            ...now,
            connections: now.connections ?? before?.connections ?? [],
        }));
    const read = useMemo(
        () => () => {
            setUnread(false);
            own.read().then(take, () => setUnread(true));
        },
        [own],
    );
    useEffect(() => {
        read();
        if (remembered())
            setSaid({
                part: 'password',
                text: __(
                    'Your password is new. Wherever else you were logged in, you are not any more.',
                    'free-library',
                ),
            });
    }, [read]);

    const takesFocus = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        // The button that was pressed may have gone with what it removed. Who came with the keyboard goes on from here.
        const line = takesFocus.current;
        const page = line?.ownerDocument;
        if (said.text && page && page.activeElement === page.body) line.focus();
    }, [said]);

    const run: Run = async (part, change, done) => {
        setBusy(true);
        setError({ part: '', text: '' });
        setRefused({ part: '', fields: {} });
        setSaid({ part: '', text: '' });
        try {
            take(await change());
            setSaid({ part, text: done });
            return true;
        } catch (reason) {
            const fields = fieldRefusals(reason);
            setRefused({ part, fields });
            if (!Object.keys(fields).length) setError({ part, text: failure(reason) });
            return false;
        } finally {
            setBusy(false);
        }
    };
    if (!account)
        return unread ? (
            <p role="alert" className="m-0 text-sm fl-text-danger">
                {__('Your account could not be read just now.', 'free-library')}
                <button type="button" className={quietButtonClass} onClick={read}>
                    {__('Try again', 'free-library')}
                </button>
            </p>
        ) : (
            <LoadingStatus label={__('Loading your account…', 'free-library')} />
        );
    const part = (name: string, title: string, Part: typeof Picture) => (
        <Section title={title}>
            <Part
                account={account}
                client={own}
                busy={busy}
                run={run}
                refused={refused.part === name ? refused.fields : {}}
            />
            {error.part === name && (
                <p role="alert" className="m-0 mt-3 text-sm fl-text-danger">
                    {error.text}
                </p>
            )}
            <p
                role="status"
                tabIndex={-1}
                ref={said.part === name ? takesFocus : undefined}
                className="m-0 mt-2 text-sm fl-text-muted empty:mt-0"
            >
                {said.part === name ? said.text : ''}
            </p>
        </Section>
    );
    return (
        <div className="max-w-2xl rounded-lg border fl-border-border fl-bg-surface px-6">
            {part('picture', __('Picture', 'free-library'), Picture)}
            {part('name', __('Name and mail address', 'free-library'), NameAndAddress)}
            {part('password', __('Password', 'free-library'), Password)}
            {part('connected', __('Connected to your account', 'free-library'), Connected)}
        </div>
    );
}
