/** Who was invited into the library, and inviting somebody. */
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { inputClass, NewAddress } from '../sharing/NewAddress';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { LoadingStatus } from '../ui/LoadingStatus';
import { peopleClient, type PeopleClient, type ReachNumbers } from '../people/peopleClient';
import ReachChoice from '../people/ReachChoice';
import { failure, reachSentence } from '../people/reachWords';
import { mailSentence, roleName, roles, stateSentence } from './invitationWords';
import {
    invitationsClient,
    type Invitation,
    type Invitations,
    type InvitationsClient,
    type Role,
} from './invitationsClient';

/** What to do with the address of a new invitation. */
function addressLabel({ name, email, mail }: Invitation): string {
    if (mail === 'sent')
        return sprintf(
            /* translators: 1: name of a person, 2: mail address. */
            __(
                'The invitation for %1$s is on its way to %2$s. You can also pass it on yourself; it is not shown again.',
                'free-library',
            ),
            name,
            email,
        );
    if (mail === 'failed')
        return sprintf(
            /* translators: %s: name of a person. */
            __(
                'The mail could not be sent. Copy the invitation for %s and pass it on yourself; it is not shown again.',
                'free-library',
            ),
            name,
        );
    return sprintf(
        /* translators: %s: name of a person. */
        __('The invitation for %s. Copy it now: it is not shown again.', 'free-library'),
        name,
    );
}

export default function InvitationsManager({
    client = invitationsClient,
    people = peopleClient,
}: {
    client?: InvitationsClient;
    people?: Pick<PeopleClient, 'choices'>;
}) {
    const { confirm } = useNotifications();
    const id = useId();
    const [answer, setAnswer] = useState<Invitations | null>(null);
    const [page, setPage] = useState(1);
    const [error, setError] = useState('');
    const [unread, setUnread] = useState(false);
    const [said, setSaid] = useState('');
    const [busy, setBusy] = useState(false);
    const [inviting, setInviting] = useState(false);
    const [name, setName] = useState('');
    const [email, setEmail] = useState('');
    const [role, setRole] = useState<Role>('subscriber');
    const [reach, setReach] = useState<ReachNumbers | null>(null);
    const [made, setMade] = useState<{ invitation: Invitation; url: string } | null>(null);
    const nameField = useRef<HTMLInputElement>(null);
    const reads = useRef(0);

    // Only the newest read counts: an older one may answer after it.
    const read = useCallback(async () => {
        const mine = ++reads.current;
        const answered = await client.all(page).catch(() => null);
        if (mine !== reads.current) return;
        setUnread(!answered);
        if (answered) setAnswer(answered);
    }, [client, page]);
    useEffect(() => void read(), [read]);
    useEffect(() => {
        if (inviting) nameField.current?.focus();
    }, [inviting]);

    const run = async (action: () => Promise<void>, done = '') => {
        setBusy(true);
        setError('');
        setSaid('');
        try {
            await action();
            await read();
            setSaid(done);
        } catch (reason) {
            setError(failure(reason));
        } finally {
            setBusy(false);
        }
    };
    const invite = () =>
        run(async () => {
            setMade(
                await client.create({
                    name: name.trim(),
                    role,
                    email: email.trim(),
                    // Librarians always see everything.
                    reach: role === 'editor' ? null : reach,
                }),
            );
            setInviting(false);
            setName('');
            setEmail('');
            setRole('subscriber');
            setReach(null);
        });
    const end = async (invitation: Invitation) => {
        const sure = await confirm({
            message: sprintf(
                /* translators: %s: name of a person. */
                __(
                    'Take back the invitation for %s? The link does not work any more then.',
                    'free-library',
                ),
                invitation.name,
            ),
            confirmLabel: __('Take it back', 'free-library'),
        });
        if (sure)
            await run(
                async () => {
                    await client.end(invitation.id);
                    if (made?.invitation.id === invitation.id) setMade(null);
                },
                __('The invitation is taken back.', 'free-library'),
            );
    };

    const pages = answer ? Math.ceil(answer.total / answer.per_page) : 1;
    return (
        <section aria-labelledby={`${id}-title`}>
            <h3 id={`${id}-title`} className="m-0 text-lg font-bold fl-text-text">
                {__('Invitations', 'free-library')}
            </h3>
            <p className="m-0 mt-2 max-w-2xl text-sm leading-relaxed fl-text-muted">
                {__(
                    'An invitation is a link with which one person makes one account here, within seven days.',
                    'free-library',
                )}
            </p>
            {(error || unread) && (
                <p role="alert" className="m-0 mt-4 text-sm fl-text-danger">
                    {error || __('The invitations could not be read just now.', 'free-library')}
                </p>
            )}
            {made && (
                <div className="max-w-2xl">
                    <NewAddress url={made.url} label={addressLabel(made.invitation)} />
                </div>
            )}
            {inviting ? (
                <form
                    className="mt-5 max-w-2xl space-y-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void invite();
                    }}
                >
                    <label
                        htmlFor={`${id}-name`}
                        className="block text-sm font-semibold fl-text-text"
                    >
                        {__('Who is it for?', 'free-library')}
                        <input
                            ref={nameField}
                            id={`${id}-name`}
                            required
                            maxLength={100}
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                            className={`${inputClass} mt-1 font-normal`}
                        />
                    </label>
                    <fieldset className="mx-0 min-w-0 border-0 p-0">
                        <legend className="p-0 text-sm font-semibold fl-text-text">
                            {__('What can they do?', 'free-library')}
                        </legend>
                        {roles().map((each) => (
                            <div key={each.role} className="mt-2 flex items-start gap-2 text-sm">
                                <input
                                    id={`${id}-${each.role}`}
                                    type="radio"
                                    name={`${id}-role`}
                                    className="mt-0.5 shrink-0"
                                    aria-describedby={`${id}-${each.role}-can`}
                                    checked={role === each.role}
                                    onChange={() => setRole(each.role)}
                                />
                                <div>
                                    <label
                                        htmlFor={`${id}-${each.role}`}
                                        className="font-semibold fl-text-text"
                                    >
                                        {each.label}
                                    </label>
                                    <p id={`${id}-${each.role}-can`} className="m-0 fl-text-muted">
                                        {each.can}
                                    </p>
                                </div>
                            </div>
                        ))}
                    </fieldset>
                    {role !== 'editor' && (
                        <fieldset disabled={busy} className="mx-0 min-w-0 border-0 p-0">
                            <ReachChoice value={reach} onChange={setReach} client={people} />
                        </fieldset>
                    )}
                    <div>
                        <label
                            htmlFor={`${id}-email`}
                            className="block text-sm font-semibold fl-text-text"
                        >
                            {__('Mail address, if you want it sent', 'free-library')}
                            <input
                                id={`${id}-email`}
                                type="email"
                                value={email}
                                onChange={(event) => setEmail(event.target.value)}
                                aria-describedby={`${id}-mail`}
                                className={`${inputClass} mt-1 font-normal`}
                            />
                        </label>
                        <p
                            id={`${id}-mail`}
                            className="m-0 mt-1 text-xs leading-relaxed fl-text-muted"
                        >
                            {answer?.mail_works === false
                                ? __(
                                      'The last mail from this library could not be sent. Without one, you copy the link and pass it on yourself.',
                                      'free-library',
                                  )
                                : __(
                                      'Without one, you copy the link and pass it on yourself.',
                                      'free-library',
                                  )}
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <button type="submit" disabled={busy} className={primaryButtonClass}>
                            {__('Make the invitation', 'free-library')}
                        </button>
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => setInviting(false)}
                            className={secondaryButtonClass}
                        >
                            {__('Cancel', 'free-library')}
                        </button>
                    </div>
                </form>
            ) : (
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => {
                        setMade(null);
                        setInviting(true);
                    }}
                    className={`${secondaryButtonClass} mt-5`}
                >
                    {__('Invite somebody', 'free-library')}
                </button>
            )}
            {!answer && !error && !unread && (
                <LoadingStatus label={__('Loading invitations…', 'free-library')} />
            )}
            {answer && !answer.invitations.length && (
                <p className="m-0 mt-6 text-sm fl-text-muted">
                    {__('Nobody has been invited yet.', 'free-library')}
                </p>
            )}
            {answer && answer.invitations.length > 0 && (
                <ul className="m-0 mt-6 list-none divide-y fl-border-border p-0">
                    {answer.invitations.map((invitation) => (
                        <li
                            key={invitation.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3"
                        >
                            <span className="min-w-0 flex-1 basis-64 break-words">
                                <span className="block font-semibold fl-text-text">
                                    {invitation.name}
                                </span>
                                <span className="mt-0.5 block text-sm fl-text-muted">
                                    {[
                                        roleName(invitation.role),
                                        invitation.reach && reachSentence(invitation.reach),
                                        stateSentence(invitation),
                                        mailSentence(invitation),
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                </span>
                            </span>
                            {(invitation.state === 'open' || invitation.state === 'resting') && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() => void end(invitation)}
                                    className={quietButtonClass}
                                    aria-label={sprintf(
                                        /* translators: %s: name of a person. */
                                        __('Take back the invitation for %s', 'free-library'),
                                        invitation.name,
                                    )}
                                >
                                    {__('Take back', 'free-library')}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {pages > 1 && (
                <div className="mt-5 flex items-center gap-3 text-sm fl-text-text">
                    <button
                        type="button"
                        disabled={busy || page <= 1}
                        className={secondaryButtonClass}
                        onClick={() => setPage(page - 1)}
                    >
                        {__('Previous', 'free-library')}
                    </button>
                    {sprintf(
                        /* translators: 1: this page, 2: number of pages. */
                        __('Page %1$d of %2$d', 'free-library'),
                        page,
                        pages,
                    )}
                    <button
                        type="button"
                        disabled={busy || page >= pages}
                        className={secondaryButtonClass}
                        onClick={() => setPage(page + 1)}
                    >
                        {__('Next', 'free-library')}
                    </button>
                </div>
            )}
            <p role="status" className="m-0 mt-2 text-sm fl-text-muted">
                {said}
            </p>
        </section>
    );
}
