import { useId, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useDebounce } from '../../../hooks/useDebounce';
import { Credits, EntryPage } from '../../contents-entries/EntryParts';
import type { ContentsEntry } from '../../contents-entries/records';
import { useContentsEntries } from '../../contents-entries/useContentsEntries';
import { getItemLanguageLabel } from '../../item-view/languagePresentation';
import Modal from '../../Modal';
import SearchField from '../../ui/SearchField';

/** Looks for the paper in another volume, first by the person who wrote it. */
export default function SameWorkPicker({
    label,
    person,
    versionId,
    taken,
    onPick,
    onClose,
}: {
    label: string;
    person: string;
    versionId: number;
    /** Keys of the entries that are linked already. */
    taken: readonly string[];
    onPick: (entry: ContentsEntry) => void;
    onClose: () => void;
}) {
    const searchId = useId();
    const [text, setText] = useState(person || label);
    const wanted = useDebounce(text.trim(), 350);
    const enough = wanted.length > 1;
    const read = useContentsEntries(`search=${encodeURIComponent(wanted)}`, 20, {
        enabled: enough,
        keepLast: true,
    });
    const others = read.entries.filter(
        (entry) => entry.versionId !== versionId && !taken.includes(entry.key),
    );
    return (
        <Modal
            title={__('The same work elsewhere', 'free-library')}
            isOpen
            onClose={onClose}
            className="free-library-modal-large"
            trapFocus
        >
            <div className="space-y-3">
                <p className="m-0 text-sm fl-text-muted">
                    {sprintf(
                        /* translators: %s: Title of a paper. */
                        __(
                            'Where else is “%s” printed? It may have another title there, for example in another language.',
                            'free-library',
                        ),
                        label,
                    )}
                </p>
                <label htmlFor={searchId} className="mt-4 block text-sm font-bold">
                    {__('Look for a person or a title', 'free-library')}
                </label>
                <SearchField
                    id={searchId}
                    type="search"
                    inputClassName="p-2 border fl-border-control-border rounded"
                    value={text}
                    onChange={(event) => setText(event.target.value)}
                />
                <div aria-live="polite" aria-busy={read.status === 'loading'}>
                    {read.status === 'error' ||
                    read.status === 'session' ||
                    read.moreStatus === 'session' ? (
                        <p role="alert" className="m-0 text-sm fl-text-danger">
                            {__('The search did not answer. Please try again.', 'free-library')}{' '}
                            <button type="button" className="underline" onClick={read.retry}>
                                {__('Retry', 'free-library')}
                            </button>
                        </p>
                    ) : (
                        enough &&
                        read.status === 'ready' &&
                        others.length === 0 &&
                        !read.hasMore && (
                            <p className="m-0 text-sm fl-text-muted">
                                {__(
                                    'No other published table of contents has anything like this.',
                                    'free-library',
                                )}
                            </p>
                        )
                    )}
                    {others.length > 0 && (
                        // eslint-disable-next-line jsx-a11y/no-redundant-roles -- Preserve list semantics in Safari when CSS hides markers.
                        <ul
                            role="list"
                            className="m-0 list-none divide-y divide-fl-border-border rounded-lg border p-0 fl-border-border"
                        >
                            {others.map((entry) => (
                                <li
                                    key={entry.key}
                                    className="m-0 flex items-start gap-4 px-4 py-3"
                                >
                                    <div className="min-w-0 flex-1 leading-snug [overflow-wrap:anywhere]">
                                        <strong>{entry.label}</strong>
                                        <p className="m-0 mt-0.5 text-sm fl-text-muted">
                                            {entry.credits.length > 0 && (
                                                <>
                                                    <Credits credits={entry.credits} plain />
                                                    {' · '}
                                                </>
                                            )}
                                            {[
                                                entry.item.title,
                                                entry.item.date,
                                                entry.item.language &&
                                                    getItemLanguageLabel(entry.item.language),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </div>
                                    <EntryPage page={entry.page} />
                                    <button
                                        type="button"
                                        className="shrink-0 rounded-md border px-3 py-1 text-sm font-semibold fl-border-control-border fl-bg-surface fl-text-text hover:fl-bg-sunken"
                                        aria-label={sprintf(
                                            /* translators: 1: Title of a paper, 2: title of the volume that has it. */
                                            __('Choose “%1$s” in “%2$s”', 'free-library'),
                                            entry.label,
                                            entry.item.title,
                                        )}
                                        onClick={() => onPick(entry)}
                                    >
                                        {__('Choose', 'free-library')}
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    {read.hasMore && (
                        <button
                            type="button"
                            onClick={read.loadMore}
                            disabled={read.moreStatus === 'loading'}
                            className="mt-3 text-sm underline fl-text-link"
                        >
                            {__('Show more papers and chapters', 'free-library')}
                        </button>
                    )}
                </div>
            </div>
        </Modal>
    );
}
