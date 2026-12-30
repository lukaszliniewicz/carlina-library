/** Removing a source: what happens to what came from it, and the row while it is on its way. */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { dangerButtonClass, primaryButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import type { Removal, Source, SourcesClient } from './sourcesClient';
import type { SourcesError } from './sourcesTransport';
import { count, errorSentence, passwordLeft, placeSentence, serverOf } from './sourceWords';

/** What the Library gives up besides its records, or an empty text. */
function accessSentence(source: Source): string {
    const server = serverOf(source);
    if (!server) return '';
    if (source.service === 'nextcloud')
        return sprintf(
            /* translators: %s: address of a Nextcloud. */
            __(
                'The app password that %s gave the Library is withdrawn, unless another source uses it.',
                'free-library',
            ),
            server,
        );
    // The connection to Google serves uploads and other sources too, and stays.
    if (source.service === 'gdrive') return '';
    if (source.service === 's3')
        return sprintf(
            /* translators: %s: address of S3 storage. */
            __('The Library forgets its key for %s.', 'free-library'),
            server,
        );
    return sprintf(
        /* translators: %s: address of a server. */
        __('The Library forgets its password for %s.', 'free-library'),
        server,
    );
}

/** What removing the source does, one sentence for each number that is not nought. */
function consequences(source: Source, { waiting, drafts, published, others }: Removal): string[] {
    const said: string[] = [];
    if (waiting)
        said.push(
            sprintf(
                /* translators: %s: number of works. */
                _n(
                    '%s work that has not been added leaves the review.',
                    '%s works that have not been added leave the review.',
                    waiting,
                    'free-library',
                ),
                count(waiting),
            ),
        );
    if (source.import) {
        const added = published + others;
        if (added)
            said.push(
                sprintf(
                    /* translators: %s: number of works. */
                    _n(
                        '%s work that was added stays as it is. It can no longer be taken back from the review.',
                        '%s works that were added stay as they are. They can no longer be taken back from the review.',
                        added,
                        'free-library',
                    ),
                    count(added),
                ),
            );
        return said;
    }
    if (drafts)
        said.push(
            sprintf(
                /* translators: %s: number of drafts. */
                _n(
                    '%s draft from here that nobody has edited is deleted.',
                    '%s drafts from here that nobody has edited are deleted.',
                    drafts,
                    'free-library',
                ),
                count(drafts),
            ),
        );
    if (published)
        said.push(
            sprintf(
                /* translators: %s: number of items. */
                _n(
                    '%s published item reads its file from here. It stays in the Library, without the file.',
                    '%s published items read their files from here. They stay in the Library, without their files.',
                    published,
                    'free-library',
                ),
                count(published),
            ),
        );
    if (others)
        said.push(
            sprintf(
                /* translators: %s: number of items that are private, or drafts somebody has edited. */
                _n(
                    '%s private item or edited draft reads its file from here. It stays, without the file.',
                    '%s private items or edited drafts read their files from here. They stay, without their files.',
                    others,
                    'free-library',
                ),
                count(others),
            ),
        );
    const access = accessSentence(source);
    if (access) said.push(access);
    return said;
}

const plain = (name: string) => name.trim().replace(/\s+/g, ' ').toLocaleLowerCase();

export function RemoveSource({
    client,
    source,
    onCancel,
    onCopy,
    onRemoved,
}: {
    client: SourcesClient;
    source: Source;
    onCancel: () => void;
    /** Copy the files first. */
    onCopy: () => void;
    /** With the source as it is now, or null when it was gone already. */
    onRemoved: (source: Source | null) => void;
}) {
    const { notify } = useNotifications();
    const [removal, setRemoval] = useState<Removal | null>(null);
    const [typed, setTyped] = useState('');
    const [error, setError] = useState('');
    /** Whether the error is about the name that was typed. */
    const [misnamed, setMisnamed] = useState(false);
    const [working, setWorking] = useState(false);
    const heading = useRef<HTMLHeadingElement>(null);
    const name = useRef<HTMLInputElement>(null);
    const latest = useRef(0);
    const id = source.source_id;

    /** Answers whether the numbers are here. */
    const read = useCallback(async () => {
        const turn = ++latest.current;
        setError('');
        try {
            const answer = await client.removal(id);
            if (turn === latest.current) setRemoval(answer);
            return true;
        } catch (reason) {
            if (turn === latest.current) setError(errorSentence(reason));
            return false;
        }
    }, [client, id]);
    useEffect(() => heading.current?.focus(), []);
    /** Fewer works read the files here once they are copied, so the numbers are read again then. */
    const copying = source.copying?.state;
    useEffect(() => {
        void read();
        return () => {
            latest.current += 1;
        };
    }, [read, copying]);

    const stay = removal ? removal.published + removal.others : 0;
    // An import takes no file with it, so there is nothing to be sure of.
    const asks = stay > 0 && !source.import && !source.upload;
    /** The only copy of these files is here. */
    const inUse = stay > 0 && Boolean(source.upload);

    const submit = async () => {
        if (!removal || working) return;
        if (asks && plain(typed) !== plain(source.label)) {
            setMisnamed(true);
            setError(__('This is not the name of the source.', 'free-library'));
            name.current?.focus();
            return;
        }
        setMisnamed(false);
        setError('');
        setWorking(true);
        try {
            const answer = await client.remove(id, stay);
            if (answer.app_password === 'left')
                notify(passwordLeft(serverOf(source) ?? ''), 'error');
            onRemoved(answer.source);
        } catch (reason) {
            const { code } = (reason ?? {}) as Partial<SourcesError>;
            if (code === 'source_not_found') {
                onRemoved(null);
                return;
            }
            setWorking(false);
            // Somebody published or added something meanwhile: the numbers are read again and asked about anew.
            if (code === 'source_removal_changed') {
                setRemoval(null);
                if (!(await read())) return;
            }
            setError(errorSentence(reason));
        }
    };

    const said = removal && !inUse ? consequences(source, removal) : [];
    return (
        <section aria-labelledby="fl-remove-source" className="max-w-2xl">
            <h2
                id="fl-remove-source"
                ref={heading}
                tabIndex={-1}
                className="m-0 scroll-mt-20 text-xl font-bold break-words fl-text-text"
            >
                {sprintf(
                    /* translators: %s: name of a source. */
                    __('Remove %s?', 'free-library'),
                    source.label,
                )}
            </h2>
            <p className="m-0 mt-1 text-sm break-words fl-text-muted">{placeSentence(source)}</p>
            <p className="m-0 mt-4 text-sm fl-text-text">
                {source.import
                    ? __(
                          'The list leaves the sources. Nothing in the catalogue changes.',
                          'free-library',
                      )
                    : source.upload
                      ? __(
                            'The Library forgets what it found in this folder and deletes what is left of it on the server. Files that were copied into the Library stay.',
                            'free-library',
                        )
                      : __(
                            'The Library stops reading this source and forgets what it found there. The files stay where they are.',
                            'free-library',
                        )}
            </p>
            {!removal && !error && (
                <LoadingStatus label={__('Looking at what came from here…', 'free-library')} />
            )}
            {said.length > 0 && (
                <ul className="m-0 mt-3 list-disc space-y-1.5 ps-5 text-sm fl-text-text">
                    {said.map((sentence) => (
                        <li key={sentence}>{sentence}</li>
                    ))}
                </ul>
            )}
            {inUse && (
                <>
                    <p className="m-0 mt-4 text-sm fl-text-text">
                        {sprintf(
                            /* translators: %s: number of works. */
                            _n(
                                '%s work in the Library still reads its file in this folder. Copy the file into the Library first.',
                                '%s works in the Library still read their files in this folder. Copy the files into the Library first.',
                                stay,
                                'free-library',
                            ),
                            count(stay),
                        )}
                    </p>
                    <button type="button" className={`${primaryButtonClass} mt-3`} onClick={onCopy}>
                        {__('Copy the files', 'free-library')}
                    </button>
                </>
            )}
            {asks && (
                <>
                    <p className="m-0 mt-3 text-sm fl-text-text">
                        {__(
                            'If you add the same folder again later, the review offers its files for the items that stayed.',
                            'free-library',
                        )}
                    </p>
                    <p className="m-0 mt-5 text-sm fl-text-text">
                        {source.copying?.state === 'copying'
                            ? __(
                                  'The files are being copied into the Library now. Removing the source ends that.',
                                  'free-library',
                              )
                            : __(
                                  'To keep the files, copy them into the Library first and remove the source afterwards.',
                                  'free-library',
                              )}
                    </p>
                    {source.copying?.state !== 'copying' && (
                        <button
                            type="button"
                            className={`${secondaryButtonClass} mt-3`}
                            disabled={working}
                            onClick={onCopy}
                        >
                            {__('Copy the files first', 'free-library')}
                        </button>
                    )}
                </>
            )}
            <form
                className="mt-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    void submit();
                }}
            >
                {asks && (
                    <>
                        <label
                            htmlFor="fl-remove-source-name"
                            className="block text-sm font-bold break-words fl-text-text"
                        >
                            {sprintf(
                                /* translators: %s: name of a source. */
                                __('To confirm, type the name of the source: %s', 'free-library'),
                                source.label,
                            )}
                        </label>
                        <input
                            id="fl-remove-source-name"
                            ref={name}
                            type="text"
                            autoComplete="off"
                            maxLength={191}
                            value={typed}
                            aria-invalid={misnamed || undefined}
                            aria-describedby={error ? 'fl-remove-source-error' : undefined}
                            onChange={(event) => setTyped(event.target.value)}
                            className="mt-1 block w-full max-w-md rounded-md border px-3 py-2 fl-border-control-border fl-bg-surface fl-text-text"
                        />
                    </>
                )}
                {error && (
                    <p
                        id="fl-remove-source-error"
                        role="alert"
                        className="m-0 mt-3 text-sm fl-text-danger"
                    >
                        {error}{' '}
                        {!removal && (
                            <button
                                type="button"
                                className="font-bold underline"
                                onClick={() => void read()}
                            >
                                {__('Try again', 'free-library')}
                            </button>
                        )}
                    </p>
                )}
                <div className="mt-5 flex flex-wrap gap-3">
                    <button
                        type="submit"
                        className={dangerButtonClass}
                        disabled={!removal || inUse || working}
                    >
                        {source.import
                            ? __('Remove this list', 'free-library')
                            : __('Remove this source', 'free-library')}
                    </button>
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        disabled={working}
                        onClick={onCancel}
                    >
                        {__('Cancel', 'free-library')}
                    </button>
                </div>
            </form>
        </section>
    );
}

/** A source that is being removed. */
export function LeavingRow({
    source,
    working,
    onGoOn,
}: {
    source: Source;
    working: boolean;
    /** Set for those who may remove sources. */
    onGoOn: ((source: Source) => void) | undefined;
}) {
    const stopped = source.activity.state === 'failed';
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
                <p role="status" className="m-0 mt-3 text-sm fl-text-text">
                    {stopped
                        ? __('Stopped before everything was removed.', 'free-library')
                        : __(
                              'Being removed. This goes on when you leave the page.',
                              'free-library',
                          )}
                </p>
            </div>
            {stopped && onGoOn && (
                <button
                    type="button"
                    className={primaryButtonClass}
                    aria-label={sprintf(
                        /* translators: 1: an action such as Scan now, 2: name of the source. */
                        __('%1$s: %2$s', 'free-library'),
                        __('Carry on', 'free-library'),
                        source.label,
                    )}
                    disabled={working}
                    onClick={() => onGoOn(source)}
                >
                    {__('Carry on', 'free-library')}
                </button>
            )}
        </li>
    );
}
