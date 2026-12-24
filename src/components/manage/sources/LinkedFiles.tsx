/**
 * The works in the Library whose file in a source is gone or has changed. A gone file
 * comes back by itself when a scan finds it; a changed one waits here to be accepted.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { Link } from 'react-router-dom';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { secondaryButtonClass } from '../../ui/buttonStyles';
import {
    LINKS_AT_ONCE,
    LINKS_PER_PAGE,
    type LinkedFile,
    type LinkedFilesPage,
    type LinksClient,
} from './linksClient';
import { Pages } from './Pages';
import { ItemLink } from './proposalWords';
import type { ReviewPlace } from './reviewPlace';
import { count, errorSentence, trouble } from './sourceWords';

interface Props {
    client: LinksClient;
    place: ReviewPlace;
    /** The name of the source; null for the files of sources that were removed. */
    label: string | null;
    /** An address within this tab, for links. */
    addressOf: (place: ReviewPlace | null) => string;
}

function acceptedSentence(done: number, failed: number): string {
    const parts: string[] = [];
    if (done)
        parts.push(
            sprintf(
                /* translators: %s: number of files. */
                _n('%s file accepted.', '%s files accepted.', done, 'free-library'),
                count(done),
            ),
        );
    if (failed)
        parts.push(
            sprintf(
                /* translators: %s: number of files. */
                _n(
                    '%s was left out, because it has changed again or is still being read.',
                    '%s were left out, because they have changed again or are still being read.',
                    failed,
                    'free-library',
                ),
                count(failed),
            ),
        );
    return parts.join(' ');
}

function Row({
    row,
    removed,
    working,
    onAccept,
}: {
    row: LinkedFile;
    /** Whether its source was removed. */
    removed: boolean;
    working: boolean;
    onAccept: (row: LinkedFile) => void;
}) {
    const { item } = row;
    const title = 'hidden' in item ? row.file : item.title;
    return (
        <li className="flex flex-col gap-3 py-4 text-sm sm:flex-row sm:items-start sm:justify-between">
            <div className="min-w-0">
                <h3 className="m-0 text-base font-bold break-words" dir="auto">
                    <ItemLink
                        item={'hidden' in item ? item : { ...item, url: item.edit_url || item.url }}
                    />
                </h3>
                <p className="m-0 mt-0.5 break-words fl-text-muted">
                    {removed
                        ? row.file
                        : sprintf(
                              /* translators: 1: name of a file, 2: folder. */
                              __('%1$s in %2$s', 'free-library'),
                              row.file,
                              row.folder || row.source.label,
                          )}
                </p>
                {!removed && (
                    <p className="m-0 mt-0.5 max-w-2xl break-words fl-text-text">{trouble(row)}</p>
                )}
            </div>
            {row.may_accept && (
                <button
                    type="button"
                    className={`${secondaryButtonClass} shrink-0 self-start`}
                    aria-label={sprintf(
                        /* translators: %s: title of an item. */
                        __('Accept the new file of %s', 'free-library'),
                        title,
                    )}
                    disabled={working}
                    onClick={() => onAccept(row)}
                >
                    {__('Accept the new file', 'free-library')}
                </button>
            )}
        </li>
    );
}

export function LinkedFiles({ client, place, label, addressOf }: Props) {
    const { confirm } = useNotifications();
    const { source, page } = place;
    const [list, setList] = useState<LinkedFilesPage | null>(null);
    const [error, setError] = useState('');
    const [working, setWorking] = useState(false);
    const [said, setSaid] = useState('');
    const latest = useRef(0);
    const status = useRef<HTMLParagraphElement>(null);
    const heading = useRef<HTMLHeadingElement>(null);

    const load = useCallback(async () => {
        const turn = ++latest.current;
        setError('');
        try {
            const answer = await client.page(source, page);
            if (turn === latest.current) setList(answer);
        } catch (reason) {
            if (turn === latest.current) setError(errorSentence(reason));
        }
    }, [client, source, page]);
    useEffect(() => {
        heading.current?.focus();
        void load();
        return () => {
            latest.current += 1;
        };
    }, [load]);

    /** The person may have gone to another page while files were accepted. */
    const reload = useRef(load);
    reload.current = load;

    const accept = async (choose: () => Promise<LinkedFile[] | null>) => {
        setWorking(true);
        let done = 0;
        let failed = 0;
        let sentence = '';
        try {
            const rows = await choose();
            if (!rows) return;
            for (let start = 0; start < rows.length; start += LINKS_AT_ONCE) {
                const answer = await client.accept(rows.slice(start, start + LINKS_AT_ONCE));
                done += answer.done;
                failed += answer.failed.length;
            }
        } catch (reason) {
            sentence = errorSentence(reason);
        } finally {
            setWorking(false);
        }
        setSaid([acceptedSentence(done, failed), sentence].filter(Boolean).join(' '));
        await reload.current();
        status.current?.focus();
    };
    const acceptAll = () =>
        accept(async () => {
            const rows = await client.acceptable(source);
            if (!rows.length) {
                setSaid(
                    __(
                        'None of them can be accepted together. Look at them one by one.',
                        'free-library',
                    ),
                );
                return null;
            }
            const sure = await confirm({
                message: sprintf(
                    /* translators: %s: number of files. */
                    _n(
                        'Accept the new content of %s file? Files that may be another book now, or that cannot be opened, are left out.',
                        'Accept the new content of %s files? Files that may be another book now, or that cannot be opened, are left out.',
                        rows.length,
                        'free-library',
                    ),
                    count(rows.length),
                ),
                confirmLabel: __('Accept them', 'free-library'),
            });
            return sure ? rows : null;
        });

    const pages = Math.ceil((list?.total ?? 0) / LINKS_PER_PAGE);
    return (
        <section aria-labelledby="fl-linked-files">
            <Link to={addressOf(null)} className="text-sm font-bold fl-text-link">
                {__('All sources', 'free-library')}
            </Link>
            <div className="mt-2 flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <h2
                    id="fl-linked-files"
                    ref={heading}
                    tabIndex={-1}
                    className="m-0 scroll-mt-20 text-xl font-bold break-words fl-text-text"
                >
                    {label === null
                        ? __('Items whose source was removed', 'free-library')
                        : sprintf(
                              /* translators: %s: name of a source. */
                              __('Files gone or changed in %s', 'free-library'),
                              label,
                          )}
                </h2>
                {(list?.counts.changed ?? 0) > 1 && (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={working}
                        onClick={() => void acceptAll()}
                    >
                        {__('Accept all changed files', 'free-library')}
                    </button>
                )}
            </div>
            {label === null && (list?.rows.length ?? 0) > 0 && (
                <p className="m-0 mt-2 max-w-2xl text-sm fl-text-text">
                    {__(
                        'Readers can no longer open these files. Add another file to an item, or remove the old one. If you add the same folder as a source again, the review offers its files for these items.',
                        'free-library',
                    )}
                </p>
            )}
            <p
                ref={status}
                role="status"
                tabIndex={-1}
                className={`m-0 text-sm fl-text-text ${said ? 'mt-4' : ''}`}
            >
                {said}
            </p>
            {error && (
                <p role="alert" className="m-0 mt-4 text-sm fl-text-danger">
                    {error}{' '}
                    <button
                        type="button"
                        className="font-bold underline"
                        onClick={() => void load()}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </p>
            )}
            {!list && !error && <LoadingStatus label={__('Loading files…', 'free-library')} />}
            {list && !error && !list.rows.length && (
                <p className="m-0 mt-6 text-sm fl-text-muted">
                    {page > 1 ? (
                        <Link
                            to={addressOf({ ...place, page: 1 })}
                            className="font-bold fl-text-link"
                        >
                            {__('Back to the first page', 'free-library')}
                        </Link>
                    ) : label === null ? (
                        __('No item is without its file.', 'free-library')
                    ) : (
                        __('No file is gone or changed.', 'free-library')
                    )}
                </p>
            )}
            {list && !error && list.rows.length > 0 && (
                <ul className="m-0 mt-4 list-none divide-y divide-fl-border-border border-y p-0 fl-border-border">
                    {list.rows.map((row) => (
                        <Row
                            key={row.id}
                            row={row}
                            removed={label === null}
                            working={working}
                            onAccept={(each) => void accept(async () => [each])}
                        />
                    ))}
                </ul>
            )}
            <Pages
                page={page}
                pages={pages}
                addressOf={(next) => addressOf({ ...place, page: next })}
            />
        </section>
    );
}
