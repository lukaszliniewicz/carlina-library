import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import { isCurrentEditorSession, readEditorSession } from '../../utils/editorSession';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import { readEditorTocState, tocValidationMessage, type EditorTocReference } from './editorToc';
import {
    toTocDraftEntries,
    type TocEntry,
    type TocWarning,
    type VersionTocEditState,
} from './types';

type Status = 'idle' | 'loading' | 'ready' | 'error' | 'session';
type Action = 'save' | 'publish';
type Completion = 'saved' | 'cleared' | 'published' | '';

/** Own the edit read and explicit commands; no cache, nonce refresh or mutation replay. */
export function useTocEditorState(reference: EditorTocReference | null, validInputs: boolean) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const restUrl = settings.rest_url;
    const [attempt, setAttempt] = useState(0);
    const scope = useMemo(
        () => ({ reference, validInputs, session, restUrl, attempt }),
        [reference, validInputs, session, restUrl, attempt],
    );
    const owner = useRef<typeof scope | null>(null);
    const refused = useRef(false);
    const activeRead = useRef<{ scope: typeof scope; controller: AbortController } | null>(null);
    const operation = useRef<{ scope: typeof scope; controller: AbortController } | null>(null);
    const committedModel = useRef<VersionTocEditState | null>(null);
    const owns = useCallback(
        () =>
            owner.current === scope &&
            isCurrentEditorSession(scope.session) &&
            window.freeLibrarySettings?.rest_url === scope.restUrl,
        [scope],
    );
    const current = useCallback(() => owns() && !refused.current, [owns]);
    const initialStatus: Status = !validInputs ? 'error' : reference ? 'loading' : 'idle';
    const [read, setRead] = useState<{
        scope: typeof scope;
        status: Status;
        model: VersionTocEditState | null;
    }>({ scope, status: initialStatus, model: null });
    const [write, setWrite] = useState<{
        scope: typeof scope;
        pending: Action | '';
        requiresReview: boolean;
        validation: string;
        completion: Completion;
    }>({ scope, pending: '', requiresReview: false, validation: '', completion: '' });
    useLayoutEffect(() => {
        owner.current = scope;
        return () => {
            if (owner.current === scope) owner.current = null;
            if (activeRead.current?.scope === scope) activeRead.current.controller.abort();
            if (operation.current?.scope === scope) {
                operation.current.controller.abort();
                operation.current = null;
            }
        };
    }, [scope]);
    useLayoutEffect(() => {
        if (
            !isCurrentEditorSession(scope.session) ||
            window.freeLibrarySettings?.rest_url !== scope.restUrl
        ) {
            refused.current = true;
            activeRead.current?.controller.abort();
            operation.current?.controller.abort();
            operation.current = null;
        }
    });
    useEffect(() => {
        const request = new AbortController();
        const ownedRead = { scope, controller: request };
        const active = () => current() && !request.signal.aborted;
        const cleanup = () => {
            request.abort();
            if (activeRead.current === ownedRead) activeRead.current = null;
        };
        if (!active()) return cleanup;
        activeRead.current = ownedRead;
        setRead({
            scope,
            status: !scope.validInputs ? 'error' : scope.reference ? 'loading' : 'idle',
            model: null,
        });
        if (!scope.validInputs || !scope.reference) return cleanup;
        const versionId = scope.reference.id;
        void libraryRestTransport({
            path: `tocs/versions/${versionId}?context=edit`,
            method: 'GET',
            restUrl: scope.restUrl,
            headers: { 'X-WP-Nonce': scope.session.nonce },
            signal: request.signal,
        })
            .then((response) => {
                if (!active()) return;
                if (response.status === 403 && isLibraryReadSessionError(response.data)) {
                    refused.current = true;
                    request.abort();
                    setRead((previous) =>
                        owns() ? { scope, status: 'session', model: null } : previous,
                    );
                    return;
                }
                if (!response.ok || response.status !== 200)
                    throw new Error('Unconfirmed TOC edit read.');
                const model = readEditorTocState(response.data, versionId);
                setRead((previous) => (active() ? { scope, status: 'ready', model } : previous));
            })
            .catch(() => {
                if (active()) setRead({ scope, status: 'error', model: null });
            });
        return cleanup;
    }, [scope, current, owns]);
    const verified =
        isCurrentEditorSession(scope.session) &&
        window.freeLibrarySettings?.rest_url === scope.restUrl &&
        !refused.current;
    const visible = verified && read.scope === scope;
    const model = visible ? read.model : null;
    useLayoutEffect(() => {
        committedModel.current = model;
        return () => {
            if (committedModel.current === model) committedModel.current = null;
        };
    }, [model]);
    const isCurrentModel = (expected: VersionTocEditState | null) =>
        expected !== null && committedModel.current === expected && current();
    const writeVisible = visible && write.scope === scope;
    const requiresReview = writeVisible && write.requiresReview;
    const command = async (
        action: Action,
        expected: VersionTocEditState,
        entries: TocEntry[],
        warnings: TocWarning[],
    ) => {
        if (
            !scope.reference ||
            !isCurrentModel(expected) ||
            operation.current ||
            requiresReview ||
            read.status !== 'ready'
        )
            return;
        if (
            action === 'publish' &&
            (!expected.draft ||
                !expected.can_publish ||
                expected.draft_stale ||
                expected.content_revision < 1)
        )
            return;
        const owned = { scope, controller: new AbortController() };
        operation.current = owned;
        setWrite({ scope, pending: action, requiresReview: false, validation: '', completion: '' });
        const active = () =>
            operation.current === owned &&
            !owned.controller.signal.aborted &&
            current() &&
            committedModel.current === expected;
        try {
            const response = await libraryRestTransport({
                path: `tocs/versions/${scope.reference.id}/${action === 'save' ? 'draft' : 'publish'}`,
                method: action === 'save' ? 'PUT' : 'POST',
                restUrl: scope.restUrl,
                headers: { 'X-WP-Nonce': scope.session.nonce },
                signal: owned.controller.signal,
                data:
                    action === 'save'
                        ? {
                              expected_revision: expected.content_revision,
                              source_kind: 'manual',
                              entries: toTocDraftEntries(entries),
                              warnings,
                          }
                        : { expected_revision: expected.content_revision },
            });
            if (!active()) return;
            if (response.status === 403 && isLibraryReadSessionError(response.data)) {
                refused.current = true;
                owned.controller.abort();
                operation.current = null;
                setRead((previous) =>
                    owns() ? { scope, status: 'session', model: null } : previous,
                );
                return;
            }
            const validation = !response.ok
                ? tocValidationMessage(response.status, response.data)
                : null;
            if (validation !== null) {
                operation.current = null;
                setWrite({ scope, pending: '', requiresReview: false, validation, completion: '' });
                return;
            }
            if (!response.ok || response.status !== 200)
                throw new Error('Unconfirmed TOC command.');
            const next = readEditorTocState(response.data, scope.reference.id);
            if (
                next.item_id !== expected.item_id ||
                next.content_revision < expected.content_revision ||
                (action === 'publish' &&
                    (!next.published || next.state !== 'published' || next.can_publish))
            )
                throw new Error('Unconfirmed TOC command identity.');
            if (
                next.content_revision < 1 ||
                (action === 'save' &&
                    (entries.length
                        ? !next.draft || next.draft.source_kind !== 'manual' || next.draft_stale
                        : next.draft !== null))
            )
                throw new Error('Unconfirmed TOC draft state.');
            committedModel.current = null;
            operation.current = null;
            setRead({ scope, status: 'ready', model: next });
            setWrite({
                scope,
                pending: '',
                requiresReview: false,
                validation: '',
                completion:
                    action === 'publish' ? 'published' : entries.length ? 'saved' : 'cleared',
            });
        } catch {
            if (!active()) return;
            operation.current = null;
            setWrite({ scope, pending: '', requiresReview: true, validation: '', completion: '' });
        }
    };
    return {
        status: !verified ? ('session' as const) : visible ? read.status : initialStatus,
        model,
        isCurrentModel,
        command,
        requiresReview,
        pending: writeVisible ? write.pending : '',
        validation: writeVisible ? write.validation : '',
        completion: writeVisible ? write.completion : '',
        clearValidation: () => {
            if (current() && write.scope === scope && write.validation)
                setWrite({ ...write, validation: '' });
        },
        reload: () => {
            if (current() && !operation.current) setAttempt((previous) => previous + 1);
        },
    };
}
