import { useCallback, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import type { AuthorAlias } from '../../utils/authorUtils';
import { isCurrentEditorSession, type EditorSession } from '../../utils/editorSession';
import {
    readAddedAuthorAlias,
    readAuthorAliasFailure,
    readItemAuthorAliases,
} from './itemAuthorNameRecords';

type Selection = 'canonical' | 'existing' | 'new';
type SaveState = 'idle' | 'saving' | 'unconfirmed' | 'blocked' | 'done';
type ErrorKind =
    'session' | 'validation' | 'unavailable' | 'target' | 'unconfirmed' | 'completion' | null;

interface NameEditorInput {
    currentName: string;
    canonicalName: string;
    authorId?: number | undefined;
    authorSlug?: string | undefined;
    session: EditorSession;
    restUrl: string | undefined;
}

/** One keyed dialog owns its draft, principal and optional profile addition. */
export function useItemAuthorNameEditor(input: NameEditorInput) {
    const expected = useRef(input).current;
    const profile = useRef(
        typeof input.authorId === 'number' &&
            Number.isSafeInteger(input.authorId) &&
            input.authorId > 0 &&
            typeof input.authorSlug === 'string' &&
            input.authorSlug.trim() !== ''
            ? { id: input.authorId, slug: input.authorSlug }
            : null,
    ).current;
    const mounted = useRef(false);
    const refusedSession = useRef(false);
    const loading = useRef<AbortController | null>(null);
    const dirty = useRef(false);
    const saveGate = useRef<SaveState>('idle');
    const [aliases, setAliases] = useState<AuthorAlias[]>([]);
    const [selection, updateSelection] = useState<Selection>(
        expected.currentName && expected.currentName !== expected.canonicalName
            ? 'new'
            : 'canonical',
    );
    const [newAliasText, updateNewAliasText] = useState(
        expected.currentName !== expected.canonicalName ? expected.currentName : '',
    );
    const [selectedAlias, updateSelectedAlias] = useState('');
    const [saveToProfile, updateSaveToProfile] = useState(Boolean(profile));
    const [loadState, setLoadState] = useState<'loading' | 'ready' | 'error'>(
        profile ? 'loading' : 'ready',
    );
    const [saveState, setSaveState] = useState<SaveState>('idle');
    const [error, setError] = useState<ErrorKind>(null);
    const matchesSession = useCallback(
        () =>
            isCurrentEditorSession(expected.session) &&
            window.freeLibrarySettings?.rest_url === expected.restUrl,
        [expected],
    );
    const current = useCallback(
        () => mounted.current && !refusedSession.current && matchesSession(),
        [matchesSession],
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
        if (!profile || loading.current || !current() || saveGate.current !== 'idle') return;
        const operation = new AbortController();
        loading.current = operation;
        setLoadState('loading');
        try {
            const raw = await libraryReadRequest({
                restUrl: expected.restUrl ?? '',
                path: `authors/${encodeURIComponent(profile.slug)}?context=edit`,
                signal: operation.signal,
                headers: { 'X-WP-Nonce': expected.session.nonce },
            });
            const next = readItemAuthorAliases(raw, profile.id, profile.slug);
            if (!current()) throw new Error('Unavailable editor session.');
            if (loading.current !== operation || operation.signal.aborted) return;
            setAliases(next);
            if (!dirty.current && expected.currentName !== expected.canonicalName) {
                const match = next.find(
                    (alias) => alias.name === expected.currentName && alias.name.trim(),
                );
                if (match) {
                    updateSelection('existing');
                    updateSelectedAlias(match.name);
                }
            }
            setLoadState('ready');
        } catch (failure: unknown) {
            if (mounted.current && loading.current === operation && !operation.signal.aborted) {
                setLoadState('error');
                if (!current() || isLibraryReadSessionError(failure)) {
                    refusedSession.current = true;
                    setError('session');
                }
            }
        } finally {
            if (loading.current === operation) loading.current = null;
        }
    }, [current, expected, profile]);

    useEffect(() => {
        if (profile) void load();
        return () => {
            loading.current?.abort();
            loading.current = null;
        };
    }, [load, profile]);

    const change = (update: () => void) => {
        if (!current() || saveGate.current === 'saving' || saveGate.current === 'done') return;
        dirty.current = true;
        update();
        setError((previous) =>
            saveGate.current === 'unconfirmed' || saveGate.current === 'blocked' ? previous : null,
        );
    };
    const existing = aliases.find((alias) => alias.name === selectedAlias && alias.name.trim());
    const finalName =
        selection === 'canonical'
            ? expected.canonicalName
            : selection === 'existing'
              ? existing?.name || ''
              : newAliasText.trim() || expected.canonicalName;
    const needsAddition = Boolean(
        profile &&
        saveToProfile &&
        selection === 'new' &&
        finalName !== expected.canonicalName &&
        !aliases.some((alias) => alias.name.toLowerCase() === finalName.toLowerCase()),
    );

    const save = async (complete: (name: string) => void) => {
        if (saveGate.current === 'saving' || saveGate.current === 'done' || loadState === 'loading')
            return;
        if (!current()) {
            refusedSession.current = true;
            setError('session');
            return;
        }
        if (!finalName.trim()) {
            setError('validation');
            return;
        }
        if (needsAddition && saveGate.current !== 'idle') return;
        let savedName = finalName;
        if (needsAddition && profile) {
            saveGate.current = 'saving';
            setSaveState('saving');
            setError(null);
            let rejection: ReturnType<typeof readAuthorAliasFailure> = 'unconfirmed';
            try {
                const reply = await libraryRestTransport({
                    restUrl: expected.restUrl ?? '',
                    path: `authors/${encodeURIComponent(profile.slug)}/aliases`,
                    method: 'POST',
                    headers: { 'X-WP-Nonce': expected.session.nonce },
                    data: {
                        expected_user_id: expected.session.userId,
                        author_id: profile.id,
                        alias: { name: finalName, type: 'pseudonym' },
                    },
                });
                if (!reply.ok) {
                    rejection = readAuthorAliasFailure(reply.data, reply.status);
                    throw new Error('Unconfirmed author alias addition.');
                }
                const result = readAddedAuthorAlias(reply.data, profile.id);
                if (!current()) throw new Error('Unavailable editor session.');
                savedName = result.alias.name;
            } catch {
                if (!mounted.current) return;
                const kind = current() ? rejection : 'session';
                if (kind === 'session') refusedSession.current = true;
                saveGate.current =
                    kind === 'validation' || kind === 'unavailable'
                        ? 'idle'
                        : kind === 'target' || kind === 'session'
                          ? 'blocked'
                          : 'unconfirmed';
                setSaveState(saveGate.current);
                setError(kind);
                return;
            }
        }
        if (!current()) return;
        saveGate.current = 'done';
        setSaveState('done');
        try {
            complete(savedName);
        } catch {
            if (mounted.current) setError('completion');
        }
    };

    return {
        aliases: aliases.filter((alias) => alias.name.trim() !== ''),
        selection,
        selectedAlias: existing?.name || '',
        newAliasText,
        saveToProfile,
        hasProfile: Boolean(profile),
        isLoading: loadState === 'loading',
        loadFailed: loadState === 'error',
        canReload: !refusedSession.current && saveState === 'idle' && loadState !== 'loading',
        isSaving: saveState === 'saving',
        sessionBlocked: refusedSession.current || !matchesSession(),
        error,
        canSave:
            !refusedSession.current &&
            matchesSession() &&
            Boolean(finalName.trim()) &&
            loadState !== 'loading' &&
            saveState !== 'saving' &&
            saveState !== 'done' &&
            (!needsAddition || saveState === 'idle'),
        setSelection: (value: Selection) => change(() => updateSelection(value)),
        setSelectedAlias: (value: string) => change(() => updateSelectedAlias(value)),
        setNewAliasText: (value: string) => change(() => updateNewAliasText(value)),
        setSaveToProfile: (value: boolean) =>
            change(() => updateSaveToProfile(value && Boolean(profile))),
        load,
        save,
    };
}
