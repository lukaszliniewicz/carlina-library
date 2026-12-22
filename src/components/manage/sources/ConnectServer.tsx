/**
 * Connecting a Nextcloud: its address, the permission given on its own page, then the folder.
 * Another WebDAV server has no such page and is connected with a login.
 */
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../../ui/buttonStyles';
import { ChooseFolder } from './ChooseFolder';
import type { Connection, Source, SourcesClient } from './sourcesClient';
import { accountOf, errorSentence, serverOf } from './sourceWords';

/** How often the Library asks whether access has been allowed. */
const ASK_MS = 3000;

/** Answers after which the Library asks again. */
const PASSING = ['offline', 'source_connection_no_answer', 'source_connection_busy'];

const inputClass =
    'mt-1 block w-full max-w-md rounded-md border px-3 py-2 fl-border-control-border fl-bg-surface fl-text-text';

interface Props {
    client: SourcesClient;
    /** The source whose server is connected again. Without one, a new source is made. */
    again: Source | undefined;
    onDone: (source: Source) => void;
    onCancel: () => void;
}

export function ConnectServer({ client, again, onDone, onCancel }: Props) {
    const [nextcloud, setNextcloud] = useState(again?.service !== 'webdav');
    const [address, setAddress] = useState((again && serverOf(again)) ?? '');
    const [login, setLogin] = useState((again && accountOf(again)) ?? '');
    const [password, setPassword] = useState('');
    const [connection, setConnection] = useState<Connection | null>(null);
    const [asking, setAsking] = useState(false);
    const [error, setError] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);
    /** A connection that nobody used yet: given up when the person leaves. */
    const open = useRef<string | null>(null);
    const left = useRef(false);

    useEffect(() => heading.current?.focus(), [connection?.state, nextcloud]);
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
    const takeUp = async (id: string, request: () => Promise<Source>) => {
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
        setConnection(next);
    };

    const connect = async (event: FormEvent) => {
        event.preventDefault();
        setAsking(true);
        setError('');
        try {
            await settle(
                await client.connect(
                    address.trim(),
                    nextcloud ? undefined : { login: login.trim(), password },
                ),
            );
            setPassword('');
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
        const server = connection.server ?? address.trim();
        return (
            <ChooseFolder
                title={sprintf(
                    /* translators: %s: address of a server, such as cloud.example.org. */
                    __('Choose a folder on %s', 'free-library'),
                    server,
                )}
                roots={[{ id: connection.id, label: server, ready: true }]}
                folders={client.connectedFolders}
                add={(id, folder, label) =>
                    takeUp(id, () => client.addConnected(id, folder, label))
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
        : nextcloud
          ? __('Connect a Nextcloud', 'free-library')
          : __('Connect a WebDAV server', 'free-library');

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
                        {__(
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
                        <div>
                            <label
                                htmlFor="fl-connect-address"
                                className="block text-sm font-bold fl-text-text"
                            >
                                {nextcloud
                                    ? __('Address of the Nextcloud', 'free-library')
                                    : __('WebDAV address', 'free-library')}
                            </label>
                            <input
                                id="fl-connect-address"
                                type="text"
                                inputMode="url"
                                autoCapitalize="none"
                                autoCorrect="off"
                                spellCheck={false}
                                required
                                value={address}
                                aria-describedby="fl-connect-address-help"
                                onChange={(event) => setAddress(event.target.value)}
                                className={inputClass}
                            />
                            <p
                                id="fl-connect-address-help"
                                className="m-0 mt-1 text-sm fl-text-muted"
                            >
                                {nextcloud
                                    ? __('For example cloud.example.org', 'free-library')
                                    : __(
                                          'The full address of the folder that the server gives you for WebDAV',
                                          'free-library',
                                      )}
                            </p>
                        </div>
                        {!nextcloud && (
                            <>
                                <div>
                                    <label
                                        htmlFor="fl-connect-login"
                                        className="block text-sm font-bold fl-text-text"
                                    >
                                        {__('User name', 'free-library')}
                                    </label>
                                    <input
                                        id="fl-connect-login"
                                        type="text"
                                        autoCapitalize="none"
                                        autoComplete="off"
                                        spellCheck={false}
                                        required
                                        value={login}
                                        onChange={(event) => setLogin(event.target.value)}
                                        className={inputClass}
                                    />
                                </div>
                                <div>
                                    <label
                                        htmlFor="fl-connect-password"
                                        className="block text-sm font-bold fl-text-text"
                                    >
                                        {__('Password or app password', 'free-library')}
                                    </label>
                                    <input
                                        id="fl-connect-password"
                                        type="password"
                                        autoComplete="new-password"
                                        required
                                        value={password}
                                        aria-describedby="fl-connect-password-help"
                                        onChange={(event) => setPassword(event.target.value)}
                                        className={inputClass}
                                    />
                                    <p
                                        id="fl-connect-password-help"
                                        className="m-0 mt-1 text-sm fl-text-muted"
                                    >
                                        {__(
                                            'If the server can make app passwords, make one for the Library.',
                                            'free-library',
                                        )}
                                    </p>
                                </div>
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
                    {!again && (
                        <button
                            type="button"
                            className={`${quietButtonClass} -ms-3 mt-4`}
                            onClick={() => {
                                setNextcloud(!nextcloud);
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
