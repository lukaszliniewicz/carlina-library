import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useNotifications } from '../../contexts/NotificationsContext';
import {
    librarySettingsErrorMessage,
    type LibrarySettingsClient,
} from '../../services/librarySettings';
import type {
    GoogleService,
    LibrarySettingsSnapshot,
    LibrarySettingsValues,
    SettingsSecret,
} from '../../services/librarySettingsTypes';

/** Refusals the settings service makes before it can have written anything. */
const NO_WRITE_REFUSALS = new Set([
    'settings_busy',
    'settings_lock_unavailable',
    'localization_not_ready',
    'encryption_key_invalid',
]);

/** The settings of a draft that differ from what is stored. */
const changedValues = (draft: LibrarySettingsValues, stored: LibrarySettingsValues) =>
    Object.fromEntries(
        (Object.keys(draft) as Array<keyof LibrarySettingsValues>)
            .filter((key) => JSON.stringify(draft[key]) !== JSON.stringify(stored[key]))
            .map((key) => [key, draft[key]]),
    );

/** One settings draft and one confirmed command belong to the original mounted management client. */
export function useLibrarySettings(
    client: LibrarySettingsClient | null,
    isCurrent: () => boolean,
    presentationDirty: boolean,
) {
    const { confirm, notify } = useNotifications();
    const [snapshot, setSnapshot] = useState<LibrarySettingsSnapshot | null>(null);
    const [draft, setDraft] = useState<LibrarySettingsValues | null>(null);
    const [secrets, setSecrets] = useState<Partial<Record<SettingsSecret, string>>>({});
    const [clearSecrets, setClearSecrets] = useState<SettingsSecret[]>([]);
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [retry, setRetry] = useState(0);
    const [reviewRequired, setReviewRequired] = useState(false);
    const [revealedKey, setRevealedKey] = useState('');
    const inFlight = useRef(false);
    const generation = useRef(0);
    /** What was last read, which a draft is compared with when it is read again. */
    const stored = useRef<LibrarySettingsSnapshot | null>(null);
    /** The latest second reading; an earlier one that is still under way counts for nothing. */
    const reading = useRef(0);
    /** Something beside the form was stored, and this form has not read it yet. */
    const [behind, setBehind] = useState<'' | 'reading' | 'failed'>('');
    const isBehind = useRef(false);
    /** To be read as soon as the running command has ended. */
    const again = useRef(false);
    const fallBehind = (how: '' | 'reading' | 'failed') => {
        isBehind.current = how !== '';
        setBehind(how);
    };
    const changes = useMemo(() => {
        const result: Record<string, unknown> =
            snapshot && draft ? changedValues(draft, snapshot.values) : {};
        for (const key of Object.keys(secrets) as SettingsSecret[]) {
            if (secrets[key] && !clearSecrets.includes(key)) result[key] = secrets[key];
        }
        return result;
    }, [snapshot, draft, secrets, clearSecrets]);
    const settingsDirty = Object.keys(changes).length > 0 || clearSecrets.length > 0;
    const dirty = settingsDirty || presentationDirty;
    const accept = useCallback((data: LibrarySettingsSnapshot) => {
        reading.current += 1;
        isBehind.current = false;
        setBehind('');
        stored.current = data;
        setSnapshot(data);
        setDraft(data.values);
        setSecrets({});
        setClearSecrets([]);
        setReviewRequired(false);
    }, []);
    useEffect(() => {
        if (!client || !isCurrent() || inFlight.current) return undefined;
        const controller = new AbortController();
        setLoading(true);
        setError('');
        void client
            .getSnapshot(controller.signal)
            .then((data) => {
                if (!controller.signal.aborted && isCurrent()) accept(data);
            })
            .catch((reason: unknown) => {
                if (!controller.signal.aborted && isCurrent())
                    setError(librarySettingsErrorMessage(reason));
            })
            .finally(() => {
                if (!controller.signal.aborted && isCurrent()) setLoading(false);
            });
        return () => controller.abort();
    }, [client, isCurrent, retry, accept]);
    useEffect(
        () => () => {
            generation.current += 1;
        },
        [],
    );
    useEffect(() => {
        if (!revealedKey) return undefined;
        const timer = window.setTimeout(() => setRevealedKey(''), 60000);
        return () => window.clearTimeout(timer);
    }, [revealedKey]);
    const reserve = () => {
        if (inFlight.current || !isCurrent()) return null;
        inFlight.current = true;
        return ++generation.current;
    };
    /** Something beside this form counts at once and is stored: go on from there, and keep what was typed. */
    const catchUp = async () => {
        if (!client || !isCurrent()) return;
        const mine = ++reading.current;
        fallBehind('reading');
        // While a command runs its answer comes first; `finish` reads after it.
        again.current = inFlight.current;
        if (again.current) return;
        const data = await client.getSnapshot().catch(() => null);
        if (mine !== reading.current || !isCurrent()) return;
        if (!data) {
            fallBehind('failed');
            return;
        }
        const before = stored.current;
        stored.current = data;
        setDraft((now) =>
            now && before ? { ...data.values, ...changedValues(now, before.values) } : data.values,
        );
        setSnapshot(data);
        fallBehind('');
    };
    const owns = (token: number) => token === generation.current && isCurrent();
    const finish = (token: number) => {
        if (token !== generation.current) return;
        inFlight.current = false;
        if (isCurrent()) setBusy(false);
        if (again.current) {
            again.current = false;
            void catchUp();
        }
    };
    const start = () => {
        setBusy(true);
        setError('');
        setRevealedKey('');
    };
    const fail = (reason: unknown, mutating: boolean) => {
        setError(librarySettingsErrorMessage(reason));
        if (!mutating) return;
        // Native prevalidation (400) and these named refusals happen before any
        // write, so the draft can stay editable and be retried.
        const failure =
            reason !== null && typeof reason === 'object'
                ? (reason as { status?: unknown; code?: unknown })
                : null;
        if (
            failure?.status === 400 ||
            (typeof failure?.code === 'string' && NO_WRITE_REFUSALS.has(failure.code))
        )
            return;
        setReviewRequired(true);
    };
    const reload = async () => {
        const token = reserve();
        if (token === null) return;
        try {
            if (
                settingsDirty &&
                !(await confirm({
                    message: __(
                        'Discard your unsaved settings and load the current values?',
                        'free-library',
                    ),
                    confirmLabel: __('Discard and reload', 'free-library'),
                }))
            )
                return;
            if (!owns(token)) return;
            setRevealedKey('');
            setRetry((value) => value + 1);
        } catch (reason) {
            if (owns(token)) fail(reason, false);
        } finally {
            finish(token);
        }
    };
    const save = async (event: React.FormEvent) => {
        event.preventDefault();
        if (!client || !snapshot || !settingsDirty || reviewRequired || isBehind.current) return;
        // A cleared number input is NaN in the draft and would travel as null.
        if (
            Object.values(changes).some(
                (value) => typeof value === 'number' && !Number.isFinite(value),
            )
        ) {
            setError(__('Enter a number for every numeric setting.', 'free-library'));
            return;
        }
        const token = reserve();
        if (token === null) return;
        const command = {
            expected_revision: snapshot.revision,
            changes: { ...changes },
            clear_secrets: [...clearSecrets],
        };
        const credentialChange =
            Object.keys(command.changes).some((key) =>
                /(?:oauth|drive|youtube)_client_(?:id|secret)$/.test(key),
            ) || command.clear_secrets.some((key) => key !== 'google_api_key');
        let dispatched = false;
        try {
            if (
                credentialChange &&
                !(await confirm({
                    message: __(
                        'Changing Google credentials disconnects the saved Drive and YouTube authorizations. Save these credentials and reconnect the services afterwards?',
                        'free-library',
                    ),
                    confirmLabel: __('Save credentials', 'free-library'),
                }))
            )
                return;
            if (!owns(token)) return;
            start();
            dispatched = true;
            const result = await client.save(command);
            if (!owns(token)) return;
            accept(result);
            notify(
                __(
                    'Settings saved. Reload the Library to use the updated configuration.',
                    'free-library',
                ),
                { kind: 'success', durationMs: 6000 },
            );
        } catch (reason) {
            if (owns(token)) fail(reason, dispatched);
        } finally {
            finish(token);
        }
    };
    const googleAction = async (
        service: GoogleService,
        action: 'connect' | 'disconnect' | 'migrate',
    ) => {
        if (!client || !snapshot || dirty || reviewRequired || isBehind.current) return;
        const token = reserve();
        if (token === null) return;
        let dispatched = false;
        try {
            if (
                action !== 'connect' &&
                !(await confirm({
                    message:
                        action === 'disconnect'
                            ? __(
                                  'Disconnect this Google service? Existing files remain stored with the provider.',
                                  'free-library',
                              )
                            : __(
                                  'Use this service’s saved credentials for both Drive and YouTube? A service using another client will need to reconnect.',
                                  'free-library',
                              ),
                    confirmLabel:
                        action === 'disconnect'
                            ? __('Disconnect', 'free-library')
                            : __('Use shared credentials', 'free-library'),
                }))
            )
                return;
            if (!owns(token)) return;
            start();
            dispatched = true;
            if (action === 'connect') {
                const url = await client.connectGoogle(service);
                if (owns(token)) window.location.assign(url);
            } else {
                const result =
                    action === 'disconnect'
                        ? await client.disconnectGoogle(service)
                        : await client.migrateGoogle(service);
                if (!owns(token)) return;
                accept(result);
                notify(__('Google connection settings updated.', 'free-library'), {
                    kind: 'success',
                    durationMs: 6000,
                });
            }
        } catch (reason) {
            if (owns(token)) fail(reason, dispatched);
        } finally {
            finish(token);
        }
    };
    const keyAction = async (action: 'generate' | 'reveal') => {
        if (!client || !snapshot || dirty || reviewRequired || isBehind.current) return;
        const token = reserve();
        if (token === null) return;
        let dispatched = false;
        try {
            if (
                action === 'reveal' &&
                !(await confirm({
                    message: __(
                        'Show the encryption key on this screen for backup? Anyone who can see it can use it to decrypt your encrypted files. It will be hidden again after one minute.',
                        'free-library',
                    ),
                    confirmLabel: __('Show key', 'free-library'),
                }))
            )
                return;
            if (!owns(token)) return;
            start();
            dispatched = true;
            if (action === 'reveal') {
                const key = await client.revealKey();
                if (owns(token)) setRevealedKey(key);
            } else {
                const result = await client.generateKey();
                if (owns(token)) accept(result);
            }
        } catch (reason) {
            if (owns(token)) fail(reason, dispatched && action === 'generate');
        } finally {
            finish(token);
        }
    };
    const change = (
        key: keyof LibrarySettingsValues,
        value: LibrarySettingsValues[keyof LibrarySettingsValues],
    ) => {
        if (inFlight.current || !isCurrent()) return;
        setDraft((state) => (state ? { ...state, [key]: value } : state));
    };
    const changeSecret = (key: SettingsSecret, value: string) => {
        if (!inFlight.current && isCurrent()) setSecrets((state) => ({ ...state, [key]: value }));
    };
    const clearSecret = (key: SettingsSecret, checked: boolean) => {
        if (!inFlight.current && isCurrent())
            setClearSecrets((state) =>
                checked
                    ? state.includes(key)
                        ? state
                        : [...state, key]
                    : state.filter((value) => value !== key),
            );
    };
    return {
        snapshot,
        draft,
        secrets,
        clearSecrets,
        loading,
        busy,
        error,
        reviewRequired,
        behind,
        revealedKey,
        settingsDirty,
        change,
        changeSecret,
        clearSecret,
        hideKey: () => setRevealedKey(''),
        reload,
        catchUp,
        save,
        googleAction,
        keyAction,
    };
}
