import type { ReaderPayload } from '../readerPayload';
import type { ReaderAnnotation } from '../readerAnnotations';

/** Test-only values matching the current REST producer, including nullable version metadata. */
export const readerPayload = (versionId = 8, itemId = 7): ReaderPayload => ({
    asset_url: `/wp-json/free-library/v1/reader/versions/${versionId}/asset?media_cap=synthetic`,
    format: 'pdf',
    item: {
        id: itemId,
        title: 'Synthetic reader item',
        slug: 'synthetic-reader',
        visibility: 'public',
        can_share: true,
        can_edit: false,
        permalink: 'https://example.test/library/item/synthetic-reader',
        authors_full: [
            {
                name: 'Synthetic Author',
                display_name: null,
                first_name: 'Synthetic',
                last_name: 'Author',
            },
        ],
        date_display: '2026',
        publisher: '',
        identifier_1: '',
        identifier_2: '',
    },
    version: {
        id: versionId,
        item_id: itemId,
        file_type: 'pdf',
        source_type: 'local_file',
        original_filename: 'synthetic.pdf',
        language_code: null,
        variant_label: null,
        version_role: 'main',
        is_primary: true,
        is_encrypted: false,
        readiness_status: 'ready',
        format: 'pdf',
    },
    available_versions: [
        {
            id: versionId,
            item_id: itemId,
            file_type: 'pdf',
            source_type: 'local_file',
            original_filename: 'synthetic.pdf',
            language_code: '',
            variant_label: '',
            version_role: 'main',
            is_primary: true,
            format: 'pdf',
        },
    ],
    toc: [
        {
            id: 'toc_synthetic',
            label: 'Synthetic chapter',
            target: { type: 'pdf', page: 1 },
            children: [],
            contributors: [],
        },
    ],
});

export const readerAnnotation = (id = 1, versionId = 8, itemId = 7): ReaderAnnotation => ({
    id,
    user_id: 77,
    item_id: itemId,
    version_id: versionId,
    format: 'pdf',
    annotation_type: 'note',
    locator: false,
    note: null,
    selected_text: null,
    citation_text: null,
    color: null,
    tags: [],
    created_at: '2026-10-16 12:00:00',
    updated_at: '2026-10-16 12:00:00',
});

export const readerProgress = (versionId = 8, itemId = 7) => ({
    id: 1,
    user_id: 77,
    item_id: itemId,
    version_id: versionId,
    format: 'pdf',
    locator: false,
    progress_percent: 20,
    last_read_at: '2026-10-16 12:00:00',
    updated_at: '2026-10-16 12:00:00',
    created_at: '2026-10-16 12:00:00',
    updated_at_epoch: 1792152000,
});
