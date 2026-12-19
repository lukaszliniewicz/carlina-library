import type { FreeLibrarySettings } from '../../../types';
import type { LibrarySettingsSnapshot } from '../../../services/librarySettingsTypes';

export const managementRuntimeFixture = (): FreeLibrarySettings => ({
    rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
    rest_nonce: 'synthetic-management-nonce',
    is_logged_in: true,
    user_id: 7,
    can_manage_settings: true,
    pdfjs_wasm_url: '',
    access_visibility: 'public',
    library_page_url: '/library/',
    login_url: '/login/',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
});

export const librarySettingsFixture = (): LibrarySettingsSnapshot => ({
    revision: 'a'.repeat(64),
    values: {
        page_id: 0,
        catalogue_visibility: 'public',
        access_visibility: 'public',
        localization_enabled: false,
        variant_player_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
        google_oauth_client_id: 'synthetic-shared-client',
        google_drive_client_id: '',
        youtube_client_id: '',
        google_drive_folder_id: '',
        gdrive_only_uploads: false,
        direct_upload_threshold: 25,
        bp_bio_field_name: '',
        encryption_enable: false,
        encryption_mimetypes: '',
        recommendation_settings: {
            enabled: true,
            label: 'Editorial selection',
            curator_name: '',
            show_note: true,
        },
    },
    secrets: {
        google_api_key: false,
        google_oauth_client_secret: true,
        google_drive_client_secret: false,
        youtube_client_secret: false,
        encryption_key: true,
    },
    pages: [],
    status: {
        localization_ready: true,
        imagick_available: false,
        google_client_available: true,
        oauth_redirect_uri: `${window.location.origin}/wp-admin/options-general.php?page=free-library-settings`,
        drive: { configured: true, connected: true, expires_at: 0, credential_source: 'shared' },
        youtube: { configured: true, connected: true, expires_at: 0, credential_source: 'shared' },
    },
    settings_url: `${window.location.origin}/library/?free_library_manage=1&tab=settings`,
});
