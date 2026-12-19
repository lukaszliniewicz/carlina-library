import { useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import {
    COLLECTION_MEMBERSHIP_LIMIT,
    CollectionMembershipFollowupError,
    mutateCollectionMembership,
} from '../../services/collectionMembership';

/** Add the captured selection without reading or replacing the collection's other members. */
export function useSavedBookCollection({
    enabled,
    collectionId,
    itemIds,
    captureReadGuard,
    onSaved,
    onFailure,
    onFollowupFailure,
    reload,
}: {
    enabled: boolean;
    collectionId: number;
    itemIds: number[];
    captureReadGuard: () => () => boolean;
    onSaved: (added: number) => void;
    onFailure: () => void;
    onFollowupFailure: (added: number) => void;
    reload: () => Promise<void>;
}) {
    const input = JSON.stringify([collectionId, itemIds]);
    const scope = useMemo(
        () => ({ input, enabled, captureReadGuard }),
        [input, enabled, captureReadGuard],
    );
    const committed = useRef<typeof scope | null>(null);
    const active = useRef<AbortController | null>(null);
    const [pending, setPending] = useState<typeof scope | null>(null);
    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            committed.current = null;
            active.current?.abort();
            active.current = null;
        };
    }, [scope]);

    const add = async () => {
        if (
            !enabled ||
            committed.current !== scope ||
            active.current ||
            itemIds.length === 0 ||
            itemIds.length > COLLECTION_MEMBERSHIP_LIMIT
        )
            return;
        const workspaceIsCurrent = captureReadGuard();
        if (!workspaceIsCurrent()) return;
        const controller = new AbortController();
        active.current = controller;
        setPending(scope);
        const isCurrent = () =>
            committed.current === scope &&
            active.current === controller &&
            !controller.signal.aborted &&
            workspaceIsCurrent();
        let added: number;
        try {
            const result = await mutateCollectionMembership(
                collectionId,
                { add_item_ids: [...itemIds], remove_item_ids: [] },
                controller.signal,
            );
            if (!isCurrent()) return;
            added = result.added_count;
        } catch (error) {
            if (!isCurrent()) return;
            // A failed transport does not prove rollback. Settle it before the fresh read.
            active.current = null;
            setPending(null);
            if (error instanceof CollectionMembershipFollowupError)
                onFollowupFailure(error.receipt.added_count);
            else onFailure();
            await reload();
            return;
        } finally {
            // Release this operation's slot even when a refresh revoked the read
            // guard: the guard decides side effects, not whether the slot is freed.
            if (committed.current === scope && active.current === controller) {
                active.current = null;
                setPending(null);
            }
        }
        if (committed.current !== scope || controller.signal.aborted || !workspaceIsCurrent())
            return;
        onSaved(added);
        await reload();
    };

    return { add, isAdding: pending === scope };
}
