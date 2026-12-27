/** What an agent checked in this source, and the way back. */
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { secondaryButtonClass } from '../../ui/buttonStyles';
import type { CheckRun, ChecksClient } from './checksClient';
import { count, errorSentence, moment } from './sourceWords';

/** What came of one check, such as "120 checked, 85 corrected, 12 not settled". */
function outcome({ state, counts }: CheckRun): string {
    if (state === 'undone' && counts.to_undo)
        return sprintf(
            /* translators: %s: number of works. */
            _n(
                'Taken back in part, %s work is left.',
                'Taken back in part, %s works are left.',
                counts.to_undo,
                'free-library',
            ),
            count(counts.to_undo),
        );
    if (state === 'undone') return __('Taken back.', 'free-library');
    const parts: string[] = [
        /* translators: %s: number of works. */
        sprintf(__('%s checked', 'free-library'), count(counts.checked)),
        /* translators: %s: number of works. */
        sprintf(__('%s corrected', 'free-library'), count(counts.changed)),
    ];
    if (counts.unsure)
        /* translators: %s: number of works. */
        parts.push(sprintf(__('%s not settled', 'free-library'), count(counts.unsure)));
    if (counts.waiting)
        /* translators: %s: number of works. */
        parts.push(sprintf(__('%s still to check', 'free-library'), count(counts.waiting)));
    return parts.join(', ');
}

function undoneSentence(undone: number, kept: number): string {
    const sentence = sprintf(
        /* translators: %s: number of works. */
        _n(
            'The details of %s work are as they were.',
            'The details of %s works are as they were.',
            undone,
            'free-library',
        ),
        count(undone),
    );
    if (!kept) return sentence;
    return `${sentence} ${sprintf(
        /* translators: %s: number of works. */
        _n(
            '%s is in the Library already and stays as it is.',
            '%s are in the Library already and stay as they are.',
            kept,
            'free-library',
        ),
        count(kept),
    )}`;
}

interface Props {
    client: ChecksClient;
    source: string;
    disabled: boolean;
    /** Whether corrections that are being typed may be given up. They are gone after a yes. */
    giveUp: () => Promise<boolean>;
    /** Called with true when works begin to change, and with false when no more will. */
    onWorking: (working: boolean) => void;
    /** Called with what was taken back. */
    onUndone: (sentence: string) => void;
}

export function CheckRuns({ client, source, disabled, giveUp, onWorking, onUndone }: Props) {
    const { confirm } = useNotifications();
    const [runs, setRuns] = useState<CheckRun[]>([]);
    const [error, setError] = useState('');

    const read = useCallback(
        () =>
            client.runs(source).then(
                (answer) => setRuns(answer.runs),
                (reason: unknown) => setError(errorSentence(reason)),
            ),
        [client, source],
    );
    useEffect(() => void read(), [read]);

    const undo = async ({ run, source: only }: CheckRun) => {
        const sure = await confirm({
            message: only
                ? __(
                      'Take back what the agent corrected in this check? What people have corrected since stays, and so do works that were added.',
                      'free-library',
                  )
                : __(
                      'Take back what the agent corrected in this check, in every source? What people have corrected since stays, and so do works that were added.',
                      'free-library',
                  ),
            confirmLabel: __('Take back', 'free-library'),
        });
        if (!sure || !(await giveUp())) return;
        onWorking(true);
        setError('');
        try {
            let answer = await client.undo(run);
            // One that stands still would be asked for ever; its button stays.
            for (let before = Infinity; answer.more && answer.to_undo < before;) {
                before = answer.to_undo;
                answer = await client.undo(run);
            }
            onUndone(undoneSentence(answer.undone, answer.left_added));
            if (answer.more)
                setError(__('Not everything could be taken back. Try again.', 'free-library'));
        } catch (reason) {
            setError(errorSentence(reason));
        }
        await read();
        onWorking(false);
    };

    if (!runs.length && !error) return null;
    return (
        <section aria-labelledby="fl-check-runs" className="mt-6">
            <h3 id="fl-check-runs" className="m-0 text-base font-bold fl-text-text">
                {__('Checks by an agent', 'free-library')}
            </h3>
            <ul className="m-0 mt-2 list-none space-y-2 p-0">
                {runs.map((run) => (
                    <li
                        key={run.run}
                        className="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm fl-text-text"
                    >
                        <span className="min-w-0 break-words">
                            {sprintf(
                                /* translators: 1: date and time, 2: name of a person. */
                                __('%1$s, for %2$s:', 'free-library'),
                                moment(run.date),
                                run.by,
                            )}{' '}
                            {outcome(run)}
                        </span>
                        {run.counts.to_undo > 0 && (
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                disabled={disabled}
                                onClick={() => void undo(run)}
                            >
                                {__('Take back', 'free-library')}
                            </button>
                        )}
                    </li>
                ))}
            </ul>
            {error && (
                <p role="alert" className="m-0 mt-2 text-sm fl-text-danger">
                    {error}
                </p>
            )}
        </section>
    );
}
