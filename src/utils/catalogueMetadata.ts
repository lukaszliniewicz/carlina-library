import { isRecord } from './records';

export interface CatalogueTypeChoice {
    readonly slug: string;
    readonly name: string;
    readonly media_type?: string;
    readonly logical_archetype?: string | null;
    readonly type_config?: { readonly icon: string } | null;
}
export interface CatalogueLanguage {
    readonly code: string;
    readonly label: string;
    readonly isDefault: boolean;
}
export interface CatalogueFilterState {
    keyword: string;
    searchIn: string;
    viewMode: 'default' | 'compact';
    sortBy: string;
    sortOrder: string;
    category: string;
    type: string;
    language: string;
    /** Numbers of people, with commas between them. */
    authors: string;
    contentLanguage: string;
    includeRecommendations: boolean;
    /** Published works only, together with the drafts, or the drafts alone. Editors only. */
    drafts: DraftsChoice;
    /** Where people have books of their own: all that the reader finds, or one of three heaps. */
    whose: WhoseChoice;
}
export type DraftsChoice = '' | 'with' | 'only';
export type WhoseChoice = '' | 'mine' | 'shared' | 'everybody';
const invalid = (): never => {
    throw new Error('Invalid catalogue metadata.');
};
const integer = (value: unknown): number => {
    if (typeof value !== 'number' && typeof value !== 'string') return invalid();
    const number = Number(value);
    return Number.isSafeInteger(number) && String(number) === String(value) ? number : invalid();
};
const code = (value: unknown): string =>
    typeof value === 'string' && value !== '' && value.trim() === value ? value : invalid();

/** Consume the current envelope; disabled administrator rows never become catalogue choices. */
export function readCatalogueLanguages(value: unknown): readonly CatalogueLanguage[] {
    if (!isRecord(value) || !Array.isArray(value.languages)) return invalid();
    const seen = new Set<string>();
    const result: CatalogueLanguage[] = [];
    const rows: readonly unknown[] = value.languages;
    for (const row of rows) {
        if (!isRecord(row)) return invalid();
        const language = code(row.language_code);
        if (
            seen.has(language) ||
            typeof row.enabled !== 'boolean' ||
            typeof row.is_default !== 'boolean'
        )
            return invalid();
        seen.add(language);
        if (!row.enabled) continue;
        result.push({
            code: language,
            label:
                (typeof row.native_name === 'string' && row.native_name) ||
                (typeof row.english_name === 'string' && row.english_name) ||
                language,
            isDefault: row.is_default,
        });
    }
    return result;
}

/** Admit only fields consumed by catalogue filters, retaining native integer flag semantics. */
export function readCatalogueTypes(value: unknown): readonly CatalogueTypeChoice[] {
    if (!Array.isArray(value)) return invalid();
    const seen = new Set<string>();
    const result: CatalogueTypeChoice[] = [];
    const rows: readonly unknown[] = value;
    for (const row of rows) {
        if (!isRecord(row)) return invalid();
        const slug = code(row.slug);
        if (
            seen.has(slug) ||
            typeof row.name !== 'string' ||
            typeof row.media_type !== 'string' ||
            (row.logical_archetype !== null && typeof row.logical_archetype !== 'string') ||
            !Object.prototype.hasOwnProperty.call(row, 'type_config')
        )
            return invalid();
        seen.add(slug);
        const subsidiary = integer(row.is_subsidiary);
        const catalogue = integer(row.show_in_catalogue);
        let configuration: unknown = row.type_config;
        if (typeof configuration === 'string') {
            try {
                configuration = JSON.parse(configuration);
            } catch {
                configuration = null;
            }
        }
        const icon =
            isRecord(configuration) && typeof configuration.icon === 'string'
                ? configuration.icon.trim()
                : '';
        if (subsidiary === 1 || catalogue === 0 || slug === 'periodical-issue') continue;
        result.push({
            slug,
            name: row.name,
            media_type: row.media_type,
            logical_archetype: row.logical_archetype,
            type_config: icon ? { icon } : null,
        });
    }
    return result;
}
