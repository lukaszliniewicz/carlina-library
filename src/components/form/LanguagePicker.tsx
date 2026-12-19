import { useId, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';

interface LanguagePickerProps {
    value: string;
    onChange: (code: string) => void;
    label?: string;
    className?: string;
    includeMultilingual?: boolean;
}

const LanguagePicker = ({
    value,
    onChange,
    label,
    className = '',
    includeMultilingual = false,
}: LanguagePickerProps) => {
    const id = useId();
    const settings = useSettings();
    const options = useMemo(() => {
        const raw: unknown = settings.iso_languages;
        const languages: Record<string, string> = {};
        if (raw !== null && typeof raw === 'object' && !Array.isArray(raw)) {
            for (const [code, name] of Object.entries(raw)) {
                if (code && typeof name === 'string' && name.trim()) languages[code] = name;
            }
        }
        if (includeMultilingual || value === 'mul')
            languages.mul = __('Multiple languages (listed in document details)', 'free-library');
        // Preserve regional/imported values instead of displaying a false empty selection.
        if (value && !Object.prototype.hasOwnProperty.call(languages, value))
            languages[value] = value;
        return Object.entries(languages)
            .map(([code, name]) => ({
                code,
                name,
            }))
            .sort((a, b) => a.name.localeCompare(b.name));
    }, [settings.iso_languages, includeMultilingual, value]);

    return (
        <div className={className}>
            {label && (
                <label
                    htmlFor={id}
                    className="block text-xs font-normal fl-text-muted uppercase mb-1"
                >
                    {label}
                </label>
            )}
            <select
                id={id}
                aria-label={label ? undefined : __('Language', 'free-library')}
                value={value}
                onChange={(e) => onChange(e.target.value)}
                className="w-full h-10 px-3 border fl-border-control-border rounded fl-bg-surface text-sm focus:fl-ring-focus focus:fl-border-focus"
            >
                <option value="">{__('Select Language...', 'free-library')}</option>
                {options.map((lang) => (
                    <option key={lang.code} value={lang.code}>
                        {lang.name}
                    </option>
                ))}
            </select>
        </div>
    );
};

export default LanguagePicker;
