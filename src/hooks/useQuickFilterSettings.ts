import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../contexts/SettingsContext';
import {
    isCurrentEditorSession,
    readEditorSession,
    type EditorSession,
} from '../utils/editorSession';
import {
    readQuickFilterFailure,
    readQuickFilterState,
    type QuickFilterState,
} from '../utils/quickFilterRecords';
import { invalidateCachedApiResponse } from '../services/apiCache';

type Phase = 'loading' | 'ready' | 'saving' | 'reload' | 'session';
interface View {
    draft: QuickFilterState | null;
    phase: Phase;
    message: string;
}
interface Operation {
    abort: (() => void) | null;
}
const sessionMessage = () =>
    __('The session changed. Reload the page before saving quick filters.', 'free-library');

/** A complete configuration and its revision belong to one mounted editor session. */
export const useQuickFilterSettings = () => {
    const { isLoggedIn, userId, nonce } = readEditorSession(useSettings());
    const owner = useMemo(() => ({ isLoggedIn, userId, nonce }), [isLoggedIn, userId, nonce]);
    const committedOwner = useRef(owner);
    const refusedOwner = useRef<EditorSession | null>(null);
    const mounted = useRef(false);
    const active = useRef<Operation | null>(null);
    const [view, setView] = useState<View>({ draft: null, phase: 'loading', message: '' });
    const currentView = useRef(view);
    const commit = useCallback((next: View) => {
        currentView.current = next;
        setView(next);
    }, []);
    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
            active.current?.abort?.();
            active.current = null;
        };
    }, []);
    useLayoutEffect(() => {
        if (committedOwner.current === owner) return;
        committedOwner.current = owner;
        active.current?.abort?.();
        active.current = null;
        commit({ draft: null, phase: 'loading', message: '' });
    }, [owner, commit]);
    const current = useCallback(() => mounted.current && committedOwner.current === owner, [owner]);
    const session = useCallback(
        () => current() && refusedOwner.current !== owner && isCurrentEditorSession(owner),
        [current, owner],
    );

    const reload = useCallback(async () => {
        if (!current() || active.current) return;
        if (!session()) {
            commit({ ...currentView.current, phase: 'session', message: sessionMessage() });
            return;
        }
        const controller = new AbortController();
        const operation: Operation = { abort: () => controller.abort() };
        active.current = operation;
        commit({ ...currentView.current, phase: 'loading', message: '' });
        try {
            const raw = await apiFetch<unknown>({
                path: 'quick-filters',
                signal: controller.signal,
            });
            if (!current() || active.current !== operation) return;
            if (!session()) {
                commit({ ...currentView.current, phase: 'session', message: sessionMessage() });
                return;
            }
            const draft = readQuickFilterState(raw);
            commit(
                draft
                    ? { draft, phase: 'ready', message: '' }
                    : {
                          ...currentView.current,
                          phase: 'reload',
                          message: __(
                              'Quick-filter settings are temporarily unavailable.',
                              'free-library',
                          ),
                      },
            );
        } catch (raw: unknown) {
            if (current() && active.current === operation) {
                if (readQuickFilterFailure(raw).kind === 'principal') refusedOwner.current = owner;
                commit({
                    ...currentView.current,
                    phase: session() ? 'reload' : 'session',
                    message: session()
                        ? __('Quick-filter settings are temporarily unavailable.', 'free-library')
                        : sessionMessage(),
                });
            }
        } finally {
            if (active.current === operation) active.current = null;
        }
    }, [current, session, commit, owner]);
    useEffect(() => {
        void reload();
    }, [reload]);

    const edit = useCallback(
        (patch: Partial<Pick<QuickFilterState, 'enabled' | 'filters'>>) => {
            if (!current() || active.current || currentView.current.phase !== 'ready') return;
            if (!session()) {
                commit({ ...currentView.current, phase: 'session', message: sessionMessage() });
                return;
            }
            const draft = currentView.current.draft;
            if (draft) commit({ draft: { ...draft, ...patch }, phase: 'ready', message: '' });
        },
        [current, session, commit],
    );

    const save = useCallback(async () => {
        if (!current() || active.current || currentView.current.phase !== 'ready') return;
        const draft = currentView.current.draft;
        if (!draft) return;
        if (!session()) {
            commit({ ...currentView.current, phase: 'session', message: sessionMessage() });
            return;
        }
        const operation: Operation = { abort: null };
        active.current = operation;
        commit({ draft, phase: 'saving', message: '' });
        try {
            const raw = await apiFetch<unknown>({
                path: 'quick-filters',
                method: 'POST',
                headers: { 'X-WP-Nonce': owner.nonce },
                data: {
                    filters: draft.filters,
                    enabled: draft.enabled,
                    expected_revision: draft.revision,
                    expected_user_id: owner.userId,
                },
            });
            if (!current() || active.current !== operation) return;
            if (!session()) {
                commit({ ...currentView.current, phase: 'session', message: sessionMessage() });
                return;
            }
            const saved = readQuickFilterState(raw);
            if (currentView.current.draft !== draft || !saved) {
                commit({
                    ...currentView.current,
                    phase: 'reload',
                    message: __(
                        'The changes could not be confirmed. Reload quick-filter settings before trying again.',
                        'free-library',
                    ),
                });
                return;
            }
            commit({
                draft: saved,
                phase: 'ready',
                message: __('Quick filters updated.', 'free-library'),
            });
        } catch (raw: unknown) {
            if (!current() || active.current !== operation) return;
            const failure = readQuickFilterFailure(raw);
            if (failure.kind === 'principal') refusedOwner.current = owner;
            if (!session()) {
                commit({ ...currentView.current, phase: 'session', message: sessionMessage() });
                return;
            }
            let message: string;
            switch (failure.kind) {
                case 'saved-cache-failed':
                    commit({
                        draft:
                            currentView.current.draft === draft
                                ? failure.state
                                : currentView.current.draft,
                        phase: 'reload',
                        message: __(
                            'Quick-filter settings were saved, but the catalogue refresh could not be confirmed.',
                            'free-library',
                        ),
                    });
                    return;
                case 'conflict':
                    message = __(
                        'Quick-filter settings changed. Reload before saving.',
                        'free-library',
                    );
                    break;
                case 'busy':
                    message = __(
                        'Quick-filter settings are being updated. Try again.',
                        'free-library',
                    );
                    break;
                case 'forbidden':
                    message = __(
                        'You do not have permission to change quick filters.',
                        'free-library',
                    );
                    break;
                case 'invalid':
                    message = __(
                        'Quick-filter settings are invalid. Reload before saving.',
                        'free-library',
                    );
                    break;
                default:
                    message = __(
                        'The changes could not be confirmed. Reload quick-filter settings before trying again.',
                        'free-library',
                    );
            }
            commit({ ...currentView.current, phase: 'reload', message });
        } finally {
            // A partial or uncertain save can also make an older public read obsolete.
            invalidateCachedApiResponse('quick-filters');
            if (active.current === operation) active.current = null;
        }
    }, [current, session, commit, owner]);

    return { ...view, edit, reload, save };
};
