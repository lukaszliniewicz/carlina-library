import { LibraryListItem } from '../../utils/itemListRecords';

export function itemFixture(overrides: Partial<LibraryListItem> = {}): LibraryListItem {
    return {
        id: 1,
        title: 'Saved book',
        slug: 'saved-book',
        description: '',
        permalink: 'https://example.test/library/item/saved-book/',
        library_permalink: 'https://example.test/library/item/saved-book/',
        visibility: 'public',
        access_level: 'default',
        media_type: 'document',
        date_display: '',
        date_created: '2026-10-16 09:00:00',
        date_modified: null,
        item_author: '',
        language_code: 'en',
        is_recommendation: false,
        thumbnail_url: null,
        cover_url: null,
        thumbnail_image: null,
        terms: { type: [] },
        authors_full: [],
        assets: [],
        content_summary: { readable: false, watchable: false, downloadable: false },
        capabilities: { read_content: true, edit: false, delete: false, share: false },
        ...overrides,
    };
}

export const mediaFixture = (): LibraryListItem['assets'][number] => ({
    id: 10,
    file_type: 'application/pdf',
    source_type: 'local_file',
    source_value: '',
    url: 'https://example.test/files/synthetic.pdf',
    is_encrypted: false,
    original_filename: 'synthetic.pdf',
    language_code: 'en',
    variant_label: '',
    version_role: 'main',
    is_primary: true,
    playback_compatible: false,
    timeline_group: 'original',
    readiness_status: 'ready',
});
