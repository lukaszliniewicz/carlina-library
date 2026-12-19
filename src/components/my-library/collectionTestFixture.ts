import { WorkspaceCollection } from './workspaceCollections';

export function collectionFixture(
    overrides: Partial<WorkspaceCollection> = {},
): WorkspaceCollection {
    return {
        id: 3,
        title: 'My collection',
        slug: 'my-collection',
        description: '',
        visibility: 'private',
        display_mode: 'items',
        permalink: '',
        date_created: '2026-10-15 10:00:00',
        date_modified: '2026-10-15 10:00:00',
        item_count: 1,
        item_ids: [1],
        reading_summary: {
            progress_count: 0,
            saved_count: 0,
            latest_activity_at: '',
            annotation_counts: { bookmark: 0, highlight: 0, note: 0, citation: 0 },
        },
        ...overrides,
    };
}
