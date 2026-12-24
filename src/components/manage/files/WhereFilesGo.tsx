/** Where new files are stored: on this server, in Google Drive or in a bucket (ADR-0200). */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { AllowServers } from '../sources/PrepareSite';
import { errorSentence, size } from '../sources/sourceWords';
import { ConnectBucket } from './ConnectBucket';
import { filesNumber } from './fileWords';
import type { Bucket, Destination, StorageAnswer, StorageClient } from './storageClient';

const placeOf = (destination: Destination): string =>
    ({
        server: __('On this server', 'free-library'),
        google_drive: __('In Google Drive', 'free-library'),
        bucket: __('In an S3 bucket', 'free-library'),
    })[destination];

const whatItMeans = (destination: Destination): string =>
    ({
        server: __(
            'Files that everybody may read lie in an open folder, all others in a private one.',
            'free-library',
        ),
        google_drive: __(
            'In the account that is connected. Files that everybody may read can be opened there by anyone who has the link.',
            'free-library',
        ),
        bucket: __(
            'With Amazon, Backblaze, Cloudflare or another provider, or on your own MinIO. The bucket stays private, and readers get every file through this site. The Library does not encrypt files there.',
            'free-library',
        ),
    })[destination];

/** The line on the Files tab that says where new files go. */
export const destinationSentence = (destination: Destination): string =>
    ({
        server: __('New files are stored on this server.', 'free-library'),
        google_drive: __('New files are stored in Google Drive.', 'free-library'),
        bucket: __('New files are stored in the S3 bucket.', 'free-library'),
    })[destination];

/** Said instead while the chosen place cannot be used. */
export const fallbackSentence = (chosen: Exclude<Destination, 'server'>): string =>
    ({
        google_drive: __(
            'New files should go to Google Drive, which cannot be used at the moment. They are stored on this server instead.',
            'free-library',
        ),
        bucket: __(
            'New files should go to the S3 bucket, which cannot be used at the moment. They are stored on this server instead.',
            'free-library',
        ),
    })[chosen];

function bucketSentence({ address, bucket, folder }: Bucket): string {
    const server = address.replace(/^https?:\/\//, '');
    return folder
        ? sprintf(
              /* translators: 1: folder, 2: name of an S3 bucket, 3: address of the storage. */
              __('%1$s in the bucket %2$s on %3$s', 'free-library'),
              folder,
              bucket,
              server,
          )
        : sprintf(
              /* translators: 1: name of an S3 bucket, 2: address of the storage. */
              __('The whole bucket %1$s on %2$s', 'free-library'),
              bucket,
              server,
          );
}

export function WhereFilesGo({
    client,
    bucketFiles,
    onChosen,
    onClose,
}: {
    client: StorageClient;
    /** Address of the list of files in the bucket. */
    bucketFiles: string;
    onChosen: (destination: Destination) => void;
    onClose: () => void;
}) {
    const { notify } = useNotifications();
    const [storage, setStorage] = useState<StorageAnswer | null>(null);
    const [choice, setChoice] = useState<Destination | null>(null);
    const [connecting, setConnecting] = useState(false);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const heading = useRef<HTMLHeadingElement>(null);
    const shown = storage !== null && !connecting;

    useEffect(() => {
        let live = true;
        setError('');
        client.read().then(
            (answer) => live && setStorage(answer),
            (reason: unknown) => live && setError(errorSentence(reason)),
        );
        return () => {
            live = false;
        };
    }, [client, attempt]);
    useEffect(() => {
        if (shown) heading.current?.focus();
    }, [shown]);

    const take = (answer: StorageAnswer) => {
        setStorage(answer);
        onChosen(answer.destination);
    };
    const run = async (request: () => Promise<StorageAnswer>, done: string) => {
        if (working) return;
        setWorking(true);
        setError('');
        try {
            take(await request());
            setChoice(null);
            notify(done, 'success');
        } catch (reason) {
            setError(errorSentence(reason));
        } finally {
            setWorking(false);
        }
    };

    if (!storage)
        return error ? (
            <p role="alert" className="m-0 text-sm fl-text-danger">
                {error}{' '}
                <button
                    type="button"
                    className="font-bold underline"
                    onClick={() => setAttempt((value) => value + 1)}
                >
                    {__('Try again', 'free-library')}
                </button>
            </p>
        ) : (
            <LoadingStatus label={__('Loading…', 'free-library')} />
        );

    const { bucket } = storage;
    if (connecting)
        return storage.connect.ready ? (
            <ConnectBucket
                client={client}
                connected={bucket}
                onCancel={() => setConnecting(false)}
                onDone={(answer) => {
                    take(answer);
                    setConnecting(false);
                    if (!bucket && answer.destination !== 'bucket') setChoice('bucket');
                    notify(
                        bucket
                            ? __('The key is changed.', 'free-library')
                            : __('The bucket is connected.', 'free-library'),
                        'success',
                    );
                }}
            />
        ) : (
            <AllowServers
                title={__('Connect a bucket', 'free-library')}
                reason={storage.connect.reason}
                onCancel={() => setConnecting(false)}
            />
        );

    const chosen = choice ?? storage.destination;
    const save = (event: FormEvent) => {
        event.preventDefault();
        void run(() => client.choose(chosen), destinationSentence(chosen));
    };

    return (
        <section aria-labelledby="fl-where-files-go" className="max-w-2xl text-sm fl-text-text">
            <button type="button" className={`${quietButtonClass} -ms-3`} onClick={onClose}>
                {__('Back to the files', 'free-library')}
            </button>
            <h2
                id="fl-where-files-go"
                ref={heading}
                tabIndex={-1}
                className="m-0 mt-2 scroll-mt-20 text-xl font-bold"
            >
                {__('Where new files are stored', 'free-library')}
            </h2>
            <p className="m-0 mt-2">
                {__(
                    'The files that are already there stay where they are. Covers, photographs and subtitles are always kept on this server.',
                    'free-library',
                )}
            </p>
            <form className="mt-5" onSubmit={save}>
                <fieldset className="m-0 border-0 p-0" disabled={working}>
                    <legend className="sr-only">
                        {__('Where new files are stored', 'free-library')}
                    </legend>
                    {storage.choices.map(({ id, usable, why_not: whyNot }) => (
                        <div key={id} className="border-t py-3 fl-border-border">
                            <label
                                htmlFor={`fl-store-${id}`}
                                className={`flex items-start gap-3 ${usable ? 'cursor-pointer' : ''}`}
                            >
                                <input
                                    id={`fl-store-${id}`}
                                    type="radio"
                                    name="fl-store"
                                    value={id}
                                    disabled={!usable}
                                    checked={chosen === id}
                                    aria-describedby={`fl-store-${id}-help`}
                                    onChange={() => setChoice(id)}
                                    className="mt-0.5 h-[18px] w-[18px] shrink-0"
                                />
                                <span className={`font-bold ${usable ? '' : 'fl-text-muted'}`}>
                                    {placeOf(id)}
                                </span>
                            </label>
                            <div id={`fl-store-${id}-help`} className="ps-[30px]">
                                <p className="m-0 mt-1 fl-text-muted">{whatItMeans(id)}</p>
                                {whyNot && <p className="m-0 mt-1">{whyNot}</p>}
                            </div>
                        </div>
                    ))}
                </fieldset>
                {error && (
                    <p role="alert" className="m-0 mt-2 fl-text-danger">
                        {error}
                    </p>
                )}
                <button
                    type="submit"
                    className={`${primaryButtonClass} mt-3`}
                    disabled={working || chosen === storage.destination}
                >
                    {__('Save', 'free-library')}
                </button>
            </form>
            <h3 className="m-0 mt-10 text-base font-bold">{__('S3 bucket', 'free-library')}</h3>
            {bucket ? (
                <>
                    <p className="m-0 mt-2 break-words [overflow-wrap:anywhere]">
                        {bucketSentence(bucket)}
                    </p>
                    <p className="m-0 mt-1">
                        {bucket.files > 0 ? (
                            <>
                                <Link to={bucketFiles} className="font-bold fl-text-link">
                                    {filesNumber(bucket.files)}
                                </Link>
                                {`, ${size(bucket.bytes)}. `}
                                {__(
                                    'The bucket can be disconnected when no files are left in it.',
                                    'free-library',
                                )}
                            </>
                        ) : (
                            __('It holds no files of the Library.', 'free-library')
                        )}
                    </p>
                    <div className="mt-4 flex flex-wrap gap-3">
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            disabled={working}
                            onClick={() => setConnecting(true)}
                        >
                            {__('Change the key', 'free-library')}
                        </button>
                        {bucket.files === 0 && (
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                disabled={working}
                                onClick={() =>
                                    void run(
                                        () => client.disconnect(),
                                        __('The bucket is disconnected.', 'free-library'),
                                    )
                                }
                            >
                                {__('Disconnect', 'free-library')}
                            </button>
                        )}
                    </div>
                </>
            ) : (
                <>
                    <p className="m-0 mt-2">{__('No bucket is connected.', 'free-library')}</p>
                    <button
                        type="button"
                        className={`${secondaryButtonClass} mt-4`}
                        onClick={() => setConnecting(true)}
                    >
                        {__('Connect a bucket', 'free-library')}
                    </button>
                </>
            )}
        </section>
    );
}
