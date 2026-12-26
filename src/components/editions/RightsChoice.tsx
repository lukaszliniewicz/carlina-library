/** Why this library may publish the work: one of three reasons, stated once for an item. */
import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { type Basis, noRights, RIGHTS_LIMITS, type RightsDraft } from '../../editions/rights';

const REASONS: { basis: Basis; label: () => string }[] = [
    {
        basis: 'public_domain',
        label: () => __('It is in the public domain', 'free-library'),
    },
    { basis: 'own', label: () => __('We hold the rights ourselves', 'free-library') },
    { basis: 'permission', label: () => __('We have permission', 'free-library') },
];
const inputClass =
    'mt-1 block w-full rounded-md border fl-border-control-border fl-bg-surface p-2 text-sm font-normal fl-text-text';

export function RightsChoice({
    value,
    onChange,
    disabled = false,
    legend = __('Why may this library publish it?', 'free-library'),
    mayBeOpen = false,
}: {
    value: RightsDraft;
    onChange: (next: RightsDraft) => void;
    disabled?: boolean;
    legend?: string;
    /** Offer "Not stated" as well. */
    mayBeOpen?: boolean;
}) {
    const id = useId();
    const field = (
        name: 'from' | 'date' | 'note',
        label: string,
        hint: string,
        required = false,
    ) => (
        <div className="mt-3">
            <label htmlFor={`${id}-${name}`} className="block text-sm font-bold fl-text-text">
                {label}
                <input
                    id={`${id}-${name}`}
                    type="text"
                    value={value[name]}
                    maxLength={RIGHTS_LIMITS[name]}
                    disabled={disabled}
                    required={required}
                    aria-describedby={hint ? `${id}-${name}-hint` : undefined}
                    onChange={(event) => onChange({ ...value, [name]: event.target.value })}
                    className={inputClass}
                />
            </label>
            {hint && (
                <p id={`${id}-${name}-hint`} className="m-0 mt-1 text-xs fl-text-muted">
                    {hint}
                </p>
            )}
        </div>
    );
    return (
        <fieldset className="m-0 border-0 p-0" disabled={disabled}>
            <legend className="p-0 text-sm font-bold fl-text-text">{legend}</legend>
            <div className="mt-1">
                {REASONS.map(({ basis, label }) => (
                    <label
                        key={basis}
                        htmlFor={`${id}-${basis}`}
                        className="flex min-h-[44px] items-center gap-2.5 text-sm fl-text-text"
                    >
                        <input
                            id={`${id}-${basis}`}
                            type="radio"
                            name={id}
                            checked={value.basis === basis}
                            onChange={() => onChange({ ...value, basis })}
                        />
                        {label()}
                    </label>
                ))}
                {mayBeOpen && (
                    <label
                        htmlFor={`${id}-open`}
                        className="flex min-h-[44px] items-center gap-2.5 text-sm fl-text-text"
                    >
                        <input
                            id={`${id}-open`}
                            type="radio"
                            name={id}
                            checked={value.basis === ''}
                            onChange={() => onChange(noRights())}
                        />
                        {__('Not stated', 'free-library')}
                    </label>
                )}
            </div>
            {value.basis === 'permission' && (
                <>
                    {field('from', __('From whom', 'free-library'), '', true)}
                    {field('date', __('When (optional)', 'free-library'), '')}
                </>
            )}
            {value.basis !== '' &&
                field(
                    'note',
                    __('Note (optional)', 'free-library'),
                    value.basis === 'public_domain'
                        ? __(
                              'Readers see it. For example: the author died in 1901, the translator in 1923.',
                              'free-library',
                          )
                        : __('Readers see it.', 'free-library'),
                )}
        </fieldset>
    );
}
