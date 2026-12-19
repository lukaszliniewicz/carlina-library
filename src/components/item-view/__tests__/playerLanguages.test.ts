import { expect, test } from '@jest/globals';
import { readPlayerLanguages, youtubeLanguageFor } from '../playerLanguages';

test('uses only the native envelope/code and copies first-match optional locale metadata', () => {
    const rows = [
        { language_code: 'pt-BR', youtube_code: 'pt', english_name: null },
        { language_code: 'he', youtube_code: 'iw' },
        { language_code: 'he', youtube_code: 'later' },
    ];
    const registry = readPlayerLanguages({ languages: rows });
    rows[0]!.youtube_code = 'changed';
    expect(youtubeLanguageFor('PT-BR', registry)).toBe('pt');
    expect(youtubeLanguageFor('he-IL', registry)).toBe('iw');
    expect(youtubeLanguageFor('de-DE', registry)).toBe('de');
    expect(Object.isFrozen(registry)).toBe(true);
});

test.each([null, false, 1, ''])(
    'unusable optional YouTube code %j falls back without blocking the recording',
    (value) => {
        const registry = readPlayerLanguages({
            languages: [{ language_code: 'en', youtube_code: value }],
        });
        expect(youtubeLanguageFor('en', registry)).toBe('en');
    },
);

test('does not infer retired code/language aliases or metadata names', () => {
    const registry = readPlayerLanguages({
        languages: [
            { code: 'en', youtube_code: 'legacy' },
            { language: 'fr', youtube_code: 'legacy' },
            null,
            { language_code: 'fr', youtube_code: 'fr', native_name: false },
        ],
    });
    expect(registry).toHaveLength(1);
    expect(youtubeLanguageFor('en', registry)).toBe('en');
    expect(youtubeLanguageFor('fr', registry)).toBe('fr');
    expect(() => readPlayerLanguages([])).toThrow();
    expect(() => readPlayerLanguages({ languages: null })).toThrow();
});
