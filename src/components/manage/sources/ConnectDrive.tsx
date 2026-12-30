/** A folder in the Google Drive that the Library is connected to already. Nobody has to log in for it. */
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link } from 'react-router-dom';
import { LoadingStatus } from '../../ui/LoadingStatus';
import { primaryButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { ChooseFolder } from './ChooseFolder';
import type { Connection, Owner, Source, SourcesClient } from './sourcesClient';
import { errorSentence } from './sourceWords';

/** Refusals that are dealt with in the settings. */
const SETTINGS = ['source_connection_drive_off', 'source_connection_drive_refused'];

interface Props {
    client: SourcesClient;
    /** Who can own the source, if anybody. */
    owners: Owner[];
    onDone: (source: Source) => void;
    onCancel: () => void;
}

export function ConnectDrive({ client, owners, onDone, onCancel }: Props) {
    const [connection, setConnection] = useState<Connection | null>(null);
    const [error, setError] = useState<{ said: string; settings: boolean } | null>(null);
    const [attempt, setAttempt] = useState(0);
    const heading = useRef<HTMLHeadingElement>(null);
    /** The connection that goes when this is left. */
    const open = useRef<string | null>(null);
    const left = useRef(false);

    useEffect(() => heading.current?.focus(), []);
    useEffect(() => {
        left.current = false;
        return () => {
            left.current = true;
        };
    }, []);
    useEffect(() => {
        let live = true;
        const giveUp = () => {
            if (open.current) void client.disconnect(open.current).catch(() => undefined);
            open.current = null;
        };
        setError(null);
        client.connectDrive().then(
            (made) => {
                open.current = made.id;
                if (live) setConnection(made);
                else giveUp();
            },
            (reason: { code?: string }) =>
                live &&
                setError({
                    said: errorSentence(reason),
                    settings: SETTINGS.includes(reason.code ?? ''),
                }),
        );
        return () => {
            live = false;
            giveUp();
        };
    }, [client, attempt]);

    /** While the source is made from it, leaving does not take the connection away. */
    const takeUp = async (id: string, request: () => Promise<Source>) => {
        open.current = null;
        try {
            return await request();
        } catch (reason) {
            if (left.current) void client.disconnect(id).catch(() => undefined);
            else open.current = id;
            throw reason;
        }
    };

    if (connection) {
        const account = connection.account ?? '';
        return (
            <ChooseFolder
                title={sprintf(
                    /* translators: %s: email address of a Google account. */
                    __('Choose a folder in the Google Drive of %s', 'free-library'),
                    account,
                )}
                note={__(
                    'Books that lie there as files are read. Documents that were written in Google Docs, and shortcuts to files elsewhere, are left out.',
                    'free-library',
                )}
                roots={[{ id: connection.id, label: __('My Drive', 'free-library'), ready: true }]}
                folders={client.connectedFolders}
                owners={owners}
                add={(id, folder, label, owner) =>
                    takeUp(id, () => client.addConnected(id, folder, label, owner))
                }
                onAdded={onDone}
                onCancel={onCancel}
            />
        );
    }
    return (
        <section aria-labelledby="fl-connect-drive" className="max-w-2xl">
            <h2
                id="fl-connect-drive"
                ref={heading}
                tabIndex={-1}
                className="m-0 text-xl font-bold fl-text-text"
            >
                {__('Use Google Drive', 'free-library')}
            </h2>
            {error ? (
                <p role="alert" className="mt-4 text-sm fl-text-text">
                    {error.said}
                </p>
            ) : (
                <LoadingStatus label={__('Asking Google…', 'free-library')} />
            )}
            <div className="mt-5 flex flex-wrap gap-3">
                {error?.settings && (
                    <Link to="?tab=settings&section=google" className={primaryButtonClass}>
                        {__('Open the settings for Google', 'free-library')}
                    </Link>
                )}
                {error && !error.settings && (
                    <button
                        type="button"
                        className={primaryButtonClass}
                        onClick={() => setAttempt((value) => value + 1)}
                    >
                        {__('Try again', 'free-library')}
                    </button>
                )}
                <button type="button" className={secondaryButtonClass} onClick={onCancel}>
                    {__('Cancel', 'free-library')}
                </button>
            </div>
        </section>
    );
}
