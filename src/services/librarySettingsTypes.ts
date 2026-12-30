export interface LibrarySettingsValues {
    page_id: number;
    // Reads preserve legacy spellings; writes validate changed values on the server.
    catalogue_visibility: string;
    access_visibility: string;
    comments: string;
    /** `pages` or `scroll`. */
    catalogue_paging: string;
    /** `on` or `off`. */
    personal_ratings: string;
    /** `on` or `off`. */
    people_lookup: string;
    /** Whose work the library presents; the number is 0 for nobody. A name without a number makes an entry. */
    presented_person: { id: number; name: string };
    /** `on` or `off`. This and the next two are absent where the site has its own way to take in members. */
    accounts_here?: string;
    /** `on` or `off`. */
    own_works?: string;
    invitations_enabled?: boolean;
    reading_apps_enabled: boolean;
    hide_catalogue_intro: boolean;
    localization_enabled: boolean;
    variant_player_enabled: boolean;
    video_stream_provider: string;
    video_archive_provider: string;
    google_oauth_client_id: string;
    google_drive_client_id: string;
    youtube_client_id: string;
    google_drive_folder_id: string;
    gdrive_only_uploads: boolean;
    direct_upload_threshold: number;
    bp_bio_field_name: string;
    encryption_enable: boolean;
    encryption_mimetypes: string;
    recommendation_settings: {
        used: boolean;
        enabled: boolean;
        label: string;
        curator_name: string;
        show_note: boolean;
    };
}

export type SettingsSecret =
    | 'google_api_key'
    | 'google_oauth_client_secret'
    | 'google_drive_client_secret'
    | 'youtube_client_secret';
export type GoogleService = 'drive' | 'youtube';
export type GoogleCredentialSource = 'shared' | 'drive' | 'youtube' | 'incomplete';

export interface LibrarySettingsSnapshot {
    revision: string;
    values: LibrarySettingsValues;
    secrets: Record<SettingsSecret, boolean> & { encryption_key: boolean };
    pages: Array<{ id: number; title: string }>;
    status: {
        localization_ready: boolean;
        imagick_available: boolean;
        google_client_available: boolean;
        oauth_redirect_uri: string;
        drive: {
            configured: boolean;
            connected: boolean;
            expires_at: number;
            credential_source: GoogleCredentialSource;
        };
        youtube: {
            configured: boolean;
            connected: boolean;
            expires_at: number;
            credential_source: GoogleCredentialSource;
        };
    };
    settings_url: string;
}
