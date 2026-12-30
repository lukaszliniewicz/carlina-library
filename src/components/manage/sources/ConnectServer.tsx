/**
 * Connecting a Nextcloud: its address, the permission given on its own page, then the folder.
 * Another WebDAV server has no such page and is connected with a login, S3 storage with a key.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { ChooseFolder } from './ChooseFolder';
import { Field } from './Field';
import type { Connection, FolderAnswer, Owner, Source, SourcesClient } from './sourcesClient';
import { accountOf, addressOf, bucketOf, errorSentence } from './sourceWords';

/** How often the Library asks whether access has been allowed. */
const ASK_MS = 3000;

/** Answers after which the Library asks again. */
const PASSING = ['offline', 'source_connection_no_answer', 'source_connection_busy'];

type Kind = Exclude<Source['service'], 'gdrive' | null>;

interface Common {
    client: SourcesClient;
    /** What is connected to begin with. */
    first: Kind;
    onCancel: () => void;
}

interface ForSource extends Common {
    /** The source whose server is connected again. Without one, a new source is made. */
    again?: Source;
    /** Who can own the source, if anybody. */
    owners: Owner[];
    onDone: (source: Source) => void;
    uploads?: undefined;
}

/** The server is where the Library keeps its uploads, and not a source. */
interface ForUploads extends Common {
    uploads: {
        /** The account that gets a new password. Without one, a folder is chosen. */
        present: { address: string; login: string } | null;
        /** Take the connection for the storage. The root of the account has no folder. */
        keep: (connection: string, folder: string | null) => Promise<void>;
    };
    again?: undefined;
    owners?: undefined;
    onDone?: undefined;
}

/** The Library makes a folder of its own in the one that is chosen, and that may lie beside a source in it. */
function besideSources(answer: FolderAnswer): FolderAnswer {
    const without = <Entry extends Pick<FolderAnswer, 'blocked'>>(entry: Entry): Entry =>
        entry.blocked?.reason === 'contains_source' ? { ...entry, blocked: null } : entry;
    return { ...without(answer), folders: answer.folders.map(without) };
}

const kindTitle = (kind: Kind): string =>
    ({
        nextcloud: __('Connect a Nextcloud', 'free-library'),
        webdav: __('Connect a WebDAV server', 'free-library'),
        s3: __('Connect S3 storage', 'free-library'),
    })[kind];

export function ConnectServer({
    client,
    first,
    again,
    owners,
    uploads,
    onDone,
    onCancel,
}: ForSource | ForUploads) {
    const [kind, setKind] = useState(first);
    const nextcloud = kind === 'nextcloud';
    const [address, setAddress] = useState(
        again ? addressOf(again) : (uploads?.present?.address ?? ''),
    );
    const [login, setLogin] = useState(
        (again && accountOf(again)) ?? uploads?.present?.login ?? '',
    );
    const [bucket, setBucket] = useState((again && bucketOf(again)) ?? '');
    const [accessKey, setAccessKey] = useState('');
    const [region, setRegion] = useState('');
    /** The password, or the secret that belongs to the access key. */
    const [secret, setSecret] = useState('');
    const [connection, setConnection] = useState<Connection | null>(null);
    const [asking, setAsking] = useState(false);
    const [error, setError] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);
    /** A connection that nobody used yet: given up when the person leaves. */
    const open = useRef<string | null>(null);
    const left = useRef(false);

    useEffect(() => heading.current?.focus(), [connection?.state, kind]);
    // It runs out by itself; giving it up at once only takes the permission back sooner.
    const giveUp = useCallback(
        (id: string | null) => {
            if (id) void client.disconnect(id).catch(() => undefined);
        },
        [client],
    );
    useEffect(() => {
        left.current = false;
        return () => {
            left.current = true;
            giveUp(open.current);
        };
    }, [giveUp]);

    /** While the site takes a connection into use, leaving must not withdraw its password. */
    const takeUp = async <Taken,>(id: string, request: () => Promise<Taken>) => {
        open.current = null;
        try {
            return await request();
        } catch (reason) {
            if (left.current) giveUp(id);
            else open.current = id;
            throw reason;
        }
    };

    const settle = async (next: Connection) => {
        const id = next.state === 'expired' ? null : next.id;
        if (left.current) {
            giveUp(id);
            return;
        }
        if (open.current !== id) giveUp(open.current);
        open.current = id;
        if (next.state === 'connected' && again) {
            onDone(await takeUp(next.id, () => client.reconnect(again.source_id, next.id)));
            return;
        }
        if (next.state === 'connected' && uploads?.present) {
            await takeUp(next.id, () => uploads.keep(next.id, null));
            return;
        }
        setConnection(next);
    };

    const connect = async (event: FormEvent) => {
        event.preventDefault();
        setAsking(true);
        setError('');
        try {
            await settle(
                await (kind === 's3'
                    ? client.connectBucket(address.trim(), {
                          bucket: bucket.trim(),
                          accessKey: accessKey.trim(),
                          secret: secret.trim(),
                          region: region.trim(),
                      })
                    : client.connect(
                          address.trim(),
                          nextcloud ? undefined : { login: login.trim(), password: secret },
                      )),
            );
            setSecret('');
        } catch (reason) {
            setError(errorSentence(reason));
        } finally {
            setAsking(false);
        }
    };

    const waiting = connection?.state === 'waiting' ? connection.id : null;
    const next = useRef(settle);
    next.current = settle;
    useEffect(() => {
        if (!waiting) return undefined;
        let live = true;
        let timer = 0;
        const ask = async () => {
            try {
                const value = await client.connection(waiting);
                if (live && value.state !== 'waiting') {
                    await next.current(value);
                    return;
                }
                if (live) setError('');
            } catch (reason) {
                if (!live) return;
                setError(errorSentence(reason));
                // The site or the server may be away for a moment. Anything else was a decision.
                if (!PASSING.includes((reason as { code?: string }).code ?? '')) {
                    setConnection(null);
                    return;
                }
            }
            if (live) timer = window.setTimeout(ask, ASK_MS);
        };
        timer = window.setTimeout(ask, ASK_MS);
        return () => {
            live = false;
            window.clearTimeout(timer);
        };
    }, [client, waiting]);

    if (connection?.state === 'connected') {
        const { bucket: inBucket } = connection;
        const place = inBucket ?? connection.server ?? address.trim();
        if (uploads)
            return (
                <ChooseFolder
                    title={sprintf(
                        /* translators: %s: address of a server, such as cloud.example.org. */
                        __('Choose a folder on %s', 'free-library'),
                        place,
                    )}
                    words={{
                        intro: __(
                            'The Library makes a folder of its own, “Carlina Library”, in the one that you choose. It writes and deletes nothing outside that.',
                            'free-library',
                        ),
                        action: __('Use this folder', 'free-library'),
                        doing: __('Trying the folder…', 'free-library'),
                    }}
                    roots={[{ id: connection.id, label: place, ready: true }]}
                    folders={async (id, folder) =>
                        besideSources(await client.connectedFolders(id, folder))
                    }
                    owners={[]}
                    add={(id, folder) => takeUp(id, () => uploads.keep(id, folder))}
                    onAdded={() => undefined}
                    onCancel={onCancel}
                />
            );
        return (
            <ChooseFolder
                title={
                    inBucket
                        ? sprintf(
                              /* translators: %s: name of a bucket in S3 storage. */
                              __('Choose a folder in the bucket %s', 'free-library'),
                              inBucket,
                          )
                        : sprintf(
                              /* translators: %s: address of a server, such as cloud.example.org. */
                              __('Choose a folder on %s', 'free-library'),
                              place,
                          )
                }
                roots={[{ id: connection.id, label: place, ready: true }]}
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

    const refusal = error && (
        <p role="alert" className="mt-4 text-sm fl-text-danger">
            {error}
        </p>
    );
    const title = again
        ? sprintf(
              /* translators: %s: name of a source. */
              __('Connect %s again', 'free-library'),
              again.label,
          )
        : uploads?.present
          ? __('Connect the Nextcloud again', 'free-library')
          : kindTitle(kind);

    return (
        <section aria-labelledby="fl-connect" className="max-w-2xl">
            <h2
                id="fl-connect"
                ref={heading}
                tabIndex={-1}
                className="m-0 text-xl font-bold fl-text-text"
            >
                {title}
            </h2>
            {waiting ? (
                <>
                    <p className="m-0 mt-2 text-sm fl-text-text">
                        {__(
                            'Open your Nextcloud, log in and allow access. Then come back: this page goes on by itself.',
                            'free-library',
                        )}
                    </p>
                    <div className="mt-5 flex flex-wrap gap-3">
                        <a
                            href={connection?.login_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className={primaryButtonClass}
                        >
                            {__('Open the Nextcloud', 'free-library')}
                        </a>
                        <button type="button" className={secondaryButtonClass} onClick={onCancel}>
                            {__('Cancel', 'free-library')}
                        </button>
                    </div>
                    <p role="status" className="mt-4 text-sm fl-text-muted">
                        {__('Waiting for access to be allowed…', 'free-library')}
                    </p>
                    {refusal}
                </>
            ) : (
                <>
                    <p className="m-0 mt-2 text-sm fl-text-muted">
                        {uploads
                            ? __(
                                  'The Library keeps new files there, in a folder of its own. An account that is only for the Library is safest: the site then has access to nothing else of yours.',
                                  'free-library',
                              )
                            : kind === 's3'
                              ? __(
                                    'The Library reads the books where they are and changes nothing there. A key that may only list the bucket and read its files is enough.',
                                    'free-library',
                                )
                              : __(
                                    'The Library reads the books where they are and changes nothing there. It can open whatever the account can open that allows the access.',
                                    'free-library',
                                )}
                    </p>
                    {connection?.state === 'expired' && (
                        <p role="status" className="mt-4 text-sm fl-text-text">
                            {__(
                                'Access was not allowed in time. Connect once more.',
                                'free-library',
                            )}
                        </p>
                    )}
                    <form className="mt-5 space-y-4" onSubmit={(event) => void connect(event)}>
                        <Field
                            name="address"
                            inputMode="url"
                            required
                            value={address}
                            onChange={setAddress}
                            label={
                                {
                                    nextcloud: __('Address of the Nextcloud', 'free-library'),
                                    webdav: __('WebDAV address', 'free-library'),
                                    s3: __('Address of the storage', 'free-library'),
                                }[kind]
                            }
                            help={
                                {
                                    nextcloud: __('For example cloud.example.org', 'free-library'),
                                    webdav: __(
                                        'The full address of the folder that the server gives you for WebDAV',
                                        'free-library',
                                    ),
                                    s3: __(
                                        'As your provider gives it, for example s3.eu-central-1.amazonaws.com',
                                        'free-library',
                                    ),
                                }[kind]
                            }
                        />
                        {kind === 'webdav' && (
                            <>
                                <Field
                                    name="login"
                                    required
                                    value={login}
                                    onChange={setLogin}
                                    label={__('User name', 'free-library')}
                                />
                                <Field
                                    name="password"
                                    type="password"
                                    autoComplete="new-password"
                                    required
                                    value={secret}
                                    onChange={setSecret}
                                    label={__('Password or app password', 'free-library')}
                                    help={__(
                                        'If the server can make app passwords, make one for the Library.',
                                        'free-library',
                                    )}
                                />
                            </>
                        )}
                        {kind === 's3' && (
                            <>
                                <Field
                                    name="bucket"
                                    required
                                    value={bucket}
                                    onChange={setBucket}
                                    label={__('Bucket', 'free-library')}
                                />
                                <Field
                                    name="access-key"
                                    required
                                    value={accessKey}
                                    onChange={setAccessKey}
                                    label={__('Access key', 'free-library')}
                                />
                                <Field
                                    name="secret"
                                    type="password"
                                    autoComplete="new-password"
                                    required
                                    value={secret}
                                    onChange={setSecret}
                                    label={__('Secret key', 'free-library')}
                                />
                                <Field
                                    name="region"
                                    value={region}
                                    onChange={setRegion}
                                    label={__('Region (optional)', 'free-library')}
                                    help={__(
                                        'The Library finds it out by itself. Give it only if that fails.',
                                        'free-library',
                                    )}
                                />
                            </>
                        )}
                        <div className="flex flex-wrap gap-3">
                            <button type="submit" className={primaryButtonClass} disabled={asking}>
                                {asking
                                    ? __('Connecting…', 'free-library')
                                    : __('Connect', 'free-library')}
                            </button>
                            <button
                                type="button"
                                className={secondaryButtonClass}
                                onClick={onCancel}
                            >
                                {__('Cancel', 'free-library')}
                            </button>
                        </div>
                    </form>
                    {refusal}
                    {!again && kind !== 's3' && (
                        <button
                            type="button"
                            className={`${quietButtonClass} -ms-3 mt-4`}
                            onClick={() => {
                                setKind(nextcloud ? 'webdav' : 'nextcloud');
                                setSecret('');
                                setError('');
                                setConnection(null);
                            }}
                        >
                            {nextcloud
                                ? __('Connect another WebDAV server instead', 'free-library')
                                : __('Connect a Nextcloud instead', 'free-library')}
                        </button>
                    )}
                </>
            )}
        </section>
    );
}
