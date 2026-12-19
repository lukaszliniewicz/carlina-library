import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import {
    isCurrentEditorSession,
    readEditorSession,
    type EditorSession,
} from '../../utils/editorSession';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../utils/libraryRestTransport';
import {
    localizationItemId,
    readCatalogueLocalization,
    readCatalogueLocalizations,
    replaceCatalogueLocalization,
    type CatalogueLocalization,
    type CatalogueLocalizations,
} from './catalogueLocalizations';

type Action = 'save' | 'in_review' | 'approved' | 'published' | 'unpublish';
type Status = 'idle' | 'loading' | 'ready' | 'error' | 'session';
interface Scope {
    id: number | null;
    enabled: boolean;
    session: EditorSession;
    restUrl: string;
}
interface Value {
    scope: Scope;
    model: CatalogueLocalizations;
    target: string;
    pendingTarget: string | null;
    title: string;
    description: string;
}
const selected = (value: Value) => value.model.rows.find((row) => row.language === value.target);
const dirty = (value: Value) => {
    const row = selected(value);
    return value.title !== (row?.title ?? '') || value.description !== (row?.description ?? '');
};
const eligible = (model: CatalogueLocalizations, code: string) =>
    code !== model.sourceLanguage &&
    code !== 'und' &&
    model.languages.some((row) => row.code === code);
const choose = (scope: Scope, model: CatalogueLocalizations, target: string): Value => {
    const row = model.rows.find((entry) => entry.language === target);
    return {
        scope,
        model,
        target,
        pendingTarget: null,
        title: row?.title ?? '',
        description: row?.description ?? '',
    };
};
class Validation extends Error {}
/** The server refused the step with a well-formed 409: nothing was written by it. */
class Conflict extends Error {}
function refusalCode(status: number, data: unknown): string | null {
    if (
        typeof data !== 'object' ||
        data === null ||
        !('code' in data) ||
        typeof data.code !== 'string' ||
        !('data' in data) ||
        typeof data.data !== 'object' ||
        data.data === null ||
        !('status' in data.data) ||
        data.data.status !== status
    )
        return null;
    return data.code;
}
function validation(status: number, data: unknown): string | null {
    if (status !== 400 || typeof data !== 'object' || data === null) return null;
    if (
        !('code' in data) ||
        typeof data.code !== 'string' ||
        !['invalid_localization_title', 'invalid_target_language'].includes(data.code) ||
        !('message' in data) ||
        typeof data.message !== 'string' ||
        !('data' in data) ||
        typeof data.data !== 'object' ||
        data.data === null ||
        !('status' in data.data) ||
        data.data.status !== status
    )
        return null;
    return data.message;
}

/** Current edit metadata and explicit commands; collapsing the accordion does not cancel intent. */
export function useCatalogueLocalizationEditor(itemId: number | string, enabled: boolean) {
    const settings = useSettings();
    const [session] = useState(() => readEditorSession(settings));
    const [restUrl] = useState(() => settings.rest_url);
    const id = localizationItemId(itemId);
    const scope = useMemo(
        () => ({ id, enabled, session, restUrl }),
        [id, enabled, session, restUrl],
    );
    const owner = useRef<Scope | null>(null);
    const refused = useRef(false);
    const approval = useRef(false);
    const [attempt, setAttempt] = useState(0);
    const readVersion = useRef(0);
    const activeRead = useRef<{ scope: Scope; controller: AbortController } | null>(null);
    const operation = useRef<{ scope: Scope; controller: AbortController } | null>(null);
    const committed = useRef<Value | null>(null);
    const review = useRef(false);
    const reading = useRef(false);
    const kept = useRef<{
        scope: Scope;
        target: string;
        title: string;
        description: string;
    } | null>(null);
    const [value, setValue] = useState<Value | null>(null);
    const [read, setRead] = useState<{ scope: Scope; status: Status }>({ scope, status: 'idle' });
    const [write, setWrite] = useState<{
        scope: Scope;
        pending: Action | '';
        requiresReview: boolean;
        validation: string;
        saved: boolean;
        conflict: boolean;
    }>({
        scope,
        pending: '',
        requiresReview: false,
        validation: '',
        saved: false,
        conflict: false,
    });
    const owns = useCallback(() => owner.current === scope, [scope]);
    const current = useCallback(
        () =>
            owns() &&
            !refused.current &&
            isCurrentEditorSession(session) &&
            window.freeLibrarySettings?.rest_url === restUrl,
        [owns, session, restUrl],
    );
    const refuse = useCallback(() => {
        if (!owns() || refused.current) return;
        refused.current = true;
        activeRead.current?.controller.abort();
        operation.current?.controller.abort();
        operation.current = null;
        setRead({ scope, status: 'session' });
        setWrite({
            scope,
            pending: '',
            requiresReview: true,
            validation: '',
            saved: false,
            conflict: false,
        });
    }, [owns, scope]);
    const guard = () => {
        if (!owns()) return false;
        if (!current()) {
            refuse();
            return false;
        }
        return true;
    };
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
        approval.current = settings.is_editor_or_admin === true;
        if (!isCurrentEditorSession(session) || window.freeLibrarySettings?.rest_url !== restUrl)
            refuse();
    });
    useLayoutEffect(() => {
        committed.current = value?.scope === scope ? value : null;
        return () => {
            if (committed.current === value) committed.current = null;
        };
    }, [scope, value]);
    useEffect(() => {
        const request = { scope, controller: new AbortController() };
        const active = () =>
            current() &&
            activeRead.current === request &&
            !request.controller.signal.aborted &&
            readVersion.current === attempt;
        if (!scope.enabled || !scope.id || !current()) return;
        activeRead.current = request;
        reading.current = true;
        setRead({ scope, status: 'loading' });
        const options = {
            restUrl,
            headers: { 'X-WP-Nonce': session.nonce },
            signal: request.controller.signal,
            method: 'GET' as const,
        };
        void Promise.all([
            libraryRestTransport({ ...options, path: `items/${scope.id}?context=edit` }),
            libraryRestTransport({ ...options, path: 'languages' }),
        ])
            .then(([item, registry]) => {
                if (!active()) return;
                if (
                    [item, registry].some(
                        (response) =>
                            response.status === 403 && isLibraryReadSessionError(response.data),
                    )
                ) {
                    refuse();
                    return;
                }
                if ([item, registry].some((response) => !response.ok || response.status !== 200))
                    throw new Error('Unavailable localization read.');
                const model = readCatalogueLocalizations(item.data, registry.data, scope.id!);
                const keep = kept.current?.scope === scope ? kept.current : null;
                kept.current = null;
                committed.current = null;
                review.current = false;
                reading.current = false;
                setValue((previous) => {
                    if (keep && eligible(model, keep.target))
                        return {
                            ...choose(scope, model, keep.target),
                            title: keep.title,
                            description: keep.description,
                        };
                    const target =
                        previous?.scope === scope && eligible(model, previous.target)
                            ? previous.target
                            : '';
                    return choose(scope, model, target);
                });
                setRead({ scope, status: 'ready' });
                setWrite({
                    scope,
                    pending: '',
                    requiresReview: false,
                    validation: '',
                    saved: false,
                    conflict: keep !== null,
                });
            })
            .catch(() => {
                if (!active()) return;
                reading.current = true;
                setRead({ scope, status: 'error' });
                request.controller.abort();
            });
        return () => {
            request.controller.abort();
            if (activeRead.current === request) activeRead.current = null;
        };
    }, [scope, restUrl, session, attempt, current, refuse]);

    const edit = (field: 'title' | 'description', content: string) => {
        if (!guard() || operation.current || review.current || reading.current) return;
        const expected = committed.current;
        if (!expected || !expected.target || selected(expected)?.managedBy === 'lms') return;
        setValue((previous) =>
            previous === expected && current() ? { ...expected, [field]: content } : previous,
        );
        setWrite({
            scope,
            pending: '',
            requiresReview: false,
            validation: '',
            saved: false,
            conflict: false,
        });
    };
    const select = (target: string) => {
        if (!guard() || operation.current || review.current || reading.current) return;
        const expected = committed.current;
        if (
            !expected ||
            target === expected.target ||
            (target !== '' && !eligible(expected.model, target))
        )
            return;
        setValue((previous) =>
            previous === expected && current()
                ? dirty(expected)
                    ? { ...expected, pendingTarget: target }
                    : choose(scope, expected.model, target)
                : previous,
        );
        setWrite({
            scope,
            pending: '',
            requiresReview: false,
            validation: '',
            saved: false,
            conflict: false,
        });
    };
    const resolveTarget = (discard: boolean) => {
        if (!guard() || operation.current || review.current || reading.current) return;
        const expected = committed.current;
        if (!expected || expected.pendingTarget === null) return;
        setValue((previous) =>
            previous === expected && current()
                ? discard
                    ? choose(scope, expected.model, expected.pendingTarget!)
                    : { ...expected, pendingTarget: null }
                : previous,
        );
    };
    const reload = () => {
        if (!guard() || operation.current || !scope.enabled || !scope.id) return;
        activeRead.current?.controller.abort();
        reading.current = true;
        readVersion.current += 1;
        setRead({ scope, status: 'loading' });
        setAttempt(readVersion.current);
    };
    const command = async (action: Action) => {
        if (!guard() || operation.current || review.current || reading.current) return;
        const expected = committed.current;
        if (!expected || !eligible(expected.model, expected.target) || !expected.title.trim())
            return;
        const existing = selected(expected);
        const changed = dirty(expected);
        const needsSave = changed || !existing || existing.stale;
        if (existing?.managedBy === 'lms') return;
        if (action === 'save' && !needsSave) return;
        if (action === 'in_review' && existing && existing.status !== 'draft') return;
        if (
            (action === 'approved' || action === 'published') &&
            (!approval.current ||
                changed ||
                !existing ||
                existing.status !== (action === 'approved' ? 'in_review' : 'approved'))
        )
            return;
        if (action === 'published' && existing?.stale) return;
        if (
            action === 'unpublish' &&
            (!approval.current || changed || !existing || existing.status !== 'published')
        )
            return;
        const owned = { scope, controller: new AbortController() };
        operation.current = owned;
        setWrite({
            scope,
            pending: action,
            requiresReview: false,
            validation: '',
            saved: false,
            conflict: false,
        });
        const active = () =>
            operation.current === owned &&
            current() &&
            committed.current === expected &&
            !owned.controller.signal.aborted;
        const send = async (path: string, method: 'POST' | 'PATCH', data: unknown) => {
            const response = await libraryRestTransport({
                path,
                method,
                data,
                restUrl,
                headers: { 'X-WP-Nonce': session.nonce },
                signal: owned.controller.signal,
            });
            if (!current() && owns()) refuse();
            if (!active()) return null;
            if (response.status === 403 && isLibraryReadSessionError(response.data)) {
                refuse();
                return null;
            }
            const message = !response.ok ? validation(response.status, response.data) : null;
            if (message !== null) throw new Validation(message);
            if (response.status === 409 && refusalCode(409, response.data) !== null)
                throw new Conflict();
            if (!response.ok || response.status !== 200)
                throw new Error('Unconfirmed localization command.');
            return { data: response.data };
        };
        const acknowledge = (
            data: unknown,
            prior: CatalogueLocalization | undefined,
            nextStatus: CatalogueLocalization['status'],
            hash: string,
            save: boolean,
            publishedRevision: number,
        ) => {
            const row = readCatalogueLocalization(data, expected.model.id);
            if (
                row.language !== expected.target ||
                (prior && row.id !== prior.id) ||
                row.revision !== (prior?.revision ?? expected.model.revision) + 1 ||
                row.status !== nextStatus ||
                row.sourceHash !== hash ||
                row.managedBy !== 'library' ||
                (save && row.stale) ||
                row.publishedRevision !== publishedRevision
            )
                throw new Error('Unconfirmed localization acknowledgement.');
            return row;
        };
        let saved = false;
        try {
            let row = existing;
            if (action === 'save' || (action === 'in_review' && needsSave)) {
                const data = await send(
                    `items/${expected.model.id}/localizations${row ? `/${encodeURIComponent(expected.target)}` : ''}`,
                    row ? 'PATCH' : 'POST',
                    {
                        language_code: expected.target,
                        title: expected.title,
                        description: expected.description,
                        source_hash: expected.model.sourceHash,
                        expected_revision: row?.revision ?? expected.model.revision,
                        provenance: 'manual',
                    },
                );
                if (!active() || data === null) return;
                row = acknowledge(
                    data.data,
                    row,
                    'draft',
                    expected.model.sourceHash,
                    true,
                    row?.publishedRevision ?? 0,
                );
                saved = true;
            }
            if (action === 'unpublish') {
                if (!row || !active()) return;
                const data = await send(
                    `items/${expected.model.id}/localizations/${encodeURIComponent(expected.target)}/unpublish`,
                    'POST',
                    { expected_revision: row.revision },
                );
                if (!active() || data === null) return;
                row = acknowledge(data.data, row, 'draft', row.sourceHash, false, 0);
            } else if (action !== 'save') {
                if (!row || !active()) return;
                const data = await send(
                    `items/${expected.model.id}/localizations/${encodeURIComponent(expected.target)}/transition`,
                    'POST',
                    { status: action, expected_revision: row.revision },
                );
                if (!active() || data === null) return;
                row = acknowledge(
                    data.data,
                    row,
                    action,
                    row.sourceHash,
                    false,
                    action === 'published' ? row.revision + 1 : row.publishedRevision,
                );
                if (
                    action === 'published' &&
                    (row.stale || row.sourceHash !== expected.model.sourceHash)
                )
                    throw new Error('Unconfirmed published source.');
            }
            if (!row || !active()) return;
            const model = replaceCatalogueLocalization(expected.model, row);
            committed.current = null;
            operation.current = null;
            setValue(choose(scope, model, expected.target));
            setWrite({
                scope,
                pending: '',
                requiresReview: false,
                validation: '',
                saved: action === 'save',
                conflict: false,
            });
        } catch (error: unknown) {
            if (!active()) return;
            if (error instanceof Conflict) {
                // Someone else changed the row or the English: read both again
                // and put the typed text back over the current version.
                kept.current = {
                    scope,
                    target: expected.target,
                    title: expected.title,
                    description: expected.description,
                };
                activeRead.current?.controller.abort();
                reading.current = true;
                readVersion.current += 1;
                setRead({ scope, status: 'loading' });
                setWrite({
                    scope,
                    pending: '',
                    requiresReview: false,
                    validation: '',
                    saved: false,
                    conflict: true,
                });
                setAttempt(readVersion.current);
                return;
            }
            const message = error instanceof Validation && !saved ? error.message : '';
            review.current = !message;
            setWrite({
                scope,
                pending: '',
                requiresReview: !message,
                validation: message,
                saved: false,
                conflict: false,
            });
        } finally {
            if (operation.current === owned) operation.current = null;
        }
    };
    const verified =
        isCurrentEditorSession(session) &&
        window.freeLibrarySettings?.rest_url === restUrl &&
        !refused.current;
    const visible = verified && value?.scope === scope ? value : null;
    const row = visible ? selected(visible) : undefined;
    const writeVisible = write.scope === scope;
    const busy = writeVisible && write.pending !== '';
    const requiresReview = writeVisible && write.requiresReview;
    const status: Status = !verified
        ? 'session'
        : !scope.id
          ? 'error'
          : !enabled
            ? 'idle'
            : read.scope === scope
              ? read.status
              : 'loading';
    return {
        value: visible,
        current: row,
        status,
        busy,
        requiresReview,
        conflict: writeVisible && write.conflict,
        validation: writeVisible ? write.validation : '',
        saved: writeVisible && write.saved,
        dirty: visible ? dirty(visible) : false,
        canApprove: settings.is_editor_or_admin === true && verified,
        locked: busy || requiresReview || status !== 'ready',
        edit,
        select,
        resolveTarget,
        reload,
        command,
    };
}
