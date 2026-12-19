/** Language choice for an item view, including the prefixed-equivalent rules. */

export interface RequestedLanguageInput {
    localizationEnabled: boolean;
    signedIn?: boolean | undefined;
    contentLanguage?: string | null | undefined;
    queryLanguage?: string | null | undefined;
    storedPreference?: string | null | undefined;
    browserLanguage?: string | null | undefined;
    locale?: string | null | undefined;
    documentLanguage?: string | null | undefined;
}

/**
 * Resolve the language requested for the item read.
 *
 * A language-prefixed page is authoritative and ignores `?lang`, the stored
 * preference and the browser language. On a bare page an anonymous visitor
 * gets the source text unless the URL asks otherwise: a preference never
 * changes what a public URL returns, it only forwards to an equivalent (see
 * storedPreferenceTarget). An empty result asks the server for the source.
 * Signed-in readers keep the in-place preference chain.
 */
export function resolveRequestedLanguage(input: RequestedLanguageInput): string {
    if (!input.localizationEnabled) return '';
    if (input.contentLanguage) return input.contentLanguage;
    if (!input.signedIn) return input.queryLanguage || '';
    return (
        input.queryLanguage ||
        input.storedPreference ||
        input.browserLanguage ||
        input.locale ||
        input.documentLanguage ||
        'en'
    );
}

/** What the bare visit carries that a forward must respect or keep. */
export interface StoredPreferenceContext {
    signedIn?: boolean | undefined;
    shareToken?: string | undefined;
    queryLanguage?: string | null | undefined;
    search?: string | undefined;
    hash?: string | undefined;
}

/**
 * Return the published equivalent a bare visit should continue on, if any.
 *
 * Only anonymous visitors are forwarded; signed-in readers keep the in-place
 * chain. An explicit `?lang` or a share token keeps the visitor where they
 * are, since prefixed pages ignore both. Other query arguments and the hash
 * travel with the forward.
 *
 * @param item            Loaded item response.
 * @param contentLanguage Current prefixed language, if any.
 * @param preference      Stored explicit content-language preference.
 * @param context         Visitor state and the current location parts.
 */
export function storedPreferenceTarget(
    item: Record<string, unknown> | null | undefined,
    contentLanguage: string,
    preference: string,
    context: StoredPreferenceContext = {},
): string {
    if (!item || contentLanguage || !preference) return '';
    if (context.signedIn || context.shareToken || context.queryLanguage) return '';
    const source = typeof item.source_language === 'string' ? item.source_language : '';
    if (source && preference.toLowerCase() === source.toLowerCase()) return '';
    const equivalents = item.equivalents;
    if (!equivalents || typeof equivalents !== 'object' || Array.isArray(equivalents)) return '';
    const target = (equivalents as Record<string, unknown>)[preference];
    return typeof target === 'string' && target ? withLocationParts(target, context) : '';
}

/** Add the current query arguments (except `lang`) and hash to a target URL. */
function withLocationParts(target: string, context: StoredPreferenceContext): string {
    let url: URL;
    try {
        url = new URL(target);
    } catch {
        return target;
    }
    const current = new URLSearchParams(context.search ?? '');
    current.delete('lang');
    current.forEach((value, key) => {
        if (!url.searchParams.has(key)) url.searchParams.append(key, value);
    });
    const hash = context.hash ?? '';
    if (hash && hash !== '#') url.hash = hash;
    return url.toString();
}

export type LanguageChoice =
    { kind: 'navigate'; url: string } | { kind: 'in-place'; language: string | null };

/**
 * Decide what choosing a content language does.
 *
 * A language with a public equivalent opens that page, so the address names
 * the language shown. On a prefixed page any other choice leaves for the bare
 * page (with ?lang unless it is the source). On a bare page it stays in place;
 * a null language means drop ?lang and read the source.
 */
export function languageChoiceTarget(
    item: Record<string, unknown> | null | undefined,
    language: string,
    contentLanguage: string,
): LanguageChoice {
    const source = typeof item?.source_language === 'string' ? item.source_language : '';
    const isSource = Boolean(source) && language.toLowerCase() === source.toLowerCase();
    const equivalents = item?.equivalents;
    const equivalent =
        equivalents && typeof equivalents === 'object' && !Array.isArray(equivalents)
            ? (equivalents as Record<string, unknown>)[language]
            : undefined;
    if (typeof equivalent === 'string' && equivalent) return { kind: 'navigate', url: equivalent };
    const bareUrl = typeof item?.bare_url === 'string' ? item.bare_url : '';
    if (contentLanguage && bareUrl) {
        return {
            kind: 'navigate',
            url: isSource ? bareUrl : `${bareUrl}?lang=${encodeURIComponent(language)}`,
        };
    }
    return { kind: 'in-place', language: isSource ? null : language };
}
