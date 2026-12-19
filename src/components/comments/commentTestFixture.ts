import type { DiscussionComment } from './records';
import type { FreeLibrarySettings } from '../../types';

export const commentFixture = (overrides: Partial<DiscussionComment> = {}): DiscussionComment => ({
    id: 11,
    item_id: 23,
    user_id: 7,
    parent_id: 0,
    type: 'comment',
    rating: 0,
    status: 'approved',
    content: '<p>A synthetic comment.</p>',
    date_created: '2026-10-28 10:00:00',
    date_formatted: '28 October 2026',
    author_name: 'Synthetic reader',
    author_avatar_url: '',
    children: [],
    ...overrides,
});

export const commentSettingsFixture = (
    overrides: Partial<FreeLibrarySettings> = {},
): FreeLibrarySettings => ({
    rest_url: '/rest-one/',
    rest_nonce: 'nonce-one',
    user_id: 7,
    is_logged_in: true,
    pdfjs_wasm_url: '',
    library_page_url: '/',
    login_url: '',
    access_visibility: 'public',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    ...overrides,
});
