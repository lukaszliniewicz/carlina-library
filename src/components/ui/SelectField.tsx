import type { ReactNode, SelectHTMLAttributes } from 'react';
import { ChevronDown } from 'lucide-react';

interface SelectFieldProps extends SelectHTMLAttributes<HTMLSelectElement> {
    /** Extra classes for the wrapper, which sizes the field. */
    shellClassName?: string;
    children: ReactNode;
}

/**
 * A native select (kept for accessibility) with the chevron the global
 * stylesheet's removal of the native arrow leaves missing. The end padding is
 * inline so it always clears the chevron over the stylesheet's padding, and it
 * is logical so the text keeps its room when the page is mirrored.
 */
export default function SelectField({
    shellClassName,
    className,
    style,
    children,
    ...props
}: SelectFieldProps) {
    return (
        <div className={['relative w-full', shellClassName ?? ''].filter(Boolean).join(' ')}>
            <select
                className={className}
                style={{ paddingInlineEnd: '2.25rem', ...style }}
                {...props}
            >
                {children}
            </select>
            <ChevronDown
                size={16}
                aria-hidden="true"
                className="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 fl-text-muted"
            />
        </div>
    );
}
