/** What people keep to themselves, for whoever runs the library. Closed until it is asked for. */
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { useNotifications } from '../../contexts/NotificationsContext';
import { itemPath } from '../../utils/itemPath';
import { count, inLocale } from '../manage/sources/sourceWords';
import { inputClass } from '../sharing/NewAddress';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { LoadingStatus } from '../ui/LoadingStatus';
import SearchField from '../ui/SearchField';
import SelectField from '../ui/SelectField';
import {
    privateWorksClient,
    type PrivateWork,
    type PrivateWorks as Answer,
    type PrivateWorksClient,
    type Whose,
} from './privateWorksClient';
import { failure } from './reachWords';

const day = (value: string): string =>
    inLocale((locale) => new Date(value).toLocaleDateString(locale, { dateStyle: 'medium' }));

/** Whose it is, since when, and who else sees it. */
const aboutWork = ({ owner, mine, draft, added, people, link }: PrivateWork): string =>
    [
        owner
            ? mine
                ? __('yours', 'free-library')
                : owner.name
            : __('the account is gone', 'free-library'),
        day(added),
        draft && __('a draft', 'free-library'),
        people > 0 &&
            sprintf(
                /* translators: %s: number of people. */
                _n('shared with %s person', 'shared with %s people', people, 'free-library'),
                count(people),
            ),
        link && __('shared by a link', 'free-library'),
    ]
        .filter(Boolean)
        .join(', ');

/** What accounts that are gone have left, in one phrase. */
const leftSentence = ({ works, collections }: Answer['without_owner']): string => {
    const parts = [
        works > 0 &&
            sprintf(
                /* translators: %s: number of books or other items. */
                _n('%s private item', '%s private items', works, 'free-library'),
                count(works),
            ),
        collections > 0 &&
            sprintf(
                /* translators: %s: number of collections. */
                _n('%s private collection', '%s private collections', collections, 'free-library'),
                count(collections),
            ),
    ].filter((part) => typeof part === 'string');
    return parts.length > 1
        ? sprintf(
              /* translators: 1: number of items, 2: number of collections. */
              __('%1$s and %2$s', 'free-library'),
              parts[0]!,
              parts[1]!,
          )
        : (parts[0] ?? '');
};

export default function PrivateWorks({
    me,
    client = privateWorksClient,
}: {
    /** The account that asks, which can take over what others left. */
    me: number;
    client?: PrivateWorksClient;
}) {
    const id = useId();
    const { confirm } = useNotifications();
    const [open, setOpen] = useState(false);
    const [answer, setAnswer] = useState<Answer | null>(null);
    const [whose, setWhose] = useState<Whose>('all');
    const [typed, setTyped] = useState('');
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [unread, setUnread] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [said, setSaid] = useState('');
    const reads = useRef(0);
    const list = useRef<HTMLUListElement>(null);
    const filter = useRef<HTMLFormElement>(null);

    // Only the newest read counts: an older one may answer after it.
    const read = useCallback(async () => {
        const mine = ++reads.current;
        const answered = await client.list(whose, search, page).catch(() => null);
        if (mine !== reads.current) return;
        setUnread(!answered);
        if (answered) setAnswer(answered);
    }, [client, whose, search, page]);
    /** Reads what is asked for by now, which can have changed while something else was being done. */
    const newest = useRef(read);
    useEffect(() => {
        newest.current = read;
        void read();
    }, [read]);
    // The button that opened the list is gone.
    useEffect(() => {
        if (open) filter.current?.querySelector('select')?.focus();
    }, [open]);
    useEffect(
        () => () => {
            reads.current += 1;
        },
        [],
    );

    const run = async (task: () => Promise<void>) => {
        setBusy(true);
        setError('');
        setSaid('');
        try {
            await task();
        } catch (reason) {
            setError(failure(reason));
        } finally {
            setBusy(false);
        }
    };
    const letIn = async (work: PrivateWork) => {
        const agreed = await confirm({
            message: sprintf(
                /* translators: 1: title of a book, 2: name of a person. */
                __(
                    'Open “%1$s”? %2$s will find your name among the people it is shared with.',
                    'free-library',
                ),
                work.title,
                work.owner?.name ?? '',
            ),
            confirmLabel: __('Let me in', 'free-library'),
        });
        if (!agreed) return;
        await run(async () => {
            const now = await client.letIn(work.id);
            setAnswer(
                (before) =>
                    before && {
                        ...before,
                        works: before.works.map((each) => (each.id === now.id ? now : each)),
                    },
            );
            // A list that was asked for before this would say otherwise.
            void newest.current();
            // The link takes the place of the button that was pressed.
            window.requestAnimationFrame(() =>
                list.current?.querySelector<HTMLElement>(`[data-open="${now.id}"]`)?.focus(),
            );
        });
    };
    const takeOver = async () => {
        const agreed = await confirm({
            message: __(
                'Take over what these accounts left? It stays private, and you can open, share or delete it from then on.',
                'free-library',
            ),
            confirmLabel: __('Take it over', 'free-library'),
        });
        if (!agreed) return;
        await run(async () => {
            const taken = await client.takeOver(me);
            await newest.current();
            setSaid(
                sprintf(
                    /* translators: %s: what was taken over, such as "3 private items". */
                    __('Yours now: %s.', 'free-library'),
                    leftSentence(taken),
                ),
            );
        });
    };

    const left = answer ? leftSentence(answer.without_owner) : '';
    const kept = answer?.owners.reduce((sum, owner) => sum + owner.works, 0) ?? 0;
    const pages = answer ? Math.ceil(answer.total / answer.per_page) : 1;
    return (
        <section aria-labelledby={`${id}-title`}>
            <h3 id={`${id}-title`} className="m-0 text-lg font-bold fl-text-text">
                {__('Kept private', 'free-library')}
            </h3>
            <p className="m-0 mt-2 max-w-2xl text-sm leading-relaxed fl-text-muted">
                {__(
                    'What people keep to themselves is in nobody else’s catalogue, yours included. Here you can see titles and owners, and let yourself in where you have to.',
                    'free-library',
                )}
            </p>
            {left && (
                <div className="mt-4 max-w-2xl rounded fl-bg-info-surface p-4 text-sm fl-text-text">
                    <p className="m-0">
                        {sprintf(
                            /* translators: %s: what is left, such as "3 private items and 1 private collection". */
                            __(
                                'Accounts that are gone have left %s. Nobody can open them until somebody takes them over.',
                                'free-library',
                            ),
                            left,
                        )}
                    </p>
                    <button
                        type="button"
                        disabled={busy}
                        className={`${secondaryButtonClass} mt-3`}
                        onClick={() => void takeOver()}
                    >
                        {__('Take them over', 'free-library')}
                    </button>
                </div>
            )}
            {unread && (
                <p role="alert" className="m-0 mt-3 text-sm fl-text-danger">
                    {__('This could not be read just now.', 'free-library')}
                    <button type="button" className={quietButtonClass} onClick={() => void read()}>
                        {__('Try again', 'free-library')}
                    </button>
                </p>
            )}
            {!answer && !unread && <LoadingStatus label={__('Loading…', 'free-library')} />}
            {answer && !open && (
                <p className="m-0 mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm fl-text-text">
                    {kept > 0
                        ? leftSentence({ works: kept, collections: 0 })
                        : !left && __('Nobody keeps anything private yet.', 'free-library')}
                    {(kept > 0 || answer.without_owner.works > 0) && (
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            onClick={() => setOpen(true)}
                        >
                            {__('Show the titles', 'free-library')}
                        </button>
                    )}
                </p>
            )}
            {answer && open && (
                <>
                    <form
                        ref={filter}
                        className="mt-4 flex max-w-3xl flex-wrap items-center gap-2"
                        role="search"
                        onSubmit={(event) => {
                            event.preventDefault();
                            setPage(1);
                            setSearch(typed.trim());
                        }}
                    >
                        <SelectField
                            aria-label={__('Whose', 'free-library')}
                            shellClassName="sm:max-w-60"
                            className="min-h-[44px]"
                            value={String(whose)}
                            onChange={({ target: { value } }) => {
                                setPage(1);
                                setWhose(
                                    value === 'all' || value === 'nobody' ? value : Number(value),
                                );
                            }}
                        >
                            <option value="all">{__("Everybody's", 'free-library')}</option>
                            {answer.owners.map((owner) => (
                                <option key={owner.id} value={owner.id}>
                                    {`${owner.name} (${count(owner.works)})`}
                                </option>
                            ))}
                            {(answer.without_owner.works > 0 || whose === 'nobody') && (
                                <option value="nobody">
                                    {__('Of accounts that are gone', 'free-library')}
                                </option>
                            )}
                        </SelectField>
                        <SearchField
                            shellClassName="min-w-0 flex-1 basis-60"
                            inputClassName={inputClass}
                            value={typed}
                            onChange={(event) => setTyped(event.target.value)}
                            aria-label={__('Title', 'free-library')}
                        />
                        <button type="submit" className={secondaryButtonClass}>
                            {__('Search', 'free-library')}
                        </button>
                    </form>
                    {answer.works.length ? (
                        <ul ref={list} className="m-0 mt-2 list-none divide-y fl-border-border p-0">
                            {answer.works.map((work) => (
                                <li
                                    key={work.id}
                                    className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3"
                                >
                                    <span className="min-w-0 flex-1 basis-48 break-words">
                                        <span
                                            className="block font-semibold fl-text-text"
                                            dir="auto"
                                        >
                                            {work.title}
                                        </span>
                                        <span className="mt-0.5 block text-sm fl-text-muted">
                                            {aboutWork(work)}
                                        </span>
                                    </span>
                                    {work.slug !== null ? (
                                        <Link
                                            data-open={work.id}
                                            to={itemPath(work.slug)}
                                            className={quietButtonClass}
                                            aria-label={sprintf(
                                                /* translators: %s: title of a book. */
                                                __('Open %s', 'free-library'),
                                                work.title,
                                            )}
                                        >
                                            {__('Open', 'free-library')}
                                        </Link>
                                    ) : (
                                        work.owner &&
                                        !work.draft && (
                                            <button
                                                type="button"
                                                disabled={busy}
                                                className={quietButtonClass}
                                                aria-label={sprintf(
                                                    /* translators: %s: title of a book. */
                                                    __('Let me into %s', 'free-library'),
                                                    work.title,
                                                )}
                                                onClick={() => void letIn(work)}
                                            >
                                                {__('Let me in', 'free-library')}
                                            </button>
                                        )
                                    )}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="m-0 mt-3 text-sm fl-text-muted">
                            {__('Nothing here.', 'free-library')}
                        </p>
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
                </>
            )}
            {error && (
                <p role="alert" className="m-0 mt-3 text-sm fl-text-danger">
                    {error}
                </p>
            )}
            <p role="status" className="m-0 mt-2 text-sm fl-text-muted">
                {said}
            </p>
        </section>
    );
}
