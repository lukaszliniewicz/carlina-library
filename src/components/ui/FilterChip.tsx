import type { ButtonHTMLAttributes, ReactNode } from 'react';

interface FilterChipProps extends Omit<ButtonHTMLAttributes<HTMLButtonElement>, 'type'> {
    /** Whether this filter is the active one. */
    pressed: boolean;
    /** Shown in its own muted span, after the label. */
    count?: number | undefined;
    children: ReactNode;
}

/**
 * One pressed filter chip. The `pb-px` is deliberate: Lato's lowercase sits
 * 1.5px below the optical centre of the chip.
 */
export default function FilterChip({
    pressed,
    count,
    children,
    className,
    ...props
}: FilterChipProps) {
    return (
        <button
            type="button"
            aria-pressed={pressed}
            className={[
                'inline-flex h-9 shrink-0 items-center gap-1.5 whitespace-nowrap rounded-full border px-4 pb-px text-sm font-bold pointer-coarse:h-11',
                pressed
                    ? 'fl-border-action fl-bg-selection fl-text-text'
                    : 'fl-border-border fl-bg-surface fl-text-text hover:fl-bg-sunken',
                className ?? '',
            ]
                .filter(Boolean)
                .join(' ')}
            {...props}
        >
            {children}
            {typeof count === 'number' && (
                <span className="font-normal tabular-nums fl-text-muted">{` ${count}`}</span>
            )}
        </button>
    );
}
