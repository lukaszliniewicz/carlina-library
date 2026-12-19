import { describe, expect, test } from '@jest/globals';
import {
    BIBLIOGRAPHY_LANGUAGE_CODES_KEY,
    BIBLIOGRAPHY_PROVENANCE_KEY,
    canonicalContributorRole,
    contributorRoleLabel,
    emptyProvenance,
    emptyRelation,
    hasActualFileContent,
    isCatalogueOnlyEligible,
    isLegacyTranslatedDocumentVersion,
    isPrefillKeptContributorRole,
    isTranslationBibliographyApplicable,
    keepIndividualRecords,
    languageLabel,
    mergeBibliographyIntoExtraData,
    missingSourceCitation,
    normalizeLanguageCodeInput,
    normalizeLanguageCodeList,
    relationTupleKey,
    supportsIndependentTranslation,
    withTranslationRoles,
} from '../resourceTranslation';
import { contributorRoleLabel as sharedContributorRoleLabel } from '../../utils/contributorRoles';

describe('resourceTranslation helpers', () => {
    test('document media types support independent translations, including transcripts and readers', () => {
        expect(supportsIndependentTranslation('document')).toBe(true);
        expect(supportsIndependentTranslation('Document')).toBe(true);
        expect(supportsIndependentTranslation(undefined)).toBe(true);
        expect(supportsIndependentTranslation('video')).toBe(false);
        expect(supportsIndependentTranslation('audio')).toBe(false);
        expect(supportsIndependentTranslation('event-recording')).toBe(false);
    });

    test('stored roles are canonical snake_case with separate human labels', () => {
        expect(canonicalContributorRole('Translation editor')).toBe('translation_editor');
        expect(canonicalContributorRole('translator')).toBe('translator');
        expect(contributorRoleLabel('translation_editor')).toBe('Translation editor');
        expect(contributorRoleLabel('Translator')).toBe('Translator');
        expect(contributorRoleLabel('translation_editor')).not.toBe('translation_editor');
    });

    test('contributor labels agree with the shared reader-facing table', () => {
        const roles = [
            'author',
            'editor',
            'translator',
            'translation_editor',
            'illustrator',
            'compiler',
            'contributor',
            'corporate_author',
            'Translation Editor',
            'custom_role',
        ];
        for (const role of roles)
            expect(contributorRoleLabel(role)).toBe(sharedContributorRoleLabel(role));
    });

    test('translation roles merge without dropping existing roles or duplicating canonical forms', () => {
        expect(withTranslationRoles(['Author', 'Editor'])).toEqual([
            'Author',
            'Editor',
            'Translator',
            'Translation editor',
        ]);
        expect(withTranslationRoles(['Author', 'translator'])).toEqual([
            'Author',
            'translator',
            'Translation editor',
        ]);
        expect(withTranslationRoles(['Author', 'translation_editor'])).toEqual([
            'Author',
            'translation_editor',
            'Translator',
        ]);
        expect(withTranslationRoles([])).toEqual(['Translator', 'Translation editor']);
    });

    test('an unknown or external source requires an explicit citation', () => {
        expect(
            missingSourceCitation({ ...emptyRelation(), source_item_id: 0, source_citation: '' }),
        ).toBe(true);
        expect(
            missingSourceCitation({
                ...emptyRelation(),
                source_item_id: 0,
                source_citation: 'Estate papers, box 2',
            }),
        ).toBe(false);
        expect(
            missingSourceCitation({
                ...emptyRelation(),
                source_item_id: 11,
                source_scope: 'unknown',
                source_citation: '',
            }),
        ).toBe(false);
    });

    test('duplicate detection covers the full contract tuple', () => {
        const base = {
            ...emptyRelation(),
            relation_type: 'translation_of' as const,
            source_item_id: 11,
            source_citation: '',
        };
        expect(relationTupleKey(base)).toBe(relationTupleKey({ ...base }));
        expect(relationTupleKey(base)).not.toBe(
            relationTupleKey({ ...base, source_version_id: 5 }),
        );
    });

    test('language input accepts plausible tags and caps the list', () => {
        expect(normalizeLanguageCodeInput('en')).toBe('en');
        expect(normalizeLanguageCodeInput('zh_Hant')).toBe('zh-Hant');
        expect(normalizeLanguageCodeInput('x')).toBeNull();
        expect(normalizeLanguageCodeInput('not a language!')).toBeNull();
        expect(normalizeLanguageCodeList(['en', 'EN', 'fr', ''])).toEqual(['en', 'fr']);
        expect(
            normalizeLanguageCodeList(Array.from({ length: 30 }, (_, index) => `aa${index}`)),
        ).toHaveLength(20);
    });

    test('saved bibliography folds into form extra_data without dropping other keys', () => {
        const provenance = { ...emptyProvenance(), prepared_by: 'A. Editor' };
        const merged = mergeBibliographyIntoExtraData(
            { cover: 'x', [BIBLIOGRAPHY_LANGUAGE_CODES_KEY]: ['en'] },
            { provenance, languageCodes: ['en', 'fr'] },
        );
        expect(merged.cover).toBe('x');
        expect(merged[BIBLIOGRAPHY_LANGUAGE_CODES_KEY]).toEqual(['en', 'fr']);
        expect(merged[BIBLIOGRAPHY_PROVENANCE_KEY]).toMatchObject({ prepared_by: 'A. Editor' });
    });

    test.each([undefined, null, [], [0, { untouched: false }]])(
        'bibliography merges retain the existing indexed/nullable envelope behavior: %j',
        (extra) => {
            const before = extra === undefined ? undefined : JSON.stringify(extra);
            const result = mergeBibliographyIntoExtraData(extra, {
                provenance: emptyProvenance(),
                languageCodes: ['en'],
            });
            expect(Object.entries(result).filter(([key]) => /^(?:0|[1-9]\d*)$/.test(key))).toEqual(
                Object.entries(extra ?? []),
            );
            expect(result[BIBLIOGRAPHY_LANGUAGE_CODES_KEY]).toEqual(['en']);
            expect(extra === undefined ? undefined : JSON.stringify(extra)).toBe(before);
        },
    );

    test('search results stay individual records; hits are never merged', () => {
        const records = [{ id: 1 }, { id: 2 }];
        const kept = keepIndividualRecords(records);
        expect(kept).toEqual(records);
        expect(kept).not.toBe(records);
    });

    test('bibliography media excludes containers and preserves canonical prefill roles', () => {
        expect(isTranslationBibliographyApplicable({ mediaType: 'document' })).toBe(true);
        expect(
            isTranslationBibliographyApplicable({
                mediaType: 'document',
                logicalArchetype: 'singular',
            }),
        ).toBe(true);
        expect(
            isTranslationBibliographyApplicable({
                mediaType: 'document',
                logicalArchetype: 'container',
            }),
        ).toBe(false);
        expect(isTranslationBibliographyApplicable({ mediaType: 'video' })).toBe(false);
        expect(isPrefillKeptContributorRole('author')).toBe(true);
        expect(isPrefillKeptContributorRole('Compiler')).toBe(true);
        expect(isPrefillKeptContributorRole('translator')).toBe(false);
        expect(isPrefillKeptContributorRole('translation_editor')).toBe(false);
        expect(isPrefillKeptContributorRole('editor')).toBe(false);
    });

    test('catalogue-only is limited to ordinary documents without files', () => {
        expect(isCatalogueOnlyEligible({ mediaType: 'document' })).toBe(true);
        expect(
            isCatalogueOnlyEligible({ mediaType: 'document', logicalArchetype: 'singular' }),
        ).toBe(true);
        expect(
            isCatalogueOnlyEligible({ mediaType: 'document', logicalArchetype: 'auxiliary' }),
        ).toBe(true);
        expect(
            isCatalogueOnlyEligible({ mediaType: 'document', logicalArchetype: 'container' }),
        ).toBe(false);
        expect(isCatalogueOnlyEligible({ mediaType: 'document', logicalArchetype: 'unit' })).toBe(
            false,
        );
        expect(isCatalogueOnlyEligible({ mediaType: 'video' })).toBe(false);
        expect(isCatalogueOnlyEligible({ mediaType: 'document', isVideo: true })).toBe(false);
        expect(isCatalogueOnlyEligible({ mediaType: 'document', isRecommendation: true })).toBe(
            false,
        );
        expect(hasActualFileContent([])).toBe(false);
        expect(hasActualFileContent([{ source_value: '', id: 0 }])).toBe(false);
        expect(hasActualFileContent([{ source_value: 'https://example.test/doc.pdf' }])).toBe(true);
        expect(hasActualFileContent([{ source_value: '', id: 41 }])).toBe(true);
    });

    test('legacy translated-document rows are stored versions with a translated role', () => {
        expect(
            isLegacyTranslatedDocumentVersion({ id: 41, version_role: 'translated_document' }),
        ).toBe(true);
        expect(isLegacyTranslatedDocumentVersion({ id: 41, version_role: 'translation' })).toBe(
            false,
        );
        expect(isLegacyTranslatedDocumentVersion({ version_role: 'translated_document' })).toBe(
            false,
        );
        expect(isLegacyTranslatedDocumentVersion({ id: 41, version_role: 'main' })).toBe(false);
        expect(isLegacyTranslatedDocumentVersion(null)).toBe(false);
    });

    test('bibliographic title and localized UI label stay distinct', () => {
        expect(languageLabel('pl', '')).not.toBe('');
        expect(languageLabel('und', 'fallback')).toBe('fallback');
    });
});
