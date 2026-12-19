import { useCallback, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useCatalogueRead } from '../../hooks/useCatalogueRead';
import { isCurrentEditorSession, type EditorSession } from '../../utils/editorSession';
import {
    moderateSubmission,
    type ModerationAction,
    type ModerationOutcome,
} from '../../services/moderationCommand';
import { readModerationQueue, type ModerationQueuePage } from './moderationQueueModel';

interface Operation {
    readonly id: number;
    readonly action: ModerationAction;
    readonly session: Readonly<EditorSession>;
    readonly restUrl: string;
    readonly model: ModerationQueuePage;
    readonly ownsRead: () => boolean;
    readonly controller: AbortController;
}
type WritePhase = 'confirming' | 'sending' | ModerationOutcome;
interface Write {
    readonly operation: Operation;
    readonly phase: WritePhase;
    readonly reviewed: boolean;
}

/** Pending reads and one moderation intent; it never supplies server-side idempotency. */
export function useModerationQueue() {
    const settings = useSettings();
    const { confirm } = useNotifications();
    const isEditor =
        settings.is_editor_or_admin === true &&
        window.freeLibrarySettings?.is_editor_or_admin === true;
    const [page, setPage] = useState(1);
    const read = useCatalogueRead(
        'items',
        `status=pending&per_page=100&page=${page}&hierarchy=omit`,
        readModerationQueue,
        isEditor && settings.is_logged_in === true,
    );
    const [write, setWrite] = useState<Write | null>(null);
    const owner = useRef<Operation | null>(null);
    const mounted = useRef(false);
    const editor = useRef(isEditor);
    const active = useCallback(
        (operation: Operation) =>
            mounted.current &&
            editor.current &&
            owner.current === operation &&
            isCurrentEditorSession(operation.session) &&
            window.freeLibrarySettings?.rest_url === operation.restUrl &&
            window.freeLibrarySettings?.is_editor_or_admin === true,
        [],
    );
    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
            owner.current?.controller.abort();
            owner.current = null;
        };
    }, []);
    useLayoutEffect(() => {
        editor.current = isEditor;
        const operation = owner.current;
        if (
            operation &&
            (read.status === 'session' || operation.restUrl !== read.restUrl || !active(operation))
        ) {
            operation.controller.abort();
            if (write?.phase !== 'session')
                setWrite({ operation, phase: 'session', reviewed: false });
        }
    }, [isEditor, active, write?.phase, read.status, read.restUrl]);
    useEffect(() => {
        if (read.status !== 'ready' || !read.model) return;
        if (write && active(write.operation) && read.model !== write.operation.model) {
            if (write.phase === 'confirmed') {
                owner.current = null;
                setWrite(null);
                if (page > read.model.pages) setPage(read.model.pages);
            } else if (
                (write.phase === 'unconfirmed' || write.phase === 'rejected') &&
                !write.reviewed
            )
                setWrite({ ...write, reviewed: true });
        } else if (!write && page > read.model.pages) setPage(read.model.pages);
    }, [read.status, read.model, write, active, page]);

    const authenticated = isCurrentEditorSession(read.session);
    const canAct =
        isEditor &&
        read.status === 'ready' &&
        read.current() &&
        authenticated &&
        owner.current === null &&
        write === null;
    const run = async (id: number, action: ModerationAction) => {
        if (
            !canAct ||
            owner.current ||
            !read.current() ||
            !read.model?.items.some((item) => item.id === id)
        )
            return;
        const operation: Operation = {
            id,
            action,
            session: read.session,
            restUrl: read.restUrl,
            model: read.model,
            ownsRead: read.current,
            controller: new AbortController(),
        };
        owner.current = operation;
        setWrite({
            operation,
            phase: action === 'reject' ? 'confirming' : 'sending',
            reviewed: false,
        });
        if (action === 'reject') {
            let accepted = false;
            try {
                accepted = await confirm({
                    message: __('Reject this submission?', 'free-library'),
                    destructive: true,
                    confirmLabel: __('Reject', 'free-library'),
                    cancelLabel: __('Cancel', 'free-library'),
                });
            } catch {
                /* Missing or failed confirmation cannot authorize the POST. */
            }
            if (accepted !== true) {
                if (owner.current === operation) {
                    owner.current = null;
                    setWrite(null);
                }
                return;
            }
        }
        if (!active(operation) || !operation.ownsRead()) {
            if (mounted.current && owner.current === operation)
                setWrite({ operation, phase: 'session', reviewed: false });
            return;
        }
        setWrite({ operation, phase: 'sending', reviewed: false });
        let outcome: ModerationOutcome = 'unconfirmed';
        try {
            outcome = await moderateSubmission({
                id,
                action,
                session: operation.session,
                restUrl: operation.restUrl,
                signal: operation.controller.signal,
            });
        } catch {
            /* Unexpected completion failures retain the same uncertainty hold. */
        }
        if (!active(operation)) {
            if (mounted.current && owner.current === operation)
                setWrite({ operation, phase: 'session', reviewed: false });
            return;
        }
        setWrite({ operation, phase: outcome, reviewed: false });
        if (outcome === 'confirmed') read.retry();
    };
    const review = () => {
        if (
            write?.phase === 'sending' ||
            write?.phase === 'confirming' ||
            write?.phase === 'session'
        )
            return;
        read.retry();
    };
    const newDecision = () => {
        if (
            !write ||
            !write.reviewed ||
            (write.phase !== 'unconfirmed' && write.phase !== 'rejected') ||
            read.status !== 'ready' ||
            !read.current() ||
            !active(write.operation)
        )
            return;
        owner.current = null;
        setWrite(null);
        if (read.model && page > read.model.pages) setPage(read.model.pages);
    };
    const changePage = (next: number) => {
        if (
            owner.current ||
            !read.current() ||
            read.status !== 'ready' ||
            !Number.isSafeInteger(next) ||
            next < 1 ||
            !read.model ||
            next > read.model.pages
        )
            return;
        setPage(next);
    };
    return {
        read,
        write,
        canAct,
        isEditor,
        authenticated,
        page,
        run,
        review,
        newDecision,
        changePage,
    };
}
