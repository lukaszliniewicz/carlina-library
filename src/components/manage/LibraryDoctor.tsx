/**
 * Library Doctor (ADR-0205): what is missing in the catalogue or does not fit, worked out when
 * it is asked for. It changes nothing. Each finding leads to the place where a person puts it
 * right, and is gone when the list is read again.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { Link, useSearchParams } from 'react-router-dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { getLibraryUrl } from '../../utils/libraryAccess';
import { LoadingStatus } from '../ui/LoadingStatus';
import {
    createDoctorClient,
    type Findings,
    type Group,
    type Overview,
} from './doctor/doctorClient';
import { ItemFinding, PeopleFinding } from './doctor/FindingRow';
import { type DoctorQuery, doctorParams, readDoctorQuery } from './doctor/doctorPlace';
import { CHECKS, GROUPS } from './doctor/doctorWords';
import { Pages } from './sources/Pages';
import type { SessionSettings } from './sources/sourcesTransport';
import { count, errorSentence, moment } from './sources/sourceWords';

const ORDER: Group[] = ['broken', 'odd', 'missing'];

/** Read again when the person comes back to this page, as after putting something right beside it. */
function useReturn(back: () => void) {
    useEffect(() => {
        const seen = () => document.visibilityState === 'visible' && back();
        document.addEventListener('visibilitychange', seen);
        return () => document.removeEventListener('visibilitychange', seen);
    }, [back]);
}

export default function LibraryDoctor() {
    const settings = useSettings();
    const { rest_url: url, rest_nonce: nonce } = settings as unknown as SessionSettings;
    const client = useMemo(
        () => createDoctorClient({ rest_url: url, rest_nonce: nonce }),
        [url, nonce],
    );
    const [params, setParams] = useSearchParams();
    const query = readDoctorQuery(params);
    const { check, item, drafts, page } = query;
    const at = JSON.stringify([check, item, drafts, page]);
    const [overview, setOverview] = useState<{ at: string; answer: Overview } | null>(null);
    const [findings, setFindings] = useState<{ at: string; answer: Findings } | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const heading = useRef<HTMLHeadingElement>(null);
    /** The place that was shown before this one, to know one that a person has gone to. */
    const shown = useRef(at);
    const again = useCallback(() => setAttempt((value) => value + 1), []);
    useReturn(again);

    useEffect(() => {
        let live = true;
        const scope = { item, drafts };
        const fail = (reason: unknown) => {
            if (!live) return;
            // An older answer could say that all is in order.
            setFindings(null);
            setOverview(null);
            setError(errorSentence(reason));
        };
        if (check)
            client.findings(check, page, scope).then((answer) => {
                if (!live) return;
                setError('');
                setFindings({ at, answer });
            }, fail);
        else
            client.overview(scope).then((answer) => {
                if (!live) return;
                setError('');
                setOverview({ at, answer });
            }, fail);
        return () => {
            live = false;
        };
    }, [client, check, item, drafts, page, at, attempt]);
    useEffect(() => setError(''), [at]);

    const list = check && findings?.at === at ? findings.answer : null;
    const numbers = !check && overview?.at === at ? overview.answer : null;
    const ready = Boolean(list || numbers);
    useEffect(() => {
        if (!ready || shown.current === at) return;
        shown.current = at;
        heading.current?.focus();
    }, [ready, at]);

    const go = (next: DoctorQuery) => setParams((before) => doctorParams(before, next));
    const addressOf = (part: Partial<DoctorQuery>) =>
        `?${doctorParams(params, { ...query, page: 1, ...part }).toString()}`;
    // What was put right on the last page can leave an address beyond the end.
    const beyond = list !== null && page > Math.max(1, list.pages);
    const last = list ? Math.max(1, list.pages) : 1;
    useEffect(() => {
        if (beyond)
            setParams((before) => doctorParams(before, { check, item, drafts, page: last }), {
                replace: true,
            });
    }, [beyond, check, item, drafts, last, setParams]);

    const scope = item > 0 && (
        <p className="m-0 mt-3 text-sm fl-text-text">
            {__('Only one item and what is below it.', 'free-library')}{' '}
            <Link to={addressOf({ item: 0 })} className="font-bold fl-text-link">
                {__('Look at everything', 'free-library')}
            </Link>
        </p>
    );
    const draftsBox = (
        <label
            htmlFor="fl-doctor-drafts"
            className="mt-4 inline-flex min-h-[44px] items-center gap-2 text-sm fl-text-text"
        >
            <input
                id="fl-doctor-drafts"
                type="checkbox"
                checked={drafts}
                onChange={(event) => go({ ...query, page: 1, drafts: event.target.checked })}
            />
            {__('Also look at drafts', 'free-library')}
        </label>
    );
    const failed = error && (
        <p role="alert" className="m-0 mt-6 text-sm fl-text-danger">
            {error}{' '}
            <button type="button" className="font-bold underline" onClick={again}>
                {__('Try again', 'free-library')}
            </button>
        </p>
    );
    const partly = (complete: boolean) =>
        !complete && (
            <p role="status" className="m-0 mt-4 text-sm fl-text-text">
                {__(
                    'The Library is large, and the time ran out before everything was looked at. There may be more.',
                    'free-library',
                )}
            </p>
        );

    const filesUnseen = (
        <p className="m-0 mt-1 text-sm fl-text-muted">
            {__(
                'The stored files have not been looked through yet, so a missing file may not be listed here.',
                'free-library',
            )}
        </p>
    );

    if (check) {
        const { title, why } = CHECKS[check]();
        const filesAsOf = check === 'file_gone' && list?.files_as_of;
        return (
            <section aria-labelledby="fl-doctor-check">
                <Link to={addressOf({ check: null })} className="text-sm font-bold fl-text-link">
                    <span aria-hidden="true">← </span>
                    {__('All findings', 'free-library')}
                </Link>
                <h2
                    id="fl-doctor-check"
                    ref={heading}
                    tabIndex={-1}
                    className="m-0 mt-3 text-xl font-bold fl-text-text focus:outline-none"
                >
                    {title}
                    {list && (
                        <span className="font-normal tabular-nums fl-text-muted">{` ${count(list.total)}`}</span>
                    )}
                </h2>
                <p className="m-0 mt-1 max-w-2xl fl-text-muted">{why}</p>
                {filesAsOf && (
                    <p className="m-0 mt-1 text-sm fl-text-muted">
                        {sprintf(
                            /* translators: %s: date and time. */
                            __('The stored files were last looked through on %s.', 'free-library'),
                            moment(filesAsOf),
                        )}
                    </p>
                )}
                {check === 'file_gone' && list?.files_as_of === null && filesUnseen}
                {scope}
                <div>{draftsBox}</div>
                {failed}
                {!list && !error && (
                    <LoadingStatus label={__('Looking through the catalogue…', 'free-library')} />
                )}
                {list?.complete && list.total === 0 && (
                    <p role="status" className="m-0 mt-6 fl-text-text">
                        {__('Nothing found. All is in order here.', 'free-library')}
                    </p>
                )}
                {list && partly(list.complete)}
                {list && list.rows.length > 0 && (
                    <ul className="m-0 mt-4 max-w-4xl list-none border-t p-0 fl-border-border">
                        {list.rows.map((row) =>
                            'people' in row ? (
                                <PeopleFinding
                                    key={row.people.map(({ id }) => id).join('-')}
                                    row={row}
                                    authorsAddress={(search) =>
                                        getLibraryUrl(
                                            settings,
                                            `/manage?${new URLSearchParams({ tab: 'authors', q: search }).toString()}`,
                                        )
                                    }
                                />
                            ) : (
                                <ItemFinding
                                    key={row.item.id}
                                    row={row}
                                    check={check}
                                    parentAddress={item ? null : (id) => addressOf({ item: id })}
                                />
                            ),
                        )}
                    </ul>
                )}
                {list && (
                    <Pages
                        page={page}
                        pages={list.pages}
                        addressOf={(number) => addressOf({ page: number })}
                    />
                )}
            </section>
        );
    }

    const found = numbers?.checks.filter((each) => each.found > 0) ?? [];
    const fine = numbers?.checks.filter((each) => each.found === 0) ?? [];
    return (
        <section aria-labelledby="fl-doctor">
            <h2
                id="fl-doctor"
                ref={heading}
                tabIndex={-1}
                className="m-0 text-xl font-bold fl-text-text focus:outline-none"
            >
                {__('Library Doctor', 'free-library')}
            </h2>
            <p className="m-0 mt-1 max-w-2xl fl-text-muted">
                {__(
                    'What is missing in the catalogue or does not seem to fit. Library Doctor changes nothing: each finding leads to the place where you can put it right.',
                    'free-library',
                )}
            </p>
            {scope}
            <div>{draftsBox}</div>
            {failed}
            {!numbers && !error && (
                <LoadingStatus label={__('Looking through the catalogue…', 'free-library')} />
            )}
            {numbers && partly(numbers.complete)}
            {numbers?.files_as_of === null && filesUnseen}
            {numbers?.complete && found.length === 0 && (
                <p role="status" className="m-0 mt-6 fl-text-text">
                    {__('Nothing found. All is in order here.', 'free-library')}
                </p>
            )}
            {ORDER.map((group) => {
                const checks = found.filter((each) => each.group === group);
                if (!checks.length) return null;
                return (
                    <section
                        key={group}
                        aria-labelledby={`fl-doctor-${group}`}
                        className="mt-8 max-w-3xl"
                    >
                        <h3
                            id={`fl-doctor-${group}`}
                            className="m-0 border-b pb-2 text-base font-bold fl-border-border fl-text-text"
                        >
                            {GROUPS[group]()}
                        </h3>
                        <ul className="m-0 list-none p-0">
                            {checks.map((each) => {
                                const words = CHECKS[each.check]();
                                return (
                                    <li
                                        key={each.check}
                                        className="m-0 grid grid-cols-[3rem_minmax(0,1fr)] items-baseline gap-x-4 border-b py-3 fl-border-border"
                                    >
                                        <span
                                            aria-hidden="true"
                                            className="text-end text-lg font-bold tabular-nums fl-text-text"
                                        >
                                            {count(each.found)}
                                        </span>
                                        <div>
                                            <Link
                                                to={addressOf({ check: each.check })}
                                                className="font-bold fl-text-link"
                                            >
                                                {words.title}
                                                <span className="sr-only">
                                                    {': '}
                                                    {sprintf(
                                                        /* translators: %s: number of findings. */
                                                        _n(
                                                            '%s finding',
                                                            '%s findings',
                                                            each.found,
                                                            'free-library',
                                                        ),
                                                        count(each.found),
                                                    )}
                                                </span>
                                            </Link>
                                            <p className="m-0 mt-0.5 text-sm fl-text-muted">
                                                {words.why}
                                            </p>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                );
            })}
            {numbers && found.length > 0 && fine.length > 0 && (
                <details className="mt-8 max-w-3xl text-sm">
                    <summary className="cursor-pointer fl-text-link">
                        {sprintf(
                            /* translators: %s: number of checks. */
                            _n(
                                '%s check found nothing',
                                '%s checks found nothing',
                                fine.length,
                                'free-library',
                            ),
                            count(fine.length),
                        )}
                    </summary>
                    <ul className="m-0 mt-2 list-none p-0 fl-text-muted">
                        {fine.map((each) => (
                            <li key={each.check} className="m-0 py-0.5">
                                {CHECKS[each.check]().title}
                            </li>
                        ))}
                    </ul>
                </details>
            )}
            {numbers && (
                <p className="m-0 mt-8 text-sm fl-text-muted">
                    {item > 0
                        ? sprintf(
                              /* translators: %s: number of items. */
                              _n(
                                  '%s item was looked at.',
                                  '%s items were looked at.',
                                  numbers.looked_at.items,
                                  'free-library',
                              ),
                              count(numbers.looked_at.items),
                          )
                        : sprintf(
                              /* translators: 1: number of items, 2: number of people. */
                              __(
                                  'Looked at: %1$s items and %2$s people. Not here: items of courses, and private items of other people.',
                                  'free-library',
                              ),
                              count(numbers.looked_at.items),
                              count(numbers.looked_at.people),
                          )}
                </p>
            )}
        </section>
    );
}
