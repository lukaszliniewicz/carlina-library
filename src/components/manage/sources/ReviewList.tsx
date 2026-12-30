/**
 * The works that the scans of one source propose: a page of rows with filters and a
 * search, all of it in the address, and decisions about one row, several or all of them.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { MutableRefObject } from 'react';
import { Link } from 'react-router-dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { useSettings } from '../../../contexts/SettingsContext';
import FilterChip from '../../ui/FilterChip';
import { LoadingStatus } from '../../ui/LoadingStatus';
import SearchField from '../../ui/SearchField';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { CheckRuns } from './CheckRuns';
import { Pages } from './Pages';
import { ProposalEdit } from './ProposalEdit';
import { ProposalRow } from './ProposalRow';
import {
    PER_PAGE,
    type Decision,
    type Proposal,
    type ProposalAction,
    type ProposalEdits,
    type ProposalsClient,
    type ProposalsPage,
} from './proposalsClient';
import { doneSentence, filterLabel, isDraft } from './proposalWords';
import { REVIEW_FILTERS, type ReviewPlace } from './reviewPlace';
import { count, errorSentence } from './sourceWords';
import type { Owner } from './sourcesClient';
import { SourcesError } from './sourcesTransport';
import { becomesSentence } from './WhoseBooks';

/** How often works on their way in or out are looked at again. */
const MOVING_MS = 3000;

interface Props {
    client: ProposalsClient;
    place: ReviewPlace;
    /** The name of the source. */
    label: string;
    /** Whose private books they become; null when they are everybody's. */
    owner?: Owner | null;
    /** Whether the works come from a list and so have no files. */
    imported?: boolean;
    /** An address within this tab, for links. */
    addressOf: (place: ReviewPlace | null) => string;
    go: (place: ReviewPlace) => void;
    leaveGuard?: MutableRefObject<(() => Promise<boolean>) | null> | undefined;
    onDirtyChange?: ((dirty: boolean) => void) | undefined;
}

export function ReviewList({
    client,
    place,
    label,
    owner = null,
    imported = false,
    addressOf,
    go,
    leaveGuard,
    onDirtyChange,
}: Props) {
    const { confirm } = useNotifications();
    const {
        catalogue_visibility: catalogueVisibility,
        own_use: ownUse,
        user_id: me,
    } = useSettings();
    /** The last answer, and which address it answers. */
    const [list, setList] = useState<(ProposalsPage & { at: string }) | null>(null);
    const [error, setError] = useState('');
    const [reading, setReading] = useState(true);
    const [attempt, setAttempt] = useState(0);
    const [search, setSearch] = useState(place.q);
    const [ticked, setTicked] = useState<ReadonlySet<string>>(new Set());
    const [everything, setEverything] = useState(false);
    const [editing, setEditing] = useState<string | null>(null);
    const [editError, setEditError] = useState('');
    const [working, setWorking] = useState(false);
    const [said, setSaid] = useState('');
    const dirty = useRef(false);
    /** The sentence about works that were on their way when it was said. */
    const underway = useRef('');
    /** The way back from an emptied page keeps the sentence about what emptied it. */
    const redirected = useRef(false);
    /** Source, filter and search of the page before this one. */
    const asked = useRef('');
    const status = useRef<HTMLParagraphElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const holder = useRef<HTMLUListElement>(null);
    const { source, filter, q, page } = place;
    const at = JSON.stringify([source, filter, q, page]);

    useEffect(() => setSearch(q), [q]);
    useEffect(() => {
        let live = true;
        setReading(true);
        setError('');
        client.page({ source, filter, q, page }).then(
            (answer) => {
                if (!live) return;
                setList({ ...answer, at });
                setReading(false);
            },
            (reason: unknown) => {
                if (!live) return;
                setError(errorSentence(reason));
                setReading(false);
            },
        );
        return () => {
            live = false;
        };
    }, [client, source, filter, q, page, at, attempt]);
    // A page that was turned is read from its top. A filter or a search leaves the reader where they are.
    useEffect(() => {
        const answers = JSON.stringify([source, filter, q]);
        if (!redirected.current && ['', answers].includes(asked.current)) heading.current?.focus();
        asked.current = answers;
    }, [source, filter, q, page]);
    // What was chosen belongs to the page it was chosen on.
    useEffect(() => {
        setTicked(new Set());
        setEverything(false);
        setEditing(null);
        if (!redirected.current) setSaid('');
        redirected.current = false;
    }, [source, filter, q, page]);

    const onDirty = useCallback(
        (value: boolean) => {
            dirty.current = value;
            onDirtyChange?.(value);
        },
        [onDirtyChange],
    );
    const mayLeave = useCallback(
        async () =>
            !dirty.current ||
            confirm({
                message: __('Leave without saving your corrections?', 'free-library'),
                confirmLabel: __('Discard them', 'free-library'),
            }),
        [confirm],
    );
    useEffect(() => {
        if (!leaveGuard) return undefined;
        leaveGuard.current = mayLeave;
        return () => {
            leaveGuard.current = null;
        };
    }, [leaveGuard, mayLeave]);

    const rows = list?.rows ?? [];
    const total = list?.total ?? 0;
    const pages = Math.max(1, Math.ceil(total / PER_PAGE));
    // Deciding everything on the last page leaves nothing there.
    const beyond = list?.at === at && page > pages;
    // The rows of the address before this one stay in sight, out of use, until the answer comes.
    const busy = working || (list !== null && list.at !== at);
    useEffect(() => {
        if (!beyond) return;
        redirected.current = true;
        go({ source, filter, q, page: pages });
    }, [beyond, go, source, filter, q, pages]);

    const chosen = rows.filter((row) => ticked.has(row.id));
    const wholePage = rows.length > 0 && chosen.length === rows.length;
    const number = everything ? total : chosen.length;
    const oneFolder =
        !imported &&
        !everything &&
        chosen.length > 1 &&
        chosen.every(
            (row) =>
                row.state === 'open' &&
                row.kind !== 'new_version' &&
                row.folder !== null &&
                row.folder === chosen[0]?.folder,
        );

    const visit = async (next: ReviewPlace) => {
        if (await mayLeave()) go(next);
    };
    const tick = (row: Proposal) =>
        setTicked((before) => {
            const next = new Set(before);
            if (!next.delete(row.id)) next.add(row.id);
            return next;
        });
    const clear = () => {
        setTicked(new Set());
        setEverything(false);
    };
    const tell = (sentence: string) => {
        setSaid(sentence);
        window.requestAnimationFrame(() => status.current?.focus());
    };

    /** Do something to rows, then show the list as it is now. */
    const work = async (task: () => Promise<string>) => {
        // The work being corrected may be among them, and its row is about to be replaced.
        if (!(await mayLeave())) return;
        setEditing(null);
        setWorking(true);
        try {
            tell(await task());
        } catch (reason) {
            tell(errorSentence(reason));
        } finally {
            clear();
            setWorking(false);
            setAttempt((value) => value + 1);
        }
    };

    const decide = (action: Decision, these: Proposal[] = chosen, all = everything) =>
        work(async () => {
            if (!list) return '';
            const finish = (done: number, changed: number, waiting: number) => {
                const sentence = doneSentence(action, done, changed, waiting);
                if (waiting || ['accept', 'add', 'take_back'].includes(action))
                    underway.current = sentence;
                return sentence;
            };
            if (!all) {
                const answer = await client.decide(action, these);
                return finish(answer.done, answer.changed_count, answer.waiting);
            }
            let done = 0;
            let changed = 0;
            let waiting = 0;
            let more = true;
            while (more) {
                let answer;
                try {
                    answer = await client.decideAll(action, place, list.up_to_id);
                } catch (reason) {
                    if (!done) throw reason;
                    return `${doneSentence(action, done, changed, waiting)} ${errorSentence(reason)}`;
                }
                done += answer.done;
                changed = answer.changed_count;
                waiting = answer.waiting;
                // An answer that took nothing would repeat itself for ever.
                more = answer.more && answer.done > 0;
                if (more) setSaid(doneSentence(action, done, 0));
            }
            return finish(done, changed, waiting);
        });

    const closeEdit = (id: string) => {
        setEditing(null);
        setEditError('');
        window.requestAnimationFrame(() =>
            holder.current?.querySelector<HTMLElement>(`#fl-edit-${id}`)?.focus(),
        );
    };
    const save = async (row: Proposal, edits: ProposalEdits) => {
        setWorking(true);
        setEditError('');
        try {
            const answer = await client.edit(row, edits);
            const saved = answer.rows.find((each) => each.id === row.id);
            setList(
                (before) =>
                    before && {
                        ...before,
                        rows: before.rows.map((each) => (each.id === row.id && saved) || each),
                    },
            );
            closeEdit(row.id);
        } catch (reason) {
            if (reason instanceof SourcesError && reason.code === 'source_saved_not_read') {
                closeEdit(row.id);
                setSaid(errorSentence(reason));
                setAttempt((value) => value + 1);
            } else setEditError(errorSentence(reason));
        } finally {
            setWorking(false);
        }
    };

    /** Works on their way in or out are looked at again until they have arrived. */
    const adding = list?.adding ?? 0;
    const moving = adding > 0 || rows.some(({ draft }) => draft?.state === 'taking_back');
    useEffect(() => {
        if (!moving || reading || working || error) return undefined;
        const timer = window.setTimeout(() => setAttempt((value) => value + 1), MOVING_MS);
        return () => window.clearTimeout(timer);
    }, [moving, reading, working, error]);
    // That they are on their way is no longer true once they have arrived.
    useEffect(() => {
        if (!moving) return undefined;
        return () => setSaid((before) => (before === underway.current ? '' : before));
    }, [moving]);

    const audience = owner
        ? becomesSentence(owner, me)
        : catalogueVisibility === 'public'
          ? __('Everybody can then find them in the catalogue.', 'free-library')
          : __(
                'They are then in the catalogue, for everybody with an account here.',
                'free-library',
            );
    // One's own library has nobody to look over a draft; elsewhere somebody reads a work before others see it.
    const straight = ownUse || owner !== null;
    const inOrder = (add: JSX.Element, asDrafts: JSX.Element) =>
        straight ? [add, asDrafts] : [asDrafts, add];
    const addThese = async (how: 'accept' | 'add', all = everything) => {
        const many = all ? total : number;
        const drafted = how === 'accept';
        const question = drafted
            ? owner
                ? /* translators: %s: number of works. */
                  _n(
                      'Add %s work as a draft? You can take it back.',
                      'Add %s works as drafts? You can take them back.',
                      many,
                      'free-library',
                  )
                : /* translators: %s: number of works. */
                  _n(
                      'Add %s work as a draft? Only people who look after the Library see it until it is published, and you can take it back.',
                      'Add %s works as drafts? Only people who look after the Library see them until they are published, and you can take them back.',
                      many,
                      'free-library',
                  )
            : /* translators: %s: number of works. */
              _n(
                  'Add %s work to the catalogue?',
                  'Add %s works to the catalogue?',
                  many,
                  'free-library',
              );
        const sure =
            !all ||
            (await confirm({
                message: [
                    sprintf(question, count(many)),
                    ...(drafted
                        ? owner
                            ? [audience]
                            : []
                        : [
                              audience,
                              __(
                                  'Only drafts can be taken back together, so look through the list first if you are not sure of it.',
                                  'free-library',
                              ),
                          ]),
                ].join(' '),
                confirmLabel: __('Add them', 'free-library'),
            }));
        if (sure) await decide(how, chosen, all);
    };
    const takeBack = async () => {
        const sure = await confirm({
            message: `${sprintf(
                /* translators: %s: number of works. */
                _n(
                    'Take back %s work? Its draft is deleted, unless somebody has worked on it.',
                    'Take back %s works? Their drafts are deleted, except those that somebody has worked on.',
                    number,
                    'free-library',
                ),
                count(number),
            )}${imported ? '' : ` ${__('The files stay where they are.', 'free-library')}`}`,
            confirmLabel: __('Take back', 'free-library'),
        });
        if (sure) await decide('take_back');
    };
    const drafts = chosen.filter(isDraft);
    const publish = async (all = everything) => {
        const many = all ? (list?.counts.drafts ?? 0) : drafts.length;
        const question = sprintf(
            /* translators: %s: number of works. */
            _n('Publish %s work?', 'Publish %s works?', many, 'free-library'),
            count(many),
        );
        const sure = await confirm({
            message: `${question} ${audience}`,
            confirmLabel: __('Publish', 'free-library'),
        });
        if (sure) await decide('publish', drafts, all);
    };
    const ofAdded = filter === 'added' || filter === 'drafts';
    // A copy is never added, and an item that exists is doubled only by naming the work.
    const addable = everything
        ? filter !== 'copies' && filter !== 'in_library'
        : chosen.some((row) => row.kind !== 'duplicate_file');

    // The works of a list have no copies, and most libraries have no agent or other formats.
    const offered = (each: ReviewPlace['filter']) =>
        !(each === 'copies' && imported) &&
        !(
            (each === 'by_agent' || each === 'drafts' || each === 'other_format') &&
            filter !== each &&
            !list?.counts[each]
        );

    const action = (name: ProposalAction, text: string, className: string) => (
        <button
            type="button"
            className={className}
            disabled={working}
            onClick={() => void decide(name)}
        >
            {text}
        </button>
    );

    return (
        <section aria-labelledby="fl-review-works">
            <Link to={addressOf(null)} className="text-sm font-bold fl-text-link">
                {__('All sources', 'free-library')}
            </Link>
            <h2
                id="fl-review-works"
                ref={heading}
                tabIndex={-1}
                className="m-0 mt-2 scroll-mt-20 text-xl font-bold break-words fl-text-text"
            >
                {label}
            </h2>
            {owner?.name && (
                <p className="m-0 mt-1 max-w-2xl text-sm fl-text-muted">
                    {becomesSentence(owner, me)}
                </p>
            )}

            <div className="mt-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                <div
                    role="group"
                    aria-label={__('Show', 'free-library')}
                    className="flex flex-wrap gap-2"
                >
                    {REVIEW_FILTERS.filter(offered).map((each) => (
                        <FilterChip
                            key={each}
                            pressed={filter === each}
                            count={list?.counts[each]}
                            onClick={() => void visit({ source, filter: each, q, page: 1 })}
                        >
                            {filterLabel(each)}
                        </FilterChip>
                    ))}
                </div>
                <form
                    role="search"
                    className="flex max-w-md flex-1 basis-72 items-center gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void visit({ source, filter, q: search.trim(), page: 1 });
                    }}
                >
                    <SearchField
                        type="search"
                        maxLength={100}
                        value={search}
                        aria-label={
                            imported
                                ? __('Search titles and authors', 'free-library')
                                : __('Search titles, authors and files', 'free-library')
                        }
                        placeholder={
                            imported
                                ? __('Title or author', 'free-library')
                                : __('Title, author or file', 'free-library')
                        }
                        shellClassName="min-w-0 flex-1"
                        inputClassName="rounded-md border px-3 py-2 text-sm fl-border-control-border fl-bg-surface fl-text-text"
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <button type="submit" className={secondaryButtonClass}>
                        {__('Search', 'free-library')}
                    </button>
                </form>
            </div>

            <p
                ref={status}
                role="status"
                tabIndex={-1}
                className={`m-0 text-sm fl-text-text ${said ? 'mt-4' : ''}`}
            >
                {said}
            </p>
            {adding > 0 && (
                <p className="m-0 mt-2 text-sm fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of works. */
                        _n(
                            '%s work is still on its way. You can leave this page.',
                            '%s works are still on their way. You can leave this page.',
                            adding,
                            'free-library',
                        ),
                        count(adding),
                    )}
                </p>
            )}
            {error && (
                <p role="alert" className="m-0 mt-4 text-sm fl-text-danger">
                    {error}{' '}
                    <button
                        type="button"
                        className="font-bold underline"
                        onClick={() => setAttempt((value) => value + 1)}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </p>
            )}
            {filter === 'by_agent' && (
                <CheckRuns
                    client={client.checks}
                    source={source}
                    disabled={busy}
                    giveUp={async () => {
                        if (!(await mayLeave())) return false;
                        setEditing(null);
                        setEditError('');
                        return true;
                    }}
                    onWorking={(now) => {
                        setWorking(now);
                        // Also after a failure: a part may have been taken back.
                        if (!now) setAttempt((value) => value + 1);
                    }}
                    onUndone={tell}
                />
            )}
            {!list && !error && <LoadingStatus label={__('Loading works…', 'free-library')} />}
            {list && !error && !rows.length && !beyond && (
                <p className="m-0 mt-6 text-sm fl-text-muted">
                    {q
                        ? __('Nothing here matches your search.', 'free-library')
                        : filter === 'to_review'
                          ? __('Nothing left to review.', 'free-library')
                          : __('Nothing here.', 'free-library')}
                </p>
            )}

            {rows.length > 0 && !error && (
                <>
                    <div className="mt-4 flex min-h-[44px] flex-wrap items-center gap-x-5 gap-y-1 text-sm">
                        <label
                            htmlFor="fl-tick-page"
                            className="inline-flex cursor-pointer items-center gap-3 fl-text-text"
                        >
                            <input
                                id="fl-tick-page"
                                type="checkbox"
                                checked={wholePage || everything}
                                disabled={busy}
                                onChange={() =>
                                    wholePage || everything
                                        ? clear()
                                        : setTicked(new Set(rows.map((row) => row.id)))
                                }
                            />
                            {sprintf(
                                /* translators: %s: number of works. */
                                _n(
                                    'Select the %s work on this page',
                                    'Select the %s works on this page',
                                    rows.length,
                                    'free-library',
                                ),
                                count(rows.length),
                            )}
                        </label>
                        {wholePage && !everything && total > rows.length && (
                            <button
                                type="button"
                                className="font-bold fl-text-link"
                                disabled={working}
                                onClick={() => setEverything(true)}
                            >
                                {sprintf(
                                    /* translators: %s: number of works. */
                                    __('Select all %s in this list', 'free-library'),
                                    count(total),
                                )}
                            </button>
                        )}
                        {filter === 'to_review' && number === 0 && total > 1 && (
                            <div className="ms-auto flex flex-wrap gap-2 py-2">
                                {inOrder(
                                    <button
                                        key="add"
                                        type="button"
                                        className={
                                            straight ? primaryButtonClass : secondaryButtonClass
                                        }
                                        disabled={busy}
                                        onClick={() => void addThese('add', true)}
                                    >
                                        {sprintf(
                                            /* translators: %s: number of works, two or more. */
                                            __('Add all %s to the catalogue', 'free-library'),
                                            count(total),
                                        )}
                                    </button>,
                                    <button
                                        key="accept"
                                        type="button"
                                        className={
                                            straight ? secondaryButtonClass : primaryButtonClass
                                        }
                                        disabled={busy}
                                        onClick={() => void addThese('accept', true)}
                                    >
                                        {sprintf(
                                            /* translators: %s: number of works, two or more. */
                                            __('Add all %s as drafts', 'free-library'),
                                            count(total),
                                        )}
                                    </button>,
                                )}
                            </div>
                        )}
                        {ofAdded && number === 0 && (list?.counts.drafts ?? 0) > 1 && (
                            <button
                                type="button"
                                className={`${primaryButtonClass} my-2 ms-auto`}
                                disabled={busy}
                                onClick={() => void publish(true)}
                            >
                                {sprintf(
                                    /* translators: %s: number of drafts, two or more. */
                                    __('Publish all %s drafts', 'free-library'),
                                    count(list?.counts.drafts ?? 0),
                                )}
                            </button>
                        )}
                    </div>
                    <ul
                        ref={holder}
                        aria-busy={reading || working}
                        className={`${list?.at === at ? '' : 'opacity-60 '}m-0 list-none divide-y divide-fl-border-border border-y p-0 fl-border-border`}
                    >
                        {rows.map((row) => (
                            <li key={row.id} className="py-4">
                                {editing === row.id ? (
                                    <ProposalEdit
                                        row={row}
                                        saving={working}
                                        error={editError}
                                        onDirty={onDirty}
                                        onSave={(opened, edits) => void save(opened, edits)}
                                        onClose={() =>
                                            void mayLeave().then((yes) => yes && closeEdit(row.id))
                                        }
                                    />
                                ) : (
                                    <ProposalRow
                                        row={row}
                                        coverUrl={client.coverUrl(row)}
                                        ticked={ticked.has(row.id)}
                                        locked={everything}
                                        working={busy}
                                        onTick={tick}
                                        onEdit={() =>
                                            void mayLeave().then((yes) => {
                                                if (!yes) return;
                                                setEditError('');
                                                setEditing(row.id);
                                            })
                                        }
                                        onAttach={(_row, itemId) =>
                                            void work(async () => {
                                                const answer = await client.attach(row, itemId);
                                                return doneSentence(
                                                    'accept',
                                                    answer.done,
                                                    answer.changed_count,
                                                );
                                            })
                                        }
                                        onUncheck={() =>
                                            void work(async () => {
                                                await client.edit(row, row.checked?.back ?? {});
                                                return __(
                                                    'The details are as they were.',
                                                    'free-library',
                                                );
                                            })
                                        }
                                        onSplit={() =>
                                            void work(async () => {
                                                await client.split(row);
                                                return __(
                                                    'Each file is a work of its own now.',
                                                    'free-library',
                                                );
                                            })
                                        }
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                </>
            )}

            {number > 0 && (
                <div
                    role="region"
                    aria-label={__('Selected works', 'free-library')}
                    className="sticky bottom-0 z-10 flex flex-wrap items-center gap-3 border-t py-3 fl-border-border fl-bg-surface"
                >
                    <p aria-live="polite" className="m-0 me-2 text-sm font-bold fl-text-text">
                        {sprintf(
                            /* translators: %s: number of works. */
                            _n('%s selected', '%s selected', number, 'free-library'),
                            count(number),
                        )}
                    </p>
                    {filter === 'skipped' &&
                        action('restore', __('Put back', 'free-library'), primaryButtonClass)}
                    {ofAdded && (everything || drafts.length > 0) && (
                        <button
                            type="button"
                            className={primaryButtonClass}
                            disabled={working}
                            onClick={() => void publish()}
                        >
                            {__('Publish', 'free-library')}
                        </button>
                    )}
                    {ofAdded && (
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            disabled={working}
                            onClick={() => void takeBack()}
                        >
                            {__('Take back', 'free-library')}
                        </button>
                    )}
                    {filter !== 'skipped' && !ofAdded && (
                        <>
                            {addable && (
                                <>
                                    {inOrder(
                                        <button
                                            key="add"
                                            type="button"
                                            className={
                                                straight ? primaryButtonClass : secondaryButtonClass
                                            }
                                            disabled={working}
                                            onClick={() => void addThese('add')}
                                        >
                                            {__('Add to the catalogue', 'free-library')}
                                        </button>,
                                        <button
                                            key="accept"
                                            type="button"
                                            className={
                                                straight ? secondaryButtonClass : primaryButtonClass
                                            }
                                            disabled={working}
                                            onClick={() => void addThese('accept')}
                                        >
                                            {__('Add as drafts', 'free-library')}
                                        </button>,
                                    )}
                                </>
                            )}
                            {action('skip', __('Skip', 'free-library'), secondaryButtonClass)}
                            {!imported &&
                                action(
                                    'ignore',
                                    __('Always ignore', 'free-library'),
                                    secondaryButtonClass,
                                )}
                        </>
                    )}
                    {oneFolder && (
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            disabled={working}
                            onClick={() =>
                                void work(async () => {
                                    await client.merge(chosen);
                                    return __('They are one work now.', 'free-library');
                                })
                            }
                        >
                            {__('Put together', 'free-library')}
                        </button>
                    )}
                    <button
                        type="button"
                        className={quietButtonClass}
                        disabled={working}
                        onClick={clear}
                    >
                        {__('Clear', 'free-library')}
                    </button>
                </div>
            )}

            {!beyond && (
                <Pages
                    page={page}
                    pages={pages}
                    addressOf={(next) => addressOf({ source, filter, q, page: next })}
                />
            )}
        </section>
    );
}
