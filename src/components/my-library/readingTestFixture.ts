import type { ReadingAnnotation, ReadingProgress } from './workspaceRecords';

export const readingAnnotationFixture = (
    overrides: Partial<ReadingAnnotation> = {},
): ReadingAnnotation => ({
    id: 1,
    item_id: 1,
    version_id: 101,
    format: 'pdf',
    annotation_type: 'note',
    locator: { page: 3 },
    created_at: '2026-10-16 10:00:00',
    updated_at: '2026-10-16 10:00:00',
    item: { id: 1, title: 'Synthetic resource', slug: 'synthetic-resource' },
    ...overrides,
});

export const readingProgressFixture = (
    overrides: Partial<ReadingProgress> = {},
): ReadingProgress => ({
    id: 1,
    item_id: 1,
    version_id: 101,
    format: 'pdf',
    locator: { page: 3 },
    progress_percent: 50,
    last_read_at: '2026-10-16 10:00:00',
    created_at: '2026-10-16 10:00:00',
    updated_at: '2026-10-16 10:00:00',
    item: { id: 1, title: 'Synthetic resource', slug: 'synthetic-resource' },
    ...overrides,
});
