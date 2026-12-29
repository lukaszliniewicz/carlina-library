import { useId, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';

const ReaderToolbarButton = ({
    onClick,
    disabled,
    icon,
    label,
    active = false,
}: {
    onClick: () => void;
    disabled?: boolean;
    icon: string;
    label: string;
    active?: boolean;
}) => (
    <button
        type="button"
        onClick={onClick}
        disabled={disabled}
        className={`inline-flex h-8 min-w-8 items-center justify-center rounded border px-1.5 text-sm font-medium leading-none hover:fl-bg-sunken disabled:cursor-not-allowed disabled:opacity-40 sm:h-9 sm:min-w-9 sm:px-2 ${
            active
                ? 'fl-border-border fl-bg-selection fl-text-link'
                : 'fl-border-control-border fl-bg-surface fl-text-text'
        }`}
        title={label}
        aria-label={label}
        aria-pressed={active || undefined}
    >
        <Icon name={icon} className="h-4 w-4" />
        <span className="sr-only reader-action-label">{label}</span>
    </button>
);

// Small page arrows that stay on touch screens while the other reader controls
// are hidden. Sides are physical: a right-to-left book goes on to the left.
export const ReaderTouchPager = ({
    visible,
    indicator,
    rightToLeft = false,
    canGoPrevious = true,
    canGoNext = true,
    onPrevious,
    onNext,
}: {
    visible: boolean;
    indicator: string;
    rightToLeft?: boolean;
    canGoPrevious?: boolean;
    canGoNext?: boolean;
    onPrevious: () => void;
    onNext: () => void;
}) => {
    if (!visible) return null;
    const previous = {
        label: __('Previous page', 'free-library'),
        onClick: onPrevious,
        disabled: !canGoPrevious,
    };
    const next = { label: __('Next page', 'free-library'), onClick: onNext, disabled: !canGoNext };
    const left = { ...(rightToLeft ? next : previous), icon: 'arrow-left-alt2' };
    const right = { ...(rightToLeft ? previous : next), icon: 'arrow-right-alt2' };
    const arrow = (side: typeof left) => (
        <button
            type="button"
            onClick={side.onClick}
            disabled={side.disabled}
            className="inline-flex h-11 w-11 items-center justify-center rounded-full fl-text-muted hover:fl-text-text disabled:cursor-not-allowed disabled:opacity-40"
            title={side.label}
            aria-label={side.label}
        >
            <Icon name={side.icon} className="h-4 w-4" />
        </button>
    );
    return (
        <div
            dir="ltr"
            data-reader-touch-pager=""
            className="absolute bottom-[calc(0.25rem+env(safe-area-inset-bottom))] left-1/2 z-30 hidden -translate-x-1/2 items-center rounded-full border fl-border-border fl-bg-elevated shadow-sm transition-opacity duration-200 starting:opacity-0 motion-reduce:transition-none pointer-coarse:flex"
        >
            {arrow(left)}
            <span className="min-w-10 text-center text-xs tabular-nums fl-text-muted">
                {indicator}
            </span>
            {arrow(right)}
        </div>
    );
};

/**
 * A compact page field: type a page, then Enter or leaving the field goes there.
 * The value is clamped to the document, and the current page is shown otherwise.
 */
export const ReaderPageField = ({
    value,
    count,
    onGoTo,
    touch = false,
}: {
    value: number;
    count: number;
    onGoTo: (page: number) => void;
    /** Phone bars: a full touch target instead of a toolbar-height field. */
    touch?: boolean;
}) => {
    const fieldId = useId();
    const hintId = useId();
    const [draft, setDraft] = useState<string | null>(null);
    // Escape blurs the field; the blur must not then commit the draft it left.
    const skipCommit = useRef(false);
    const commit = () => {
        if (skipCommit.current) {
            skipCommit.current = false;
            setDraft(null);
            return;
        }
        if (draft === null) return;
        const parsed = Number.parseInt(draft, 10);
        setDraft(null);
        if (Number.isFinite(parsed)) onGoTo(Math.min(count, Math.max(1, parsed)));
    };
    return (
        <form
            className="flex shrink-0 items-center"
            onSubmit={(event) => {
                event.preventDefault();
                commit();
            }}
        >
            <label htmlFor={fieldId} className="sr-only">
                {__('Go to page', 'free-library')}
            </label>
            <input
                id={fieldId}
                data-reader-page-field=""
                type="text"
                inputMode="numeric"
                autoComplete="off"
                pattern="[0-9]*"
                value={draft ?? String(value)}
                aria-describedby={hintId}
                onChange={(event) => setDraft(event.target.value.replace(/[^0-9]/g, ''))}
                onFocus={(event) => {
                    setDraft(String(value));
                    event.currentTarget.select();
                }}
                onBlur={commit}
                onKeyDown={(event) => {
                    if (event.key === 'Escape') {
                        skipCommit.current = true;
                        setDraft(null);
                        event.currentTarget.blur();
                    }
                }}
                className={`${touch ? 'h-11 w-12' : 'h-8 w-10 sm:h-9 sm:w-12'} shrink-0 rounded border fl-border-control-border fl-bg-surface px-1 text-center text-sm tabular-nums fl-text-text`}
            />
            <span id={hintId} className="sr-only">
                {sprintf(
                    /* translators: %d: number of pages in the document. */
                    __('Page 1 to %d', 'free-library'),
                    count,
                )}
            </span>
        </form>
    );
};

/**
 * Where the reader is, in words: the chapter and the page within it, between the page
 * arrows, with a thin bar for the whole book. Phones show the place under the page instead.
 */
export const ReaderPlaceBar = ({
    label,
    chapter,
    detail,
    progress,
    floating,
    hidden,
    layoutHidden = false,
    rightToLeft = false,
    canGoPrevious = true,
    canGoNext = true,
    onPrevious,
    onNext,
    onInteraction,
    zoom,
    page,
}: {
    label: string;
    chapter: string;
    detail: string;
    progress: number;
    floating: boolean;
    hidden: boolean;
    /** Manual mode while hidden: out of the layout altogether, not just faded. */
    layoutHidden?: boolean;
    rightToLeft?: boolean;
    canGoPrevious?: boolean;
    canGoNext?: boolean;
    onPrevious: () => void;
    onNext: () => void;
    onInteraction?: () => void;
    /** Page field, shown beside the page arrows when the document has pages. */
    page?: {
        value: number;
        count: number;
        onGoTo: (page: number) => void;
    };
    /** PDF zoom, shown beside the page arrows on wider screens. */
    zoom?: {
        percentage: number;
        canZoomIn: boolean;
        canZoomOut: boolean;
        onZoomIn: () => void;
        onZoomOut: () => void;
    };
}) => {
    const previous = (
        <ReaderToolbarButton
            icon={rightToLeft ? 'arrow-right-alt2' : 'arrow-left-alt2'}
            label={__('Previous page', 'free-library')}
            disabled={!canGoPrevious}
            onClick={onPrevious}
        />
    );
    const next = (
        <ReaderToolbarButton
            icon={rightToLeft ? 'arrow-left-alt2' : 'arrow-right-alt2'}
            label={__('Next page', 'free-library')}
            disabled={!canGoNext}
            onClick={onNext}
        />
    );
    return (
        <div
            className={`fl-reader-engine-toolbar relative z-30 ${layoutHidden ? 'hidden' : 'flex'} items-center gap-2 transition-opacity duration-200 ${
                floating
                    ? 'absolute bottom-[calc(0.5rem+env(safe-area-inset-bottom))] left-1/2 w-[min(44rem,calc(100%-2rem))] -translate-x-1/2 rounded-xl border fl-border-border fl-bg-elevated px-2 py-1.5 shadow-2xl'
                    : 'border-t fl-border-border fl-bg-surface px-3 py-1.5'
            } ${hidden ? 'pointer-events-none opacity-0' : 'opacity-100'}`}
            {...(layoutHidden ? { hidden: true } : hidden ? { inert: '' } : {})}
            data-reader-toolbar-layout={floating ? 'floating' : 'inline'}
            role="toolbar"
            aria-label={label}
            onPointerDownCapture={onInteraction}
            onFocusCapture={onInteraction}
        >
            {rightToLeft ? next : previous}
            <p
                className="m-0 min-w-0 flex-1 truncate text-center text-sm leading-tight fl-text-text"
                aria-live="polite"
            >
                {chapter && <span className="font-semibold">{chapter}</span>}
                {chapter && detail && <span className="fl-text-muted"> · </span>}
                {detail && <span className="fl-text-muted">{detail}</span>}
            </p>
            {rightToLeft ? previous : next}
            {page && <ReaderPageField {...page} />}
            {zoom && (
                <div
                    role="group"
                    aria-label={__('Zoom', 'free-library')}
                    className="flex items-center gap-1"
                >
                    <ReaderToolbarButton
                        icon="minus"
                        label={__('Zoom out', 'free-library')}
                        disabled={!zoom.canZoomOut}
                        onClick={zoom.onZoomOut}
                    />
                    <output
                        aria-live="polite"
                        className="min-w-11 text-center text-sm tabular-nums fl-text-text"
                    >
                        {`${Math.round(zoom.percentage * 100)}%`}
                    </output>
                    <ReaderToolbarButton
                        icon="plus"
                        label={__('Zoom in', 'free-library')}
                        disabled={!zoom.canZoomIn}
                        onClick={zoom.onZoomIn}
                    />
                </div>
            )}
            <span
                aria-hidden="true"
                className={`pointer-events-none absolute inset-x-0 bottom-0 h-0.5 overflow-hidden fl-bg-sunken ${floating ? 'mx-3 rounded-full' : ''}`}
            >
                <span
                    className="block h-full fl-bg-action"
                    style={{ width: `${Math.max(0, Math.min(100, progress))}%` }}
                />
            </span>
        </div>
    );
};
