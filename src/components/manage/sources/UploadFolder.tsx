/**
 * Upload a folder of books from this computer: choose it, see what of it the Library can use,
 * and send it. An upload that broke off goes on with what is missing.
 */
import { useEffect, useRef, useState } from '@wordpress/element';
import type { ChangeEvent, DragEvent, MutableRefObject } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { primaryButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import {
    type PickedFile,
    type PickedFolder,
    pickFolder,
    type Progress,
    readDropped,
    sendFolder,
} from './folderUpload';
import type { Owner, Source, SourcesClient } from './sourcesClient';
import type { SourcesError } from './sourcesTransport';
import { count, errorSentence, size } from './sourceWords';
import { WhoseBooks } from './WhoseBooks';

/** Phones and tablets often have no folders to choose. */
const canChoose = () => 'webkitdirectory' in document.createElement('input');

const amountSentence = ({ files, bytes }: PickedFolder) =>
    sprintf(
        /* translators: 1: number of files, 2: their size, such as 3.2 GB. */
        _n('%1$s file, %2$s', '%1$s files, %2$s', files.length, 'free-library'),
        count(files.length),
        size(bytes),
    );

const leftOutSentence = (number: number) =>
    sprintf(
        /* translators: %s: number of files. */
        _n(
            '%s other file is left out. The Library takes EPUB, PDF, DjVu, MOBI and AZW3, and the covers and metadata files beside them.',
            '%s other files are left out. The Library takes EPUB, PDF, DjVu, MOBI and AZW3, and the covers and metadata files beside them.',
            number,
            'free-library',
        ),
        count(number),
    );

const problemSentence = (reason: unknown) =>
    (reason as Partial<SourcesError> | null)?.code === 'other_folder'
        ? __(
              'None of these files is among those that have arrived. Choose the folder that the upload was begun with.',
              'free-library',
          )
        : errorSentence(reason);

export function UploadFolder({
    client,
    owners,
    again,
    leaveGuard,
    onDirtyChange,
    onCancel,
    onSent,
}: {
    client: SourcesClient;
    owners: Owner[];
    /** The upload to go on with. */
    again?: Source;
    /** Asked before the page is left, so that an upload does not stop by accident. */
    leaveGuard?: MutableRefObject<(() => Promise<boolean>) | null> | undefined;
    onDirtyChange?: ((dirty: boolean) => void) | undefined;
    onCancel: () => void;
    /** With the source, and the files that the server would not take. */
    onSent: (source: Source, refused: string[]) => void;
}) {
    const { confirm } = useNotifications();
    const [picked, setPicked] = useState<PickedFolder | null>(null);
    const [label, setLabel] = useState('');
    const [owner, setOwner] = useState(0);
    const [progress, setProgress] = useState<Progress | null>(null);
    const [sending, setSending] = useState(false);
    const [over, setOver] = useState(false);
    const [error, setError] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);
    const chooser = useRef<HTMLInputElement>(null);
    /** The source, once there is one: trying again goes on with it. */
    const [begun, setBegun] = useState<Source | undefined>(again);
    const ending = useRef<AbortController | null>(null);

    useEffect(() => {
        heading.current?.focus();
        return () => ending.current?.abort();
    }, []);
    useEffect(() => {
        if (!sending || !leaveGuard) return undefined;
        leaveGuard.current = () =>
            confirm({
                message: __(
                    'The upload stops when you leave. It can go on later where it was.',
                    'free-library',
                ),
                confirmLabel: __('Leave', 'free-library'),
            });
        onDirtyChange?.(true);
        return () => {
            leaveGuard.current = null;
            onDirtyChange?.(false);
        };
    }, [sending, leaveGuard, onDirtyChange, confirm]);

    const take = (files: PickedFile[]) => {
        const folder = pickFolder(files);
        setError('');
        setProgress(null);
        setPicked(folder);
        if (!again && folder.name !== picked?.name) {
            // Another folder is another source. The first stays in the list, where it can go on or be removed.
            setBegun(undefined);
            setLabel(folder.name);
        }
    };
    const choose = (event: ChangeEvent<HTMLInputElement>) => {
        const files = Array.from(event.target.files ?? []);
        // The same folder can be chosen again.
        event.target.value = '';
        if (files.length)
            take(files.map((file) => ({ path: file.webkitRelativePath || file.name, file })));
    };
    const drop = async (event: DragEvent) => {
        event.preventDefault();
        setOver(false);
        if (sending) return;
        try {
            take(await readDropped(event.dataTransfer.items));
        } catch {
            setError(__('The folder could not be read. Try the button instead.', 'free-library'));
        }
    };

    const submit = async () => {
        if (!picked || sending) return;
        const stop = new AbortController();
        ending.current = stop;
        setError('');
        setSending(true);
        try {
            const made =
                begun ??
                (await client.startUpload(
                    label.trim(),
                    { files: picked.files.length, bytes: picked.bytes },
                    owner,
                ));
            setBegun(made);
            const refused = await sendFolder({
                client,
                sourceId: made.source_id,
                files: picked.files,
                signal: stop.signal,
                onProgress: setProgress,
            });
            stop.signal.throwIfAborted();
            const source = await client.finishUpload(made.source_id);
            if (!stop.signal.aborted) onSent(source, refused);
        } catch (reason) {
            if (stop.signal.aborted) return;
            stop.abort();
            setSending(false);
            setError(problemSentence(reason));
        }
    };

    const total = picked?.files.length ?? 0;
    const percent =
        progress && picked?.bytes ? Math.floor((progress.bytes / picked.bytes) * 100) : 0;
    return (
        <section
            aria-labelledby="fl-upload-folder"
            className={`max-w-2xl rounded-md ${over ? 'outline outline-2 outline-offset-8 outline-dashed' : ''}`}
            onDragOver={(event) => {
                event.preventDefault();
                setOver(!sending);
            }}
            onDragLeave={() => setOver(false)}
            onDrop={(event) => void drop(event)}
        >
            <h2
                id="fl-upload-folder"
                ref={heading}
                tabIndex={-1}
                className="m-0 scroll-mt-20 text-xl font-bold break-words fl-text-text"
            >
                {again
                    ? sprintf(
                          /* translators: %s: name of a source. */
                          __('Go on uploading %s', 'free-library'),
                          again.label,
                      )
                    : __('Upload a folder', 'free-library')}
            </h2>
            <p className="m-0 mt-1 text-sm fl-text-muted">
                {again
                    ? __(
                          'Choose the same folder once more. What has arrived is not sent again.',
                          'free-library',
                      )
                    : __(
                          'All its books go to the Library at once, with the folders they lie in. The Library then reads them, puts the files of one work together and suggests what to add.',
                          'free-library',
                      )}
            </p>
            {!sending && (
                <div className="mt-5 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                    <input
                        ref={chooser}
                        type="file"
                        multiple
                        className="hidden"
                        tabIndex={-1}
                        aria-hidden="true"
                        data-testid="fl-folder-input"
                        onChange={choose}
                        {...{ webkitdirectory: '' }}
                    />
                    {canChoose() ? (
                        <>
                            <button
                                type="button"
                                className={picked ? secondaryButtonClass : primaryButtonClass}
                                onClick={() => chooser.current?.click()}
                            >
                                {picked
                                    ? __('Choose another folder', 'free-library')
                                    : __('Choose a folder', 'free-library')}
                            </button>
                            <span className="fl-text-muted">
                                {__('or drop it on this page', 'free-library')}
                            </span>
                        </>
                    ) : (
                        <p className="m-0 fl-text-text">
                            {__(
                                'This browser cannot choose a folder. Open the Library on a computer.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
            )}
            {picked && (
                <div className="mt-5 text-sm fl-text-text">
                    <p className="m-0 font-bold break-words" dir="auto">
                        {picked.name || label}
                    </p>
                    <p className="m-0 mt-0.5">
                        {total
                            ? amountSentence(picked)
                            : __(
                                  'Nothing in it is a book that the Library can use.',
                                  'free-library',
                              )}
                    </p>
                    {picked.leftOut > 0 && (
                        <p className="m-0 mt-1 fl-text-muted">{leftOutSentence(picked.leftOut)}</p>
                    )}
                </div>
            )}
            {progress && (
                <div className="mt-5 text-sm">
                    <div
                        role="progressbar"
                        aria-label={__('Uploaded', 'free-library')}
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={percent}
                        className="h-2 w-full overflow-hidden rounded-full fl-bg-sunken"
                    >
                        <div className="h-2 fl-bg-action" style={{ width: `${percent}%` }} />
                    </div>
                    <p className="m-0 mt-1.5 fl-text-text">
                        {sprintf(
                            /* translators: 1: number of files that have arrived, 2: number of all files, 3: size of what has arrived, 4: size of everything. */
                            __('%1$s of %2$s files, %3$s of %4$s', 'free-library'),
                            count(progress.files),
                            count(total),
                            size(progress.bytes),
                            size(picked?.bytes ?? 0),
                        )}
                    </p>
                    {sending && (
                        <p className="m-0 mt-1 fl-text-muted">
                            {__(
                                'Keep this page open. If the upload breaks off, it can go on later where it was.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
            )}
            <p role="alert" className={error ? 'm-0 mt-4 text-sm fl-text-danger' : 'm-0'}>
                {error}
            </p>
            <form
                className="mt-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    void submit();
                }}
            >
                {!begun && total > 0 && (
                    <>
                        <label
                            htmlFor="fl-upload-folder-name"
                            className="block text-sm font-bold fl-text-text"
                        >
                            {__('Name in the list of sources', 'free-library')}
                        </label>
                        <input
                            id="fl-upload-folder-name"
                            type="text"
                            maxLength={191}
                            value={label}
                            disabled={sending}
                            onChange={(event) => setLabel(event.target.value)}
                            className="mt-1 mb-5 block w-full max-w-md rounded-md border px-3 py-2 fl-border-control-border fl-bg-surface fl-text-text"
                        />
                        <WhoseBooks
                            id="fl-upload-folder-owner"
                            owners={owners}
                            value={owner}
                            disabled={sending}
                            onChange={setOwner}
                        />
                    </>
                )}
                <div className="mt-5 flex flex-wrap gap-3">
                    {!sending && total > 0 && (
                        <button
                            type="submit"
                            className={primaryButtonClass}
                            disabled={!begun && !label.trim()}
                        >
                            {begun
                                ? __('Go on', 'free-library')
                                : sprintf(
                                      /* translators: %s: number of files. */
                                      _n(
                                          'Upload %s file',
                                          'Upload %s files',
                                          total,
                                          'free-library',
                                      ),
                                      count(total),
                                  )}
                        </button>
                    )}
                    <button type="button" className={secondaryButtonClass} onClick={onCancel}>
                        {sending
                            ? __('Stop', 'free-library')
                            : begun
                              ? __('Back', 'free-library')
                              : __('Cancel', 'free-library')}
                    </button>
                </div>
            </form>
        </section>
    );
}
