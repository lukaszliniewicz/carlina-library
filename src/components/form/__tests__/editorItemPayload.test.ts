import { describe, expect, test } from '@jest/globals';
import { editorItemPayload, type EditorItemPayloadInput } from '../editorSavePayload';

const baseForm = (): EditorItemPayloadInput['formData'] => ({
    title: 'A title',
    description: 'A description',
    parent_id: 12,
    type_term_id: '5',
    tags: 'history,  philosophy ,,',
    is_recommendation: false,
    recommendation_kind: 'editorial',
    recommendation_provider_name: 'Provider',
    recommendation_provider_url: 'https://example.test/provider',
    recommendation_editorial_note: 'Note',
    is_unlisted: false,
    post_to_activity: true,
    access_level: 'default',
    visibility: 'public',
    language: 'fr',
    youtube_privacy: 'unlisted',
    publisher: 'Publisher',
    identifier_1: 'ISBN',
    identifier_2: 'DOI',
    container_title: 'Journal',
    part_detail_1: '1',
    part_detail_2: '2',
    extent: '10',
    date_display: '2024',
    date_end: '2024-01-01',
    submission_reason: '',
    extra_data: { kept: [0, false, null] },
});

const baseInput = (): EditorItemPayloadInput => ({
    isEditMode: true,
    loadedRevision: 7,
    isContainer: false,
    hasEndDateField: true,
    bookParts: false,
    translationOf: null,
    itemStatus: 'draft',
    formData: baseForm(),
    selectedCategories: [3, 4],
    selectedCollections: [8],
    thumbnail: { id: 'staged/cover.jpg', path: 'staged/cover.jpg' },
    authors: [{ author_id: 2, role: 'author', display_name: null }],
    versions: [
        {
            id: 9,
            file_type: 'pdf',
            source_type: 'file',
            source_value: '',
            original_filename: undefined,
            is_encrypted: undefined,
            language_code: undefined,
            variant_label: undefined,
            version_role: undefined,
            is_primary: undefined,
            timeline_group: undefined,
            source_metadata: undefined,
        },
    ],
    referenceIds: [21, 22],
    structureItems: [{ item_id: 45, delete: '1' }],
    auxiliaryItems: [{ item_id: 46, delete: '1' }],
    deletedAuthors: [3],
    deleteVersions: [11],
    own: false,
});

describe('editor item payload builder', () => {
    test('a new book of one’s own starts private, whatever the form held before', () => {
        const payload = editorItemPayload({
            ...baseInput(),
            isEditMode: false,
            loadedRevision: null,
            own: true,
        });
        expect(payload).toMatchObject({
            visibility: 'private',
            is_unlisted: true,
            access_level: 'default',
            post_to_activity: false,
        });
    });

    test('saving one that is there says nothing about who sees it', () => {
        const payload = editorItemPayload({ ...baseInput(), own: true });
        for (const key of ['visibility', 'is_unlisted', 'access_level'])
            expect(payload).not.toHaveProperty(key);
    });

    test('builds the complete revisioned save payload from draft values', () => {
        const input = baseInput();
        const payload = editorItemPayload(input);
        expect(payload).toMatchObject({
            expected_revision: 7,
            lms_mode: false,
            item_title: 'A title',
            item_description: 'A description',
            item_parent_id: 12,
            taxonomies: { type: 5, content_category: [3, 4] },
            tags: ['history', 'philosophy'],
            item_status: 'draft',
            is_recommendation: false,
            recommendation_kind: 'community',
            recommendation_provider_name: '',
            recommendation_provider_url: '',
            recommendation_editorial_note: '',
            language_code: 'fr',
            language: 'fr',
            date_end: '2024-01-01',
            item_image_id: 0,
            thumbnail_path: 'staged/cover.jpg',
            authors: input.authors,
            versions: input.versions,
            reference_additions: [21, 22],
            structure: input.structureItems,
            auxiliary: input.auxiliaryItems,
            item_collections: [8],
            delete_authors: [3],
            delete_versions: [11],
            translation_of: null,
            extra_data: { kept: [0, false, null] },
        });
        expect(payload).not.toHaveProperty('item_tags');
    });

    test('omits creation revision and separately edited book parts', () => {
        const input = {
            ...baseInput(),
            isEditMode: false,
            loadedRevision: null,
            bookParts: true,
            hasEndDateField: false,
            referenceIds: [],
        };
        const payload = editorItemPayload(input);
        expect(payload).not.toHaveProperty('expected_revision');
        expect(payload).not.toHaveProperty('structure');
        expect(payload).not.toHaveProperty('date_end');
        expect(payload).not.toHaveProperty('reference_additions');
    });

    test('keeps editorial recommendation fields only for editorial recommendations', () => {
        const input = {
            ...baseInput(),
            formData: { ...baseForm(), is_recommendation: true },
        };
        expect(editorItemPayload(input)).toMatchObject({
            is_recommendation: true,
            recommendation_kind: 'editorial',
            recommendation_provider_name: 'Provider',
            recommendation_provider_url: 'https://example.test/provider',
            recommendation_editorial_note: 'Note',
            lms_mode: false,
        });
    });
});
