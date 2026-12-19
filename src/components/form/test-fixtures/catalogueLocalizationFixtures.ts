export const currentSourceHash = 'a'.repeat(64);
export const localizationFixture = (fields: Record<string, unknown> = {}) => ({
    id: 41,
    item_id: 9,
    language_code: 'de',
    title: 'German title',
    description: '<p>German description</p>',
    content_revision: 4,
    published_revision: 0,
    source_hash: currentSourceHash,
    workflow_status: 'draft',
    is_stale: false,
    managed_by: 'library',
    ...fields,
});
export const localizationItemFixture = (fields: Record<string, unknown> = {}) => ({
    id: 9,
    title: 'Original title',
    description: '<p>Original description</p>',
    source_language: 'en',
    source_hash: currentSourceHash,
    content_revision: 8,
    capabilities: { edit: true },
    localizations: [],
    extra_data: {},
    ...fields,
});
export const localizationLanguagesFixture = () => ({
    languages: [
        { language_code: 'en', native_name: 'English' },
        { language_code: 'de', native_name: 'Deutsch' },
        { language_code: 'pl', native_name: 'Polski' },
    ],
});
