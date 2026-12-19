import { __ } from '@wordpress/i18n';
import { isRecord as record } from '../../utils/records';
interface LanguageOption {
    readonly code: string;
    readonly level: 'text' | 'subtitled' | 'dubbed';
}
const invalid = (): never => {
    throw new Error('Invalid item language projection.');
};
const language = (value: unknown): string =>
    typeof value === 'string' && value && value === value.trim() ? value : invalid();
const optionalLanguage = (value: unknown): string => (value === undefined ? '' : language(value));

/** Only the current producer's consumed language fields, without legacy aliases or partial lists. */
export function readItemLanguagePresentation(
    value: unknown,
    enabled: boolean,
): {
    options: readonly LanguageOption[];
    currentLanguage: string;
    /** The item's own language, so its entry is not labelled as a translation. */
    sourceLanguage: string;
} {
    if (!record(value)) return invalid();
    const options: LanguageOption[] = [];
    if (enabled && value.available_languages !== undefined) {
        if (!Array.isArray(value.available_languages)) return invalid();
        const seen = new Set<string>();
        for (const candidate of value.available_languages) {
            if (!record(candidate)) return invalid();
            const code = language(candidate.language);
            if (seen.has(code)) return invalid();
            const level = candidate.delivery_level;
            if (level !== 'text' && level !== 'subtitled' && level !== 'dubbed') return invalid();
            seen.add(code);
            options.push({ code, level });
        }
    }
    const resolved = optionalLanguage(value.resolved_language);
    const requested = optionalLanguage(value.requested_language);
    const source = optionalLanguage(value.source_language);
    return {
        options,
        currentLanguage: resolved || requested || source || options[0]?.code || 'und',
        sourceLanguage: source,
    };
}

let labelLocale = '';
let labelNames: Intl.DisplayNames | null = null;

export const getItemLanguageLabel = (code: string) => {
    // The collective code carried by files in several languages has no display name of its own.
    if (code === 'mul') return __('Multiple languages', 'free-library');
    try {
        const locale = document.documentElement.lang || 'en';
        if (labelLocale !== locale || labelNames === null) {
            const names = new Intl.DisplayNames([locale], { type: 'language' });
            labelNames = names;
            labelLocale = locale;
        }
        return labelNames.of(code) || code;
    } catch {
        return code;
    }
};

/**
 * A language's name in that language ("Deutsch", "Magyar", "日本語"), so a
 * reader recognises their own language on a page in another. Falls back to
 * the page-language label when the browser has no name for the code.
 */
export const getLanguageEndonym = (code: string, fallback: string): string => {
    if (!code || code === 'und' || code === 'mul') return fallback;
    try {
        const name = new Intl.DisplayNames([code], { type: 'language' }).of(code);
        if (!name || name === code) return fallback;
        return name.charAt(0).toLocaleUpperCase(code) + name.slice(1);
    } catch {
        return fallback;
    }
};
