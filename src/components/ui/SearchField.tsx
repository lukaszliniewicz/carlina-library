import type { InputHTMLAttributes } from 'react';
import Icon from '../Icon';

function joinClasses(...classes: Array<string | false | null | undefined>) {
    return classes.filter(Boolean).join(' ');
}

interface SearchFieldProps extends InputHTMLAttributes<HTMLInputElement> {
    shellClassName?: string;
    inputClassName?: string;
    iconClassName?: string;
}

export default function SearchField({
    shellClassName,
    inputClassName,
    iconClassName,
    className,
    type = 'text',
    ...inputProps
}: SearchFieldProps) {
    return (
        <div className={joinClasses('relative', shellClassName)}>
            <span className="pointer-events-none absolute inset-y-0 start-0 z-10 flex w-10 items-center justify-center fl-text-muted">
                <Icon name="search" className={joinClasses('h-4 w-4', iconClassName)} />
            </span>
            <input
                type={type}
                className={joinClasses('block w-full !ps-10', inputClassName, className)}
                {...inputProps}
            />
        </div>
    );
}
