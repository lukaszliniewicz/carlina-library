import { useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import {
    CollectionCreationInput,
    CollectionCreationReceipt,
    createCollection,
} from '../services/collectionCreation';

/** Own one mounted creation intent; a fresh read never proves an uncertain POST absent. */
export function useCollectionCreation({
    contextKey,
    enabled,
    input,
    onContextChange,
    onCreated,
    onRefused,
    onReviewRequired,
    onRefreshFailure,
    reload,
}: {
    contextKey: string;
    enabled: boolean;
    input: CollectionCreationInput;
    onContextChange: () => void;
    onCreated: (receipt: CollectionCreationReceipt) => void;
    onRefused: () => void;
    onReviewRequired: () => void;
    onRefreshFailure: () => void;
    reload: () => Promise<void>;
}) {
    const context = useMemo(() => ({ contextKey }), [contextKey]);
    const inputKey = JSON.stringify(input);
    const scope = useMemo(() => ({ context, enabled, inputKey }), [context, enabled, inputKey]);
    type Operation = { scope: typeof scope; controller: AbortController; serial: number };
    const committed = useRef<typeof scope | null>(null);
    const active = useRef<Operation | null>(null);
    const hold = useRef<typeof context | null>(null);
    const serial = useRef(0);
    const [status, setStatus] = useState<{
        context: typeof context;
        phase: 'idle' | 'pending' | 'review';
    } | null>(null);

    useLayoutEffect(() => onContextChange(), [context, onContextChange]);
    useLayoutEffect(() => {
        committed.current = scope;
        return () => {
            committed.current = null;
            if (active.current?.scope === scope) active.current.controller.abort();
        };
    }, [scope]);

    const reloadCurrent = async (operation: Operation) => {
        if (committed.current?.context !== context || serial.current !== operation.serial) return;
        try {
            await reload();
        } catch {
            if (committed.current?.context === context && serial.current === operation.serial)
                onRefreshFailure();
        }
    };
    const create = async () => {
        if (
            !enabled ||
            !input.title.trim() ||
            committed.current !== scope ||
            active.current?.scope.context === context ||
            hold.current === context
        )
            return;
        const operation = { scope, controller: new AbortController(), serial: ++serial.current };
        active.current = operation;
        hold.current = context;
        setStatus({ context, phase: 'pending' });
        const outcome = await createCollection({ ...input }, operation.controller.signal);
        if (active.current !== operation) return;
        active.current = null;
        if (committed.current?.context !== context) return;
        const currentDraft = committed.current === scope && !operation.controller.signal.aborted;
        if (outcome.kind === 'refused') {
            hold.current = null;
            setStatus({ context, phase: 'idle' });
            if (currentDraft) onRefused();
            return;
        }
        if (currentDraft && outcome.kind === 'committed') {
            hold.current = null;
            setStatus({ context, phase: 'idle' });
            onCreated(outcome);
            await reloadCurrent(operation);
            return;
        }
        // A superseded draft cannot receive success or be submitted again blindly.
        setStatus({ context, phase: 'review' });
        if (committed.current.enabled) {
            onReviewRequired();
            await reloadCurrent(operation);
        }
    };
    const reset = () => {
        if (committed.current !== scope || active.current?.scope.context === context) return false;
        if (hold.current === context) hold.current = null;
        ++serial.current;
        setStatus({ context, phase: 'idle' });
        return true;
    };
    const phase = status?.context === context ? status.phase : 'idle';
    return { create, reset, isCreating: phase === 'pending', needsReview: phase === 'review' };
}
