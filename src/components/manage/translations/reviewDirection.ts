/**
 * The languages written right to left, one list for every review screen.
 *
 * It mirrors the provider's `is_rtl()` list; a test pins the two together so a
 * change on either side cannot drift silently.
 */
export const RTL_LANGUAGES: ReadonlySet<string> = new Set([
    'ar',
    'dv',
    'fa',
    'he',
    'ps',
    'sd',
    'ug',
    'ur',
    'yi',
]);

/** Whether a language tag is written right to left. */
export const directionOf = (tag: string): 'rtl' | 'ltr' =>
    RTL_LANGUAGES.has(tag.split('-')[0]?.toLowerCase() ?? '') ? 'rtl' : 'ltr';
