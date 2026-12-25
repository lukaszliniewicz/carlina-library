/** One line of a form that connects a server. */
import type { InputHTMLAttributes } from 'react';

const inputClass =
    'mt-1 block w-full max-w-md rounded-md border px-3 py-2 fl-border-control-border fl-bg-surface fl-text-text';

export function Field({
    name,
    label,
    help,
    onChange,
    ...input
}: {
    name: string;
    label: string;
    help?: string;
    onChange: (value: string) => void;
} & Omit<InputHTMLAttributes<HTMLInputElement>, 'onChange'>) {
    const id = `fl-connect-${name}`;
    return (
        <div>
            <label htmlFor={id} className="block text-sm font-bold fl-text-text">
                {label}
            </label>
            <input
                id={id}
                type="text"
                autoCapitalize="none"
                autoComplete="off"
                autoCorrect="off"
                spellCheck={false}
                aria-describedby={help && `${id}-help`}
                onChange={(event) => onChange(event.target.value)}
                className={inputClass}
                {...input}
            />
            {help && (
                <p id={`${id}-help`} className="m-0 mt-1 text-sm fl-text-muted">
                    {help}
                </p>
            )}
        </div>
    );
}
