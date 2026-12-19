import { useCallback, useEffect, useMemo, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { ReadingAnnotation, readReadingAnnotation } from './workspaceRecords';

export type ReadingAnnotationChange =
    { field: 'note' | 'citation_text'; value: string } | { field: 'tags'; value: string[] };

/** Settle exact annotation edits or a bounded tag batch before refreshing their workspace. */
export function useReadingAnnotationSave({
    enabled,
    captureReadGuard,
    onUpdated,
    onFailure,
    reload,
}: {
    enabled: boolean;
    captureReadGuard: () => () => boolean;
    onUpdated: (annotations: ReadingAnnotation[]) => void;
    onFailure: (bulk: boolean) => void;
    reload: () => Promise<void>;
}) {
    const scope = useMemo(() => ({ enabled, captureReadGuard }), [enabled, captureReadGuard]);
    const committed = useRef<typeof scope | null>(null);
    const active = useRef<AbortController | null>(null);
    const [state, setState] = useState<{
        scope: typeof scope;
        id: number | null;
        tagging: boolean;
    }>({
        scope,
        id: null,
        tagging: false,
    });

    useEffect(() => {
        committed.current = scope;
        setState({ scope, id: null, tagging: false });
        return () => {
            active.current?.abort();
            active.current = null;
            committed.current = null;
        };
    }, [scope]);

    const saveTargets = useCallback(
        async (
            targets: Array<{ annotation: ReadingAnnotation; change: ReadingAnnotationChange }>,
            bulk: boolean,
            onSaved: () => void,
        ) => {
            if (!enabled || committed.current !== scope || active.current || targets.length === 0)
                return;
            const workspaceIsCurrent = captureReadGuard();
            if (!workspaceIsCurrent()) return;
            const requests = targets.map(({ annotation, change }) => ({
                id: annotation.id,
                versionId: annotation.version_id,
                itemId: annotation.item_id,
                data: {
                    [change.field]: Array.isArray(change.value) ? [...change.value] : change.value,
                },
            }));
            const first = requests[0];
            if (!first) return;
            const controller = new AbortController();
            active.current = controller;
            const isCurrent = () =>
                committed.current === scope &&
                active.current === controller &&
                !controller.signal.aborted &&
                workspaceIsCurrent();
            setState({ scope, id: bulk ? null : first.id, tagging: bulk });
            const queue = requests.entries();
            let failed = false;
            const results: Array<ReadingAnnotation | undefined> = [];
            const worker = async () => {
                while (isCurrent()) {
                    const next = queue.next();
                    if (next.done) return;
                    const [index, { id, versionId, itemId, data }] = next.value;
                    try {
                        const response = await apiFetch<unknown>({
                            path: `reader/annotations/${id}`,
                            method: 'PUT',
                            data,
                            signal: controller.signal,
                        });
                        if (!isCurrent()) return;
                        const updated = readReadingAnnotation(response);
                        if (
                            updated.id !== id ||
                            updated.version_id !== versionId ||
                            (itemId !== undefined && updated.item_id !== itemId)
                        )
                            throw new Error('Invalid saved annotation identity.');
                        results[index] = updated;
                    } catch {
                        failed = true;
                    }
                }
            };
            try {
                await Promise.all(Array.from({ length: Math.min(4, requests.length) }, worker));
                if (!isCurrent()) return;
                const updated = results.filter(
                    (row): row is ReadingAnnotation => row !== undefined,
                );
                if (updated.length > 0) onUpdated(updated);
                if (failed) onFailure(bulk);
                else onSaved();
                // Every started write has settled; refresh even healthy writes that shift query order/membership.
                // Failed responses do not prove rollback. The caller preserves newer inputs and failed drafts.
                if (isCurrent()) await reload();
            } finally {
                // Release this operation's slot even when a refresh revoked the
                // read guard: the guard decides side effects, not whether the
                // slot is freed, so a skipped write cannot leave the editor busy.
                if (committed.current === scope && active.current === controller) {
                    active.current = null;
                    setState({ scope, id: null, tagging: false });
                }
            }
        },
        [enabled, scope, captureReadGuard, onUpdated, onFailure, reload],
    );

    return {
        save: (
            annotation: ReadingAnnotation,
            change: ReadingAnnotationChange,
            onSaved: () => void,
        ) => saveTargets([{ annotation, change }], false, onSaved),
        tagMany: (
            targets: Array<{ annotation: ReadingAnnotation; tags: string[] }>,
            onSaved: () => void,
        ) =>
            saveTargets(
                targets.map(({ annotation, tags }) => ({
                    annotation,
                    change: { field: 'tags', value: tags },
                })),
                true,
                onSaved,
            ),
        savingId: state.scope === scope ? state.id : null,
        isTagging: state.scope === scope && state.tagging,
    };
}
