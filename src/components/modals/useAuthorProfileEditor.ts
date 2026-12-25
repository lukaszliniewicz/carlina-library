import { useCallback, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import { readNetworkPreview, readNetworkUserSelection } from '../../utils/networkUserResults';
import { formatDisplayName } from '../../utils/authorUtils';
import { isCurrentEditorSession, type EditorSession } from '../../utils/editorSession';
import type { Scheme } from '../../utils/authorCertainty';
import {
    authorProfilePayload,
    createAuthorProfileDraft,
    isAuthorIdentityConflict,
    isAuthorNameValidationFailure,
    namesakes,
    readAuthorProfileDraft,
    readAuthorProfileResult,
    readProfilePhoto,
    refusedIdentifier,
    type AuthorProfileDraft,
    type AuthorProfileResult,
} from './authorProfileDraft';

type ErrorKind =
    | 'load'
    | 'name'
    | 'network-user'
    | 'photo'
    | 'session'
    | 'identity'
    | 'identifier'
    | 'namesake'
    | 'unconfirmed'
    | 'completion'
    | null;
type SaveState = 'idle' | 'saving' | 'unconfirmed' | 'done';

export function useAuthorProfileEditor(
    authorSlug: string | undefined,
    initialName: string,
    session: EditorSession,
    restUrl: string | undefined,
) {
    const expected = useRef({ ...session, restUrl }).current;
    const mounted = useRef(false);
    const refusedSession = useRef(false);
    const loading = useRef<AbortController | null>(null);
    const loaded = useRef(!authorSlug);
    const saveGate = useRef<SaveState>('idle');
    const [draft, setDraft] = useState<AuthorProfileDraft>(() =>
        createAuthorProfileDraft(initialName),
    );
    const [loadState, setLoadState] = useState<'loading' | 'ready' | 'error'>(
        authorSlug ? 'loading' : 'ready',
    );
    const [saveState, setSaveState] = useState<SaveState>('idle');
    const [error, setError] = useState<ErrorKind>(null);
    const [wrongIdentifier, setWrongIdentifier] = useState<Scheme | null>(null);
    const [sameName, setSameName] = useState<{ name: string; slug: string }[]>([]);
    const current = useCallback(
        () =>
            mounted.current &&
            !refusedSession.current &&
            isCurrentEditorSession(expected) &&
            window.freeLibrarySettings?.rest_url === expected.restUrl,
        [expected],
    );

    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
            loading.current?.abort();
            loading.current = null;
        };
    }, []);

    const load = useCallback(async () => {
        if (!authorSlug || loading.current || !current()) return;
        const operation = new AbortController();
        loading.current = operation;
        loaded.current = false;
        setLoadState('loading');
        setError(null);
        try {
            const raw = await libraryReadRequest({
                restUrl: expected.restUrl ?? '',
                path: `authors/${encodeURIComponent(authorSlug)}?context=edit`,
                signal: operation.signal,
                headers: { 'X-WP-Nonce': expected.nonce },
            });
            const next = readAuthorProfileDraft(raw, authorSlug);
            if (!current()) throw new Error('Unavailable editor session.');
            if (loading.current !== operation || operation.signal.aborted) return;
            setDraft(next);
            loaded.current = true;
            setLoadState('ready');
        } catch (failure: unknown) {
            if (mounted.current && loading.current === operation && !operation.signal.aborted) {
                if (!current() || isLibraryReadSessionError(failure)) {
                    refusedSession.current = true;
                    setError('session');
                } else setError('load');
                setLoadState('error');
            }
        } finally {
            if (loading.current === operation) loading.current = null;
        }
    }, [authorSlug, current, expected]);

    useEffect(() => {
        if (authorSlug) void load();
        return () => {
            loading.current?.abort();
            loading.current = null;
        };
    }, [authorSlug, load]);

    const userId = draft.networkUserId;
    const userName = draft.networkUserName;
    const type = draft.type;
    useEffect(() => {
        if (loadState !== 'ready' || type !== 'network' || !userId || !current()) return undefined;
        const operation = new AbortController();
        void (async () => {
            try {
                const raw = await libraryReadRequest({
                    restUrl: expected.restUrl ?? '',
                    path: `searches/users?term=${encodeURIComponent(userName)}`,
                    signal: operation.signal,
                    headers: { 'X-WP-Nonce': expected.nonce },
                });
                const photo = readNetworkPreview(raw, userId);
                if (!photo || !current() || operation.signal.aborted) return;
                setDraft((previous) =>
                    previous.type === 'network' && previous.networkUserId === userId
                        ? { ...previous, networkPhotoPreview: photo }
                        : previous,
                );
            } catch (failure: unknown) {
                if (
                    mounted.current &&
                    !operation.signal.aborted &&
                    (!current() || isLibraryReadSessionError(failure))
                ) {
                    refusedSession.current = true;
                    setError('session');
                }
                // This optional preview cannot erase an admitted image or change identity.
            }
        })();
        return () => operation.abort();
    }, [current, expected, loadState, type, userId, userName]);

    const update = (fields: Partial<Omit<AuthorProfileDraft, 'identity'>>) => {
        if (!current() || !loaded.current || saveGate.current !== 'idle') return;
        setDraft((previous) => ({ ...previous, ...fields }));
        setError(null);
        setWrongIdentifier(null);
        setSameName([]);
    };
    /** `another`: this is a second person of a name that exists. */
    const save = async (
        complete: (value: AuthorProfileResult) => void,
        another: boolean = false,
    ) => {
        if (saveGate.current !== 'idle' || !loaded.current) return;
        if (!current()) {
            refusedSession.current = true;
            setError('session');
            return;
        }
        const name =
            draft.useStructured && draft.entityType === 'person'
                ? formatDisplayName(draft.struct, 'person', '')
                : draft.simpleName;
        if (!name.trim()) {
            setError('name');
            return;
        }
        if (
            draft.type === 'network' &&
            (!draft.networkUserId ||
                !Number.isSafeInteger(draft.networkUserId) ||
                draft.networkUserId < 1)
        ) {
            setError('network-user');
            return;
        }
        if (authorSlug && !draft.identity) return;
        saveGate.current = 'saving';
        setSaveState('saving');
        setError(null);
        let response: AuthorProfileResult;
        let rejection: 'name' | 'session' | null = null;
        let identityConflict = false;
        let identifier: Scheme | null = null;
        let others: ReturnType<typeof namesakes> = null;
        try {
            const reply = await libraryRestTransport({
                restUrl: expected.restUrl ?? '',
                path: authorSlug ? `authors/${encodeURIComponent(authorSlug)}` : 'authors',
                method: authorSlug ? 'PUT' : 'POST',
                headers: { 'X-WP-Nonce': expected.nonce },
                data: {
                    ...authorProfilePayload(draft),
                    ...(another ? { allow_same_name: true } : {}),
                },
            });
            if (!reply.ok) {
                if (reply.status === 400 && isAuthorNameValidationFailure(reply.data))
                    rejection = 'name';
                else if (reply.status === 403 && isLibraryReadSessionError(reply.data))
                    rejection = 'session';
                else if (reply.status === 409 && isAuthorIdentityConflict(reply.data))
                    identityConflict = true;
                else if (reply.status === 400) identifier = refusedIdentifier(reply.data);
                else if (reply.status === 409) others = namesakes(reply.data);
                throw new Error('Unconfirmed author save.');
            }
            response = readAuthorProfileResult(reply.data, draft.identity?.id);
            if (!current()) throw new Error('Unavailable editor session.');
        } catch {
            if (!mounted.current) return;
            const sessionChanged = !current() || rejection === 'session';
            if (sessionChanged) refusedSession.current = true;
            const safelyRejected =
                !sessionChanged &&
                (rejection === 'name' ||
                    identityConflict ||
                    identifier !== null ||
                    others !== null);
            saveGate.current = safelyRejected ? 'idle' : 'unconfirmed';
            setSaveState(saveGate.current);
            setWrongIdentifier(identifier);
            setSameName(others ?? []);
            setError(
                identityConflict
                    ? 'identity'
                    : safelyRejected && identifier
                      ? 'identifier'
                      : safelyRejected && others
                        ? 'namesake'
                        : safelyRejected
                          ? 'name'
                          : sessionChanged
                            ? 'session'
                            : 'unconfirmed',
            );
            return;
        }
        if (!current()) return;
        saveGate.current = 'done';
        setSaveState('done');
        try {
            complete(response);
        } catch {
            if (mounted.current) setError('completion');
        }
    };
    return {
        draft,
        update,
        load,
        save,
        loadState,
        saveState,
        error,
        wrongIdentifier,
        sameName,
        blocked: saveState !== 'idle' || refusedSession.current,
        selectPhoto: (id: unknown, url: unknown) => {
            if (!current() || !loaded.current || saveGate.current !== 'idle') return;
            try {
                update(readProfilePhoto(id, url));
            } catch {
                setError('photo');
            }
        },
        selectNetworkUser: (value: unknown) => {
            if (!current() || !loaded.current || saveGate.current !== 'idle') return;
            try {
                const user = readNetworkUserSelection(value);
                update({
                    networkUserId: user.id,
                    networkUserName: user.name,
                    networkPhotoPreview: user.avatar,
                });
            } catch {
                setError('network-user');
            }
        },
    };
}
