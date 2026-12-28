/** The accounts of the library, and changing what one of them sees. */
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { inputClass } from '../sharing/NewAddress';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { LoadingStatus } from '../ui/LoadingStatus';
import SearchField from '../ui/SearchField';
import {
    peopleClient,
    type Account,
    type Accounts,
    type PeopleClient,
    type ReachNumbers,
} from './peopleClient';
import ReachChoice from './ReachChoice';
import { failure, reachNumbers, reachSentence } from './reachWords';

/** From this many on, one can look for a name. */
const MANY = 10;

function AccountReach({
    account,
    client,
    onSaved,
    onCancel,
}: {
    account: Account;
    client: PeopleClient;
    onSaved: (account: Account) => void;
    onCancel: () => void;
}) {
    const [reach, setReach] = useState<ReachNumbers | null>(() => reachNumbers(account.reach));
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const form = useRef<HTMLFormElement>(null);
    useEffect(() => {
        form.current?.querySelector<HTMLInputElement>('input:checked')?.focus();
    }, []);
    const save = async () => {
        setBusy(true);
        setError('');
        try {
            onSaved(await client.limit(account.id, reach));
        } catch (reason) {
            setError(failure(reason));
            setBusy(false);
        }
    };
    return (
        <form
            ref={form}
            aria-label={sprintf(
                /* translators: %s: name of a person. */
                __('What %s sees', 'free-library'),
                account.name,
            )}
            className="mb-3 mt-3 max-w-2xl space-y-4"
            onSubmit={(event) => {
                event.preventDefault();
                void save();
            }}
        >
            {/* What is changed while it is saved would be lost when this closes. */}
            <fieldset disabled={busy} className="mx-0 min-w-0 border-0 p-0">
                <ReachChoice value={reach} onChange={setReach} client={client} />
            </fieldset>
            {error && (
                <p role="alert" className="m-0 text-sm fl-text-danger">
                    {error}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <button type="submit" disabled={busy} className={primaryButtonClass}>
                    {__('Save', 'free-library')}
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

export default function AccountsList({ client = peopleClient }: { client?: PeopleClient }) {
    const id = useId();
    const [answer, setAnswer] = useState<Accounts | null>(null);
    const [page, setPage] = useState(1);
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    const [unread, setUnread] = useState(false);
    // Each opening has a number of its own, also when it is for the same account again.
    const [open, setOpen] = useState({ account: 0, nth: 0 });
    const [said, setSaid] = useState('');
    const reads = useRef(0);
    const list = useRef<HTMLUListElement>(null);
    // The one that is open by now, for a save that ends later.
    const opened = useRef(0);
    useEffect(() => {
        opened.current = open.nth;
    }, [open]);
    const show = (which: number) => setOpen(({ nth }) => ({ account: which, nth: nth + 1 }));
    // What was saved, and the newest read at that time, which may still say what was before.
    const kept = useRef(new Map<number, { account: Account; read: number }>());

    // Only the newest read counts: an older one may answer after it.
    const read = useCallback(async () => {
        const mine = ++reads.current;
        const answered = await client.accounts(page, search).catch(() => null);
        if (mine !== reads.current) return;
        setUnread(!answered);
        if (!answered) return;
        setAnswer({
            ...answered,
            accounts: answered.accounts.map((each) => {
                const later = kept.current.get(each.id);
                return later && later.read >= mine ? later.account : each;
            }),
        });
    }, [client, page, search]);
    useEffect(() => void read(), [read]);

    const close = (account: Account, nth: number) => {
        // Another one may have been opened while this one was saved.
        if (opened.current !== nth) return;
        show(0);
        // The button is there again once this is drawn.
        window.requestAnimationFrame(() =>
            list.current
                ?.querySelector<HTMLButtonElement>(`[data-change="${account.id}"]`)
                ?.focus(),
        );
    };
    const saved = (account: Account, nth: number) => {
        close(account, nth);
        kept.current.set(account.id, { account, read: reads.current });
        setAnswer(
            (now) =>
                now && {
                    ...now,
                    accounts: now.accounts.map((each) => (each.id === account.id ? account : each)),
                },
        );
        setSaid(
            sprintf(
                /* translators: 1: name of a person, 2: what they see, such as "sees everything". */
                __('Saved: %1$s %2$s.', 'free-library'),
                account.name,
                reachSentence(account.reach),
            ),
        );
    };
    const pages = answer ? Math.ceil(answer.total / answer.per_page) : 1;
    return (
        <section aria-labelledby={`${id}-title`}>
            <h3 id={`${id}-title`} className="m-0 text-lg font-bold fl-text-text">
                {__('Accounts', 'free-library')}
            </h3>
            {answer && (answer.total > MANY || search) && (
                <form
                    className="mt-3 flex max-w-xl items-center gap-2"
                    role="search"
                    onSubmit={(event) => {
                        event.preventDefault();
                        show(0);
                        setPage(1);
                        setSearch(typed.trim());
                    }}
                >
                    <SearchField
                        shellClassName="min-w-0 flex-1"
                        inputClassName={inputClass}
                        value={typed}
                        onChange={(event) => setTyped(event.target.value)}
                        aria-label={__('Name or mail address', 'free-library')}
                    />
                    <button type="submit" className={secondaryButtonClass}>
                        {__('Search', 'free-library')}
                    </button>
                </form>
            )}
            {unread && (
                <p role="alert" className="m-0 mt-3 text-sm fl-text-danger">
                    {__('The accounts could not be read just now.', 'free-library')}
                    <button type="button" className={quietButtonClass} onClick={() => void read()}>
                        {__('Try again', 'free-library')}
                    </button>
                </p>
            )}
            {!answer && !unread && (
                <LoadingStatus label={__('Loading accounts…', 'free-library')} />
            )}
            {answer && !answer.accounts.length && (
                <p className="m-0 mt-3 text-sm fl-text-muted">
                    {__('No account is called that.', 'free-library')}
                </p>
            )}
            {answer && answer.accounts.length > 0 && (
                <ul ref={list} className="m-0 mt-2 list-none divide-y fl-border-border p-0">
                    {answer.accounts.map((account) => (
                        <li
                            key={account.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3"
                        >
                            <span className="min-w-0 flex-1 basis-64 break-words">
                                <span className="block font-semibold fl-text-text">
                                    {account.name}
                                </span>
                                <span className="mt-0.5 block text-sm fl-text-muted">
                                    {[
                                        account.login !== account.name && account.login,
                                        account.role_label,
                                        reachSentence(
                                            account.sees_all_by_role ? null : account.reach,
                                        ),
                                    ]
                                        .filter(Boolean)
                                        .join(', ')}
                                </span>
                            </span>
                            {!account.sees_all_by_role && open.account !== account.id && (
                                <button
                                    data-change={account.id}
                                    type="button"
                                    className={quietButtonClass}
                                    aria-label={sprintf(
                                        /* translators: %s: name of a person. */
                                        __('Change what %s sees', 'free-library'),
                                        account.name,
                                    )}
                                    onClick={() => {
                                        setSaid('');
                                        show(account.id);
                                    }}
                                >
                                    {__('Change', 'free-library')}
                                </button>
                            )}
                            {open.account === account.id && (
                                // A row of its own: the limit of the form's width is inside it.
                                <div className="basis-full">
                                    <AccountReach
                                        key={open.nth}
                                        account={account}
                                        client={client}
                                        onSaved={(now) => saved(now, open.nth)}
                                        onCancel={() => close(account, open.nth)}
                                    />
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {pages > 1 && (
                <div className="mt-4 flex items-center gap-3 text-sm fl-text-text">
                    <button
                        type="button"
                        disabled={page <= 1}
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
                        disabled={page >= pages}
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
