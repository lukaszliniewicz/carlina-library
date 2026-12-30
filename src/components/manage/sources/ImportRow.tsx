/** An imported list of books in the Sources tab: how far it is and what can be done with it. */
import { __, _n, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import type { Owner, Source } from './sourcesClient';
import { count, foundSentence, placeSentence, stateSentence } from './sourceWords';
import { OwnerOfSource } from './WhoseBooks';

export function ImportRow({
    source,
    owners,
    working,
    reviewAddress,
    onGoOn,
    onOwner,
    onRemove,
}: {
    source: Source;
    owners: Owner[];
    working: boolean;
    reviewAddress: string;
    onGoOn: (source: Source) => void;
    /** These are set for those who may add sources. */
    onOwner: ((source: Source, owner: number) => void) | undefined;
    onRemove: ((source: Source) => void) | undefined;
}) {
    const { proposals } = source;
    const found = foundSentence(source);
    // A work that is being taken back is in the Library until its job has run.
    const added = proposals.applied;
    const named = (label: string) =>
        sprintf(
            /* translators: 1: an action such as Scan now, 2: name of the source. */
            __('%1$s: %2$s', 'free-library'),
            label,
            source.label,
        );
    return (
        <li className="flex flex-wrap items-start gap-x-6 gap-y-3 py-6">
            <div className="min-w-0 flex-1 basis-80">
                <h3
                    id={`fl-source-${source.source_id}`}
                    tabIndex={-1}
                    className="m-0 scroll-mt-20 text-lg font-bold break-words fl-text-text"
                >
                    {source.label}
                </h3>
                <p className="m-0 mt-1 text-sm break-words fl-text-muted">
                    {placeSentence(source)}
                </p>
                <OwnerOfSource
                    source={source}
                    owners={owners}
                    working={working}
                    onOwner={onOwner}
                />
                <div role="status" className="mt-3 text-sm fl-text-text">
                    <p className="m-0">{stateSentence(source)}</p>
                    {found && <p className="m-0 mt-1">{found}</p>}
                    {added > 0 && (
                        <p className="m-0 mt-1">
                            {sprintf(
                                /* translators: %s: number of works. */
                                _n(
                                    '%s work was added to the Library.',
                                    '%s works were added to the Library.',
                                    added,
                                    'free-library',
                                ),
                                count(added),
                            )}
                        </p>
                    )}
                </div>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {source.activity.state === 'failed' && (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        aria-label={named(__('Carry on', 'free-library'))}
                        disabled={working}
                        onClick={() => onGoOn(source)}
                    >
                        {__('Carry on', 'free-library')}
                    </button>
                )}
                {source.import && source.import.read > 0 && (
                    <Link
                        to={reviewAddress}
                        className={
                            proposals.new_work && source.activity.state !== 'failed'
                                ? primaryButtonClass
                                : secondaryButtonClass
                        }
                        aria-label={named(__('Review', 'free-library'))}
                    >
                        {proposals.new_work
                            ? sprintf(
                                  /* translators: %s: number of works. */
                                  _n(
                                      'Review %s work',
                                      'Review %s works',
                                      proposals.new_work,
                                      'free-library',
                                  ),
                                  count(proposals.new_work),
                              )
                            : __('Review', 'free-library')}
                    </Link>
                )}
                {onRemove && (
                    <button
                        type="button"
                        className={quietButtonClass}
                        aria-label={named(__('Remove', 'free-library'))}
                        disabled={working}
                        onClick={() => onRemove(source)}
                    >
                        {__('Remove', 'free-library')}
                    </button>
                )}
            </div>
        </li>
    );
}
