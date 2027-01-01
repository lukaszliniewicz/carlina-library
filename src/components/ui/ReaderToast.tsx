import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Icon from '../Icon';

const READER_TOAST_MS = 8000;

export interface ReaderToastAction {
    label: string;
    onClick: () => void;
}

export interface ReaderToastMessage {
    /** A new id restarts the timer, even for the same words. */
    id: number;
    message: string;
    actions?: readonly ReaderToastAction[];
    /** It waits for an answer instead of going away by itself. */
    stays?: boolean;
}

/**
 * A short confirmation over the page, in the page's inverse colours, with at most two
 * actions such as Undo. It stays while the pointer or focus is on it.
 */
export const ReaderToast = ({
    toast,
    position,
    onDismiss,
}: {
    toast: ReaderToastMessage | null;
    /**
     * Phones keep it above the bottom bar; with a sheet, popover or composer
     * open it moves to the top of the visual viewport so it covers no controls.
     * An offer that waits for an answer stands above the place bar.
     */
    position: 'phone' | 'phone-top' | 'floating' | 'plain';
    onDismiss: () => void;
}) => {
    const [held, setHeld] = useState(false);
    const dismissRef = useRef(onDismiss);
    dismissRef.current = onDismiss;
    const id = toast?.id;
    const stays = toast?.stays === true;

    useEffect(() => {
        if (id === undefined || held || stays) return undefined;
        const timer = setTimeout(() => dismissRef.current(), READER_TOAST_MS);
        return () => clearTimeout(timer);
    }, [id, held, stays]);

    useEffect(() => setHeld(false), [id]);

    return (
        <div
            role="status"
            aria-live="polite"
            data-reader-keep-active=""
            className={`pointer-events-none absolute inset-x-0 z-[70] flex justify-center px-3 ${
                position === 'phone'
                    ? 'bottom-[calc(7.25rem+env(safe-area-inset-bottom))]'
                    : position === 'phone-top'
                      ? 'top-[calc(env(safe-area-inset-top)+0.5rem)]'
                      : position === 'floating'
                        ? 'bottom-20'
                        : 'bottom-6'
            }`}
        >
            {toast && (
                <div
                    key={toast.id}
                    data-reader-toast=""
                    onPointerEnter={() => setHeld(true)}
                    onPointerLeave={() => setHeld(false)}
                    onFocus={() => setHeld(true)}
                    onBlur={(event) => {
                        if (!event.currentTarget.contains(event.relatedTarget as Node | null))
                            setHeld(false);
                    }}
                    className="pointer-events-auto flex max-w-[min(32rem,100%)] items-center gap-1 rounded-xl py-1.5 pl-4 pr-1.5 text-sm shadow-2xl starting:translate-y-2 starting:opacity-0 transition duration-200 motion-reduce:transition-none"
                    style={{
                        background: 'var(--iarf-appearance-text, #343a40)',
                        color: 'var(--iarf-appearance-surface, #fff)',
                    }}
                >
                    <span className="min-w-0 flex-1 py-1.5 pr-2 leading-snug">{toast.message}</span>
                    {toast.actions?.map((action) => (
                        <button
                            key={action.label}
                            type="button"
                            onClick={() => {
                                action.onClick();
                                onDismiss();
                            }}
                            className="inline-flex min-h-9 shrink-0 items-center rounded-lg px-3 font-semibold underline-offset-2 hover:bg-current/10 hover:underline pointer-coarse:min-h-11"
                        >
                            {action.label}
                        </button>
                    ))}
                    <button
                        type="button"
                        onClick={onDismiss}
                        aria-label={__('Dismiss', 'free-library')}
                        title={__('Dismiss', 'free-library')}
                        className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg opacity-75 hover:bg-current/10 hover:opacity-100 pointer-coarse:h-11 pointer-coarse:w-11"
                    >
                        <Icon name="no-alt" className="h-4 w-4" />
                    </button>
                </div>
            )}
        </div>
    );
};
