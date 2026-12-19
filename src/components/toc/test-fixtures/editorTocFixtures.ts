import type { TocEntry, VersionTocEditState } from '../types';

export const editorEntry = (index = 1): TocEntry => ({
    id: `toc_${index.toString(16).padStart(24, '0')}`,
    label: `Chapter ${index}`,
    contributors: [],
    target: { type: 'pdf', page: index },
    children: [],
});
export const editorState = (versionId = 11): VersionTocEditState => ({
    version_id: versionId,
    item_id: 23,
    content_revision: 1,
    state: 'draft',
    draft: {
        source_kind: 'manual',
        content_hash: 'a'.repeat(64),
        warnings: [],
        entries: [{ ...editorEntry(), label: `Version ${versionId}` }],
    },
    published: null,
    draft_stale: false,
    published_stale: false,
    can_publish: true,
});
