/**
 * One page of the queue (anatomy 3.2 to 3.4 and 3.7): filters with their counts, the
 * search, rows of text, and, for staff and editors, "Looks right" for several rows.
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { codeOf } from './reviewClient';
import { confirmBody, confirmable } from './reviewCalls';
import { addCounts, entryFor, useReview } from './reviewContext';
import {
    Button,
    Failure,
    Filters,
    Loading,
    Meta,
    Notice,
    Pager,
    ViewLink,
    ViewTitle,
    itemFacts,
    sameText,
    webHref,
} from './reviewParts';
import type { QueuePlace, ReviewView } from './reviewRoute';
import { ReviewHeader } from './ReviewStart';
import type { ConfirmResult, ItemsPage, ReviewFilter } from './reviewTypes';
import { failureWords, n, own, word } from './reviewWords';
import { useRootScrollPadding } from './useRootScrollPadding';

const PER_PAGE = 25;
/** The queues that hold work still to do: empty, they say there is nothing left. */
const WORK: (ReviewFilter | null)[] = ['to_review', 'source_changed', 'missing', 'submitted'];

/** A row's result after "Looks right" on several rows. */
function resultWords(result: ConfirmResult): string {
    if (result.result === 'confirmed') return word('Confirmed');
    return failureWords(result.error?.code || '');
}

export function ReviewQueue({ language, place }: { language: string; place: QueuePlace }) {
    const { client, summary, status, go, refresh } = useReview();
    const entry = entryFor(summary, language);
    const [list, setList] = useState<{
        ready: boolean;
        error: string | null;
        page: ItemsPage | null;
    }>({ ready: false, error: null, page: null });
    const [attempt, setAttempt] = useState(0);
    const [search, setSearch] = useState(place.q);
    const [selected, setSelected] = useState<Set<string>>(() => new Set());
    const [results, setResults] = useState<Record<string, ConfirmResult>>({});
    const [line, setLine] = useState(status);
    const [busy, setBusy] = useState(false);
    useRootScrollPadding(selected.size > 0, true);

    useEffect(() => {
        let live = true;
        setList({ ready: false, error: null, page: null });
        client
            .queue({
                language,
                filter: place.filter,
                kind: place.kind,
                search: place.q || null,
                page: place.page,
                per_page: PER_PAGE,
            })
            .then(
                (page) => live && setList({ ready: true, error: null, page }),
                (error: unknown) =>
                    live && setList({ ready: true, error: codeOf(error), page: null }),
            );
        return () => {
            live = false;
        };
    }, [client, language, place.filter, place.kind, place.q, place.page, attempt]);

    if (!entry) return <Failure code="review_forbidden" />;
    const kind = place.kind ? entry.kinds.find((each) => each.kind === place.kind) : null;
    if (place.kind && !kind) return <Failure code="review_forbidden" />;
    const counts = addCounts(kind ? [kind] : entry.kinds);
    const suggestions = summary.features.includes('suggestions');
    const filter = place.filter ?? 'all';
    const canTick = entry.role === 'staff' || entry.role === 'editor';
    const items = list.page?.items ?? [];
    const tickable = items.filter((row) => canTick && confirmable(row) && !results[row.ref]);
    const pages = Math.max(1, Math.ceil((list.page?.total ?? 0) / PER_PAGE));
    const here = (changes: Partial<QueuePlace>): ReviewView => ({
        name: 'queue',
        language,
        ...place,
        ...changes,
    });

    const toggle = (ref: string) =>
        setSelected((before) => {
            const next = new Set(before);
            if (next.has(ref)) next.delete(ref);
            else next.add(ref);
            return next;
        });

    async function confirmSelected() {
        const chosen = items.filter((row) => selected.has(row.ref));
        if (!chosen.length) return;
        setBusy(true);
        setLine(word('Saving…'));
        try {
            const answers = await client.confirm(confirmBody(language, chosen));
            const byRef: Record<string, ConfirmResult> = {};
            for (const result of answers) byRef[result.ref] = result;
            setResults(byRef);
            setSelected(new Set());
            const done = answers.filter((each) => each.result === 'confirmed').length;
            setLine(done ? word('Marked as right.') : '');
            refresh();
        } catch (error) {
            setLine(failureWords(codeOf(error)));
        } finally {
            setBusy(false);
        }
    }

    const rows = items.map((row) => {
        const result = results[row.ref];
        const label = row.title || row.source_title;
        const linked = row.opens === 'link';
        const open = linked ? webHref(row.open_url) : null;
        return (
            <li key={row.ref} className="iarf-review-row">
                {tickable.length > 0 && !tickable.includes(row) && (
                    <span className="iarf-review-row__check" aria-hidden="true" />
                )}
                {tickable.includes(row) && (
                    <label
                        className="iarf-review-row__check"
                        htmlFor={`fl-review-select-${row.ref}`}
                    >
                        <input
                            id={`fl-review-select-${row.ref}`}
                            type="checkbox"
                            className="iarf-review-row__select"
                            checked={selected.has(row.ref)}
                            onChange={() => toggle(row.ref)}
                        />
                        <span className="iarf-review-sr">{word('Select %s', label)}</span>
                    </label>
                )}
                <div className="iarf-review-row__text">
                    {linked ? (
                        <span
                            className="iarf-review-row__title"
                            lang={row.title ? language : undefined}
                        >
                            {label}
                        </span>
                    ) : (
                        <ViewLink
                            className="iarf-review-row__title"
                            to={{ name: 'item', language, ref: row.ref, ...place }}
                            {...(row.title ? { lang: language } : {})}
                        >
                            {label}
                        </ViewLink>
                    )}
                    {row.title && !sameText(row.title, row.source_title) && (
                        <span className="iarf-review-row__source">
                            <span className="iarf-review-sr">
                                {__('Source title', 'free-library')}:{' '}
                            </span>
                            {row.source_title}
                        </span>
                    )}
                    <Meta>
                        {[
                            ...itemFacts(row, suggestions),
                            result ? (
                                <span
                                    key="result"
                                    className={`iarf-review-result iarf-review-result--${result.result === 'confirmed' ? 'confirmed' : 'refused'}`}
                                >
                                    {resultWords(result)}
                                </span>
                            ) : null,
                        ]}
                    </Meta>
                    {linked && <span className="iarf-review-row__meta">{own.courseLine()}</span>}
                </div>
                {open && (
                    <div className="iarf-review-row__action">
                        <a className="iarf-review-button" href={open}>
                            {word('Open')}
                            <span className="iarf-review-sr"> {word('Opens another screen')}</span>
                        </a>
                    </div>
                )}
            </li>
        );
    });

    return (
        <>
            <p className="fl-review-back">
                <ViewLink className="iarf-review-item__back" to={{ name: 'start', language }}>
                    {word('Back to %s', word('Translations'))}
                </ViewLink>
            </p>
            <ReviewHeader
                language={language}
                viewFor={(tag) => ({ name: 'queue', language: tag, ...place, page: 1 })}
            />
            <section className="iarf-review-section" aria-labelledby="fl-review-queue">
                <ViewTitle className="iarf-review-section__title" id="fl-review-queue">
                    {kind ? kind.label : summary.label || word('Translations')}
                </ViewTitle>
                <Filters
                    counts={counts}
                    current={filter}
                    suggestions={suggestions}
                    viewFor={(next) => here({ filter: next, page: 1 })}
                />
                <form
                    className="iarf-review-search"
                    role="search"
                    onSubmit={(event) => {
                        event.preventDefault();
                        void go(here({ q: search.trim().slice(0, 100), page: 1 }));
                    }}
                >
                    <label className="iarf-review-sr" htmlFor="fl-review-search">
                        {word('Search titles')}
                    </label>
                    <input
                        className="iarf-review-input"
                        id="fl-review-search"
                        type="search"
                        maxLength={100}
                        placeholder={word('Search titles')}
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                    />
                    <button type="submit" className="iarf-review-button">
                        {word('Search')}
                    </button>
                </form>
                {line && !selected.size && (
                    <p className="iarf-review-status" role="status">
                        {line}
                    </p>
                )}
                <div
                    className="iarf-review-bulk"
                    role="region"
                    aria-label={word('Selected')}
                    hidden={!selected.size}
                >
                    <p className="iarf-review-status" aria-live="polite">
                        {n('%d selected', selected.size)}
                    </p>
                    <div className="iarf-review-bulk__buttons">
                        <Button kind="primary" disabled={busy} onClick={confirmSelected}>
                            {word('Looks right')}
                        </Button>
                        <Button kind="quiet" onClick={() => setSelected(new Set())}>
                            {word('Clear selection')}
                        </Button>
                    </div>
                </div>
                {!list.ready && <Loading />}
                {list.ready && list.error && (
                    <>
                        <Notice kind="error">
                            <p>
                                {list.error === 'malformed' || list.error === 'offline'
                                    ? own.loadFailed()
                                    : failureWords(list.error)}
                            </p>
                        </Notice>
                        <p>
                            <Button onClick={() => setAttempt((count) => count + 1)}>
                                {word('Try again')}
                            </Button>
                        </p>
                    </>
                )}
                {list.ready && !list.error && !rows.length && (
                    <p className="iarf-review-empty">
                        {place.q
                            ? word('Nothing matches your search.')
                            : WORK.includes(place.filter)
                              ? word('Nothing left to review.')
                              : word('Nothing here.')}
                    </p>
                )}
                {rows.length > 0 && <ul className="iarf-review-list">{rows}</ul>}
                {list.ready && (
                    <Pager page={place.page} pages={pages} viewFor={(page) => here({ page })} />
                )}
            </section>
        </>
    );
}
