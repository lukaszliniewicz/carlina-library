/** Synthetic loopback records following the current REST producer. No legacy wire aliases. */
export const readerMetadataFixture = ({
    id = 1,
    itemId = id,
    format = 'epub',
    title,
    slug = 'fixture',
    assetUrl,
}) => ({
    format,
    asset_url: assetUrl,
    item: {
        id: itemId,
        title,
        slug,
        visibility: 'public',
        can_share: false,
        can_edit: false,
        permalink: new URL(`/item/${slug}`, assetUrl).href,
        authors_full: [],
        date_display: '',
        publisher: '',
        identifier_1: '',
        identifier_2: '',
    },
    version: {
        id,
        item_id: itemId,
        file_type: format,
        source_type: 'local_file',
        original_filename: `fixture.${format}`,
        language_code: 'en',
        variant_label: '',
        version_role: 'main',
        is_primary: true,
        is_encrypted: false,
        readiness_status: 'ready',
        format,
    },
    available_versions: [],
    toc: null,
});

export const readerAnnotationFixture = (fields) => ({
    user_id: 77,
    selected_text: null,
    citation_text: null,
    color: null,
    note: null,
    tags: [],
    created_at: '2026-09-29 00:00:00',
    updated_at: '2026-09-29 00:00:00',
    ...fields,
});

export const readerProgressFixture = (fields) => ({
    id: 1,
    user_id: 77,
    created_at: '2026-09-29 00:00:00',
    updated_at: new Date().toISOString().slice(0, 19).replace('T', ' '),
    last_read_at: new Date().toISOString().slice(0, 19).replace('T', ' '),
    updated_at_epoch: Math.floor(Date.now() / 1000),
    ...fields,
});
