const formatWithLocale = (
    date: Date,
    locale: string,
    options: Intl.DateTimeFormatOptions,
): string | null => {
    const trimmed = locale.trim();
    const base = trimmed.split(/[-_@]/)[0]?.trim() || '';
    const candidates = Array.from(new Set([trimmed, base, 'en'].filter(Boolean)));
    for (const tag of candidates) {
        try {
            return new Intl.DateTimeFormat(tag, options).format(date);
        } catch {
            // WordPress and page languages can carry subtags Intl rejects; try a simpler tag.
        }
    }
    return null;
};

/**
 * A short month-and-day label for a saved reading date, in the Library's locale.
 * Empty for no date, the zero sentinel, or text that does not parse.
 */
export const formatShortDate = (value?: string | null): string => {
    if (!value || value === '0000-00-00 00:00:00') return '';
    const date = new Date(value.replace(' ', 'T'));
    if (isNaN(date.getTime())) return '';
    const locale = window.freeLibrarySettings?.locale || navigator.language || 'en-US';
    return formatWithLocale(date, locale, { month: 'short', day: 'numeric' }) ?? '';
};

export const formatDate = (
    dateString: string | null | undefined,
    localeOverride?: string,
): string => {
    if (!dateString) return '';

    if (/^\d{4}$/.test(dateString)) return dateString;
    if (dateString.startsWith('0000-')) return dateString;

    const locale =
        localeOverride || window.freeLibrarySettings?.locale || navigator.language || 'en-US';

    const civilDate = /^(\d{4})-(\d{2})(?:-(\d{2}))?$/.exec(dateString);
    if (civilDate) {
        const day = `${dateString}${civilDate[3] ? '' : '-01'}`;
        const date = new Date(`${day}T00:00:00Z`);
        if (isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== day) return dateString;

        return (
            formatWithLocale(date, locale, {
                year: 'numeric',
                month: 'long',
                ...(civilDate[3] ? { day: 'numeric' as const } : {}),
                timeZone: 'UTC',
            }) ?? dateString
        );
    }

    // Labels carry their own precision; only ISO date-times represent instants.
    const instant =
        /^\d{4}-\d{2}-\d{2}[T ](\d{2}):[0-5]\d(?::[0-5]\d(?:\.\d{1,3})?)?(?:Z|[+-]\d{2}:?\d{2})?$/.exec(
            dateString,
        );
    if (!instant || Number(instant[1]) > 23) return dateString;
    const day = dateString.slice(0, 10);
    const civilDay = new Date(`${day}T00:00:00Z`);
    if (isNaN(civilDay.getTime()) || civilDay.toISOString().slice(0, 10) !== day) return dateString;
    const date = new Date(dateString.replace(' ', 'T'));
    if (isNaN(date.getTime())) return dateString;

    return (
        formatWithLocale(date, locale, {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        }) ?? dateString
    );
};
