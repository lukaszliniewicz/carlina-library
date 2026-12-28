/** The pieces the questions are made of. */
import { useId } from '@wordpress/element';
import type { ReactNode } from 'react';
import Icon from '../../components/Icon';

/** One answer of several, or one that can be ticked: the whole tile answers. */
export function Option({
    type = 'radio',
    group,
    title,
    line,
    icon,
    checked,
    disabled,
    onChange,
}: {
    type?: 'radio' | 'checkbox';
    group: string;
    title: string;
    line: string;
    icon?: string;
    checked: boolean;
    disabled?: boolean;
    onChange: (checked: boolean) => void;
}) {
    const id = useId();
    return (
        <div
            className={`relative flex h-full items-start gap-3 rounded-lg border p-4 ${
                checked
                    ? 'fl-border-action fl-bg-selection'
                    : 'fl-border-control-border fl-bg-surface'
            }`}
        >
            <input
                id={id}
                type={type}
                name={group}
                className="mt-1"
                checked={checked}
                disabled={disabled}
                aria-describedby={`${id}-line`}
                onChange={(event) => onChange(event.target.checked)}
            />
            <div className="min-w-0 flex-1">
                {/* The label is stretched over the tile, so that all of it can be pressed. */}
                <label
                    htmlFor={id}
                    className="cursor-pointer font-bold fl-text-text after:absolute after:inset-0 after:content-['']"
                >
                    {title}
                </label>
                <p id={`${id}-line`} className="m-0 mt-1 text-sm fl-text-muted">
                    {line}
                </p>
            </div>
            {icon && <Icon name={icon} className="text-xl fl-text-muted" />}
        </div>
    );
}

export function Options({ legend, children }: { legend: string; children: ReactNode }) {
    return (
        <fieldset className="m-0 min-w-0 border-0 p-0">
            <legend className="sr-only">{legend}</legend>
            {children}
        </fieldset>
    );
}

export const inputClass =
    'block min-h-[44px] w-full rounded-md border fl-border-control-border fl-bg-surface px-3 text-base fl-text-text';

/** One line of text that is needed. */
export function TextField({
    label,
    value,
    error,
    readOnly = false,
    onChange,
}: {
    label: string;
    value: string;
    error: string;
    readOnly?: boolean;
    onChange: (value: string) => void;
}) {
    const id = useId();
    return (
        <div>
            <label htmlFor={id} className="mb-1.5 block font-bold fl-text-text">
                {label}
            </label>
            <input
                id={id}
                type="text"
                className={inputClass}
                value={value}
                readOnly={readOnly}
                required
                aria-invalid={error !== ''}
                aria-describedby={error ? `${id}-error` : undefined}
                onChange={(event) => onChange(event.target.value)}
            />
            {error && (
                <p id={`${id}-error`} className="m-0 mt-1.5 text-sm fl-text-danger">
                    {error}
                </p>
            )}
        </div>
    );
}
