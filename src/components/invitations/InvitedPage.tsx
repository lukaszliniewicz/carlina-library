/** What somebody sees who opened an invitation: whose it is, and the account to make with it. */
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { formatDate } from '../../utils/date';
import AppearanceSurface from '../appearance/AppearanceSurface';
import { inputClass } from '../sharing/NewAddress';
import { PageMessage } from '../sharing/PageMessage';
import { LoadingStatus } from '../ui/LoadingStatus';
import { primaryButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { invitedClient, type InvitedClient, type Welcome } from './invitationsClient';

type Field = 'login' | 'email' | 'password';
type Closed = 'incomplete' | 'closed' | 'logged_in' | 'later';

const LEAST_PASSWORD = 12;

/** The secret stands behind the `#`, so that no server sees it in the address. */
const tokenInAddress = (): string => /^#(fi_[\w-]{43})$/.exec(window.location.hash)?.[1] ?? '';

const codeOf = (reason: unknown): unknown => (reason as { code?: unknown } | null)?.code;

function whyClosed(reason: unknown): Closed {
    const code = codeOf(reason);
    if (code === 'invitation_closed') return 'closed';
    return code === 'invitation_logged_in' ? 'logged_in' : 'later';
}

function Closed({ why, again, home }: { why: Closed; again: () => void; home: string }) {
    if (why === 'incomplete')
        return (
            <PageMessage title={__('This invitation is not complete', 'free-library')}>
                <p className="m-0">
                    {__(
                        'Its last part is missing, the one after the # sign. Open the whole link, as it was sent to you.',
                        'free-library',
                    )}
                </p>
            </PageMessage>
        );
    if (why === 'closed')
        return (
            <PageMessage title={__('This invitation is not open any more', 'free-library')}>
                <p className="m-0">
                    {__(
                        'An invitation works once and for seven days. If you have your account already, log in with it. Otherwise ask the person who invited you for a new one.',
                        'free-library',
                    )}
                </p>
                <a href={home} className={`${secondaryButtonClass} mt-5 no-underline`}>
                    {__('Go to the library', 'free-library')}
                </a>
            </PageMessage>
        );
    if (why === 'logged_in')
        return (
            <PageMessage title={__('You are logged in already', 'free-library')}>
                <p className="m-0">
                    {__(
                        'An invitation makes a new account. If it is for somebody else, log out first and open it again.',
                        'free-library',
                    )}
                </p>
                <a href={home} className={`${secondaryButtonClass} mt-5 no-underline`}>
                    {__('Go to the library', 'free-library')}
                </a>
            </PageMessage>
        );
    return (
        <PageMessage title={__('That did not work', 'free-library')}>
            <p className="m-0">
                {__('The invitation could not be opened just now.', 'free-library')}
            </p>
            <button type="button" onClick={again} className={`${secondaryButtonClass} mt-5`}>
                {__('Try again', 'free-library')}
            </button>
        </PageMessage>
    );
}

interface Props {
    /** Address of the library. */
    home: string;
    client?: InvitedClient;
    /** Where the new member goes; the page itself in tests. */
    leave?: (url: string) => void;
}

export default function InvitedPage({
    home,
    client = invitedClient,
    leave = (url) => window.location.assign(url),
}: Props) {
    const id = useId();
    const [token, setToken] = useState(tokenInAddress);
    const [welcome, setWelcome] = useState<Welcome | null>(null);
    const [closed, setClosed] = useState<Closed | ''>('');
    const [values, setValues] = useState({ login: '', email: '', password: '' });
    const [wrong, setWrong] = useState<Partial<Record<Field, string>>>({});
    const [error, setError] = useState('');
    const [visible, setVisible] = useState(false);
    const [busy, setBusy] = useState(false);
    const form = useRef<HTMLFormElement>(null);
    const reads = useRef(0);

    // The address may change to another invitation while this one is still being read.
    const read = useCallback(async () => {
        const mine = ++reads.current;
        setClosed(token ? '' : 'incomplete');
        setWelcome(null);
        if (!token) return;
        try {
            const answer = await client.read(token);
            if (mine !== reads.current) return;
            setWelcome(answer);
            setValues((before) => ({ ...before, email: before.email || answer.email }));
        } catch (reason) {
            if (mine === reads.current) setClosed(whyClosed(reason));
        }
    }, [client, token]);
    useEffect(() => void read(), [read]);
    useEffect(() => {
        const changed = () => {
            const next = tokenInAddress();
            if (next === token) return;
            setToken(next);
            setValues({ login: '', email: '', password: '' });
            setWrong({});
            setError('');
        };
        window.addEventListener('hashchange', changed);
        return () => window.removeEventListener('hashchange', changed);
    }, [token]);
    // The first field that has to be put right.
    useEffect(() => {
        if (Object.keys(wrong).length)
            form.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
    }, [wrong]);

    const send = async () => {
        const mine = reads.current;
        setBusy(true);
        setError('');
        setWrong({});
        try {
            leave(
                await client.accept(token, {
                    login: values.login.trim(),
                    email: values.email.trim(),
                    password: values.password,
                    display_name: welcome?.name ?? '',
                }),
            );
        } catch (reason) {
            setBusy(false);
            if (mine !== reads.current) return;
            const fields = (reason as { data?: { fields?: unknown } } | null)?.data?.fields;
            if (
                codeOf(reason) === 'invitation_fields' &&
                typeof fields === 'object' &&
                fields !== null
            )
                return setWrong(fields as Partial<Record<Field, string>>);
            const why = whyClosed(reason);
            if (why !== 'later') return setClosed(why);
            setError(__('The account could not be made just now. Try again.', 'free-library'));
        }
    };

    const field = (key: Field, label: string, more: Record<string, unknown>, help = '') => (
        <div>
            <label htmlFor={`${id}-${key}`} className="block text-sm font-semibold fl-text-text">
                {label}
                <input
                    id={`${id}-${key}`}
                    required
                    value={values[key]}
                    onChange={(event) => setValues({ ...values, [key]: event.target.value })}
                    aria-invalid={Boolean(wrong[key])}
                    aria-describedby={wrong[key] || help ? `${id}-${key}-help` : undefined}
                    className={`${inputClass} mt-1 font-normal`}
                    {...more}
                />
            </label>
            {(wrong[key] || help) && (
                <p
                    id={`${id}-${key}-help`}
                    className={`m-0 mt-1 text-sm ${wrong[key] ? 'fl-text-danger' : 'fl-text-muted'}`}
                >
                    {wrong[key] || help}
                </p>
            )}
        </div>
    );

    return (
        <AppearanceSurface className="min-h-screen">
            {closed && <Closed why={closed} again={() => void read()} home={home} />}
            {!closed && !welcome && <LoadingStatus label={__('Loading…', 'free-library')} />}
            {!closed && welcome && (
                <div className="mx-auto max-w-md px-6 py-12 sm:py-20">
                    <h1 className="m-0 text-3xl font-bold fl-text-text">{welcome.library}</h1>
                    <p className="m-0 mt-3 text-base leading-relaxed fl-text-muted">
                        {sprintf(
                            /* translators: 1: name of a person, 2: date. */
                            __(
                                'Welcome, %1$s. Make your account for this library here. The invitation is open until %2$s.',
                                'free-library',
                            ),
                            welcome.name,
                            formatDate(welcome.ends_at),
                        )}
                    </p>
                    <form
                        ref={form}
                        className="mt-8 space-y-5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            void send();
                        }}
                    >
                        {field(
                            'login',
                            __('Name to log in with', 'free-library'),
                            {
                                autoComplete: 'username',
                                autoCapitalize: 'none',
                                spellCheck: false,
                                maxLength: 60,
                            },
                            __(
                                'Letters without accents, digits, and the signs - _ .',
                                'free-library',
                            ),
                        )}
                        {field('email', __('Mail address', 'free-library'), {
                            type: 'email',
                            autoComplete: 'email',
                        })}
                        <div>
                            {field(
                                'password',
                                __('Password', 'free-library'),
                                {
                                    type: visible ? 'text' : 'password',
                                    autoComplete: 'new-password',
                                    minLength: LEAST_PASSWORD,
                                },
                                sprintf(
                                    /* translators: %d: number of characters. */
                                    __('At least %d characters.', 'free-library'),
                                    LEAST_PASSWORD,
                                ),
                            )}
                            <label
                                htmlFor={`${id}-visible`}
                                className="mt-2 flex items-center gap-2 text-sm fl-text-text"
                            >
                                <input
                                    id={`${id}-visible`}
                                    type="checkbox"
                                    checked={visible}
                                    onChange={(event) => setVisible(event.target.checked)}
                                />
                                {__('Show the password', 'free-library')}
                            </label>
                        </div>
                        {error && (
                            <p role="alert" className="m-0 text-sm fl-text-danger">
                                {error}
                            </p>
                        )}
                        <button
                            type="submit"
                            disabled={busy}
                            className={`${primaryButtonClass} w-full`}
                        >
                            {__('Make my account', 'free-library')}
                        </button>
                    </form>
                </div>
            )}
        </AppearanceSurface>
    );
}
