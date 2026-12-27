/** Every link that opens something for people without an account. */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { LoadingStatus } from '../ui/LoadingStatus';
import { endSentence, linkName, usedSentence } from '../sharing/linkWords';
import {
    shareLinksClient,
    type AllLinks,
    type ShareLink,
    type ShareLinksClient,
} from '../sharing/shareLinksClient';

/** What a link opens, in one line. */
function opens({ type, title }: ShareLink): string {
    if (type === 'collection')
        /* translators: %s: title. */
        return sprintf(__('Collection: %s', 'free-library'), title);
    if (type === 'list')
        /* translators: %s: name of a person. */
        return sprintf(__('Bookmarks of %s', 'free-library'), title);
    return title;
}

function earlierSentence({ items, collections, lists }: NonNullable<AllLinks['earlier']>): string {
    const all = items + collections + lists;
    return sprintf(
        /* translators: %d: number of links. */
        _n(
            '%d earlier link still opens something. It has no name and no end; you can end it where the book, collection or list is shared.',
            '%d earlier links still open something. They have no name and no end; you can end each where the book, collection or list is shared.',
            all,
            'free-library',
        ),
        all,
    );
}

export default function LinksManager({ client = shareLinksClient }: { client?: ShareLinksClient }) {
    const { confirm } = useNotifications();
    const [answer, setAnswer] = useState<AllLinks | null>(null);
    const [page, setPage] = useState(1);
    const [onlyOpen, setOnlyOpen] = useState(true);
    const [error, setError] = useState('');
    const [said, setSaid] = useState('');
    const [busy, setBusy] = useState(false);

    const latest = useRef(0);

    const read = useCallback(async () => {
        const mine = ++latest.current;
        try {
            const next = await client.all(page, onlyOpen);
            // The filter or the page has changed since.
            if (mine !== latest.current) return;
            // Ending the only link of the last page leaves that page empty.
            if (!next.links.length && page > 1) return setPage(page - 1);
            setAnswer(next);
            setError('');
        } catch {
            if (mine !== latest.current) return;
            setError(__('The links could not be read just now.', 'free-library'));
        }
    }, [client, page, onlyOpen]);
    // Ending a link reads what is chosen by then, which may be another page than before.
    const newest = useRef(read);
    useEffect(() => {
        newest.current = read;
        void read();
    }, [read]);

    const end = async (link: ShareLink) => {
        const sure = await confirm({
            message: sprintf(
                /* translators: 1: what the link is called, for example "For Anna", 2: title. */
                __(
                    'End the link “%1$s” to “%2$s”? Whoever has it cannot open anything with it any more.',
                    'free-library',
                ),
                linkName(link),
                link.title,
            ),
            confirmLabel: __('End it', 'free-library'),
        });
        if (!sure) return;
        setBusy(true);
        setSaid('');
        try {
            await client.end(link.id);
            setSaid(__('The link has ended.', 'free-library'));
            await newest.current();
        } catch {
            await newest.current();
            setError(__('The link could not be ended. Try again in a moment.', 'free-library'));
        }
        setBusy(false);
    };

    const earlier = answer?.earlier;
    const pages = answer ? Math.ceil(answer.total / answer.per_page) : 1;
    return (
        <section aria-labelledby="fl-links">
            <h2 id="fl-links" className="m-0 text-2xl font-bold fl-text-text">
                {__('Links', 'free-library')}
            </h2>
            <p className="m-0 mt-2 max-w-2xl text-sm leading-relaxed fl-text-muted">
                {__(
                    'Who can open a book, a collection or a list of bookmarks without an account. New links are made where the book is shared.',
                    'free-library',
                )}
            </p>
            {earlier && earlier.items + earlier.collections + earlier.lists > 0 && (
                <p className="m-0 mt-2 max-w-2xl text-sm leading-relaxed fl-text-muted">
                    {earlierSentence(earlier)}
                </p>
            )}
            <label
                htmlFor="fl-links-ended"
                className="mt-5 flex items-center gap-2 text-sm fl-text-text"
            >
                <input
                    id="fl-links-ended"
                    type="checkbox"
                    checked={!onlyOpen}
                    onChange={(event) => {
                        setOnlyOpen(!event.target.checked);
                        setPage(1);
                    }}
                />
                {__('Show the links that ended, too', 'free-library')}
            </label>
            {error && (
                <p role="alert" className="m-0 mt-4 text-sm fl-text-danger">
                    {error}{' '}
                    <button
                        type="button"
                        className="font-bold underline"
                        onClick={() => void read()}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                </p>
            )}
            {!answer && !error && <LoadingStatus label={__('Loading links…', 'free-library')} />}
            {answer && !answer.links.length && (
                <p className="m-0 mt-6 text-sm fl-text-muted">
                    {onlyOpen
                        ? __('No link is open.', 'free-library')
                        : __('There are no links yet.', 'free-library')}
                </p>
            )}
            {answer && answer.links.length > 0 && (
                <ul className="m-0 mt-4 list-none divide-y fl-border-border p-0">
                    {answer.links.map((link) => (
                        <li
                            key={link.id}
                            className="flex flex-wrap items-center gap-x-4 gap-y-1 py-3"
                        >
                            <span className="min-w-0 flex-1 basis-64 break-words">
                                <span className="block font-semibold fl-text-text">
                                    {opens(link)}
                                </span>
                                <span className="mt-0.5 block text-sm fl-text-muted">
                                    {[
                                        linkName(link),
                                        endSentence(link),
                                        usedSentence(link),
                                        ...(link.mine
                                            ? []
                                            : [
                                                  sprintf(
                                                      /* translators: %s: name of a person. */
                                                      __('made by %s', 'free-library'),
                                                      link.by_name,
                                                  ),
                                              ]),
                                    ].join(', ')}
                                </span>
                            </span>
                            {(link.state === 'open' || link.state === 'resting') && (
                                <button
                                    type="button"
                                    disabled={busy}
                                    onClick={() => void end(link)}
                                    className={quietButtonClass}
                                    aria-label={sprintf(
                                        /* translators: 1: what the link is called, 2: title. */
                                        __('End the link: %1$s, %2$s', 'free-library'),
                                        linkName(link),
                                        link.title,
                                    )}
                                >
                                    {__('End', 'free-library')}
                                </button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {pages > 1 && (
                <div className="mt-5 flex items-center gap-3 text-sm fl-text-text">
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
