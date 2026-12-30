/** A password for somebody else: typed or made up, readable, and whether they choose another themselves. */
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { inputClass } from '../sharing/NewAddress';
import { secondaryButtonClass } from '../ui/buttonStyles';
import { madeUpPassword } from './passwords';

export const LEAST = 12;

export function Tick({
    label,
    hint,
    checked,
    onChange,
}: {
    label: string;
    hint?: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
}) {
    const id = useId();
    return (
        <div className="flex items-start gap-2 text-sm">
            <input
                id={id}
                type="checkbox"
                className="mt-0.5 shrink-0"
                aria-describedby={hint ? `${id}-hint` : undefined}
                checked={checked}
                onChange={(event) => onChange(event.target.checked)}
            />
            <div>
                <label htmlFor={id} className="font-semibold fl-text-text">
                    {label}
                </label>
                {hint && (
                    <p id={`${id}-hint`} className="m-0 fl-text-muted">
                        {hint}
                    </p>
                )}
            </div>
        </div>
    );
}

export default function PasswordFields({
    password,
    onPassword,
    choose,
    onChoose,
}: {
    password: string;
    onPassword: (password: string) => void;
    choose: boolean;
    onChoose: (choose: boolean) => void;
}) {
    const id = useId();
    return (
        <div className="space-y-3">
            <div>
                <label htmlFor={id} className="block text-sm font-semibold fl-text-text">
                    {__('Password', 'free-library')}
                </label>
                <div className="mt-1 flex flex-wrap gap-2">
                    <input
                        id={id}
                        required
                        minLength={LEAST}
                        // Readable on purpose, and nothing that this browser should keep.
                        type="text"
                        autoComplete="off"
                        autoCapitalize="none"
                        spellCheck={false}
                        aria-describedby={`${id}-hint`}
                        value={password}
                        onChange={(event) => onPassword(event.target.value)}
                        className={`${inputClass} min-w-0 flex-1 basis-56 font-mono`}
                    />
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        onClick={() => onPassword(madeUpPassword())}
                    >
                        {__('Make one up', 'free-library')}
                    </button>
                </div>
                <p id={`${id}-hint`} className="m-0 mt-1 text-xs leading-relaxed fl-text-muted">
                    {__('At least 12 characters.', 'free-library')}
                </p>
            </div>
            <Tick
                label={__('They choose their own when they first log in', 'free-library')}
                hint={__(
                    'Until then this one opens nothing else, and afterwards you do not know their password.',
                    'free-library',
                )}
                checked={choose}
                onChange={onChoose}
            />
        </div>
    );
}
