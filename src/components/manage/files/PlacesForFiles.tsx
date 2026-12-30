/** The places where new files can go, side by side: what each one means, and what it needs (ADR-0200, ADR-0230). */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { useNotifications } from '../../../contexts/NotificationsContext';
import { useChangeSettings, useSettings } from '../../../contexts/SettingsContext';
import Icon from '../../Icon';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { ConnectServer } from '../sources/ConnectServer';
import { AllowServers } from '../sources/PrepareSite';
import { errorSentence, passwordLeft, size } from '../sources/sourceWords';
import { placeOf, whatItMeans } from './ChoosePlace';
import { ConnectBucket } from './ConnectBucket';
import { filesNumber } from './fileWords';
import type { Bucket, Destination, Nextcloud, StorageAnswer, StorageClient } from './storageClient';

/** The places that are connected and let go here. */
type Elsewhere = 'bucket' | 'nextcloud';

/** Says where new files go. */
export const destinationSentence = (destination: Destination): string =>
    ({
        server: __('New files are stored on this server.', 'free-library'),
        google_drive: __('New files are stored in Google Drive.', 'free-library'),
        bucket: __('New files are stored in the S3 bucket.', 'free-library'),
        nextcloud: __('New files are stored in the Nextcloud.', 'free-library'),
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

/** The server of an address: for a Nextcloud what stands in front of its WebDAV path. */
const serverOf = ({ address }: Nextcloud): string =>
    address.replace(/^https?:\/\//, '').replace(/\/(remote\.php\/dav\/files\/[^/]+\/)?$/, '');

const nextcloudSentence = (nextcloud: Nextcloud): string =>
    sprintf(
        /* translators: 1: folder, 2: address of a Nextcloud, 3: user name there. */
        __('%1$s on %2$s, as %3$s', 'free-library'),
        nextcloud.folder,
        serverOf(nextcloud),
        nextcloud.login,
    );

export function PlacesForFiles({
    client,
    filesIn,
    onConnectDrive,
    onChanged,
    heading: Heading = 'h4',
    children,
}: {
    client: StorageClient;
    /** Address of the list of files in a place. */
    filesIn: (place: Elsewhere) => string;
    /** Shows where Google Drive is connected. */
    onConnectDrive: () => void;
    /** Another place was chosen, or one connected or let go. */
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
    const [connecting, setConnecting] = useState<Elsewhere | null>(null);
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const cards = useRef<Partial<Record<Destination, HTMLHeadingElement | null>>>({});
    /** The card whose form somebody comes back from. */
    const back = useRef<Elsewhere | null>(null);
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
        if (connecting) back.current = connecting;
        else if (back.current) {
            cards.current[back.current]?.focus();
            back.current = null;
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
        if (answer.app_password === 'left')
            notify(
                passwordLeft(
                    storage?.nextcloud
                        ? serverOf(storage.nextcloud)
                        : __('The Nextcloud', 'free-library'),
                ),
                'error',
            );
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

    const { bucket, nextcloud, destination } = storage;
    const stop = () => setConnecting(null);
    if (connecting && !storage.connect.ready)
        return (
            <AllowServers
                title={
                    connecting === 'bucket'
                        ? __('Connect a bucket', 'free-library')
                        : __('Connect a Nextcloud', 'free-library')
                }
                reason={storage.connect.reason}
                onCancel={stop}
            />
        );
    if (connecting === 'nextcloud')
        return (
            <ConnectServer
                client={client.servers}
                first={nextcloud?.service ?? 'nextcloud'}
                uploads={{
                    present: nextcloud && {
                        address:
                            nextcloud.service === 'webdav'
                                ? nextcloud.address
                                : nextcloud.address.replace(
                                      /remote\.php\/dav\/files\/[^/]+\/$/,
                                      '',
                                  ),
                        login: nextcloud.login,
                    },
                    keep: async (connection, folder) => {
                        take(
                            await client.keepNextcloud(
                                connection,
                                nextcloud ? null : (folder ?? ''),
                            ),
                        );
                        stop();
                        notify(__('The Nextcloud is connected.', 'free-library'), 'success');
                    },
                }}
                onCancel={stop}
            />
        );
    if (connecting === 'bucket')
        return (
            <ConnectBucket
                client={client}
                connected={bucket}
                onCancel={stop}
                onDone={(answer) => {
                    take(answer);
                    stop();
                    notify(
                        bucket
                            ? __('The key is changed.', 'free-library')
                            : __('The bucket is connected.', 'free-library'),
                        'success',
                    );
                }}
            />
        );

    /** What is connected there, and how much lies in it. */
    const stateOf = (id: Elsewhere) => {
        const there = id === 'bucket' ? bucket : nextcloud;
        if (!there) return null;
        return (
            <>
                <p className="m-0 mt-3 break-words [overflow-wrap:anywhere]">
                    {'bucket' in there ? bucketSentence(there) : nextcloudSentence(there)}
                </p>
                {there.files > 0 && (
                    <p className="m-0 mt-1">
                        <Link to={filesIn(id)} className="font-bold fl-text-link">
                            {filesNumber(there.files)}
                        </Link>
                        {there.bytes > 0 ? `, ${size(there.bytes)}. ` : '. '}
                        {id === 'bucket'
                            ? __(
                                  'The bucket can be disconnected when no files are left in it.',
                                  'free-library',
                              )
                            : __(
                                  'The Nextcloud can be disconnected when no files are left in it.',
                                  'free-library',
                              )}
                    </p>
                )}
            </>
        );
    };
    const actionsOf = (id: Elsewhere) => {
        const there = id === 'bucket' ? bucket : nextcloud;
        if (there)
            return (
                <>
                    <button
                        type="button"
                        className={quietButtonClass}
                        disabled={working}
                        onClick={() => setConnecting(id)}
                    >
                        {id === 'bucket'
                            ? __('Change the key', 'free-library')
                            : __('Connect again', 'free-library')}
                    </button>
                    {there.files === 0 && (
                        <button
                            type="button"
                            className={quietButtonClass}
                            disabled={working}
                            onClick={() =>
                                void (id === 'bucket'
                                    ? run(
                                          () => client.disconnect(),
                                          __('The bucket is disconnected.', 'free-library'),
                                      )
                                    : run(
                                          () => client.disconnectNextcloud(),
                                          __('The Nextcloud is disconnected.', 'free-library'),
                                      ))
                            }
                        >
                            {__('Disconnect', 'free-library')}
                        </button>
                    )}
                </>
            );
        // One of the two at a time. The other card says so.
        if (bucket || nextcloud) return null;
        return (
            <button
                type="button"
                className={secondaryButtonClass}
                disabled={working}
                onClick={() => setConnecting(id)}
            >
                {id === 'bucket'
                    ? __('Connect a bucket', 'free-library')
                    : __('Connect a Nextcloud', 'free-library')}
            </button>
        );
    };

    return (
        <div className="text-sm fl-text-text">
            <ul className="m-0 grid max-w-4xl list-none gap-4 p-0 sm:grid-cols-2">
                {storage.choices.map(({ id, usable, why_not: whyNot }) => {
                    const current = id === destination;
                    const elsewhere = id === 'bucket' || id === 'nextcloud' ? id : null;
                    return (
                        <li
                            key={id}
                            aria-current={current ? 'true' : undefined}
                            className={`m-0 flex flex-col rounded-lg border p-4 ${current ? 'fl-border-action' : 'fl-border-border'}`}
                        >
                            <Heading
                                ref={(element: HTMLHeadingElement | null) => {
                                    cards.current[id] = element;
                                    if (current && element) chosenCard.current = element;
                                }}
                                tabIndex={-1}
                                className="m-0 text-base font-bold fl-text-text"
                            >
                                {placeOf(id)}
                            </Heading>
                            <p className="m-0 mt-1 fl-text-muted">{whatItMeans(id)}</p>
                            {elsewhere && stateOf(elsewhere)}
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
                                {elsewhere && actionsOf(elsewhere)}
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
