import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { useNotifications } from '../../contexts/NotificationsContext';
import { useLeaveGuard } from '../../hooks/useLeaveGuard';

/** Unsaved-draft state, unload protection and the explicit leave confirmation. */
export function useEditorLeaveGuard({
    confirm,
    editorScope,
    currentEditorScope,
}: {
    confirm: ReturnType<typeof useNotifications>['confirm'];
    editorScope: string;
    currentEditorScope: { current: string | null };
}) {
    const [dirty, setDirty] = useState(false);
    const markDirty = () => setDirty(true);
    const clearDirty = () => setDirty(false);
    // Set once the person has agreed to discard, so the same move is not asked about twice.
    const bypass = useRef(false);
    const bypassExpiry = useRef<number | null>(null);
    useEffect(
        () => () => {
            if (bypassExpiry.current !== null) window.clearTimeout(bypassExpiry.current);
        },
        [],
    );

    const confirmDiscard = useCallback(async () => {
        if (typeof confirm !== 'function') return false;
        let confirmed = false;
        try {
            confirmed =
                (await confirm({
                    title: __('Discard unsaved changes?', 'free-library'),
                    message: __(
                        'You have unsaved changes. Leave this item and discard your draft?',
                        'free-library',
                    ),
                    confirmLabel: __('Discard changes', 'free-library'),
                    cancelLabel: __('Keep editing', 'free-library'),
                    destructive: true,
                })) === true;
        } catch {
            confirmed = false;
        }
        return confirmed && currentEditorScope.current === editorScope;
    }, [confirm, currentEditorScope, editorScope]);

    // Browser Back, in-app links and page unload ask while the draft is unsaved.
    useLeaveGuard(confirmDiscard, dirty, { bypass });

    const leaveEditor = async (leave: () => void) => {
        if (!dirty) {
            leave();
            return;
        }
        if (!(await confirmDiscard())) return;
        bypass.current = true;
        // The guard consumes this on the replayed history move. A move that never
        // happens (a no-op Back, a cancelled unload prompt) must not leave the next
        // one unguarded, so the flag also expires shortly after; a real traversal
        // reaches the guard well within that window.
        if (bypassExpiry.current !== null) window.clearTimeout(bypassExpiry.current);
        bypassExpiry.current = window.setTimeout(() => {
            bypassExpiry.current = null;
            bypass.current = false;
        }, 250);
        leave();
    };

    return { dirty, markDirty, clearDirty, leaveEditor };
}
