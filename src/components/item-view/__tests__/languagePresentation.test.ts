import { expect, it, jest } from '@jest/globals';
import { readItemLanguagePresentation, getItemLanguageLabel } from '../languagePresentation';

it('shares the language formatter across repeated cards and follows a changed document locale', () => {
    const locale = document.documentElement.lang;
    const NativeNames = Intl.DisplayNames;
    const constructor = jest
        .spyOn(Intl, 'DisplayNames')
        .mockImplementation((locales, options) => new NativeNames(locales, options));
    try {
        document.documentElement.lang = 'en-CA';
        for (let index = 0; index < 100; index++) expect(getItemLanguageLabel('de')).toBe('German');
        expect(constructor).toHaveBeenCalledTimes(1);
        document.documentElement.lang = 'de-AT';
        expect(getItemLanguageLabel('de')).toBe(
            new NativeNames(['de-AT'], { type: 'language' }).of('de'),
        );
        expect(constructor).toHaveBeenCalledTimes(2);
        expect(getItemLanguageLabel('invalid_tag')).toBe('invalid_tag');
    } finally {
        constructor.mockRestore();
        document.documentElement.lang = locale;
    }
});

it('names the collective code for files in several languages', () => {
    expect(getItemLanguageLabel('mul')).toBe('Multiple languages');
});

const options = [
    { language: 'en', delivery_level: 'text' },
    { language: 'fr', delivery_level: 'dubbed' },
];
it('projects canonical ordered language records and preserves resolved/requested/source precedence', () => {
    const value = {
        available_languages: options,
        source_language: 'en',
        requested_language: 'fr',
        resolved_language: 'en',
    };
    expect(readItemLanguagePresentation(value, true)).toEqual({
        options: [
            { code: 'en', level: 'text' },
            { code: 'fr', level: 'dubbed' },
        ],
        currentLanguage: 'en',
        sourceLanguage: 'en',
    });
    expect(
        readItemLanguagePresentation({ requested_language: 'fr', source_language: 'en' }, true)
            .currentLanguage,
    ).toBe('fr');
    expect(readItemLanguagePresentation({ source_language: 'en' }, true).currentLanguage).toBe(
        'en',
    );
    expect(
        readItemLanguagePresentation({ available_languages: options }, true).currentLanguage,
    ).toBe('en');
    expect(readItemLanguagePresentation({}, true)).toEqual({
        options: [],
        currentLanguage: 'und',
        sourceLanguage: '',
    });
});
it.each([
    null,
    ['en'],
    [{ language_code: 'en', delivery_level: 'text' }],
    [{ language: 'en', audio: true }],
    [{ language: 'en', delivery_level: 'invalid' }],
    [...options, options[0]],
    [{ language: ' en ', delivery_level: 'text' }],
])('rejects malformed, duplicate or retired availability shapes %j', (availableLanguages) => {
    expect(() =>
        readItemLanguagePresentation({ available_languages: availableLanguages }, true),
    ).toThrow('Invalid item language projection.');
});
it('ignores disabled availability without discarding a valid media language', () => {
    expect(
        readItemLanguagePresentation(
            { available_languages: ['old-unused-shape'], source_language: 'en' },
            false,
        ),
    ).toEqual({ options: [], currentLanguage: 'en', sourceLanguage: 'en' });
});
it.each(['resolved_language', 'requested_language', 'source_language'])(
    'rejects a malformed present %s even behind a higher-priority value',
    (key) => {
        expect(() =>
            readItemLanguagePresentation({ resolved_language: 'en', [key]: null }, true),
        ).toThrow();
    },
);
