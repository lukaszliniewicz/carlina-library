import { expect, test } from '@jest/globals';
import {
    readCatalogueLocalizations,
    replaceCatalogueLocalization,
} from '../catalogueLocalizations';
import {
    localizationFixture as row,
    localizationItemFixture as item,
    localizationLanguagesFixture as registry,
} from '../test-fixtures/catalogueLocalizationFixtures';

test('copies native working rows, preserves zero revisions and treats labels as optional enrichment', () => {
    const original = row({ content_revision: 0, description: null });
    const value = item({ content_revision: 0, localizations: [original] });
    const languages = {
        languages: [
            { language_code: 'de', native_name: null, english_name: 123 },
            { language_code: 'en', native_name: false, english_name: 'English' },
        ],
    };
    const model = readCatalogueLocalizations(value, languages, 9);
    original.title = 'Later source mutation';
    expect(model.rows[0]).toMatchObject({
        title: 'German title',
        revision: 0,
        description: '',
        managedBy: 'library',
    });
    expect(model.revision).toBe(0);
    expect(model.languages[0]?.label).toBe('de');
    expect(model.languages[1]?.label).toBe('English');
});

test.each([
    { id: '9' },
    { capabilities: { edit: false } },
    { capabilities: { edit: 'yes' } },
    { source_hash: 'unknown' },
    { source_language: null },
    { content_revision: -1 },
    { content_revision: Number.MAX_SAFE_INTEGER },
    { localizations: [row(), row()] },
    { localizations: [row({ item_id: 10 })] },
    { localizations: [row({ content_revision: '4' })] },
    { localizations: [row({ managed_by: 'unknown' })] },
    { localizations: [row({ workflow_status: undefined, status: 'draft' })] },
    { localizations: [row({ is_stale: 1 })] },
])('malformed consumed native fields %j hold the complete editor', (fields) => {
    expect(() => readCatalogueLocalizations(item(fields), registry(), 9)).toThrow();
});

test('bare arrays and registry aliases are not native envelopes; clean emptiness stays valid', () => {
    expect(() => readCatalogueLocalizations(item(), registry().languages, 9)).toThrow();
    expect(() => readCatalogueLocalizations(item(), { languages: [{ code: 'de' }] }, 9)).toThrow();
    expect(readCatalogueLocalizations(item(), { languages: [] }, 9).languages).toEqual([]);
});

test('native LMS URLs retain existing query/fragment and malformed hints never become links', () => {
    const value = item({
        localizations: [row({ managed_by: 'lms' })],
        extra_data: { lms_course_edit_url: 'https://example.invalid/course?view=edit#details' },
    });
    const model = readCatalogueLocalizations(value, registry(), 9);
    const url = new URL(model.lmsUrl!);
    expect(url.searchParams.get('workspace')).toBe('translations');
    expect(url.hash).toBe('#details');
    expect(
        readCatalogueLocalizations(
            { ...value, extra_data: { lms_edit_url: 'data:text/plain,not-a-workspace' } },
            registry(),
            9,
        ).lmsUrl,
    ).toBeNull();
});

test('acknowledgement cannot replace a different language with a reused row identity', () => {
    const value = readCatalogueLocalizations(item({ localizations: [row()] }), registry(), 9);
    const foreign = readCatalogueLocalizations(
        item({ localizations: [row({ language_code: 'pl' })] }),
        registry(),
        9,
    ).rows[0]!;
    expect(() => replaceCatalogueLocalization(value, foreign)).toThrow();
    expect(value.rows[0]?.language).toBe('de');
});
