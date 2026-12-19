import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { isWorkspaceRecord, readReadingAnnotation } from './workspaceRecords';

/** One validated annotation delete; rejects on any unproved response. */
export async function deleteReadingAnnotationById(id: number, signal: AbortSignal): Promise<void> {
    const response = await apiFetch<unknown>({
        path: `reader/annotations/${id}`,
        method: 'DELETE',
        signal,
    });
    if (!isWorkspaceRecord(response) || response.deleted !== true) {
        throw new Error('Invalid annotation deletion response.');
    }
    const annotation = readReadingAnnotation(response.annotation);
    if (annotation.id !== id) throw new Error('Invalid deleted annotation identity.');
}

/** Delete exact targets, confirming bulk selection and settling bounded writes before refresh. */
export function useReadingAnnotationDeletion({
    contextKey,
    annotationIds,
    enabled,
    captureReadGuard,
    confirm,
    onDeleted,
    onFailure,
    reload,
}: {
    contextKey: string;
    annotationIds: number[];
    enabled: boolean;
    captureReadGuard: () => () => boolean;
    confirm: () => Promise<boolean>;
    onDeleted: (ids: number[]) => void;
    onFailure: () => void;
    reload: () => Promise<void>;
}) {
    const workspace = useMemo(() => ({ enabled, captureReadGuard }), [enabled, captureReadGuard]);
    const selectionKey = JSON.stringify([contextKey, annotationIds]);
    const selection = useMemo(() => ({ key: selectionKey }), [selectionKey]);
    const committedWorkspace = useRef<typeof workspace | null>(null);
    const committedSelection = useRef<typeof selection | null>(null);
    const active = useRef<AbortController | null>(null);
    const [state, setState] = useState<{
        workspace: typeof workspace;
        phase: 'confirming' | 'deleting' | null;
    }>({ workspace, phase: null });

    useEffect(() => {
        committedSelection.current = selection;
        return () => {
            if (committedSelection.current === selection) committedSelection.current = null;
        };
    }, [selection]);
    useEffect(() => {
        committedWorkspace.current = workspace;
        setState({ workspace, phase: null });
        return () => {
            active.current?.abort();
            active.current = null;
            committedWorkspace.current = null;
        };
    }, [workspace]);

    const remove = useCallback(
        async (ids: number[], requireConfirmation: boolean) => {
            if (
                !enabled ||
                committedWorkspace.current !== workspace ||
                committedSelection.current !== selection ||
                active.current ||
                ids.length === 0 ||
                ids.some((id) => !Number.isSafeInteger(id) || id < 1)
            )
                return;
            const workspaceIsCurrent = captureReadGuard();
            if (!workspaceIsCurrent()) return;
            const controller = new AbortController();
            active.current = controller;
            const isCurrent = () =>
                committedWorkspace.current === workspace &&
                active.current === controller &&
                !controller.signal.aborted &&
                workspaceIsCurrent();
            let writesStarted = false;
            setState({ workspace, phase: 'confirming' });
            try {
                if (
                    (requireConfirmation && (await confirm()) !== true) ||
                    !isCurrent() ||
                    committedSelection.current !== selection
                )
                    return;
                setState({ workspace, phase: 'deleting' });
                const queue = ids.values();
                let failed = false;
                const deleted = new Set<number>();
                const worker = async () => {
                    while (isCurrent()) {
                        const next = queue.next();
                        if (next.done) return;
                        const id = next.value;
                        writesStarted = true;
                        try {
                            await deleteReadingAnnotationById(id, controller.signal);
                            if (!isCurrent()) return;
                            deleted.add(id);
                        } catch {
                            failed = true;
                        }
                    }
                };
                // A failed request does not prove rollback. Wait for every started write before reload.
                await Promise.all(Array.from({ length: Math.min(4, ids.length) }, worker));
                if (!isCurrent()) return;
                onDeleted(ids.filter((id) => deleted.has(id)));
                if (failed) onFailure();
                // Known deletion shifts server offsets even when every response is healthy.
                await reload();
            } catch {
                if (isCurrent()) {
                    onFailure();
                    if (writesStarted) await reload();
                }
            } finally {
                // Release this operation's slot even when a refresh revoked the
                // read guard: the guard decides side effects, not whether the
                // slot is freed.
                if (committedWorkspace.current === workspace && active.current === controller) {
                    active.current = null;
                    setState({ workspace, phase: null });
                }
            }
        },
        [enabled, workspace, selection, captureReadGuard, confirm, onDeleted, onFailure, reload],
    );

    return {
        removeSelected: () => remove([...annotationIds], true),
        removeOne: (id: number) => remove([id], false),
        phase: state.workspace === workspace ? state.phase : null,
    };
}
