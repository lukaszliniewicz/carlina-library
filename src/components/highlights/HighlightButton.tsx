import { useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import { useNotifications } from '../../contexts/NotificationsContext';
import {
    HIGHLIGHTS_CHANGED,
    setItemHighlighted,
    announceHighlightChange,
    type HighlightChange,
} from '../../services/highlights';
import Icon from '../Icon';
import { useHighlightOwner } from './useHighlightOwner';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';

interface HighlightButtonProps {
    item: {
        id: number;
        title: string;
        is_highlighted?: boolean;
        capabilities?: { highlight?: boolean };
    };
    variant?: 'icon' | 'menu' | 'remove';
    onAction?: () => void;
}

export default function HighlightButton({
    item,
    variant = 'icon',
    onAction,
}: HighlightButtonProps) {
    const settings = useSettings();
    const { notify } = useNotifications();
    const { context, current, refuse, valid } = useHighlightOwner();
    const [highlighted, setHighlighted] = useState(item.is_highlighted === true);
    const [busy, setBusy] = useState(false);
    const pending = useRef<AbortController | null>(null);
    useLayoutEffect(() => {
        pending.current?.abort();
        pending.current = null;
        setBusy(false);
        return () => {
            pending.current?.abort();
            pending.current = null;
        };
    }, [item.id, current]);
    useEffect(() => setHighlighted(item.is_highlighted === true), [item.id, item.is_highlighted]);
    useEffect(() => {
        const onChange = (event: Event) => {
            if (!current()) return;
            const change = (event as CustomEvent<HighlightChange>).detail;
            if (change?.id === item.id && typeof change.is_highlighted === 'boolean')
                setHighlighted(change.is_highlighted);
        };
        window.addEventListener(HIGHLIGHTS_CHANGED, onChange);
        return () => window.removeEventListener(HIGHLIGHTS_CHANGED, onChange);
    }, [item.id, current]);

    if (
        !valid ||
        !context.isEditor ||
        !settings.is_editor_or_admin ||
        item.capabilities?.highlight !== true
    )
        return null;
    const label = highlighted
        ? __('Remove highlight', 'free-library')
        : __('Highlight item', 'free-library');
    const title = sprintf(
        /* translators: 1: action, 2: item title. */ __('%1$s: %2$s', 'free-library'),
        label,
        item.title,
    );
    const toggle = async (event: React.MouseEvent) => {
        event.preventDefault();
        event.stopPropagation();
        if (pending.current || !current()) return;
        const controller = new AbortController();
        pending.current = controller;
        const desired = !highlighted;
        setBusy(true);
        try {
            await setItemHighlighted(item.id, desired, {
                ...context.request,
                signal: controller.signal,
            });
            if (pending.current !== controller || !current()) return;
            announceHighlightChange({ id: item.id, is_highlighted: desired });
            if (pending.current !== controller || !current()) return;
            notify(
                highlighted
                    ? __('Removed from highlights.', 'free-library')
                    : __('Added to highlights.', 'free-library'),
                'success',
            );
            if (pending.current === controller && current()) onAction?.();
        } catch (error) {
            if (pending.current !== controller || !current()) return;
            if (isLibraryReadSessionError(error)) {
                refuse();
                notify(
                    __('The session changed. Reload before managing highlights.', 'free-library'),
                    'error',
                );
                return;
            }
            const message =
                error &&
                typeof error === 'object' &&
                'message' in error &&
                typeof error.message === 'string'
                    ? error.message
                    : __('Could not update highlights. Please try again.', 'free-library');
            notify(message, 'error');
        } finally {
            if (pending.current === controller) {
                pending.current = null;
                setBusy(false);
            }
        }
    };
    const className =
        variant === 'menu'
            ? 'flex w-full items-center gap-2 px-4 py-2 text-left fl-text-text hover:fl-bg-sunken disabled:opacity-50'
            : variant === 'remove'
              ? 'fl-highlight-remove inline-flex min-h-9 min-w-9 items-center gap-1.5 rounded-md px-2 text-xs font-medium fl-text-muted hover:fl-bg-warning-surface hover:fl-text-warning disabled:opacity-50'
              : `inline-flex min-h-9 min-w-9 items-center justify-center rounded-md border p-2 transition-colors disabled:opacity-50 ${highlighted ? 'fl-border-border fl-bg-warning-surface fl-text-warning hover:fl-bg-warning-surface' : 'fl-border-border fl-bg-surface fl-text-muted hover:fl-border-control-border hover:fl-text-warning'}`;
    return (
        <button
            type="button"
            disabled={busy}
            onClick={toggle}
            title={title}
            aria-label={title}
            aria-pressed={variant === 'remove' ? undefined : highlighted}
            className={className}
        >
            <Icon
                name={busy ? 'update' : variant === 'remove' ? 'no-alt' : 'pin'}
                className={busy ? 'animate-spin' : ''}
            />
            {variant !== 'icon' && (
                <span className={variant === 'remove' ? 'fl-highlight-remove-label' : undefined}>
                    {busy ? __('Saving…', 'free-library') : label}
                </span>
            )}
        </button>
    );
}
