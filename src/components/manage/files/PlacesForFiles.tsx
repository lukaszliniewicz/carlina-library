/** The places where new files can go, side by side: what each one means, and what it needs (ADR-0200). */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { useChangeSettings, useSettings } from '../../../contexts/SettingsContext';
import Icon from '../../Icon';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { AllowServers } from '../sources/PrepareSite';
import { errorSentence, size } from '../sources/sourceWords';
import { placeOf, whatItMeans } from './ChoosePlace';
import { ConnectBucket } from './ConnectBucket';
import { filesNumber } from './fileWords';
import type { Bucket, Destination, StorageAnswer, StorageClient } from './storageClient';

/** Says where new files go. */
export const destinationSentence = (destination: Destination): string =>
    ({
        server: __('New files are stored on this server.', 'free-library'),
        google_drive: __('New files are stored in Google Drive.', 'free-library'),
        bucket: __('New files are stored in the S3 bucket.', 'free-library'),
    })[destination];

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

export function PlacesForFiles({
    client,
    bucketFiles,
    onConnectDrive,
    onChanged,
    heading: Heading = 'h4',
    children,
}: {
    client: StorageClient;
    /** Address of the list of files in the bucket. */
    bucketFiles: string;
    /** Shows where Google Drive is connected. */
    onConnectDrive: () => void;
    /** Another place was chosen, or a bucket connected or let go. */
    onChanged?: () => void;
    /** Level of the names of the places on this page. */
    heading?: 'h3' | 'h4';
    /** What stands below, once the places are known. */
    children?: (storage: StorageAnswer, working: boolean) => ReactNode;
}) {
    const { notify } = useNotifications();
    const { gdrive_enabled: hasDrive, direct_upload_threshold_bytes: direct } = useSettings();
    const change = useChangeSettings();
    const [storage, setStorage] = useState<StorageAnswer | null>(null);
    const [connecting, setConnecting] = useState(false);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const bucketCard = useRef<HTMLHeadingElement | null>(null);
    /** Whether somebody comes back from the form, and to its card. */
    const back = useRef(false);
    const chosenCard = useRef<HTMLHeadingElement | null>(null);
    /** Whether a place has just been chosen here. */
    const chosen = useRef(false);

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
        if (connecting) back.current = true;
        else if (back.current) {
            back.current = false;
            bucketCard.current?.focus();
        }
    }, [connecting]);

    // The button that chose a place is gone with the choice: its card takes the focus, unless somebody went on.
    useEffect(() => {
        const heading = chosen.current ? chosenCard.current : null;
        if (!heading || working) return;
        chosen.current = false;
        const page = heading.ownerDocument;
        if (!page.activeElement || page.activeElement === page.body) heading.focus();
    }, [storage, working]);

    const take = (answer: StorageAnswer) => {
        setStorage(answer);
        // The forms that upload go by this too.
        change({
            upload_storage: answer.destination,
            gdrive_only_uploads: answer.destination === 'google_drive' ? '1' : '',
        });
        onChanged?.();
    };
    const run = async (request: () => Promise<StorageAnswer>, done: string) => {
        if (working) return;
        setWorking(true);
        setError('');
        try {
            take(await request());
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

    const { bucket, destination } = storage;
    if (connecting)
        return storage.connect.ready ? (
            <ConnectBucket
                client={client}
                connected={bucket}
                onCancel={() => setConnecting(false)}
                onDone={(answer) => {
                    take(answer);
                    setConnecting(false);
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

    const bucketState = bucket && (
        <>
            <p className="m-0 mt-3 break-words [overflow-wrap:anywhere]">
                {bucketSentence(bucket)}
            </p>
            {bucket.files > 0 && (
                <p className="m-0 mt-1">
                    <Link to={bucketFiles} className="font-bold fl-text-link">
                        {filesNumber(bucket.files)}
                    </Link>
                    {`, ${size(bucket.bytes)}. `}
                    {__(
                        'The bucket can be disconnected when no files are left in it.',
                        'free-library',
                    )}
                </p>
            )}
        </>
    );
    const bucketActions = bucket ? (
        <>
            <button
                type="button"
                className={quietButtonClass}
                disabled={working}
                onClick={() => setConnecting(true)}
            >
                {__('Change the key', 'free-library')}
            </button>
            {bucket.files === 0 && (
                <button
                    type="button"
                    className={quietButtonClass}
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
        </>
    ) : (
        <button
            type="button"
            className={secondaryButtonClass}
            disabled={working}
            onClick={() => setConnecting(true)}
        >
            {__('Connect a bucket', 'free-library')}
        </button>
    );

    return (
        <div className="text-sm fl-text-text">
            <ul className="m-0 grid list-none gap-4 p-0 [grid-template-columns:repeat(auto-fit,minmax(min(100%,15rem),1fr))]">
                {storage.choices.map(({ id, usable, why_not: whyNot }) => {
                    const current = id === destination;
                    return (
                        <li
                            key={id}
                            aria-current={current ? 'true' : undefined}
                            className={`m-0 flex flex-col rounded-lg border p-4 ${current ? 'fl-border-action' : 'fl-border-border'}`}
                        >
                            <Heading
                                ref={(element: HTMLHeadingElement | null) => {
                                    if (id === 'bucket') bucketCard.current = element;
                                    if (current && element) chosenCard.current = element;
                                }}
                                tabIndex={-1}
                                className="m-0 text-base font-bold fl-text-text"
                            >
                                {placeOf(id)}
                            </Heading>
                            <p className="m-0 mt-1 fl-text-muted">{whatItMeans(id)}</p>
                            {id === 'bucket' && bucketState}
                            {whyNot && <p className="m-0 mt-3">{whyNot}</p>}
                            <div className="mt-auto flex flex-wrap items-center gap-x-2 gap-y-2 pt-4">
                                {current ? (
                                    <p className="m-0 inline-flex min-h-[44px] items-center gap-2 pe-2 font-bold sm:min-h-[36px]">
                                        <Icon name="yes" />
                                        {__('New files go here', 'free-library')}
                                    </p>
                                ) : (
                                    usable && (
                                        <button
                                            type="button"
                                            className={secondaryButtonClass}
                                            disabled={working}
                                            onClick={() =>
                                                void run(async () => {
                                                    const answer = await client.choose(id);
                                                    chosen.current = true;
                                                    return answer;
                                                }, destinationSentence(id))
                                            }
                                        >
                                            {__('Put new files here', 'free-library')}
                                            <span className="sr-only">: {placeOf(id)}</span>
                                        </button>
                                    )
                                )}
                                {id === 'bucket' && bucketActions}
                                {id === 'google_drive' && !hasDrive && (
                                    <button
                                        type="button"
                                        className={secondaryButtonClass}
                                        onClick={onConnectDrive}
                                    >
                                        {__('Connect Google Drive', 'free-library')}
                                    </button>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ul>
            {error && (
                <p role="alert" className="m-0 mt-3 fl-text-danger">
                    {error}
                </p>
            )}
            <p className="m-0 mt-4 max-w-2xl fl-text-muted">
                {__(
                    'Covers, photographs and subtitles are always kept on this server.',
                    'free-library',
                )}
                {hasDrive && Boolean(direct) && destination === 'server' && (
                    <>
                        {' '}
                        {sprintf(
                            /* translators: %d: size of a file in megabytes. */
                            __(
                                'Files over %d MB go from the browser straight to Google Drive.',
                                'free-library',
                            ),
                            Math.round((direct ?? 0) / 1048576),
                        )}
                    </>
                )}
            </p>
            {children?.(storage, working)}
        </div>
    );
}
