interface PlayerLanguage {
    readonly code: string;
    readonly youtubeCode: string;
}
export type PlayerLanguages = readonly PlayerLanguage[];
export const noPlayerLanguages: PlayerLanguages = Object.freeze([]);

/** Project only optional player locale metadata; this is not a complete registry DTO. */
export function readPlayerLanguages(value: unknown): PlayerLanguages {
    if (
        typeof value !== 'object' ||
        value === null ||
        !('languages' in value) ||
        !Array.isArray(value.languages)
    )
        throw new Error('Invalid player language metadata.');
    const languages: PlayerLanguage[] = [];
    for (const row of value.languages) {
        if (
            typeof row !== 'object' ||
            row === null ||
            !('language_code' in row) ||
            typeof row.language_code !== 'string' ||
            !row.language_code.trim()
        )
            continue;
        languages.push(
            Object.freeze({
                code: row.language_code.toLowerCase(),
                youtubeCode:
                    'youtube_code' in row && typeof row.youtube_code === 'string'
                        ? row.youtube_code
                        : '',
            }),
        );
    }
    return Object.freeze(languages);
}

export function youtubeLanguageFor(
    language: string,
    registry: PlayerLanguages,
): string | undefined {
    const code = language.toLowerCase();
    const base = code.split('-')[0];
    const found =
        registry.find((row) => row.code === code) || registry.find((row) => row.code === base);
    return found?.youtubeCode || base || undefined;
}
