/** The links of one book, collection or list: who has one, until when, a new one, and an end to each. */
import { useCallback, useEffect, useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { inputClass, NewAddress } from './NewAddress';
import { dayAfterMonths, endSentence, linkName, usedSentence } from './linkWords';
import {
    shareLinksClient,
    type ObjectLinks,
    type ShareLink,
    type ShareLinksClient,
    type SharedType,
} from './shareLinksClient';

const failure = (reason: unknown): string => {
    const message = (reason as { message?: unknown } | null)?.message;
    return typeof message === 'string' && message !== 'Unexpected answer'
        ? message
        : __('That did not work. Try again in a moment.', 'free-library');
};

function introduction(type: SharedType): string {
    if (type === 'collection')
        return __(
            'Whoever has a link can read what is in this collection without an account, until the link ends. Each person can have a link of their own.',
            'free-library',
        );
    if (type === 'list')
        return __(
            'Whoever has a link can see your bookmarks without an account, until the link ends. Each person can have a link of their own.',
            'free-library',
        );
    return __(
        'Whoever has a link can read this without an account, until the link ends. Each person can have a link of their own.',
        'free-library',
    );
}

interface Props {
    type: SharedType;
    id: number;
    /** Tell people that a file elsewhere stays open: web links and videos. */
    linksElsewhere?: boolean;
    client?: ShareLinksClient;
}

export function ShareLinks({ type, id, linksElsewhere = false, client = shareLinksClient }: Props) {
    const { confirm } = useNotifications();
    const headingId = useId();
    const nameId = useId();
    const dayId = useId();
    const [state, setState] = useState<ObjectLinks | null>(null);
    const [error, setError] = useState('');
    const [said, setSaid] = useState('');
    const [busy, setBusy] = useState(false);
    const [making, setMaking] = useState(false);
    const [name, setName] = useState('');
    const [day, setDay] = useState(() => dayAfterMonths(1));
    const [endless, setEndless] = useState(false);
    const [made, setMade] = useState<{ name: string; url: string } | null>(null);
    const [showEnded, setShowEnded] = useState(false);
    const nameField = useRef<HTMLInputElement>(null);
    const current = useRef('');
    const place = `${type}/${id}`;
    current.current = place;

    const read = useCallback(async () => {
        try {
            const answer = await client.of(type, id);
            if (current.current === `${type}/${id}`) setState(answer);
        } catch (reason) {
            if (current.current !== `${type}/${id}`) return;
            // Not theirs to share: then there is nothing to say about it.
            if ((reason as { data?: { status?: unknown } } | null)?.data?.status !== 404)
                setError(failure(reason));
        }
    }, [client, type, id]);
    useEffect(() => {
        setState(null);
        setError('');
        setSaid('');
        setMade(null);
        setMaking(false);
        void read();
    }, [read]);
    useEffect(() => {
        if (making) nameField.current?.focus();
    }, [making]);

    const run = async (action: () => Promise<void>) => {
        setBusy(true);
        setError('');
        setSaid('');
        try {
            await action();
            await read();
        } catch (reason) {
            setError(failure(reason));
        } finally {
            setBusy(false);
        }
    };
    const make = () =>
        run(async () => {
            const answer = await client.create({
                type,
                id,
                name: name.trim(),
                ends_on: endless ? null : day,
            });
            // The dialog may show another work by now; its address does not belong there.
            if (current.current !== place) return;
            setMade({ name: answer.link.name, url: answer.url });
            setMaking(false);
            setName('');
        });
    const end = async (link: ShareLink) => {
        const sure = await confirm({
            message: sprintf(
                /* translators: %s: what the link is called, for example "For Anna". */
                __(
                    'End the link “%s”? Whoever has it cannot open anything with it any more.',
                    'free-library',
                ),
                linkName(link),
            ),
            confirmLabel: __('End it', 'free-library'),
        });
        if (sure)
            await run(async () => {
                await client.end(link.id);
                setSaid(__('The link has ended.', 'free-library'));
            });
    };
    const endEarlier = async () => {
        const sure = await confirm({
            message: __(
                'End the earlier link? It is the same for everybody who was sent it, and nobody can open anything with it any more.',
                'free-library',
            ),
            confirmLabel: __('End it', 'free-library'),
        });
        if (sure)
            await run(async () => {
                await client.endEarlier(type, id);
                setSaid(__('The earlier link has ended.', 'free-library'));
            });
    };
    if (!state && !error) return null;
    const links = state?.links ?? [];
    const open = links.filter(({ state: how }) => how === 'open' || how === 'resting');
    const ended = links.filter(({ state: how }) => how === 'ended' || how === 'over');
    if (state && !state.may_create && !links.length && !state.earlier) return null;
    const row = (link: ShareLink) => (
        <li key={link.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
            <span className="min-w-0 flex-1 basis-48 break-words text-sm">
                <span className="font-semibold fl-text-text">{linkName(link)}</span>{' '}
                <span className="fl-text-muted">
                    {[endSentence(link), usedSentence(link)].join(', ')}
                    {!link.mine &&
                        `, ${sprintf(
                            /* translators: %s: name of a person. */
                            __('made by %s', 'free-library'),
                            link.by_name,
                        )}`}
                </span>
            </span>
            {(link.state === 'open' || link.state === 'resting') && (
                <button
                    type="button"
                    disabled={busy}
                    onClick={() => void end(link)}
                    className={quietButtonClass}
                    aria-label={sprintf(
                        /* translators: %s: what the link is called. */
                        __('End the link: %s', 'free-library'),
                        linkName(link),
                    )}
                >
                    {__('End', 'free-library')}
                </button>
            )}
        </li>
    );

    return (
        <section aria-labelledby={headingId}>
            <h2 id={headingId} className="m-0 text-sm font-semibold fl-text-text">
                {__('Links for people without an account', 'free-library')}
            </h2>
            <p className="m-0 mt-1 text-xs leading-relaxed fl-text-muted">
                {introduction(type)}
                {linksElsewhere &&
                    ` ${__('What lies at another address, such as a video, stays open there.', 'free-library')}`}
            </p>
            {state?.visible && state.visible.shown < state.visible.of && (
                <p className="m-0 mt-1 text-xs leading-relaxed fl-text-muted">
                    {sprintf(
                        /* translators: 1: number of works a link shows, 2: number of all works. */
                        __(
                            'A link of yours shows %1$d of %2$d: only what you may pass on.',
                            'free-library',
                        ),
                        state.visible.shown,
                        state.visible.of,
                    )}
                </p>
            )}
            {error && (
                <p role="alert" className="m-0 mt-2 text-sm fl-text-danger">
                    {error}
                </p>
            )}
            {(open.length > 0 || state?.earlier) && (
                <ul className="m-0 mt-2 list-none divide-y fl-border-border p-0">
                    {open.map(row)}
                    {state?.earlier && (
                        <li className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                            <span className="min-w-0 flex-1 basis-48 text-sm">
                                <span className="font-semibold fl-text-text">
                                    {__('Earlier link', 'free-library')}
                                </span>{' '}
                                <span className="fl-text-muted">
                                    {__('one for everybody, without an end', 'free-library')}
                                </span>
                            </span>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => void endEarlier()}
                                className={quietButtonClass}
                                aria-label={__('End the earlier link', 'free-library')}
                            >
                                {__('End', 'free-library')}
                            </button>
                        </li>
                    )}
                </ul>
            )}
            {made && (
                <NewAddress
                    url={made.url}
                    label={
                        made.name
                            ? sprintf(
                                  /* translators: %s: what the link is called, for example "For Anna". */
                                  __(
                                      'The link “%s”. Copy it now: it is not shown again.',
                                      'free-library',
                                  ),
                                  made.name,
                              )
                            : __('Your link. Copy it now: it is not shown again.', 'free-library')
                    }
                />
            )}
            {state?.may_create &&
                (making ? (
                    <form
                        className="mt-3 grid gap-3 sm:grid-cols-2"
                        onSubmit={(event) => {
                            event.preventDefault();
                            void make();
                        }}
                    >
                        <label
                            htmlFor={nameId}
                            className="block text-sm font-semibold fl-text-text"
                        >
                            {__('Who is it for?', 'free-library')}
                            <input
                                ref={nameField}
                                id={nameId}
                                value={name}
                                maxLength={120}
                                onChange={(event) => setName(event.target.value)}
                                placeholder={__('For example Anna', 'free-library')}
                                className={`${inputClass} mt-1 font-normal`}
                            />
                        </label>
                        <div>
                            <label
                                htmlFor={dayId}
                                className="block text-sm font-semibold fl-text-text"
                            >
                                {__('Last day', 'free-library')}
                                <input
                                    id={dayId}
                                    type="date"
                                    required={!endless}
                                    disabled={endless}
                                    value={endless ? '' : day}
                                    onChange={(event) => setDay(event.target.value)}
                                    className={`${inputClass} mt-1 font-normal`}
                                />
                            </label>
                            <label
                                htmlFor={`${dayId}-endless`}
                                className="mt-2 flex items-center gap-2 text-sm fl-text-text"
                            >
                                <input
                                    id={`${dayId}-endless`}
                                    type="checkbox"
                                    checked={endless}
                                    onChange={(event) => setEndless(event.target.checked)}
                                />
                                {__('Without an end', 'free-library')}
                            </label>
                        </div>
                        <div className="flex flex-wrap gap-2 sm:col-span-2">
                            <button type="submit" disabled={busy} className={primaryButtonClass}>
                                {__('Make the link', 'free-library')}
                            </button>
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => setMaking(false)}
                                className={secondaryButtonClass}
                            >
                                {__('Cancel', 'free-library')}
                            </button>
                        </div>
                    </form>
                ) : (
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => {
                            setMade(null);
                            setDay(dayAfterMonths(1));
                            setEndless(false);
                            setMaking(true);
                        }}
                        className={`${secondaryButtonClass} mt-3`}
                    >
                        {__('New link', 'free-library')}
                    </button>
                ))}
            {ended.length > 0 && (
                <div className="mt-2">
                    <button
                        type="button"
                        aria-expanded={showEnded}
                        onClick={() => setShowEnded((value) => !value)}
                        className={quietButtonClass}
                    >
                        {showEnded
                            ? __('Hide the links that ended', 'free-library')
                            : __('Show the links that ended', 'free-library')}
                    </button>
                    {showEnded && (
                        <ul className="m-0 list-none divide-y fl-border-border p-0">
                            {ended.map(row)}
                        </ul>
                    )}
                </div>
            )}
            <p role="status" className="m-0 mt-1 text-xs fl-text-muted">
                {said}
            </p>
        </section>
    );
}
