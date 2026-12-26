/**
 * Editions to look at (ADR-0209): files that a program made and that readers do not see yet.
 * An editor reads one, then publishes or discards it. Nothing is shown when none waits.
 */
import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { type RightsDraft, rightsSentence } from '../../editions/rights';
import { getLibraryUrl } from '../../utils/libraryAccess';
import type { SessionSettings } from '../manage/sources/sourcesTransport';
import { count, errorSentence } from '../manage/sources/sourceWords';
import { quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import { createEditionsClient, type Waiting, type WaitingRow } from './editionsClient';
import { editionPath } from '../../editions/edition';
import { madeWith, openIt, whatItIs, whoBroughtIt } from './editionWords';
import { PublishEdition, useFocusBack } from './PublishEdition';

type Done =
    | { act: 'published'; title: string; url: string | null }
    | { act: 'discarded'; title: string; item: number; version: number; revision: number }
    | { act: 'back'; title: string };

const NewTab = () => <span className="sr-only"> {__('(opens in a new tab)', 'free-library')}</span>;

export default function WaitingEditions() {
    const settings = useSettings();
    const { rest_url: url, rest_nonce: nonce } = settings as unknown as SessionSettings;
    const client = useMemo(
        () => createEditionsClient({ rest_url: url, rest_nonce: nonce }),
        [url, nonce],
    );
    const [page, setPage] = useState(1);
    const [waiting, setWaiting] = useState<Waiting | null>(null);
    const [unread, setUnread] = useState('');
    const [refusal, setRefusal] = useState('');
    const [done, setDone] = useState<Done | null>(null);
    const [busy, setBusy] = useState(false);
    /** The edition whose rights are being asked for. */
    const [asking, setAsking] = useState(0);
    const live = useRef(true);
    const said = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        live.current = true;
        return () => {
            live.current = false;
        };
    }, []);

    const read = useCallback(async () => {
        try {
            const answer = await client.waiting(page);
            if (!live.current) return;
            setUnread('');
            setWaiting(answer);
            // What was decided on the last page can leave it empty.
            if (page > Math.max(1, answer.pages)) setPage(Math.max(1, answer.pages));
        } catch (reason) {
            if (live.current) setUnread(errorSentence(reason));
        }
    }, [client, page]);
    useEffect(() => void read(), [read]);
    useEffect(() => {
        if (done) said.current?.focus();
    }, [done]);

    const decide = async (act: () => Promise<Done>) => {
        if (busy) return;
        setBusy(true);
        setRefusal('');
        try {
            const result = await act();
            if (!live.current) return;
            setAsking(0);
            setDone(result);
        } catch (reason) {
            if (live.current) setRefusal(errorSentence(reason));
        }
        if (!live.current) return;
        // Also after a refusal: somebody else may have decided, or changed the item.
        await read();
        if (live.current) setBusy(false);
    };

    const publish = ({ item, edition }: WaitingRow, rights: RightsDraft | null) =>
        decide(async () => {
            await client.publish(item.id, edition.version_id, rights);
            return { act: 'published', title: item.title, url: item.url };
        });
    const discard = ({ item, edition }: WaitingRow) =>
        decide(async () => {
            const { expected_revision: revision } = await client.discard(
                item.id,
                edition.version_id,
                item.content_revision,
            );
            return {
                act: 'discarded',
                title: item.title,
                item: item.id,
                version: edition.version_id,
                revision,
            };
        });
    const bringBack = ({ item, version, revision, title }: Extract<Done, { act: 'discarded' }>) =>
        decide(async () => {
            await client.bringBack(item, version, revision);
            return { act: 'back', title };
        });

    if (!waiting) return unread ? <Problem sentence={unread} again={() => void read()} /> : null;
    if (!waiting.total && !done && !refusal && !unread) return null;
    return (
        <section aria-labelledby="fl-waiting-editions" className="mb-10" aria-busy={busy}>
            <h2 id="fl-waiting-editions" className="m-0 text-xl font-bold fl-text-text">
                {__('Editions to look at', 'free-library')}
            </h2>
            {waiting.total > 0 && (
                <p className="m-0 mt-1 max-w-2xl text-sm fl-text-muted">
                    {sprintf(
                        /* translators: %s: number of e-books and audiobooks that a program made. */
                        _n(
                            '%s edition made by machine from a file of this library. Readers do not see it before you publish it.',
                            '%s editions made by machine from files of this library. Readers do not see them before you publish them.',
                            waiting.total,
                            'free-library',
                        ),
                        count(waiting.total),
                    )}
                </p>
            )}
            {done && (
                <p ref={said} tabIndex={-1} role="status" className="m-0 mt-3 text-sm fl-text-text">
                    {done.act === 'published'
                        ? sprintf(
                              /* translators: %s: title of a book. */
                              __('“%s” is published.', 'free-library'),
                              done.title,
                          )
                        : done.act === 'discarded'
                          ? sprintf(
                                /* translators: %s: title of a book. */
                                __(
                                    'The edition of “%s” is discarded. Its file is kept for 30 days.',
                                    'free-library',
                                ),
                                done.title,
                            )
                          : sprintf(
                                /* translators: %s: title of a book. */
                                __('The edition of “%s” waits again.', 'free-library'),
                                done.title,
                            )}{' '}
                    {done.act === 'published' && done.url && (
                        <a
                            href={done.url}
                            target="_blank"
                            rel="noreferrer"
                            className="font-bold fl-text-link"
                        >
                            {__('See it as readers do', 'free-library')}
                            <NewTab />
                        </a>
                    )}
                    {done.act === 'discarded' && (
                        <button
                            type="button"
                            className="font-bold fl-text-link underline"
                            disabled={busy}
                            onClick={() => void bringBack(done)}
                        >
                            {__('Bring it back', 'free-library')}
                        </button>
                    )}
                </p>
            )}
            {refusal && (
                <p role="alert" className="m-0 mt-3 text-sm fl-text-danger">
                    {refusal}
                </p>
            )}
            {unread && <Problem sentence={unread} again={() => void read()} />}
            <ul className="m-0 mt-3 list-none border-t p-0 fl-border-border">
                {waiting.rows.map((row) => (
                    <Row
                        key={row.edition.version_id}
                        row={row}
                        busy={busy}
                        asked={asking === row.edition.version_id}
                        open={(path) => getLibraryUrl(settings, path)}
                        onPublish={(rights) => {
                            if (rights || row.item.rights) void publish(row, rights);
                            else setAsking(row.edition.version_id);
                        }}
                        onCancel={() => setAsking(0)}
                        onDiscard={() => void discard(row)}
                    />
                ))}
            </ul>
            {waiting.pages > 1 && (
                <nav
                    aria-label={__('Pages of editions to look at', 'free-library')}
                    className="mt-3 flex items-center gap-3 text-sm fl-text-muted"
                >
                    <button
                        type="button"
                        className={quietButtonClass}
                        disabled={busy || page <= 1}
                        onClick={() => setPage(page - 1)}
                    >
                        {__('Previous', 'free-library')}
                    </button>
                    {sprintf(
                        /* translators: 1: page number, 2: number of pages. */
                        __('Page %1$s of %2$s', 'free-library'),
                        count(page),
                        count(waiting.pages),
                    )}
                    <button
                        type="button"
                        className={quietButtonClass}
                        disabled={busy || page >= waiting.pages}
                        onClick={() => setPage(page + 1)}
                    >
                        {__('Next', 'free-library')}
                    </button>
                </nav>
            )}
        </section>
    );
}

const Problem = ({ sentence, again }: { sentence: string; again: () => void }) => (
    <p role="alert" className="m-0 mb-6 mt-3 text-sm fl-text-danger">
        {__('The editions to look at could not be read.', 'free-library')} {sentence}{' '}
        <button type="button" className="font-bold underline" onClick={again}>
            {__('Try again', 'free-library')}
        </button>
    </p>
);

function Row({
    row,
    busy,
    asked,
    open,
    onPublish,
    onCancel,
    onDiscard,
}: {
    row: WaitingRow;
    busy: boolean;
    asked: boolean;
    open: (path: string) => string;
    onPublish: (rights: RightsDraft | null) => void;
    onCancel: () => void;
    onDiscard: () => void;
}) {
    const { item, edition } = row;
    const { button, cancelled } = useFocusBack();
    const title = item.title || __('Untitled', 'free-library');
    return (
        <li className="m-0 border-b py-4 fl-border-border">
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-3">
                <div className="min-w-0 flex-1 basis-72 [overflow-wrap:anywhere]">
                    <h3 className="m-0 text-base font-bold fl-text-text">
                        {item.url ? (
                            <a
                                href={item.url}
                                target="_blank"
                                rel="noreferrer"
                                className="fl-text-text hover:underline"
                            >
                                {title}
                                <NewTab />
                            </a>
                        ) : (
                            title
                        )}
                    </h3>
                    <p className="m-0 mt-0.5 text-sm fl-text-text">
                        {whatItIs(edition.kind, edition.source_format, edition.source.name)}
                        {edition.source.there && (
                            <>
                                {' · '}
                                <a
                                    href={open(editionPath('text', edition.source.version_id))}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="fl-text-link"
                                >
                                    {__('Open the original', 'free-library')}
                                    <NewTab />
                                </a>
                            </>
                        )}
                    </p>
                    <p className="m-0 mt-0.5 text-sm fl-text-muted">
                        {madeWith(edition.made_with)} {whoBroughtIt(edition.brought)}
                    </p>
                    {item.rights && (
                        <p className="m-0 mt-0.5 text-sm fl-text-muted">
                            {sprintf(
                                /* translators: %s: why the work may be published, such as "In the public domain". */
                                __('Rights: %s', 'free-library'),
                                rightsSentence(item.rights),
                            )}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap gap-2.5">
                    <a
                        href={open(editionPath(edition.kind, edition.version_id))}
                        target="_blank"
                        rel="noreferrer"
                        className={secondaryButtonClass}
                    >
                        {openIt(edition.kind)}
                        <NewTab />
                    </a>
                    {!asked && (
                        <>
                            <button
                                ref={button}
                                type="button"
                                className={secondaryButtonClass}
                                disabled={busy}
                                aria-label={sprintf(
                                    /* translators: %s: title of a book. */
                                    __('Publish the edition of “%s”', 'free-library'),
                                    title,
                                )}
                                onClick={() => onPublish(null)}
                            >
                                {__('Publish', 'free-library')}
                            </button>
                            <button
                                type="button"
                                className={quietButtonClass}
                                disabled={busy}
                                aria-label={sprintf(
                                    /* translators: %s: title of a book. */
                                    __('Discard the edition of “%s”', 'free-library'),
                                    title,
                                )}
                                onClick={onDiscard}
                            >
                                {__('Discard', 'free-library')}
                            </button>
                        </>
                    )}
                </div>
            </div>
            {asked && (
                <PublishEdition
                    busy={busy}
                    onPublish={onPublish}
                    onCancel={() => {
                        cancelled();
                        onCancel();
                    }}
                />
            )}
        </li>
    );
}
