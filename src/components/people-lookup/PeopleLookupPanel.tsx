/** Goes through all authors for photographs and biographies, and shows whom somebody has to pick (ADR-0228). */
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { count } from '../manage/sources/sourceWords';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import PersonLookupDialog from './PersonLookupDialog';
import { readPeopleLookup, years, type PeopleLookup, type Suggestion } from './people';

/** While the job runs the numbers are read again at this pace. */
const AGAIN = 10000;

const stateWords = (lookup: PeopleLookup): string => {
    const done = sprintf(
        /* translators: 1: number of authors looked at, 2: number of authors for whom something was taken over. */
        __('%1$s looked at, %2$s filled in.', 'free-library'),
        count(lookup.looked_at),
        count(lookup.taken),
    );
    const left = sprintf(
        /* translators: %s: number of authors. */
        _n('%s author to go.', '%s authors to go.', lookup.left, 'free-library'),
        count(lookup.left),
    );
    switch (lookup.state) {
        case 'running':
            return [done, left].join(' ');
        case 'paused':
            return [
                done,
                left,
                __('Wikimedia asked for a pause. It goes on by itself.', 'free-library'),
            ].join(' ');
        case 'failed':
            return [
                done,
                __('It stopped because the services did not answer.', 'free-library'),
            ].join(' ');
        case 'idle':
            return lookup.left > 0 ? left : '';
        default:
            return lookup.left > 0 ? [done, left].join(' ') : done;
    }
};

export default function PeopleLookupPanel({
    mayStart,
    onChanged,
}: {
    /** Going through everybody is for administrators, since it sends all names. */
    mayStart: boolean;
    onChanged: () => void;
}) {
    const [lookup, setLookup] = useState<PeopleLookup | null>(null);
    const [failed, setFailed] = useState(false);
    const [busy, setBusy] = useState(false);
    const [open, setOpen] = useState<Suggestion | null>(null);
    const mounted = useRef(true);
    /** Number of the newest request, what it is, and whether somebody wanted to read beside Start or Stop. */
    const newest = useRef(0);
    const underWay = useRef<'read' | 'press' | null>(null);
    const missed = useRef(false);

    const ask = useCallback(async (action?: 'start' | 'stop') => {
        // The answer to Start or Stop says how things stand, so a read beside it waits.
        if (!action && underWay.current === 'press') {
            missed.current = true;
            return;
        }
        const mine = ++newest.current;
        underWay.current = action ? 'press' : 'read';
        try {
            const answer = readPeopleLookup(
                await apiFetch<unknown>({
                    path: 'people-lookup',
                    ...(action ? { method: 'POST', data: { action } } : {}),
                }),
            );
            if (!mounted.current || mine !== newest.current) return;
            setLookup(answer);
            setFailed(false);
        } catch {
            if (mounted.current && mine === newest.current) setFailed(true);
        } finally {
            if (mine === newest.current) underWay.current = null;
        }
    }, []);
    useEffect(() => {
        mounted.current = true;
        void ask();
        return () => {
            mounted.current = false;
        };
    }, [ask]);
    const goesOn = lookup?.state === 'running' || lookup?.state === 'paused';
    useEffect(() => {
        if (!goesOn) return;
        const timer = window.setInterval(() => {
            // One read at a time, or a slow server would never be heard.
            if (!document.hidden && !underWay.current) void ask();
        }, AGAIN);
        return () => window.clearInterval(timer);
    }, [goesOn, ask]);

    const press = async (action: 'start' | 'stop') => {
        setBusy(true);
        await ask(action);
        if (missed.current && mounted.current) {
            missed.current = false;
            await ask();
        }
        if (mounted.current) setBusy(false);
    };
    if (!lookup)
        return failed ? (
            <p role="alert" className="text-sm fl-text-muted">
                {__('The lookup of authors could not be read.', 'free-library')}
            </p>
        ) : null;
    const words = stateWords(lookup);
    return (
        <section
            aria-labelledby="fl-people-lookup"
            className="rounded-lg border p-4 fl-border-border fl-bg-surface"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0 flex-1 basis-64">
                    <h4 id="fl-people-lookup" className="m-0 text-base font-bold fl-text-text">
                        {__('Photographs and biographies', 'free-library')}
                    </h4>
                    <p className="mb-0 mt-1 text-sm fl-text-muted">
                        {__(
                            'Looks in Wikidata for authors without a photograph or a biography. Where the name and a book lead to the same person, the empty places are filled. Everybody else waits here for you.',
                            'free-library',
                        )}
                    </p>
                    <p role="status" className="mb-0 mt-1 text-sm fl-text-text">
                        {failed
                            ? __('That did not work. Please try again.', 'free-library')
                            : words}
                    </p>
                </div>
                {mayStart &&
                    (goesOn ? (
                        <button
                            type="button"
                            disabled={busy}
                            className={secondaryButtonClass}
                            onClick={() => void press('stop')}
                        >
                            {__('Stop', 'free-library')}
                        </button>
                    ) : (
                        lookup.left > 0 && (
                            <button
                                type="button"
                                disabled={busy}
                                className={secondaryButtonClass}
                                onClick={() => void press('start')}
                            >
                                {lookup.looked_at > 0
                                    ? __('Go on', 'free-library')
                                    : __('Look everybody up', 'free-library')}
                            </button>
                        )
                    ))}
            </div>
            {lookup.suggestions.length > 0 && (
                <>
                    <h5 className="mb-0 mt-4 text-sm font-bold fl-text-text">
                        {sprintf(
                            /* translators: %s: number of authors. */
                            _n(
                                '%s person to pick',
                                '%s people to pick',
                                lookup.total,
                                'free-library',
                            ),
                            count(lookup.total),
                        )}
                    </h5>
                    <ul className="m-0 mt-1 list-none divide-y divide-fl-border-border p-0">
                        {lookup.suggestions.map((one) => (
                            <li key={one.id} className="m-0 flex flex-wrap items-center gap-3 py-2">
                                <span className="min-w-0 flex-1 basis-48">
                                    <span className="block font-semibold fl-text-text" dir="auto">
                                        {one.name}
                                    </span>
                                    <span className="block text-sm fl-text-muted" dir="auto">
                                        {one.candidates
                                            .map((candidate) =>
                                                [
                                                    candidate.label,
                                                    years(candidate),
                                                    candidate.description,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', '),
                                            )
                                            .join('; ')}
                                    </span>
                                </span>
                                <button
                                    type="button"
                                    className={quietButtonClass}
                                    aria-label={sprintf(
                                        /* translators: %s: name of a person. */
                                        __('Who is %s?', 'free-library'),
                                        one.name,
                                    )}
                                    onClick={() => setOpen(one)}
                                >
                                    {__('Pick', 'free-library')}
                                </button>
                            </li>
                        ))}
                    </ul>
                </>
            )}
            {open && (
                <PersonLookupDialog
                    author={open}
                    waiting
                    onClose={(changed) => {
                        setOpen(null);
                        if (!changed) return;
                        void ask();
                        onChanged();
                    }}
                />
            )}
        </section>
    );
}
