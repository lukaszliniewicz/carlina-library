/** Connecting an AI assistant: a password of its own, and what to enter where. In the settings and after the setup. */
import { useCallback, useEffect, useId, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import type { FormEvent } from 'react';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useSettings } from '../../contexts/SettingsContext';
import { formatDate } from '../../utils/date';
import FilterChip from '../ui/FilterChip';
import { primaryButtonClass, quietButtonClass, secondaryButtonClass } from '../ui/buttonStyles';
import {
    assistantAddress,
    assistantsClient,
    AssistantsError,
    type Assistant,
} from './assistantsClient';

const GUIDE =
    'https://github.com/lukaszliniewicz/carlina-library/blob/main/docs/WITH_AN_AGENT.md#4-connect-the-storage';

const reason = (error: unknown) =>
    (error instanceof AssistantsError && error.message) ||
    __('That did not work. Please try again.', 'free-library');

const PROGRAMS = ['claude', 'codex', 'opencode', 'antigravity', 'other'] as const;
type Program = (typeof PROGRAMS)[number];

/** What each program needs, with the password in it. */
const entry = (program: Program, address: string, authorization: string) => {
    if (program === 'claude')
        return `claude mcp add --transport http --scope user library "${address}" --header "Authorization: ${authorization}"`;
    if (program === 'codex')
        return `[mcp_servers.library]\nurl = "${address}"\nhttp_headers = { Authorization = "${authorization}" }`;
    if (program === 'opencode')
        return `opencode mcp add library --global --url "${address}" --header "Authorization=${authorization}"`;
    const headers = { Authorization: authorization };
    const library =
        program === 'antigravity'
            ? { serverUrl: address, headers }
            : { type: 'http', url: address, headers };
    return JSON.stringify({ mcpServers: { library } }, null, 2);
};

function Copied({ label, text }: { label: string; text: string }) {
    const { notify } = useNotifications();
    const copy = async () => {
        try {
            await navigator.clipboard.writeText(text);
            notify(__('Copied!', 'free-library'), 'success');
        } catch {
            notify(__('Could not copy to the clipboard.', 'free-library'), 'error');
        }
    };
    return (
        <div className="grid grid-cols-1 gap-2">
            <pre className="m-0 max-h-60 select-all overflow-auto whitespace-pre-wrap [overflow-wrap:anywhere] rounded-md border fl-border-border fl-bg-sunken p-3 font-mono text-sm fl-text-text">
                {text}
            </pre>
            <button
                type="button"
                className={`${secondaryButtonClass} justify-self-start`}
                aria-label={sprintf(
                    /* translators: %s: what is copied, such as "Address" or "Password". */
                    __('Copy: %s', 'free-library'),
                    label,
                )}
                onClick={() => void copy()}
            >
                {__('Copy', 'free-library')}
            </button>
        </div>
    );
}

export default function ConnectAssistant({ focused = false }: { focused?: boolean }) {
    const settings = useSettings();
    const { confirm, notify } = useNotifications();
    const id = useId();
    const client = useMemo(
        () => assistantsClient({ rest_url: settings.rest_url, rest_nonce: settings.rest_nonce }),
        [settings.rest_nonce, settings.rest_url],
    );
    const address = assistantAddress(settings.rest_url);
    const [assistants, setAssistants] = useState<Assistant[] | null>(null);
    const [failure, setFailure] = useState('');
    const [name, setName] = useState('');
    const [busy, setBusy] = useState(false);
    const [made, setMade] = useState<{ assistant: Assistant; authorization: string } | null>(null);
    const [program, setProgram] = useState<Program>('claude');
    const heading = useRef<HTMLHeadingElement>(null);
    const field = useRef<HTMLInputElement>(null);

    // Connected while the list was on its way, so perhaps not in it.
    const meanwhile = useRef<Assistant[]>([]);

    const load = useCallback(async () => {
        setFailure('');
        meanwhile.current = [];
        try {
            const found = await client.list();
            setAssistants([
                ...found,
                ...meanwhile.current.filter(
                    ({ uuid }) => !found.some((each) => each.uuid === uuid),
                ),
            ]);
        } catch (error) {
            setFailure(reason(error));
        }
    }, [client]);
    useEffect(() => {
        void load();
    }, [load]);
    // Opened by a button that is gone now, which would leave the keyboard nowhere.
    useEffect(() => {
        if (focused) field.current?.focus();
    }, [focused]);
    // What to enter takes the place of the form, so say to a screen reader where it is.
    useEffect(() => {
        if (made) heading.current?.focus();
    }, [made]);

    const connect = async (event: FormEvent) => {
        event.preventDefault();
        if (busy || !name.trim()) return;
        setBusy(true);
        try {
            const answer = await client.connect(name.trim());
            meanwhile.current.push(answer.assistant);
            setMade(answer);
            setAssistants((before) => [...(before ?? []), answer.assistant]);
            setName('');
        } catch (error) {
            notify(reason(error), 'error');
        } finally {
            setBusy(false);
        }
    };
    const disconnect = async (assistant: Assistant) => {
        const agreed = await confirm({
            title: sprintf(
                /* translators: %s: the name a person gave an app, such as "Kobo". */
                __('Disconnect %s?', 'free-library'),
                assistant.name,
            ),
            message: __(
                'It can no longer work in the library. What it has done stays.',
                'free-library',
            ),
            confirmLabel: __('Disconnect', 'free-library'),
            destructive: true,
        });
        if (!agreed) return;
        setBusy(true);
        try {
            await client.disconnect(assistant.uuid);
            meanwhile.current = meanwhile.current.filter(({ uuid }) => uuid !== assistant.uuid);
            setAssistants(
                (before) => before && before.filter(({ uuid }) => uuid !== assistant.uuid),
            );
            setMade((before) => (before?.assistant.uuid === assistant.uuid ? null : before));
            window.requestAnimationFrame(() => field.current?.focus());
        } catch (error) {
            notify(reason(error), 'error');
        } finally {
            setBusy(false);
        }
    };

    const programs: Record<Program, { label: string; where: string }> = {
        claude: {
            label: 'Claude Code',
            where: __('Run this command in a terminal.', 'free-library'),
        },
        codex: {
            label: 'Codex',
            where: __('Add these lines to the file ~/.codex/config.toml.', 'free-library'),
        },
        opencode: {
            label: 'OpenCode',
            where: __('Run this command in a terminal.', 'free-library'),
        },
        antigravity: {
            label: 'Antigravity',
            where: __(
                'Add this to the file ~/.gemini/config/mcp_config.json. If other servers are in it already, add only the part named "library" beside them.',
                'free-library',
            ),
        },
        other: {
            label: __('Another program', 'free-library'),
            where: __(
                'Look in its settings for MCP servers and add a remote one, also called "HTTP" or "streamable HTTP". Some programs ask for the address and the header one by one.',
                'free-library',
            ),
        },
    };

    if (failure)
        return (
            <div className="grid grid-cols-1 gap-3" role="alert">
                <p className="m-0 fl-text-text">{failure}</p>
                <button
                    type="button"
                    className={`${secondaryButtonClass} justify-self-start`}
                    onClick={() => void load()}
                >
                    {__('Try again', 'free-library')}
                </button>
            </div>
        );

    return (
        <div className="grid max-w-2xl grid-cols-1 gap-6">
            <p className="m-0 fl-text-muted">
                {__(
                    'An assistant such as Claude Code or Codex can connect your storage, check the details of your books, sort them into collections and answer questions about them.',
                    'free-library',
                )}
            </p>

            {made ? (
                <section className="grid grid-cols-1 gap-4 rounded-xl border fl-border-border fl-bg-surface p-5 sm:p-6">
                    <h3
                        ref={heading}
                        tabIndex={-1}
                        className="m-0 text-lg font-bold fl-text-text focus:outline-none"
                    >
                        {sprintf(
                            /* translators: %s: the name a person gave an assistant, such as "Claude on my laptop". */
                            __('Connect %s', 'free-library'),
                            made.assistant.name,
                        )}
                    </h3>
                    <div
                        role="group"
                        aria-label={__('Program', 'free-library')}
                        className="flex flex-wrap gap-2"
                    >
                        {PROGRAMS.map((each) => (
                            <FilterChip
                                key={each}
                                pressed={program === each}
                                onClick={() => setProgram(each)}
                            >
                                {programs[each].label}
                            </FilterChip>
                        ))}
                    </div>
                    <p className="m-0 text-sm fl-text-text">{programs[program].where}</p>
                    {program === 'other' && (
                        <>
                            <Copied label={__('Address', 'free-library')} text={address} />
                            <Copied
                                label={__('Header', 'free-library')}
                                text={`Authorization: ${made.authorization}`}
                            />
                            <p className="m-0 text-sm fl-text-text">
                                {__(
                                    'Others take an entry like this one in a settings file.',
                                    'free-library',
                                )}
                            </p>
                        </>
                    )}
                    <Copied
                        label={programs[program].label}
                        text={entry(program, address, made.authorization)}
                    />
                    <p className="m-0 text-sm fl-text-text">
                        {__(
                            'It contains a password that is shown only now. Whoever has it can do here what you can do, so treat it like your own. If you lose it, disconnect the assistant and connect it again.',
                            'free-library',
                        )}
                    </p>
                    {window.location.protocol !== 'https:' &&
                        !['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname) && (
                            <p className="m-0 text-sm fl-text-warning">
                                {__(
                                    'This site does not use HTTPS, so somebody on the same network could read the password.',
                                    'free-library',
                                )}
                            </p>
                        )}
                    <div className="grid grid-cols-1 gap-2 border-t fl-border-border pt-4">
                        <h4 className="m-0 text-base font-bold fl-text-text">
                            {__('Then ask it, for example', 'free-library')}
                        </h4>
                        <Copied
                            label={__('Then ask it, for example', 'free-library')}
                            text={sprintf(
                                /* translators: %s: address of a guide in English. */
                                __(
                                    'Help me fill my library. Look at its sources, scan them, check what was found about the books and tell me before anything is published. The guide is %s',
                                    'free-library',
                                ),
                                GUIDE,
                            )}
                        />
                    </div>
                    <button
                        type="button"
                        className={`${primaryButtonClass} justify-self-start`}
                        onClick={() => setMade(null)}
                    >
                        {__('Done', 'free-library')}
                    </button>
                </section>
            ) : (
                <form className="grid grid-cols-1 gap-3" onSubmit={(event) => void connect(event)}>
                    <label htmlFor={`${id}-name`} className="block font-bold fl-text-text">
                        {__('Name of the assistant', 'free-library')}
                        <input
                            ref={field}
                            id={`${id}-name`}
                            type="text"
                            maxLength={80}
                            required
                            disabled={busy}
                            value={name}
                            onChange={(event) => setName(event.target.value)}
                            placeholder={__('For example: Claude on my laptop', 'free-library')}
                            className="mt-2 block h-11 w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-base font-normal fl-text-text"
                        />
                    </label>
                    <p className="m-0 text-sm fl-text-muted">
                        {__(
                            'It gets a password of its own and works with your rights. The program has to run where it can reach this address. Claude or ChatGPT in the browser or on a phone cannot be connected this way.',
                            'free-library',
                        )}
                    </p>
                    <button
                        type="submit"
                        className={`${primaryButtonClass} justify-self-start`}
                        disabled={busy || !name.trim()}
                    >
                        {__('Connect an assistant', 'free-library')}
                    </button>
                </form>
            )}

            {assistants && assistants.length > 0 && (
                <ul className="m-0 list-none rounded-xl border fl-border-border fl-bg-surface p-0">
                    {assistants.map((each) => (
                        <li
                            key={each.uuid}
                            className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t fl-border-border px-5 py-3 first:border-t-0"
                        >
                            <div className="min-w-0">
                                <p className="m-0 break-words font-bold fl-text-text">
                                    {each.name}
                                </p>
                                <p className="m-0 text-sm fl-text-muted">
                                    {each.last_used
                                        ? sprintf(
                                              /* translators: %s: a date. */
                                              __('Last used on %s', 'free-library'),
                                              formatDate(each.last_used),
                                          )
                                        : sprintf(
                                              /* translators: %s: a date. */
                                              __('Connected on %s, not used yet', 'free-library'),
                                              formatDate(each.created),
                                          )}
                                </p>
                            </div>
                            <button
                                type="button"
                                className={quietButtonClass}
                                disabled={busy}
                                aria-label={sprintf(
                                    /* translators: %s: the name a person gave an app, such as "Kobo". */
                                    __('Disconnect: %s', 'free-library'),
                                    each.name,
                                )}
                                onClick={() => void disconnect(each)}
                            >
                                {__('Disconnect', 'free-library')}
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
