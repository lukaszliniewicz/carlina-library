/** The fields of the settings, each bound to one stored value. */
import { __ } from '@wordpress/i18n';
import type { LibrarySettingsValues } from '../../services/librarySettingsTypes';

export const fieldClass =
    'w-full rounded-lg border fl-border-control-border fl-bg-surface px-3 py-2 text-sm fl-text-text disabled:fl-bg-sunken disabled:fl-text-muted';

export interface SettingsForm {
    /** Beginning of the ids of all fields. */
    id: string;
    draft: LibrarySettingsValues;
    change: <Key extends keyof LibrarySettingsValues>(
        key: Key,
        value: LibrarySettingsValues[Key],
    ) => void;
}

export function settingsFields({ id, draft, change }: SettingsForm) {
    /** A number field that somebody emptied. */
    const isMissing = (key: keyof LibrarySettingsValues, numeric?: object) =>
        numeric !== undefined && Number.isNaN(draft[key]);
    const text = (
        key: keyof LibrarySettingsValues,
        label: string,
        help?: string,
        numeric?: { min: number; max: number },
    ) => (
        <label className="block space-y-1.5 text-sm" htmlFor={`${id}-${key}`}>
            <span id={`${id}-${key}-label`} className="block font-semibold fl-text-text">
                {label}
            </span>
            <input
                id={`${id}-${key}`}
                className={fieldClass}
                type={numeric ? 'number' : 'text'}
                min={numeric?.min}
                max={numeric?.max}
                step={numeric ? 1 : undefined}
                maxLength={numeric ? undefined : 2048}
                required={numeric !== undefined}
                aria-invalid={isMissing(key, numeric) ? true : undefined}
                value={
                    typeof draft[key] === 'number' && Number.isNaN(draft[key])
                        ? ''
                        : String(draft[key])
                }
                onChange={(event) =>
                    change(key, numeric ? event.target.valueAsNumber : event.target.value)
                }
                aria-describedby={
                    [help && `${id}-${key}-help`, isMissing(key, numeric) && `${id}-${key}-error`]
                        .filter(Boolean)
                        .join(' ') || undefined
                }
                aria-labelledby={`${id}-${key}-label`}
            />
            {isMissing(key, numeric) && (
                <span
                    id={`${id}-${key}-error`}
                    role="alert"
                    className="block text-xs fl-text-danger"
                >
                    {__('Enter a number for this setting.', 'free-library')}
                </span>
            )}
            {help && (
                <span
                    id={`${id}-${key}-help`}
                    className="block text-xs leading-relaxed fl-text-muted"
                >
                    {help}
                </span>
            )}
        </label>
    );
    const checkbox = (
        key: string,
        label: string,
        checked: boolean,
        onChange: (checked: boolean) => void,
        help?: string,
        disabled = false,
    ) => (
        <label htmlFor={`${id}-${key}`} className="block space-y-1.5 text-sm">
            <span className="flex items-start gap-2">
                <input
                    id={`${id}-${key}`}
                    type="checkbox"
                    className="mt-0.5 shrink-0"
                    checked={checked}
                    disabled={disabled}
                    onChange={(event) => onChange(event.target.checked)}
                />
                <span className="font-semibold fl-text-text">{label}</span>
            </span>
            {help && (
                <span className="block pl-6 text-xs leading-relaxed fl-text-muted">{help}</span>
            )}
        </label>
    );
    const toggle = (
        key: keyof LibrarySettingsValues,
        label: string,
        help?: string,
        disabled = false,
    ) =>
        checkbox(
            key,
            label,
            Boolean(draft[key]),
            (checked) => change(key, checked),
            help,
            disabled,
        );
    const select = (
        key: keyof LibrarySettingsValues,
        label: string,
        options: Array<[string, string]>,
        help?: string,
    ) => (
        <label className="block space-y-1.5 text-sm" htmlFor={`${id}-${key}`}>
            <span id={`${id}-${key}-label`} className="block font-semibold fl-text-text">
                {label}
            </span>
            <select
                id={`${id}-${key}`}
                aria-labelledby={`${id}-${key}-label`}
                aria-describedby={help ? `${id}-${key}-help` : undefined}
                className={fieldClass}
                value={String(draft[key])}
                onChange={(event) =>
                    change(key, key === 'page_id' ? Number(event.target.value) : event.target.value)
                }
            >
                {!options.some(([value]) => value === String(draft[key])) && (
                    <option value={String(draft[key])} disabled>
                        {__('Unrecognized stored value', 'free-library')}
                    </option>
                )}
                {options.map(([value, title]) => (
                    <option key={value} value={value}>
                        {title}
                    </option>
                ))}
            </select>
            {help && (
                <span
                    id={`${id}-${key}-help`}
                    className="block text-xs leading-relaxed fl-text-muted"
                >
                    {help}
                </span>
            )}
        </label>
    );
    return { text, checkbox, toggle, select };
}

export type SettingsFields = ReturnType<typeof settingsFields>;

/** A group of settings that belong together. */
export const SettingsCard = ({
    title,
    description,
    children,
}: {
    title: string;
    description?: string;
    children?: React.ReactNode;
}) => (
    <section className="space-y-5 rounded-xl border fl-border-border fl-bg-surface p-4 sm:p-6">
        <div>
            <h3 className="text-lg font-semibold fl-text-text">{title}</h3>
            {description && (
                <p className="mt-1 text-sm leading-relaxed fl-text-muted">{description}</p>
            )}
        </div>
        {children}
    </section>
);
