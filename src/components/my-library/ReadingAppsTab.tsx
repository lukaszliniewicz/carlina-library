import { useCallback, useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { formatDate } from '../../utils/date';
import { LoadingStatus } from '../ui/LoadingStatus';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import {
    readingAppsClient,
    ReadingAppsError,
    type ConnectedApp,
    type ReadingApp,
    type ReadingApps,
} from './readingAppsClient';

const card = 'rounded-xl border fl-border-border fl-bg-surface p-5 sm:p-6';

const reason = (error: unknown) =>
    (error instanceof ReadingAppsError && error.message) ||
    __('That did not work. Please try again.', 'free-library');

/** One thing to enter in the app. The password is spaced for reading, and copied without the spaces. */
function Entry({
    label,
    value,
    spaced = false,
}: {
    label: string;
    value: string;
    spaced?: boolean;
}) {
    const { notify } = useNotifications();
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value);
            notify(__('Copied!', 'free-library'), 'success');
        } catch {
            notify(__('Could not copy to the clipboard.', 'free-library'), 'error');
        }
    };
    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-1 border-t fl-border-border py-2 first:border-t-0">
            <dt className="w-28 shrink-0 text-sm fl-text-muted">{label}</dt>
            <dd className="m-0 min-w-0 flex-1 basis-52 select-all break-all font-mono text-base fl-text-text">
                {spaced
                    ? (value.match(/.{1,4}/g) ?? [value]).map((part, index) => (
                          <span key={index} className={index ? 'ms-2' : ''}>
                              {part}
                          </span>
                      ))
                    : value}
            </dd>
            <button
                type="button"
                className={quietButtonClass}
                onClick={() => void copy()}
                aria-label={sprintf(
                    /* translators: %s: what is copied, such as "Address" or "Password". */
                    __('Copy: %s', 'free-library'),
                    label,
                )}
            >
                {__('Copy', 'free-library')}
            </button>
        </div>
    );
}

/** The passwords a person has given their reading apps (ADR-0192). */
export default function ReadingAppsTab() {
    const settings = useSettings();
    const { confirm, notify } = useNotifications();
    const id = useId();
    const client = useMemo(
        () => readingAppsClient({ rest_url: settings.rest_url, rest_nonce: settings.rest_nonce }),
        [settings.rest_nonce, settings.rest_url],
    );
    const [state, setState] = useState<ReadingApps | null>(null);
    const [failure, setFailure] = useState('');
    const [naming, setNaming] = useState(false);
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const [connected, setConnected] = useState<ConnectedApp | null>(null);
    const heading = useRef<HTMLHeadingElement>(null);
    const opener = useRef<HTMLButtonElement>(null);
    const list = useRef<HTMLUListElement>(null);

    const read = useCallback(async () => {
        setFailure('');
        try {
            setState(await client.read());
        } catch (error) {
            setFailure(reason(error));
        }
    }, [client]);
    useEffect(() => {
        void read();
    }, [read]);
    // The three things to enter replace the form, so say to a screen reader where they are.
    useEffect(() => {
        if (connected) heading.current?.focus();
    }, [connected]);
    // Done, Cancel and Disconnect take themselves away; the keyboard goes back to where it started.
    const closed = useRef(false);
    useEffect(() => {
        if (!closed.current || busy) return;
        closed.current = false;
        const start = opener.current?.disabled === false && opener.current;
        (start || list.current?.querySelector('button'))?.focus();
    }, [busy, connected, naming, state]);

    const connect = async (event: FormEvent) => {
        event.preventDefault();
        if (busy || !name.trim()) return;
        setBusy(true);
        try {
            const made = await client.connect(name.trim());
            setConnected(made);
            setState((before) => before && { ...before, apps: [...before.apps, made.app] });
            setNaming(false);
            setName('');
        } catch (error) {
            notify(reason(error), 'error');
        } finally {
            setBusy(false);
        }
    };

    const disconnect = async (app: ReadingApp) => {
        const agreed = await confirm({
            title: sprintf(
                /* translators: %s: the name a person gave an app, such as "Kobo". */
                __('Disconnect %s?', 'free-library'),
                app.name,
            ),
            message: __(
                'It can no longer open the library. Books already on the device stay there.',
                'free-library',
            ),
            confirmLabel: __('Disconnect', 'free-library'),
            destructive: true,
        });
        if (!agreed) return;
        setBusy(true);
        try {
            await client.disconnect(app.id);
            closed.current = true;
            setState(
                (before) =>
                    before && {
                        ...before,
                        apps: before.apps.filter(({ id: each }) => each !== app.id),
                    },
            );
            setConnected((before) => (before?.app.id === app.id ? null : before));
        } catch (error) {
            notify(reason(error), 'error');
        } finally {
            setBusy(false);
        }
    };

    if (failure)
        return (
            <div className={`${card} max-w-2xl grid grid-cols-1 gap-3`} role="alert">
                <p className="m-0">{failure}</p>
                <button
                    type="button"
                    className={`${secondaryButtonClass} justify-self-start`}
                    onClick={() => void read()}
                >
                    {__('Try again', 'free-library')}
                </button>
            </div>
        );
    if (!state) return <LoadingStatus label={__('Loading reading apps...', 'free-library')} />;

    const full = state.apps.length >= state.limit;
    return (
        <div className="max-w-2xl grid grid-cols-1 gap-6">
            <p className="m-0 fl-text-muted">
                {__(
                    'Find and download books from this library in an app on your phone, tablet or e-reader, such as KOReader, Readest, Librera or Thorium.',
                    'free-library',
                )}
            </p>

            {!state.available && (
                <p className="m-0 rounded-lg fl-bg-warning-surface p-4 fl-text-warning">
                    {__(
                        'This site has no address that apps can use yet. Its administrator needs to choose a library page and turn on readable addresses under Settings > Permalinks.',
                        'free-library',
                    )}
                </p>
            )}

            {connected && state.addresses.catalogue && (
                <section className={`${card} grid grid-cols-1 gap-4`}>
                    <h3
                        ref={heading}
                        tabIndex={-1}
                        className="m-0 text-lg font-bold fl-text-text focus:outline-none"
                    >
                        {sprintf(
                            /* translators: %s: the name a person gave an app, such as "Kobo". */
                            __('Enter this in %s', 'free-library'),
                            connected.app.name,
                        )}
                    </h3>
                    <p className="m-0 text-sm fl-text-muted">
                        {__(
                            'Look in the app for "OPDS" or "catalogues", and add a new one. In KOReader, tap the top of the screen, then the magnifying glass and "OPDS catalog", and choose "Add catalog" from the menu at the top left.',
                            'free-library',
                        )}
                    </p>
                    <dl className="m-0">
                        <Entry
                            label={__('Address', 'free-library')}
                            value={state.addresses.catalogue}
                        />
                        <Entry label={__('User name', 'free-library')} value={state.user_name} />
                        <Entry
                            label={__('Password', 'free-library')}
                            value={connected.password}
                            spaced
                        />
                    </dl>
                    <p className="m-0 text-sm">
                        {__(
                            'The password is shown only now, and has no spaces. If you lose it, disconnect the app and connect it again.',
                            'free-library',
                        )}
                    </p>
                    {!state.encrypted && (
                        <p className="m-0 text-sm fl-text-warning">
                            {__(
                                'This site does not use HTTPS, so somebody on the same network could read the password.',
                                'free-library',
                            )}
                        </p>
                    )}
                    <button
                        type="button"
                        className={`${primaryButtonClass} justify-self-start`}
                        onClick={() => {
                            closed.current = true;
                            setConnected(null);
                        }}
                    >
                        {__('Done', 'free-library')}
                    </button>
                </section>
            )}

            {naming && (
                <form
                    className={`${card} grid grid-cols-1 gap-4`}
                    onSubmit={(event) => void connect(event)}
                >
                    <label htmlFor={`${id}-name`} className="block font-bold fl-text-text">
                        {__('What should it be called?', 'free-library')}
                        <input
                            id={`${id}-name`}
                            type="text"
                            autoFocus // eslint-disable-line jsx-a11y/no-autofocus -- The person has just asked for this field.
                            maxLength={80}
                            required
                            disabled={busy}
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                            placeholder={__('For example: Kobo, or phone', 'free-library')}
                            className="mt-2 block h-11 w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-base font-normal fl-text-text focus:fl-border-focus focus:outline-none focus:ring-1 focus:fl-ring-focus"
                        />
                    </label>
                    <p className="m-0 text-sm fl-text-muted">
                        {__(
                            'The app gets a password of its own. It opens the books you can read here, not your account.',
                            'free-library',
                        )}
                    </p>
                    <div className="flex flex-wrap gap-2.5">
                        <button
                            type="submit"
                            className={primaryButtonClass}
                            disabled={busy || !name.trim()}
                        >
                            {__('Connect', 'free-library')}
                        </button>
                        <button
                            type="button"
                            className={secondaryButtonClass}
                            onClick={() => {
                                closed.current = true;
                                setNaming(false);
                            }}
                        >
                            {__('Cancel', 'free-library')}
                        </button>
                    </div>
                </form>
            )}

            {!naming && !connected && state.available && (
                <div className="grid grid-cols-1 gap-2">
                    <button
                        ref={opener}
                        type="button"
                        className={`${primaryButtonClass} justify-self-start`}
                        disabled={full || busy}
                        onClick={() => setNaming(true)}
                    >
                        {__('Connect an app', 'free-library')}
                    </button>
                    {full && (
                        <p className="m-0 text-sm fl-text-muted">
                            {__(
                                'You have reached the limit. Disconnect an app you no longer use first.',
                                'free-library',
                            )}
                        </p>
                    )}
                </div>
            )}

            {state.apps.length > 0 && (
                <ul
                    ref={list}
                    className="m-0 list-none rounded-xl border fl-border-border fl-bg-surface p-0"
                >
                    {state.apps.map((app) => (
                        <li
                            key={app.id}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t fl-border-border px-5 py-3 first:border-t-0"
                        >
                            <div className="min-w-0">
                                <p className="m-0 break-words font-bold fl-text-text">{app.name}</p>
                                <p className="m-0 text-sm fl-text-muted">
                                    {app.last_used_at
                                        ? sprintf(
                                              /* translators: %s: a date. */
                                              __('Last used on %s', 'free-library'),
                                              formatDate(app.last_used_at),
                                          )
                                        : sprintf(
                                              /* translators: %s: a date. */
                                              __('Connected on %s, not used yet', 'free-library'),
                                              formatDate(app.created_at),
                                          )}
                                </p>
                            </div>
                            <button
                                type="button"
                                className={quietButtonClass}
                                disabled={busy}
                                onClick={() => void disconnect(app)}
                                aria-label={sprintf(
                                    /* translators: %s: the name a person gave an app, such as "Kobo". */
                                    __('Disconnect: %s', 'free-library'),
                                    app.name,
                                )}
                            >
                                {__('Disconnect', 'free-library')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {state.addresses.position && state.apps.length > 0 && (
                <section className="grid grid-cols-1 gap-1">
                    <h3 className="m-0 text-lg font-bold fl-text-text">
                        {__('Continue where you stopped', 'free-library')}
                    </h3>
                    <p className="m-0 text-sm fl-text-muted">
                        {__(
                            'KOReader and Readest can pass your place in a book on to your other devices and to the reader here. Give them this address, with the user name and password you use for the catalogue, without spaces.',
                            'free-library',
                        )}
                    </p>
                    <dl className="m-0">
                        <Entry
                            label={__('Address', 'free-library')}
                            value={state.addresses.position}
                        />
                    </dl>
                    <ul className="m-0 list-disc pl-5 text-sm fl-text-muted">
                        <li>
                            {__(
                                'KOReader: open a book, choose "Progress sync" from the tools menu and enter the address as the custom sync server. Log in, then tick "Automatically keep documents in sync".',
                                'free-library',
                            )}
                        </li>
                        <li>
                            {__(
                                'Readest: open a book and its settings, then "Integrations". Choose "KOReader" under "Reading Sync".',
                                'free-library',
                            )}
                        </li>
                    </ul>
                </section>
            )}

            {state.addresses.public && (
                <section className="grid grid-cols-1 gap-1">
                    <h3 className="m-0 text-lg font-bold fl-text-text">
                        {__('Without a password', 'free-library')}
                    </h3>
                    <p className="m-0 text-sm fl-text-muted">
                        {__(
                            'This address lists what may be downloaded without signing in. You can give it to anybody.',
                            'free-library',
                        )}
                    </p>
                    <dl className="m-0">
                        <Entry
                            label={__('Address', 'free-library')}
                            value={state.addresses.public}
                        />
                    </dl>
                </section>
            )}
        </div>
    );
}
